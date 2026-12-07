<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\LessonAttendanceSession;
use App\Models\Student;
use App\Services\AttendanceAccessService;
use App\Services\AttendanceCaptureService;
use App\Services\DocumentIdentityService;
use App\Services\TeachingAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AttendanceCaptureController extends Controller
{
    public function __construct(
        private AttendanceCaptureService $capture,
        private AttendanceAccessService $access,
        private TeachingAttendanceService $teachingAttendance,
    ) {}

    private function teacher(Request $request, LessonAttendanceSession $session, string $permission): void
    {
        abort_unless(
            $request->user()?->hasAnyRole(['Guru', 'Super Admin', 'Wali Kelas', 'Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'TU', 'tata_usaha', 'Admin', 'admin', 'Divisi Pendidikan', 'divisi_pendidikan'])
                || $request->user()?->hasPermissionTo($permission)
                || $request->user()?->hasPermissionTo('kehadiran.siswa.absensi_digital'),
            403,
        );
        $this->access->assertTeacherOwnsSchedule($request->user(), $session->schedule_id);
    }

    public function start(Request $request, LessonAttendanceSession $session): JsonResponse
    {
        $this->teacher($request, $session, 'lesson_attendance.session.start');
        $data = $request->validate(['duration_minutes' => ['nullable', 'integer', 'min:5', 'max:240']]);

        if ($session->teaching_attendance_id || $session->teaching_session_status !== null) {
            return response()->json(['success' => true, 'data' => $this->teachingAttendance->startSession(
                $request,
                $session,
                $data['duration_minutes'] ?? config('attendance.session_duration_minutes'),
            )]);
        }

        return response()->json(['success' => true, 'data' => $this->capture->start($session, $data['duration_minutes'] ?? config('attendance.session_duration_minutes'))]);
    }

    public function close(Request $request, LessonAttendanceSession $session): JsonResponse
    {
        $this->teacher($request, $session, 'lesson_attendance.session.close');

        if ($session->teaching_attendance_id || $session->teaching_session_status !== null) {
            return response()->json(['success' => true, 'data' => $this->teachingAttendance->closeSession($request, $session)]);
        }

        return response()->json(['success' => true, 'data' => $this->capture->close($session)]);
    }

    public function manual(Request $request, LessonAttendanceSession $session): JsonResponse
    {
        $this->teacher($request, $session, 'lesson_attendance.manual');
        $data = $request->validate(['student_id' => ['required', 'uuid', 'exists:students,id']]);

        return response()->json(['success' => true, 'data' => $this->capture->record($request, $session, 'manual', Student::find($data['student_id']), $data)]);
    }

    public function scan(Request $request, LessonAttendanceSession $session, string $method): JsonResponse
    {
        $method = ['qr' => 'qr_code', 'rfid' => 'rfid', 'barcode' => 'barcode', 'face' => 'face_recognition'][$method] ?? null;
        abort_unless($method, 404);
        $this->teacher($request, $session, 'lesson_attendance.'.match ($method) {
            'qr_code' => 'qr_scan', 'rfid', 'barcode' => 'barcode_scan', default => 'face_scan',
        });
        $data = $request->validate([
            'identifier' => [Rule::requiredIf($method !== 'face_recognition'), 'nullable', 'string', 'max:2048'],
            'template_reference' => [Rule::requiredIf($method === 'face_recognition'), 'nullable', 'string', 'max:255'],
            'confidence_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'scanned_at' => ['nullable', 'date'], 'device_id' => ['nullable', 'string', 'max:255'],
        ]);
        $student = $method === 'face_recognition'
            ? Student::active()->where('metadata->face_template_reference', $data['template_reference'])->first()
            : $this->capture->resolveStudent($method, $data['identifier']);

        return response()->json(['success' => true, 'data' => $this->capture->record($request, $session, $method, $student, $data)]);
    }

    public function identifyCard(Request $request, string $method): JsonResponse
    {
        $resolvedMethod = ['qr' => 'qr_code', 'rfid' => 'rfid'][$method] ?? null;
        abort_unless($resolvedMethod, 404);
        abort_unless(
            $request->user()?->hasAnyRole(['Guru', 'Super Admin', 'Wali Kelas', 'Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'TU', 'Operator'])
                || $request->user()?->hasAnyPermission(['lesson_attendance.qr_scan', 'lesson_attendance.create', 'kehadiran.siswa.absensi_digital']),
            403,
        );
        $data = $request->validate([
            'schedule_id' => ['nullable', 'uuid', 'exists:class_schedules,id'],
            'identifier' => ['required', 'string', 'max:2048'],
        ]);

        if (empty($data['schedule_id'])) {
            $student = $this->capture->resolveStudent($resolvedMethod, trim($data['identifier']));
            abort_unless($student, 404, 'Kartu siswa tidak dikenali.');

            return response()->json([
                'success' => true,
                'data' => [
                    'student' => $student->only(['id', 'nis', 'nisn', 'full_name', 'nama_lengkap', 'class_id', 'kelas_id', 'unit_id']),
                ],
            ]);
        }

        $schedule = $this->access->assertTeacherOwnsSchedule($request->user(), $data['schedule_id']);
        abort_unless($schedule->is_active !== false, 422, 'Jadwal mata pelajaran ini tidak aktif.');

        $now = now();
        if ((int) $schedule->day_of_week !== (int) $now->dayOfWeekIso) {
            return response()->json([
                'success' => false,
                'reason_code' => 'wrong_schedule_day',
                'message' => 'Presensi QR ditolak: Jadwal mata pelajaran ini bukan untuk hari ini.',
            ], 422);
        }

        $startStr = strlen((string) $schedule->time_start) === 5 ? $schedule->time_start.':00' : (string) ($schedule->time_start ?: '07:00:00');
        $endStr = strlen((string) $schedule->time_end) === 5 ? $schedule->time_end.':00' : (string) ($schedule->time_end ?: '17:00:00');
        $earlyMinutes = (int) config('attendance.active_schedule_early_minutes', 15);
        $windowStart = \Carbon\Carbon::parse($now->toDateString().' '.$startStr)->subMinutes($earlyMinutes);
        $windowEnd = \Carbon\Carbon::parse($now->toDateString().' '.$endStr);

        if ($now->lt($windowStart) || $now->gt($windowEnd)) {
            return response()->json([
                'success' => false,
                'reason_code' => 'outside_schedule_time',
                'message' => sprintf(
                    'Presensi QR ditolak: Di luar jam mata pelajaran (%s - %s WIB).',
                    substr($startStr, 0, 5),
                    substr($endStr, 0, 5)
                ),
            ], 422);
        }

        $student = $this->capture->resolveStudent($resolvedMethod, trim($data['identifier']));

        abort_unless($student, 404, 'Kartu siswa tidak dikenali.');
        if (! $this->access->studentsForSchedule($schedule)->whereKey($student->id)->exists()) {
            return response()->json([
                'success' => false,
                'reason_code' => 'student_not_in_rombel',
                'message' => "Presensi QR ditolak: {$student->nama_lengkap} bukan siswa pada rombel mata pelajaran ini.",
            ], 422);
        }

        $existingAttendance = \App\Models\LmsPresensi::query()
            ->where('jadwal_pelajaran_id', $schedule->id)
            ->where('siswa_id', $student->id)
            ->whereDate('tanggal', $now->toDateString())
            ->first();

        if ($existingAttendance && ! in_array($existingAttendance->status_hadir, ['belum_diverifikasi', 'belum_diisi', null, ''], true)) {
            $statusLabel = ucfirst((string) $existingAttendance->status_hadir);

            return response()->json([
                'success' => false,
                'reason_code' => 'already_attended',
                'message' => "{$student->nama_lengkap} sudah melakukan presensi (Status: {$statusLabel}) pada jam pelajaran ini.",
                'data' => [
                    'existing_status' => $existingAttendance->status_hadir,
                    'student' => $student->only(['id', 'full_name', 'class_id', 'kelas_id']),
                ],
            ], 422);
        }

        $permission = \App\Models\StudentAttendancePermission::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['approved', 'submitted', 'pending'])
            ->whereDate('start_date', '<=', $now->toDateString())
            ->whereDate('end_date', '>=', $now->toDateString())
            ->latest()
            ->first();

        if ($permission) {
            $typeLabel = match (strtolower((string) $permission->type)) {
                'sakit' => 'Sakit',
                'izin' => 'Izin',
                'dispensasi' => 'Dispensasi',
                default => ucfirst((string) ($permission->type ?? 'Izin')),
            };
            $permStatusLabel = $permission->status === 'approved' ? 'Disetujui' : 'Menunggu Verifikasi';

            return response()->json([
                'success' => false,
                'reason_code' => 'parent_permission_exists',
                'message' => "{$student->nama_lengkap} berstatus {$typeLabel} ({$permStatusLabel} dari orang tua)".($permission->reason ? ": {$permission->reason}" : '.'),
                'data' => [
                    'permission' => [
                        'id' => $permission->id,
                        'type' => $permission->type,
                        'status' => $permission->status,
                        'reason' => $permission->reason,
                    ],
                    'student' => array_merge(
                        $student->only(['id', 'full_name', 'class_id', 'kelas_id']),
                        ['nama_lengkap' => $student->nama_lengkap]
                    ),
                ],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kartu siswa berhasil diidentifikasi.',
            'data' => [
                'student' => array_merge(
                    $student->only(['id', 'full_name', 'class_id', 'kelas_id']),
                    ['nama_lengkap' => $student->nama_lengkap]
                ),
                'method' => $resolvedMethod,
                'identified_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function logs(Request $request, LessonAttendanceSession $session): JsonResponse
    {
        $this->teacher($request, $session, 'lesson_attendance.scan_logs.view');

        return response()->json(['success' => true, 'data' => $session->scanLogs()->with('student:id,nis,nisn,full_name')->latest('scanned_at')->paginate($request->integer('per_page', 20))]);
    }

    public function studentToken(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();

        $allowedRoles = [
            'Super Admin', 'super_admin',
            'Admin', 'admin',
            'Kepala Sekolah', 'kepala_sekolah',
            'Tata Usaha', 'tata_usaha', 'Admin TU',
            'Wakil Kesiswaan', 'Waka Kesiswaan',
            'Operator',
            'Wali Kelas',
            'Guru', 'Guru Mata Pelajaran', 'Guru PAI', 'Guru BK', 'Guru Tahfizh',
            'Musyrif', 'Musyrifah',
        ];

        $allowedPermissions = [
            'attendance_device.manage',
            'kehadiran.siswa.absensi_digital',
            'lesson_attendance.qr_scan',
            'worship_attendance.scan',
            'student.update',
        ];

        $isAuthorized = $user && (
            $user->is_superadmin
            || $user->hasAnyRole($allowedRoles)
            || $user->hasAnyPermission($allowedPermissions)
        );

        abort_unless($isAuthorized, 403, 'Anda tidak memiliki izin mengakses QR token siswa.');

        // Validasi isolasi unit: role non-global hanya boleh mengakses siswa pada unit kewenangannya
        $identityService = app(DocumentIdentityService::class);
        if (! $identityService->canAccessAllUnits($user)) {
            $userUnitId = ! empty($user->unit_id) ? (string) $user->unit_id : null;
            if (! $userUnitId && Schema::hasTable('employees')) {
                $empUnitId = DB::table('employees')->where('user_id', $user->id)->value('unit_id');
                $userUnitId = ! empty($empUnitId) ? (string) $empUnitId : null;
            }

            $studentUnitId = ! empty($student->unit_id) ? (string) $student->unit_id : null;
            if (! $studentUnitId) {
                $student->loadMissing('kelas:id,unit_pendidikan_id');
                $studentUnitId = ! empty($student->kelas?->unit_pendidikan_id)
                    ? (string) $student->kelas->unit_pendidikan_id
                    : null;
            }

            if (! $userUnitId || ! $studentUnitId || $userUnitId !== $studentUnitId) {
                abort(403, 'Anda tidak memiliki izin mengakses QR token siswa di luar unit pendidikan Anda.');
            }
        }

        return response()->json(['success' => true, 'data' => ['student_id' => $student->id, 'qr_token' => $this->capture->studentQrToken($student)]]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $device->update(['last_seen_at' => now(), 'status' => 'active']);

        return response()->json(['success' => true, 'data' => $device]);
    }

    public function fingerprint(Request $request): JsonResponse
    {
        $device = $this->device($request, 'fingerprint');
        $data = $request->validate([
            'session_id' => ['required', 'uuid', 'exists:lesson_attendance_sessions,id'],
            'template_reference' => ['required', 'string', 'max:255'],
            'scanned_at' => ['nullable', 'date'],
        ]);
        $session = LessonAttendanceSession::findOrFail($data['session_id']);
        $student = Student::active()->where('metadata->fingerprint_template_reference', $data['template_reference'])->first();
        $data['device_uuid'] = $device->id;
        $data['device_id'] = $device->device_code;

        return response()->json(['success' => true, 'data' => $this->capture->record($request, $session, 'fingerprint', $student, $data)]);
    }

    private function device(Request $request, ?string $type = null): AttendanceDevice
    {
        $code = $request->header('X-Device-Code');
        $key = $request->bearerToken();
        $device = AttendanceDevice::where('device_code', $code)->first();
        abort_unless($device && $key && Hash::check($key, $device->api_key_hash), 401, 'Perangkat tidak terdaftar.');
        abort_unless($device->status !== 'blocked' && (! $type || $device->device_type === $type), 403, 'Perangkat tidak aktif atau tidak sesuai.');
        $device->update(['last_seen_at' => now()]);

        return $device;
    }
}
