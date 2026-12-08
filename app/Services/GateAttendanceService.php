<?php

namespace App\Services;

use App\Jobs\SendParentAttendanceNotification;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\EducationUnit;
use App\Models\Semester;
use App\Models\SiteSetting;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GateAttendanceService
{
    public function __construct(private StudentQrCredentialService $studentQr)
    {
    }

    /**
     * Perform gate check-in scan validation & recording.
     */
    public function recordCheckIn(array $data, ?string $userId = null): array
    {
        $student = $this->resolveStudent($data);
        if (! $student) {
            return [
                'success' => false,
                'message' => 'Kartu/Identitas siswa tidak ditemukan atau tidak aktif.',
                'code' => 'STUDENT_NOT_FOUND',
            ];
        }

        // Validate active student & active card status
        if (isset($student->is_active) && ! $student->is_active) {
            return [
                'success' => false,
                'message' => 'Siswa dinyatakan tidak aktif dalam sistem.',
                'code' => 'STUDENT_INACTIVE',
            ];
        }

        if ($unitError = $this->studentUnitError($student, $data['unit_id'] ?? null)) {
            return $unitError;
        }

        $date = $data['attendance_date'] ?? today()->toDateString();
        $scanAt = $this->scanAt($date, $data['check_in_time'] ?? null);
        $scanTimeFormatted = $scanAt->format('H:i');

        // Determine schedule & late status
        $entryConfig = $this->getEntryConfig($this->studentUnitId($student));
        $status = $this->evaluateCheckInStatus($scanTimeFormatted, $entryConfig);

        try {
            $result = DB::transaction(function () use ($data, $date, $scanAt, $scanTimeFormatted, $status, $student, $userId): array {
                $this->lockAttendanceKey($student->id, $date);
                $existing = Attendance::where('student_id', $student->id)
                    ->whereDate('attendance_date', $date)
                    ->lockForUpdate()
                    ->first();

                if ($existing && $existing->check_in_time) {
                    return [
                        'success' => false,
                        'message' => "Siswa {$student->nama_lengkap} sudah melakukan absensi masuk hari ini pada pukul ".Carbon::parse($existing->check_in_time)->format('H:i').'.',
                        'code' => 'DUPLICATE_CHECKIN',
                    'data' => $this->attendancePayload($existing),
                    ];
                }

                $attendance = Attendance::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'attendance_date' => $date,
                    ],
                    [
                        'id' => $existing?->id ?? (string) Str::uuid(),
                        'tipe_presensi' => 'Siswa',
                        'student_id' => $student->id,
                        'unit_pendidikan_id' => $this->studentUnitId($student),
                        'class_id' => $student->class_id,
                    'check_in_time' => $scanAt,
                        'status' => strtoupper($status),
                        'attendance_method' => strtoupper($data['attendance_method'] ?? 'QRCODE'),
                        'location' => $data['location'] ?? 'Gerbang Utama',
                        'latitude' => $data['latitude'] ?? null,
                        'longitude' => $data['longitude'] ?? null,
                    'photo_snapshot' => $data['photo_snapshot'] ?? null,
                    'keterangan' => $data['notes'] ?? null,
                    'created_by' => $userId,
                    ...$this->academicContext($student),
                    ]
                );

                return [
                    'success' => true,
                    'message' => "Absensi masuk {$student->nama_lengkap} berhasil dicatat ({$status}).",
                    'data' => $this->attendancePayload($attendance),
                    'notification' => [
                        'student_id' => $student->id,
                        'type' => strtolower($status) === 'terlambat' ? 'late' : 'checkin',
                        'time' => $scanTimeFormatted,
                        'status' => $status,
                    ],
                ];
            });

            if ($result['success'] && isset($result['notification'])) {
                try {
                    SendParentAttendanceNotification::dispatch(...array_values($result['notification']));
                } catch (\Throwable $notifErr) {
                    \Illuminate\Support\Facades\Log::warning('SendParentAttendanceNotification failed (Queue/Redis offline): ' . $notifErr->getMessage());
                }
                
                // Realtime broadcast ke mobile app orang tua (channel student.{id})
                try {
                    $attData = $result['data'] ?? [];
                    $status = strtolower($result['notification']['status'] ?? 'hadir');
                    $isHadir = in_array($status, ['hadir', 'tepat_waktu', 'hadir_dalam_toleransi']);
                    $isLate = in_array($status, ['terlambat', 'late']);
                    $scanTime = $result['notification']['time'] ?? Carbon::now()->format('H:i');
                    $attDate = $data['attendance_date'] ?? today()->toDateString();

                    app(\App\Services\RealtimeBroadcastService::class)->broadcastStudentActivity($student->id, [
                        'id' => 'gate-in-' . ($attData['id'] ?? (string) Str::uuid()),
                        'student_id' => (string) $student->id,
                        'type' => 'absensi_gerbang',
                        'title' => $student->nama_lengkap . ' masuk sekolah',
                        'subtitle' => 'Gerbang utama (Scan ' . strtoupper($data['attendance_method'] ?? 'QR/RFID') . ')',
                        'time_label' => $scanTime,
                        'date_label' => 'Hari ini',
                        'raw_time' => $attDate . ' ' . $scanTime . ':00',
                        'badge_label' => $isHadir ? 'Tepat Waktu' : ($isLate ? 'Terlambat' : ucfirst($status)),
                        'badge_type' => $isHadir ? 'green' : ($isLate ? 'amber' : 'blue'),
                        'icon' => 'account-circle',
                        'icon_bg' => '#ECFDF5',
                        'icon_color' => '#10B981',
                        'screen' => 'Absensi',
                        'verifier_role' => 'Petugas Gerbang & Keamanan',
                        'verifier_name' => 'Petugas Keamanan (RFID Gerbang)',
                    ]);
                } catch (\Throwable) {}

                unset($result['notification']);
            }

            return $result;
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal menyimpan data absensi gerbang: '.$e->getMessage(),
                'code' => 'STORAGE_ERROR',
            ];
        }
    }

    /**
     * Perform gate check-out scan validation & recording.
     */
    public function recordCheckOut(array $data, ?string $userId = null): array
    {
        $student = $this->resolveStudent($data);
        if (! $student) {
            return [
                'success' => false,
                'message' => 'Kartu/Identitas siswa tidak ditemukan.',
                'code' => 'STUDENT_NOT_FOUND',
            ];
        }

        if (! $student->is_active) {
            return [
                'success' => false,
                'message' => 'Siswa dinyatakan tidak aktif dalam sistem.',
                'code' => 'STUDENT_INACTIVE',
            ];
        }

        if ($unitError = $this->studentUnitError($student, $data['unit_id'] ?? null)) {
            return $unitError;
        }

        $date = $data['attendance_date'] ?? today()->toDateString();
        $scanAt = $this->scanAt($date, $data['check_out_time'] ?? null);
        $scanTimeFormatted = $scanAt->format('H:i');

        $exitConfig = $this->getExitConfig($this->studentUnitId($student));
        $checkOutStatus = $this->evaluateCheckOutStatus($scanTimeFormatted, $exitConfig, $data);

        try {
            $result = DB::transaction(function () use ($data, $date, $scanAt, $scanTimeFormatted, $checkOutStatus, $student, $userId): array {
                $this->lockAttendanceKey($student->id, $date);
                $attendance = Attendance::where('student_id', $student->id)
                    ->whereDate('attendance_date', $date)
                    ->lockForUpdate()
                    ->first();

                if (! $attendance || ! $attendance->check_in_time) {
                    return [
                        'success' => false,
                        'message' => 'Absensi pulang hanya dapat dicatat setelah absensi masuk.',
                        'code' => 'CHECKIN_REQUIRED',
                    ];
                }

                if ($attendance->check_out_time) {
                    return [
                        'success' => false,
                        'message' => "Siswa {$student->nama_lengkap} sudah melakukan absensi pulang hari ini.",
                        'code' => 'DUPLICATE_CHECKOUT',
                        'data' => $this->attendancePayload($attendance),
                    ];
                }

                if ($attendance->check_in_time && $scanAt->lt($attendance->check_in_time)) {
                    return [
                        'success' => false,
                        'message' => 'Waktu absensi pulang tidak boleh lebih awal dari absensi masuk.',
                        'code' => 'CHECKOUT_BEFORE_CHECKIN',
                        'data' => $this->attendancePayload($attendance),
                    ];
                }

                $attendance->update([
                    'check_out_time' => $scanAt,
                    'check_out_status' => $checkOutStatus,
                    'check_out_method' => strtoupper($data['attendance_method'] ?? 'QRCODE'),
                    'location' => $data['location'] ?? $attendance->location ?? 'Gerbang Utama',
                    'latitude' => $data['latitude'] ?? $attendance->latitude,
                    'longitude' => $data['longitude'] ?? $attendance->longitude,
                    'keterangan' => $data['notes'] ?? $attendance->keterangan,
                    'pickup_person' => $data['pickup_person'] ?? null,
                    'pickup_relation' => $data['pickup_relation'] ?? null,
                    'pickup_verification' => $data['pickup_verification'] ?? null,
                    'photo_snapshot' => $data['photo_snapshot'] ?? $attendance->photo_snapshot,
                    'approved_by' => $data['approved_by'] ?? null,
                    'updated_by' => $userId,
                ]);

                return [
                    'success' => true,
                    'message' => "Absensi pulang {$student->nama_lengkap} berhasil dicatat.",
                    'data' => $this->attendancePayload($attendance->fresh(['student', 'educationUnit'])),
                    'notification' => [
                        'student_id' => $student->id,
                        'type' => 'checkout',
                        'time' => $scanTimeFormatted,
                        'status' => $checkOutStatus,
                    ],
                ];
            });

            if ($result['success'] && isset($result['notification'])) {
                try {
                    SendParentAttendanceNotification::dispatch(...array_values($result['notification']));
                } catch (\Throwable $notifErr) {
                    \Illuminate\Support\Facades\Log::warning('SendParentAttendanceNotification failed (Queue/Redis offline): ' . $notifErr->getMessage());
                }
                
                // Realtime broadcast ke mobile app orang tua (channel student.{id})
                try {
                    $attData = $result['data'] ?? [];
                    $scanTime = $result['notification']['time'] ?? Carbon::now()->format('H:i');
                    $attDate = $data['attendance_date'] ?? today()->toDateString();

                    app(\App\Services\RealtimeBroadcastService::class)->broadcastStudentActivity($student->id, [
                        'id' => 'gate-out-' . ($attData['id'] ?? (string) Str::uuid()),
                        'student_id' => (string) $student->id,
                        'type' => 'absensi_gerbang',
                        'title' => $student->nama_lengkap . ' keluar / pulang sekolah',
                        'subtitle' => 'Gerbang utama (Scan RFID/QR Kepulangan)',
                        'time_label' => $scanTime,
                        'date_label' => 'Hari ini',
                        'raw_time' => $attDate . ' ' . $scanTime . ':00',
                        'badge_label' => 'Selesai KBM',
                        'badge_type' => 'green',
                        'icon' => 'logout',
                        'icon_bg' => '#EFF6FF',
                        'icon_color' => '#2563EB',
                        'screen' => 'Absensi',
                        'verifier_role' => 'Petugas Gerbang & Keamanan',
                        'verifier_name' => 'Petugas Keamanan (RFID Gerbang)',
                    ]);
                } catch (\Throwable) {}

                unset($result['notification']);
            }

            return $result;
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal menyimpan data absensi pulang: '.$e->getMessage(),
                'code' => 'STORAGE_ERROR',
            ];
        }
    }

    public function resolveStudent(array $data): ?Student
    {
        // 1. Resolve via valid student_id (guard with Str::isUuid for PostgreSQL uuid column safety)
        if (! empty($data['student_id']) && Str::isUuid((string) $data['student_id'])) {
            $student = Student::active()->find($data['student_id']);
            if ($student) {
                return $student;
            }
        }

        // 2. Resolve via qr_token (supports all web-dashboard, ID card print, & portal QR formats)
        if (! empty($data['qr_token'])) {
            $qrToken = trim($data['qr_token']);

            // 2a. JSON-encoded QR Token: {"student_id": "...", "nis": "..."}
            if (str_starts_with($qrToken, '{') && str_ends_with($qrToken, '}')) {
                try {
                    $json = json_decode($qrToken, true, flags: JSON_THROW_ON_ERROR);
                    if (! empty($json['student_id']) && Str::isUuid((string) $json['student_id']) && ($st = Student::active()->find($json['student_id']))) {
                        return $st;
                    }
                    if (! empty($json['id']) && Str::isUuid((string) $json['id']) && ($st = Student::active()->find($json['id']))) {
                        return $st;
                    }
                    if (! empty($json['nis']) && ($st = Student::active()->where('nis', $json['nis'])->first())) {
                        return $st;
                    }
                    if (! empty($json['nisn']) && ($st = Student::active()->where('nisn', $json['nisn'])->first())) {
                        return $st;
                    }
                } catch (\Throwable) {}
            }

            // 2b. Formatted ID card QR: "STUDENT_CARD:{NIS_or_ID}:{NAME}"
            if (str_starts_with($qrToken, 'STUDENT_CARD:')) {
                $parts = explode(':', $qrToken, 3);
                $cardId = trim($parts[1] ?? '');
                $cardName = trim($parts[2] ?? '');
                if ($cardId !== '' && $cardId !== '-') {
                    $found = Student::active()
                        ->where(function ($query) use ($cardId) {
                            $query->where('nis', $cardId)
                                ->orWhere('nisn', $cardId)
                                ->orWhere('metadata->card_number', $cardId)
                                ->orWhere('metadata->qr_code', $cardId);
                            if (Str::isUuid($cardId)) {
                                $query->orWhere('id', $cardId);
                            }
                        })
                        ->first();
                    if ($found) {
                        return $found;
                    }
                }
                if ($cardName !== '') {
                    $found = Student::active()
                        ->where(function ($query) use ($cardName) {
                            $query->where('full_name', $cardName)
                                ->orWhere('nama_lengkap', $cardName);
                        })
                        ->first();
                    if ($found) {
                        return $found;
                    }
                }
            }

            // 2c. Official cryptographic token: stuqr:v1:...
            if (str_starts_with($qrToken, 'stuqr:v1:')) {
                $student = $this->studentQr->resolve($qrToken);
                if ($student) {
                    return $student;
                }
            }

            // 2d. Fallback raw identifier matching (NIS, NISN, UUID ID, or custom card/QR metadata)
            $found = Student::active()
                ->where(function ($query) use ($qrToken) {
                    $query->where('nis', $qrToken)
                        ->orWhere('nisn', $qrToken)
                        ->orWhere('metadata->card_number', $qrToken)
                        ->orWhere('metadata->qr_code', $qrToken);
                    if (Str::isUuid($qrToken)) {
                        $query->orWhere('id', $qrToken);
                    }
                })
                ->first();

            if ($found) {
                return $found;
            }
        }

        // 3. Resolve via direct NISN
        if (! empty($data['nisn'])) {
            return Student::active()->where('nisn', $data['nisn'])->first();
        }

        // 4. Resolve via direct NIS
        if (! empty($data['nis']) && ! str_starts_with((string) $data['nis'], 'scan-') && ! str_starts_with((string) $data['nis'], 'stuqr:')) {
            return Student::active()->where('nis', $data['nis'])->first();
        }

        // 5. Resolve via card_number
        if (! empty($data['card_number'])) {
            $cardNum = trim($data['card_number']);
            if ($student = $this->studentQr->resolve($cardNum)) {
                return $student;
            }

            return Student::active()->where(function ($query) use ($cardNum) {
                $query->where('metadata->card_number', $cardNum)
                    ->orWhere('nis', $cardNum)
                    ->orWhere('nisn', $cardNum);
                if (Str::isUuid($cardNum)) {
                    $query->orWhere('id', $cardNum);
                }
            })
                ->first();
        }

        return null;
    }

    private function studentUnitId(Student $student): ?string
    {
        return $student->unit_id ?: ($student->education_unit_id ?? $student->kelas?->unit_pendidikan_id);
    }

    private function lockAttendanceKey(string $studentId, string $date): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["gate-attendance:{$studentId}:{$date}"]);
        }
    }

    private function studentUnitError(Student $student, ?string $requestedUnitId): ?array
    {
        if (! $requestedUnitId) {
            return null;
        }

        $studentUnitId = $this->studentUnitId($student);
        if (! $studentUnitId || (string) $studentUnitId === (string) $requestedUnitId) {
            return $studentUnitId ? null : [
                'success' => false,
                'message' => 'Siswa belum memiliki unit pendidikan yang valid.',
                'code' => 'STUDENT_UNIT_MISSING',
            ];
        }

        return [
            'success' => false,
            'message' => 'Siswa berada di luar unit terminal yang dipilih.',
            'code' => 'UNIT_MISMATCH',
        ];
    }

    private function scanAt(string $date, ?string $time): Carbon
    {
        if (! $time) {
            return Carbon::parse($date)->setTimeFromTimeString(now()->format('H:i:s'));
        }

        $parsed = Carbon::parse($time);

        return Carbon::parse($date)->setTimeFromTimeString($parsed->format('H:i:s'));
    }

    private function academicContext(Student $student): array
    {
        $class = $student->kelas ?: $student->schoolClass;
        $academicYearId = $student->academic_year_id ?? $class?->tahun_ajaran_id ?? $class?->academic_year_id;
        $semesterId = $student->semester_id ?? $class?->semester_id;

        return [
            'academic_year_id' => $academicYearId ?: AcademicYear::query()->where('is_active', true)->value('id'),
            'semester_id' => $semesterId ?: Semester::query()->where('is_active', true)->value('id'),
        ];
    }

    private function attendancePayload(Attendance $attendance): array
    {
        $payload = $attendance->toArray();
        $student = $attendance->relationLoaded('student') ? $attendance->student : $attendance->student()->with('kelas')->first();

        $payload['student'] = $student ? [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'nama_lengkap' => $student->nama_lengkap,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'class_id' => $student->class_id,
            'kelas_id' => $student->kelas_id,
            'kelas' => $student->kelas ? [
                'id' => $student->kelas->id,
                'nama_kelas' => $student->kelas->nama_kelas,
            ] : null,
            'kelas_name' => $student->kelas?->nama_kelas ?? $student->kelas_name ?? null,
            'avatar' => $student->avatar ?? $student->photo_url ?? null,
        ] : null;

        if ($attendance->relationLoaded('educationUnit') && $attendance->educationUnit) {
            $payload['education_unit'] = $attendance->educationUnit->only(['id', 'name', 'code']);
        }

        return $payload;
    }

    public function getScheduleConfig(?string $unitId = null): array
    {
        if ($unitId) {
            $unit = EducationUnit::find($unitId);
            if ($unit && isset($unit->metadata['gate_schedule'])) {
                return array_merge([
                    'jam_masuk' => '07:15',
                    'toleransi_menit' => 10,
                    'jam_pulang' => '14:15',
                    'jam_cutoff_alpha' => '12:00',
                ], $unit->metadata['gate_schedule']);
            }
        }

        // Global fallback setting from school_settings or hardcoded default
        $globalSetting = \Illuminate\Support\Facades\DB::table('school_settings')->where('setting_key', 'gate_schedule_default')->first();
        if ($globalSetting && !empty($globalSetting->setting_value)) {
            $parsed = is_string($globalSetting->setting_value) ? json_decode($globalSetting->setting_value, true) : $globalSetting->setting_value;
            if (is_array($parsed)) {
                return array_merge([
                    'jam_masuk' => '07:15',
                    'toleransi_menit' => 10,
                    'jam_pulang' => '14:15',
                    'jam_cutoff_alpha' => '12:00',
                ], $parsed);
            }
        }

        return [
            'jam_masuk' => '07:15',
            'toleransi_menit' => 10,
            'jam_pulang' => '14:15',
            'jam_cutoff_alpha' => '12:00',
        ];
    }

    public function getAllUnitsScheduleConfig(): array
    {
        $units = EducationUnit::all();
        $globalConfig = $this->getScheduleConfig(null);

        $result = [];
        foreach ($units as $unit) {
            $unitConfig = isset($unit->metadata['gate_schedule'])
                ? array_merge($globalConfig, $unit->metadata['gate_schedule'])
                : $globalConfig;

            $result[] = [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name ?? $unit->nama,
                'code' => $unit->code,
                'schedule' => $unitConfig,
                'has_custom_schedule' => isset($unit->metadata['gate_schedule']),
            ];
        }

        return [
            'global' => $globalConfig,
            'units' => $result,
        ];
    }

    public function saveScheduleConfig(?string $unitId, array $data): array
    {
        $config = [
            'jam_masuk' => $data['jam_masuk'] ?? '07:15',
            'toleransi_menit' => (int) ($data['toleransi_menit'] ?? 10),
            'jam_pulang' => $data['jam_pulang'] ?? '14:15',
            'jam_cutoff_alpha' => $data['jam_cutoff_alpha'] ?? '12:00',
        ];

        if ($unitId) {
            $unit = EducationUnit::find($unitId);
            if ($unit) {
                $meta = $unit->metadata ?? [];
                $meta['gate_schedule'] = $config;
                $unit->metadata = $meta;
                $unit->save();
            }
        } else {
            $existing = \Illuminate\Support\Facades\DB::table('school_settings')
                ->where('setting_key', 'gate_schedule_default')
                ->first();

            if ($existing) {
                \Illuminate\Support\Facades\DB::table('school_settings')
                    ->where('setting_key', 'gate_schedule_default')
                    ->update([
                        'setting_value' => json_encode($config),
                        'updated_at' => now(),
                    ]);
            } else {
                \Illuminate\Support\Facades\DB::table('school_settings')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'setting_key' => 'gate_schedule_default',
                    'setting_value' => json_encode($config),
                    'description' => 'Default Gate Attendance Schedule',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return [
            'success' => true,
            'message' => 'Pengaturan jam masuk dan jam pulang berhasil diperbarui.',
            'data' => $config,
        ];
    }

    private function getEntryConfig(?string $unitId): array
    {
        return $this->getScheduleConfig($unitId);
    }

    private function getExitConfig(?string $unitId): array
    {
        return $this->getScheduleConfig($unitId);
    }

    private function evaluateCheckInStatus(string $scanTime, array $config): string
    {
        $scan = Carbon::parse($scanTime);
        $scheduled = Carbon::parse($config['jam_masuk']);
        $toleranceLimit = (clone $scheduled)->addMinutes((int) ($config['toleransi_menit'] ?? 10));

        if ($scan->lte($scheduled)) {
            return 'hadir';
        }
        if ($scan->lte($toleranceLimit)) {
            return 'hadir_dalam_toleransi';
        }

        return 'terlambat';
    }

    private function evaluateCheckOutStatus(string $scanTime, array $config, array $data): string
    {
        $scan = Carbon::parse($scanTime);
        $scheduled = Carbon::parse($config['jam_pulang']);

        if (! empty($data['is_early']) || $scan->lt($scheduled)) {
            return 'pulang_lebih_awal';
        }

        return 'pulang_normal';
    }
}
