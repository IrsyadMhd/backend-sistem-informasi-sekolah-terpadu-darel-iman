<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DormitoryPermit;
use App\Models\Employee;
use App\Models\ParentModel;
use App\Models\Student;
use App\Services\AccessScopeService;
use App\Services\CodeGeneratorService;
use App\Services\ParentStudentNotificationService;
use App\Services\RealtimeBroadcastService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DormitoryPermitController extends Controller
{
    public function __construct(
        protected AccessScopeService $accessScope,
    ) {}

    protected function broadcastPermitActivity(DormitoryPermit $permit, string $action = 'issued'): void
    {
        if (! $permit->student_id) {
            return;
        }
        try {
            $nowWib = now('Asia/Jakarta');
            $isKegiatanLuar = $permit->permit_type === 'kegiatan_luar';
            $isReturned = $action === 'returned';
            $isDeparted = $action === 'checkout' || $action === 'emergency';

            $title = $isKegiatanLuar
                ? ($permit->destination ?: 'Kegiatan di Luar Asrama')
                : ($isReturned
                    ? 'Santri kembali ke asrama'
                    : ($isDeparted ? 'Santri izin keluar asrama' : 'Surat izin asrama diterbitkan'));

            $subtitle = $permit->destination
                ? ('Tujuan: ' . $permit->destination . ($permit->permit_number ? " ({$permit->permit_number})" : ''))
                : 'Aktivitas perizinan asrama tercatat.';

            app(RealtimeBroadcastService::class)->broadcastStudentActivity((string) $permit->student_id, [
                'id' => ($isKegiatanLuar ? 'outside-act-' : 'dorm-permit-') . $permit->id,
                'raw_time' => $nowWib->format('Y-m-d H:i:s'),
                'type' => $isKegiatanLuar ? 'kegiatan_luar' : 'perizinan_asrama',
                'title' => $title,
                'subtitle' => $subtitle,
                'date_label' => 'Hari ini',
                'time_label' => $nowWib->format('H:i'),
                'is_past' => false,
                'badge_label' => $isKegiatanLuar ? 'Kegiatan Luar' : ($isReturned ? 'Kembali' : ($isDeparted ? 'Keluar' : 'Disetujui')),
                'badge_type' => $isReturned ? 'green' : ($isKegiatanLuar ? 'blue' : 'amber'),
                'icon' => $isKegiatanLuar ? 'account-tie' : 'home-account',
                'icon_bg' => $isKegiatanLuar ? '#ECFDF5' : '#EFF6FF',
                'icon_color' => $isKegiatanLuar ? '#059669' : '#0284C7',
                'screen' => 'Perizinan',
                'verifier_role' => 'Musyrif / Wali Asrama',
            ]);
        } catch (\Throwable) {}
    }

    /**
     * Assert that the authenticated user has access to this permit's unit.
     */
    protected function assertPermitAccess(DormitoryPermit $permit): void
    {
        $user = request()->user();
        if (! $user || $this->accessScope->hasGlobalScope($user)) {
            return;
        }

        $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
        abort_unless(
            $accessibleUnitIds->contains($permit->unit_pendidikan_id),
            403,
            'Akses ditolak: Izin santri berada di luar unit pendidikan Anda.'
        );
    }

    /**
     * List all dormitory permits (Musyrif / Staff View)
     */
    public function index(Request $request): JsonResponse
    {
        $query = DormitoryPermit::query()->with([
            'student:id,full_name,nis,nisn,class_id,kelas_id',
            'student.kelas:id,nama_kelas,kode_kelas',
            'educationUnit:id,name,code',
            'musyrif:id,nama_lengkap',
        ]);

        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereIn('unit_pendidikan_id', $accessibleUnitIds);
        }

        if ($request->filled('unit_id')) {
            $requestedUnitId = $request->query('unit_id');
            if ($user && ! $this->accessScope->hasGlobalScope($user)) {
                $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
                abort_unless($accessibleUnitIds->contains($requestedUnitId), 403, 'Akses unit ditolak.');
            }
            $query->where('unit_pendidikan_id', $requestedUnitId);
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $status = $request->query('status');
            if ($status === 'active') {
                $query->where(function ($q) {
                    $q->where('presence_status', 'di_luar')
                      ->orWhere('presence_status', 'berobat')
                      ->orWhere('presence_status', 'pulang')
                      ->orWhere('status', 'keluar');
                });
            } elseif ($status === 'medical') {
                $query->where(function ($q) {
                    $q->where('permit_type', 'sakit_berobat')
                      ->orWhere('presence_status', 'berobat')
                      ->orWhere('is_emergency', true);
                });
            } elseif ($status === 'late') {
                $query->where(function ($q) {
                    $q->where('return_status', 'terlambat')
                      ->orWhere('deadline_status', 'overdue')
                      ->orWhere('late_minutes', '>', 0);
                });
            } elseif ($status === 'approval') {
                $query->where(function ($q) {
                    $q->where('status', 'diajukan')
                      ->orWhere('extension_status', 'requested');
                });
            } elseif ($status === 'returned') {
                $query->where(function ($q) {
                    $q->where('status', 'kembali')
                      ->orWhere('presence_status', 'di_pondok');
                });
            }
        }

        if ($request->filled('date')) {
            $query->whereDate('scheduled_departure_at', $request->query('date'));
        }

        if ($request->filled('search')) {
            $search = '%' . trim((string) $request->query('search')) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('permit_number', 'ilike', $search)
                    ->orWhere('guardian_name', 'ilike', $search)
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('full_name', 'ilike', $search)
                            ->orWhere('nis', 'ilike', $search)
                            ->orWhere('nisn', 'ilike', $search);
                    });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $permits = $query->orderByDesc('created_at')->paginate($perPage);

        $base = DormitoryPermit::query();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $base->whereIn('unit_pendidikan_id', $accessibleUnitIds);
        }
        if ($request->filled('unit_id')) {
            $base->where('unit_pendidikan_id', $request->query('unit_id'));
        }

        $stats = [
            'total_permits' => (clone $base)->count(),
            'currently_out' => (clone $base)->where(function ($q) {
                $q->where('presence_status', 'di_luar')
                  ->orWhere('presence_status', 'berobat')
                  ->orWhere('presence_status', 'pulang')
                  ->orWhere('status', 'keluar');
            })->count(),
            'returned_ontime' => (clone $base)->where('return_status', 'tepat_waktu')->count(),
            'returned_late' => (clone $base)->where('return_status', 'terlambat')->count(),
            'in_dormitory' => (clone $base)->where(function ($q) {
                $q->where('presence_status', 'di_pondok')
                  ->orWhere('status', 'kembali');
            })->count(),
            'medical_permits' => (clone $base)->where(function ($q) {
                $q->where('permit_type', 'sakit_berobat')
                  ->orWhere('presence_status', 'berobat')
                  ->orWhere('is_emergency', true);
            })->count(),
            'pending_approval' => (clone $base)->where(function ($q) {
                $q->where('status', 'diajukan')
                  ->orWhere('extension_status', 'requested');
            })->count(),
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'Data perizinan santri asrama berhasil diambil.',
            'data' => $permits->items(),
            'meta' => [
                'current_page' => $permits->currentPage(),
                'last_page' => $permits->lastPage(),
                'per_page' => $permits->perPage(),
                'total' => $permits->total(),
            ],
            'statistik' => $stats,
        ]);
    }

    /**
     * Tentukan hak pilih Penanggung Jawab (Musyrif / Guru) berdasarkan role user:
     * - all_units: Super Admin, Admin, Operator, Pengurus Yayasan, Divisi Pendidikan
     * - unit_only: Kepala Sekolah, Tata Usaha
     * - self_locked: Musyrif / Guru yang bersangkutan
     */
    protected function resolvePicSelectionPolicy($user): array
    {
        if (! $user) {
            return ['mode' => 'self_locked', 'can_select' => false, 'unit_ids' => []];
        }

        $roleNames = $user->roles->pluck('name')->map(fn ($r) => strtolower(trim((string) $r)))->toArray();
        $globalRoles = [
            'super admin', 'super_admin', 'admin', 'operator',
            'pengurus yayasan', 'pengurus_yayasan', 'ketua yayasan', 'sekretaris yayasan', 'bendahara yayasan', 'pengurus',
            'divisi pendidikan', 'divisi_pendidikan', 'kepala divisi', 'kadiv pendidikan',
        ];
        $unitLeadershipRoles = [
            'kepala sekolah', 'kepala_sekolah', 'kepalasekolah', 'kepsek',
            'tata usaha', 'tata_usaha', 'tu', 'wakil kepala', 'waka',
        ];

        $isGlobal = $this->accessScope->hasGlobalScope($user)
            || collect($roleNames)->contains(fn ($r) => in_array($r, $globalRoles, true));
        if ($isGlobal) {
            return ['mode' => 'all_units', 'can_select' => true, 'unit_ids' => []];
        }

        $isUnitLeader = collect($roleNames)->contains(fn ($r) => in_array($r, $unitLeadershipRoles, true));
        if ($isUnitLeader) {
            $unitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values()->all();
            if (empty($unitIds) && $user->employee?->unit_id) {
                $unitIds = [$user->employee->unit_id];
            }
            return ['mode' => 'unit_only', 'can_select' => true, 'unit_ids' => $unitIds];
        }

        return ['mode' => 'self_locked', 'can_select' => false, 'unit_ids' => []];
    }

    /**
     * Daftar pilihan Penanggung Jawab (Musyrif / Guru) sesuai role user yang login.
     */
    public function picOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        $policy = $this->resolvePicSelectionPolicy($user);
        $selfEmp = $user?->employee;
        $selfName = $selfEmp?->nama_lengkap ?? $selfEmp?->full_name ?? $user?->name ?? 'Musyrif / Guru';

        if (! $policy['can_select']) {
            return response()->json([
                'status' => 'success',
                'mode' => 'self_locked',
                'can_select' => false,
                'default_employee' => [
                    'id' => $selfEmp?->id,
                    'full_name' => $selfName,
                    'education_unit_id' => $selfEmp?->unit_id,
                    'unit_name' => $selfEmp?->educationUnit?->name,
                ],
                'data' => $selfEmp ? [[
                    'id' => $selfEmp->id,
                    'full_name' => $selfName,
                    'education_unit_id' => $selfEmp->unit_id,
                    'unit_name' => $selfEmp->educationUnit?->name,
                ]] : [],
            ]);
        }

        $query = Employee::query()
            ->with(['educationUnit:id,name'])
            ->whereRaw("LOWER(COALESCE(status, 'aktif')) IN ('aktif', 'active')");

        if ($policy['mode'] === 'unit_only') {
            if (! empty($policy['unit_ids'])) {
                $query->whereIn('unit_id', $policy['unit_ids']);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $employees = $query->orderBy('nama_lengkap')->get()->map(fn ($e) => [
            'id' => $e->id,
            'full_name' => $e->nama_lengkap ?? $e->full_name ?? '-',
            'education_unit_id' => $e->unit_id,
            'unit_name' => $e->educationUnit?->name,
            'jabatan' => $e->status_pegawai ?? null,
        ])->values();

        return response()->json([
            'status' => 'success',
            'mode' => $policy['mode'],
            'can_select' => true,
            'default_employee' => $selfEmp ? [
                'id' => $selfEmp->id,
                'full_name' => $selfName,
                'education_unit_id' => $selfEmp->unit_id,
                'unit_name' => $selfEmp->educationUnit?->name,
            ] : null,
            'data' => $employees,
        ]);
    }

    /**
     * Create a new permit for a student (Musyrif / Staff View)
     */
    public function store(Request $request): JsonResponse
    {
        $isKegiatanLuar = $request->input('permit_type') === 'kegiatan_luar';

        $validated = $request->validate([
            'student_id' => 'nullable|uuid|exists:students,id',
            'student_ids' => 'nullable|array|min:1',
            'student_ids.*' => 'uuid|exists:students,id',
            'permit_type' => 'required|string|in:pulang_terjadwal,sakit_berobat,pesiar_mingguan,kunjungan_ortu,pulang_berkala,izin_khusus,libur_semester,kegiatan_luar',
            'destination' => 'nullable|string|max:255',
            'scheduled_departure_at' => 'required|date',
            'scheduled_return_at' => 'required|date|after:scheduled_departure_at',
            'guardian_name' => ($isKegiatanLuar ? 'nullable' : 'required') . '|string|max:150',
            'guardian_phone' => ($isKegiatanLuar ? 'nullable' : 'required') . '|string|max:30',
            'guardian_relation' => 'nullable|string|max:50',
            'pic_employee_id' => 'nullable|uuid|exists:employees,id',
            'pic_name' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
            'is_emergency' => 'nullable|boolean',
            'medical_complaint' => 'nullable|string|max:500',
            'medical_destination' => 'nullable|string|max:255',
            'medical_escort_name' => 'nullable|string|max:150',
        ]);

        $targetStudentIds = collect($validated['student_ids'] ?? [])
            ->push($validated['student_id'] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($targetStudentIds->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pilih minimal satu santri.',
            ], 422);
        }

        $user = $request->user();
        $studentsList = Student::whereIn('id', $targetStudentIds)->get()->keyBy('id');

        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            foreach ($targetStudentIds as $sid) {
                $st = $studentsList->get($sid);
                $stUnitId = $st?->unit_id ?: $st?->kelas?->unit_pendidikan_id;
                abort_unless(
                    $st && $accessibleUnitIds->contains($stUnitId),
                    403,
                    'Akses ditolak: Salah satu santri berada di luar unit pendidikan Anda.'
                );
            }
        }

        // Enforce aturan Penanggung Jawab (Musyrif / Guru) sesuai role
        $picPolicy = $this->resolvePicSelectionPolicy($user);
        $selfEmp = $user?->employee;
        $selfName = $selfEmp?->nama_lengkap ?? $selfEmp?->full_name ?? $user?->name ?? 'Musyrif / Guru';
        $picEmployeeId = $selfEmp?->id;
        $picName = $selfName;

        if ($picPolicy['can_select']) {
            if (! empty($validated['pic_employee_id'])) {
                $chosenEmp = Employee::find($validated['pic_employee_id']);
                if ($chosenEmp) {
                    if ($picPolicy['mode'] === 'unit_only' && ! empty($picPolicy['unit_ids'])) {
                        abort_unless(
                            in_array($chosenEmp->unit_id, $picPolicy['unit_ids'], true),
                            403,
                            'Penanggung jawab harus berasal dari guru/musyrif unit pendidikan Anda.'
                        );
                    }
                    $picEmployeeId = $chosenEmp->id;
                    $picName = $chosenEmp->nama_lengkap ?? $chosenEmp->full_name ?? $selfName;
                }
            } elseif (! empty($validated['pic_name'])) {
                $picName = trim((string) $validated['pic_name']);
            }
        }

        $isMedical = $validated['permit_type'] === 'sakit_berobat' || ! empty($validated['is_emergency']);

        $createdPermits = \Illuminate\Support\Facades\DB::transaction(function () use (
            $targetStudentIds,
            $studentsList,
            $validated,
            $isKegiatanLuar,
            $isMedical,
            $picEmployeeId,
            $picName,
            $selfEmp,
            $request
        ) {
            $items = collect();
            foreach ($targetStudentIds as $sid) {
                $student = $studentsList->get($sid);
                $studentUnitId = $student->unit_id ?: $student->kelas?->unit_pendidikan_id;
                $permitNumber = CodeGeneratorService::generate('permit_number', $studentUnitId);

                $depAtJakarta = Carbon::parse($validated['scheduled_departure_at'])->timezone('Asia/Jakarta');
                $retAtJakarta = Carbon::parse($validated['scheduled_return_at'])->timezone('Asia/Jakarta');

                $permit = DormitoryPermit::create([
                    'id' => (string) Str::uuid(),
                    'student_id' => $student->id,
                    'unit_pendidikan_id' => $studentUnitId,
                    'permit_number' => $permitNumber,
                    'permit_type' => $validated['permit_type'],
                    'destination' => $validated['destination'] ?? ($isKegiatanLuar ? 'Kegiatan di Luar Asrama' : ($isMedical ? 'Fasilitas Kesehatan / Rumah' : 'Rumah Orang Tua')),
                    'scheduled_departure_at' => $depAtJakarta,
                    'scheduled_return_at' => $retAtJakarta,
                    'original_scheduled_return_at' => $retAtJakarta,
                    'guardian_name' => $validated['guardian_name'] ?? ($isKegiatanLuar ? $picName : '-'),
                    'guardian_phone' => $validated['guardian_phone'] ?? ($isKegiatanLuar ? ($selfEmp?->no_hp ?? '-') : '-'),
                    'guardian_relation' => $validated['guardian_relation'] ?? ($isKegiatanLuar ? 'Penanggung Jawab' : 'Orang Tua'),
                    'status' => 'disetujui',
                    'presence_status' => 'di_pondok',
                    'deadline_status' => 'on_time',
                    'return_status' => 'belum_kembali',
                    'is_emergency' => (bool) ($validated['is_emergency'] ?? false),
                    'medical_complaint' => $validated['medical_complaint'] ?? null,
                    'medical_destination' => $validated['medical_destination'] ?? null,
                    'medical_escort_name' => $validated['medical_escort_name'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'approved_by_musyrif_id' => $request->user()?->employee?->id,
                    'pic_employee_id' => $picEmployeeId,
                    'pic_name' => $picName,
                ]);
                $items->push($permit->load(['student', 'educationUnit', 'picEmployee']));
            }
            return $items;
        });

        $firstPermit = $createdPermits->first();
        $count = $createdPermits->count();
        foreach ($createdPermits as $createdPermit) {
            $this->broadcastPermitActivity($createdPermit, 'issued');
            if ($createdPermit->student_id) {
                $isLuar = $createdPermit->permit_type === 'kegiatan_luar';
                app(ParentStudentNotificationService::class)->notifyForStudent(
                    studentId: (string) $createdPermit->student_id,
                    title: $isLuar ? 'Kegiatan Luar Asrama Santri' : 'Surat Izin Asrama Diterbitkan',
                    body: ($createdPermit->student?->full_name ?? 'Ananda')
                        . ($isLuar ? ' terjadwal mengikuti kegiatan: ' : ' mendapatkan izin asrama menuju ')
                        . ($createdPermit->destination ?: 'tujuan terjadwal')
                        . " ({$createdPermit->permit_number}).",
                    channel: 'dormitory_permit',
                    metadata: ['type' => $isLuar ? 'kegiatan_luar' : 'dormitory_permit_issued', 'permit_id' => (string) $createdPermit->id],
                    includeStudent: true
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => $count > 1
                ? ($isKegiatanLuar
                    ? "{$count} data kegiatan di luar asrama berhasil dicatat."
                    : "{$count} surat izin santri berhasil diterbitkan.")
                : ($isKegiatanLuar
                    ? "Kegiatan di luar asrama untuk {$firstPermit->student?->full_name} ({$firstPermit->permit_number}) berhasil dicatat."
                    : "Izin kepulangan/pesiar {$firstPermit->student?->full_name} ({$firstPermit->permit_number}) berhasil diterbitkan."),
            'count' => $count,
            'data' => $firstPermit,
            'items' => $createdPermits,
        ], 201);
    }

    /**
     * Review Pengajuan Izin Asrama dari Orang Tua / Santri (status 'diajukan' -> 'disetujui' / 'ditolak')
     */
    public function reviewPermit(Request $request, DormitoryPermit $permit): JsonResponse
    {
        $this->assertPermitAccess($permit);

        $validated = $request->validate([
            'action' => 'required|string|in:approve,reject',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($permit->status !== 'diajukan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan izin asrama ini sudah diproses sebelumnya.',
            ], 422);
        }

        $user = $request->user();
        $musyrifEmployee = $user ? Employee::where('user_id', $user->id)->first() : null;
        $notesText = trim((string) ($validated['notes'] ?? ''));

        if ($validated['action'] === 'approve') {
            $permit->update([
                'status' => 'disetujui',
                'approved_by_musyrif_id' => $musyrifEmployee?->id,
                'notes' => trim(($permit->notes ? $permit->notes . "\n" : '') . ($notesText !== '' ? "[Disetujui Musyrif] {$notesText}" : '[Disetujui Musyrif]')),
            ]);

            if ($permit->student_id) {
                app(ParentStudentNotificationService::class)->notifyForStudent(
                    studentId: (string) $permit->student_id,
                    title: 'Izin Asrama Disetujui',
                    body: "Pengajuan izin asrama ({$permit->permit_number}) telah disetujui pengurus asrama." . ($notesText !== '' ? " Catatan: {$notesText}" : ''),
                    channel: 'dormitory_permit',
                    metadata: ['type' => 'dormitory_permit_approved', 'permit_id' => (string) $permit->id],
                    includeStudent: true
                );
            }

            $this->broadcastPermitActivity($permit->fresh(), 'issued');

            return response()->json([
                'status' => 'success',
                'message' => 'Pengajuan izin asrama disetujui.',
                'data' => $permit->fresh(['student', 'educationUnit', 'musyrif']),
            ]);
        }

        $rejectReason = $notesText !== '' ? $notesText : 'Permohonan izin asrama tidak disetujui.';
        $permit->update([
            'status' => 'ditolak',
            'approved_by_musyrif_id' => $musyrifEmployee?->id,
            'rejection_reason' => $rejectReason,
            'notes' => trim(($permit->notes ? $permit->notes . "\n" : '') . "[Ditolak Musyrif] {$rejectReason}"),
        ]);

        if ($permit->student_id) {
            app(ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $permit->student_id,
                title: 'Izin Asrama Ditolak',
                body: "Pengajuan izin asrama ({$permit->permit_number}) ditolak. Alasan: {$rejectReason}",
                channel: 'dormitory_permit',
                metadata: ['type' => 'dormitory_permit_rejected', 'permit_id' => (string) $permit->id],
                includeStudent: true
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan izin asrama telah ditolak.',
            'data' => $permit->fresh(['student', 'educationUnit', 'musyrif']),
        ]);
    }

    /**
     * Tap Gate Out (Santri meninggalkan asrama)
     */
    public function checkout(Request $request, DormitoryPermit $permit): JsonResponse
    {
        $this->assertPermitAccess($permit);

        if ($permit->status === 'keluar') {
            return response()->json([
                'status' => 'error',
                'message' => 'Santri sudah berstatus keluar asrama.',
            ], 422);
        }

        $now = now();
        $isMedical = $permit->permit_type === 'sakit_berobat' || $permit->is_emergency;
        $isHome = in_array($permit->permit_type, ['pulang_terjadwal', 'pulang_berkala']);

        $presenceStatus = $isMedical ? 'berobat' : ($isHome ? 'pulang' : 'di_luar');

        $permit->update([
            'status' => 'keluar',
            'presence_status' => $presenceStatus,
            'actual_departure_at' => $now,
            'checked_out_by' => $request->user()?->id,
        ]);

        if ($permit->student_id) {
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $permit->student_id,
                title: 'Izin Asrama: Santri Keluar Gerbang',
                body: "Santri {$permit->student?->full_name} tercatat keluar asrama pada pukul " . $now->format('H:i') . ' WIB.',
                channel: 'dormitory_permit',
                metadata: ['type' => 'dormitory_checkout', 'permit_id' => (string) $permit->id],
                includeStudent: false
            );
        }
        $this->broadcastPermitActivity($permit, 'checkout');

        return response()->json([
            'status' => 'success',
            'message' => "Santri {$permit->student?->full_name} berhasil check-out keluar gerbang pada pukul " . $now->format('H:i') . ' WIB.',
            'data' => $permit->fresh(['student']),
        ]);
    }

    /**
     * Emergency Fast-Track Out (Pencatatan darurat langsung di gerbang tanpa tunda approval)
     */
    public function emergencyExit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => 'required|uuid|exists:students,id',
            'medical_complaint' => 'required|string|max:500',
            'medical_destination' => 'required|string|max:255',
            'medical_escort_name' => 'required|string|max:150',
            'guardian_phone' => 'nullable|string|max:30',
            'estimated_hours' => 'nullable|integer|min:1|max:72',
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $studentUnitId = $student->unit_id ?: $student->kelas?->unit_pendidikan_id;
        $now = now();
        $returnAt = (clone $now)->addHours((int) ($validated['estimated_hours'] ?? 6));
        $permitNumber = CodeGeneratorService::generate('permit_number', $studentUnitId);

        $permit = DormitoryPermit::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'unit_pendidikan_id' => $studentUnitId,
            'permit_number' => $permitNumber,
            'permit_type' => 'sakit_berobat',
            'destination' => $validated['medical_destination'],
            'scheduled_departure_at' => $now,
            'actual_departure_at' => $now,
            'scheduled_return_at' => $returnAt,
            'original_scheduled_return_at' => $returnAt,
            'guardian_name' => $student->parent?->nama_lengkap ?? 'Orang Tua / Wali',
            'guardian_phone' => $validated['guardian_phone'] ?? $student->parent?->no_hp ?? '-',
            'guardian_relation' => 'Orang Tua',
            'status' => 'keluar',
            'presence_status' => 'berobat',
            'deadline_status' => 'on_time',
            'return_status' => 'belum_kembali',
            'is_emergency' => true,
            'medical_complaint' => $validated['medical_complaint'],
            'medical_destination' => $validated['medical_destination'],
            'medical_escort_name' => $validated['medical_escort_name'],
            'notes' => '[JALUR DARURAT] Rujukan langsung medis/klinik pesantren.',
            'approved_by_musyrif_id' => $request->user()?->employee?->id,
            'checked_out_by' => $request->user()?->id,
        ]);

        $this->broadcastPermitActivity($permit, 'emergency');

        app(ParentStudentNotificationService::class)->notifyForStudent(
            studentId: (string) $student->id,
            title: '🚨 Izin Darurat Medis Santri',
            body: "Ananda {$student->full_name} dicatat keluar melalui jalur darurat menuju {$validated['medical_destination']} (Keluhan: {$validated['medical_complaint']}).",
            channel: 'dormitory_permit',
            metadata: ['type' => 'dormitory_emergency_exit', 'permit_id' => (string) $permit->id],
            includeStudent: false
        );

        return response()->json([
            'status' => 'success',
            'message' => "Jalur darurat aktif! Santri {$student->full_name} berhasil dicatat keluar menuju {$validated['medical_destination']}.",
            'data' => $permit->load(['student', 'educationUnit']),
        ], 201);
    }

    /**
     * Return Check-in (Absensi santri kembali ke pondok pesantren)
     */
    public function returnCheckin(Request $request, DormitoryPermit $permit): JsonResponse
    {
        $this->assertPermitAccess($permit);

        if ($permit->status === 'kembali') {
            return response()->json([
                'status' => 'error',
                'message' => 'Santri sudah tercatat kembali ke asrama sebelumnya.',
            ], 422);
        }

        $now = now();
        $scheduledReturn = Carbon::parse($permit->scheduled_return_at);
        $isLate = $now->greaterThan($scheduledReturn);
        $lateMinutes = $isLate ? (int) round(abs($scheduledReturn->diffInMinutes($now))) : 0;

        $permit->update([
            'status' => 'kembali',
            'presence_status' => 'di_pondok',
            'actual_return_at' => $now,
            'return_status' => $isLate ? 'terlambat' : 'tepat_waktu',
            'deadline_status' => $isLate ? 'overdue' : 'on_time',
            'late_minutes' => $lateMinutes,
            'checked_in_by' => $request->user()?->id,
        ]);

        $statusMsg = $isLate
            ? "Santri kembali TERLAMBAT {$lateMinutes} menit (Batas: " . $scheduledReturn->format('H:i') . ', Aktual: ' . $now->format('H:i') . ').'
            : "Santri kembali TEPAT WAKTU pada pukul " . $now->format('H:i') . ' WIB.';

        if ($permit->student_id) {
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $permit->student_id,
                title: $isLate ? 'Kepulangan Asrama (Terlambat)' : 'Santri Kembali ke Asrama',
                body: "Santri {$permit->student?->full_name}: {$statusMsg}",
                channel: 'dormitory_permit',
                metadata: ['type' => 'dormitory_return', 'permit_id' => (string) $permit->id, 'is_late' => $isLate],
                includeStudent: false
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => "Absensi kepulangan {$permit->student?->full_name} berhasil dicatat. {$statusMsg}",
            'data' => $permit->fresh(['student', 'educationUnit']),
        ]);
    }

    /**
     * Review Extension (Pengurus menyetujui / menolak perpanjangan waktu santri)
     */
    public function reviewExtension(Request $request, DormitoryPermit $permit): JsonResponse
    {
        $this->assertPermitAccess($permit);

        $validated = $request->validate([
            'action' => 'required|string|in:approve,reject',
            'new_scheduled_return_at' => 'required_if:action,approve|nullable|date',
            'admin_notes' => 'nullable|string|max:500',
        ]);

        $user = $request->user();

        if ($validated['action'] === 'approve') {
            $newReturn = Carbon::parse($validated['new_scheduled_return_at']);
            $permit->update([
                'scheduled_return_at' => $newReturn,
                'extension_status' => 'approved',
                'extension_count' => ($permit->extension_count ?? 0) + 1,
                'extension_approved_by' => $user?->employee?->id,
                'extension_approved_at' => now(),
                'deadline_status' => 'on_time',
                'notes' => trim(($permit->notes ? $permit->notes . "\n" : '') . '[Perpanjangan Disetujui] ' . ($validated['admin_notes'] ?? '')),
            ]);

            if ($permit->student_id) {
                app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                    studentId: (string) $permit->student_id,
                    title: 'Perpanjangan Izin Asrama Disetujui',
                    body: "Perpanjangan izin disetujui. Batas kembali baru: " . $newReturn->format('d/m/Y H:i') . ' WIB.',
                    channel: 'dormitory_permit',
                    metadata: ['type' => 'dormitory_extension_approved', 'permit_id' => (string) $permit->id],
                    includeStudent: false
                );
            }

            return response()->json([
                'status' => 'success',
                'message' => "Perpanjangan izin disetujui. Batas waktu baru: " . $newReturn->format('d/m/Y H:i') . ' WIB.',
                'data' => $permit->fresh(['student', 'educationUnit']),
            ]);
        }

        $permit->update([
            'extension_status' => 'rejected',
            'notes' => trim(($permit->notes ? $permit->notes . "\n" : '') . '[Perpanjangan Ditolak] ' . ($validated['admin_notes'] ?? '')),
        ]);

        if ($permit->student_id) {
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $permit->student_id,
                title: 'Perpanjangan Izin Asrama Ditolak',
                body: 'Permohonan perpanjangan izin asrama ditolak.' . (! empty($validated['admin_notes']) ? " Catatan: {$validated['admin_notes']}" : ''),
                channel: 'dormitory_permit',
                metadata: ['type' => 'dormitory_extension_rejected', 'permit_id' => (string) $permit->id],
                includeStudent: false
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Permohonan perpanjangan izin telah ditolak.',
            'data' => $permit->fresh(['student', 'educationUnit']),
        ]);
    }

    /**
     * Parent / Student Apply Permit (Pengajuan Mandiri dari Mobile App)
     */
    public function portalApply(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'child_id' => 'required|uuid|exists:students,id',
            'permit_type' => 'required|string|in:pulang_terjadwal,sakit_berobat,pesiar_mingguan,izin_khusus',
            'scheduled_departure_at' => 'required|date|after_or_equal:today',
            'scheduled_return_at' => 'required|date|after:scheduled_departure_at',
            'guardian_name' => 'required|string|max:150',
            'guardian_phone' => 'required|string|max:30',
            'guardian_relation' => 'required|string|max:50',
            'destination' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
            'medical_complaint' => 'nullable|string|max:500',
            'medical_destination' => 'nullable|string|max:255',
            'medical_escort_name' => 'nullable|string|max:150',
        ]);

        $student = Student::findOrFail($validated['child_id']);
        $studentUnitId = $student->unit_id ?: $student->kelas?->unit_pendidikan_id;
        $permitNumber = CodeGeneratorService::generate('permit_number', $studentUnitId);
        $isMedical = $validated['permit_type'] === 'sakit_berobat';

        $permit = DormitoryPermit::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'unit_pendidikan_id' => $studentUnitId,
            'permit_number' => $permitNumber,
            'permit_type' => $validated['permit_type'],
            'destination' => $validated['destination'] ?? ($isMedical ? 'Fasilitas Kesehatan / Rumah' : 'Rumah Orang Tua'),
            'scheduled_departure_at' => $validated['scheduled_departure_at'],
            'scheduled_return_at' => $validated['scheduled_return_at'],
            'original_scheduled_return_at' => $validated['scheduled_return_at'],
            'guardian_name' => $validated['guardian_name'],
            'guardian_phone' => $validated['guardian_phone'],
            'guardian_relation' => $validated['guardian_relation'],
            'status' => 'diajukan',
            'presence_status' => 'di_pondok',
            'deadline_status' => 'on_time',
            'return_status' => 'belum_kembali',
            'medical_complaint' => $validated['medical_complaint'] ?? null,
            'medical_destination' => $validated['medical_destination'] ?? null,
            'medical_escort_name' => $validated['medical_escort_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'applied_by_user_id' => $user->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Pengajuan izin untuk {$student->full_name} berhasil dikirim dan menunggu persetujuan pengurus asrama.",
            'data' => $permit->load(['student', 'educationUnit']),
        ], 201);
    }

    /**
     * Parent / Student Request Extension (Pengajuan Perpanjangan Waktu dari Mobile App)
     */
    public function portalRequestExtension(Request $request, DormitoryPermit $permit): JsonResponse
    {
        $validated = $request->validate([
            'requested_return_at' => 'required|date|after:now',
            'reason' => 'required|string|max:500',
        ]);

        if ($permit->status === 'kembali') {
            return response()->json([
                'status' => 'error',
                'message' => 'Santri sudah kembali ke asrama, tidak dapat mengajukan perpanjangan.',
            ], 422);
        }

        $permit->update([
            'extension_status' => 'requested',
            'extension_requested_return_at' => $validated['requested_return_at'],
            'extension_reason' => $validated['reason'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Permohonan perpanjangan izin berhasil dikirimkan ke pengurus asrama.',
            'data' => $permit->fresh(['student', 'educationUnit']),
        ]);
    }

    /**
     * Parent Portal endpoint (Untuk orang tua & santri melihat daftar izin asrama)
     */
    public function portalIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        $childId = $request->query('child_id');

        $query = DormitoryPermit::query()->with([
            'student:id,full_name,nis,nisn',
            'educationUnit:id,name',
            'musyrif:id,nama_lengkap',
        ]);

        $parent = ParentModel::where('user_id', $user->id)->first();
        if ($parent) {
            $childIds = $parent->students->concat($parent->studentsPivot)->pluck('id');
            if ($childId) {
                abort_unless($childIds->contains($childId), 403, 'Akses ditolak: Santri bukan anak Anda.');
                $query->where('student_id', $childId);
            } else {
                $query->whereIn('student_id', $childIds);
            }
        } elseif ($childId) {
            $query->where('student_id', $childId);
        } else {
            $student = Student::where('user_id', $user->id)->first();
            if ($student) {
                $query->where('student_id', $student->id);
            }
        }

        $now = now();
        $permits = $query->orderByDesc('scheduled_departure_at')->paginate(15);

        // Update kalkulasi deadline_status secara dinamis saat di-load
        $items = collect($permits->items())->map(function ($p) use ($now) {
            if ($p->status === 'keluar' && $p->scheduled_return_at) {
                $target = Carbon::parse($p->scheduled_return_at);
                if ($now->greaterThan($target)) {
                    $p->deadline_status = 'overdue';
                } elseif ($now->diffInHours($target, false) <= 2) {
                    $p->deadline_status = 'near_deadline';
                } else {
                    $p->deadline_status = 'on_time';
                }
            }
            return $p;
        });

        return response()->json([
            'status' => 'success',
            'data' => $items,
            'meta' => [
                'total' => $permits->total(),
                'current_page' => $permits->currentPage(),
                'last_page' => $permits->lastPage(),
            ],
        ]);
    }

    /**
     * Jadwal Kepulangan Massal Asrama (Pihak Sekolah / Tata Usaha / Mudir / Musyrif)
     * Membuat surat izin santri sekaligus untuk 1 unit pendidikan, asrama, atau rombel.
     */
    public function batchSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'unit_pendidikan_id' => 'required|uuid|exists:education_units,id',
            'rombel_id' => 'nullable|uuid|exists:classes,id',
            'permit_type' => 'required|string|in:pulang_terjadwal,pesiar_mingguan,libur_semester,pulang_berkala,izin_khusus',
            'scheduled_departure_at' => 'required|date',
            'scheduled_return_at' => 'required|date|after:scheduled_departure_at',
            'destination' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            abort_unless(
                $accessibleUnitIds->contains($validated['unit_pendidikan_id']),
                403,
                'Akses ditolak: Unit pendidikan di luar cakupan Anda.'
            );
        }

        $query = Student::query()
            ->where('is_active', true)
            ->where(function ($q) use ($validated) {
                $q->where('unit_id', $validated['unit_pendidikan_id'])
                  ->orWhereHas('kelas', fn ($kq) => $kq->where('unit_pendidikan_id', $validated['unit_pendidikan_id']));
            });

        if (! empty($validated['rombel_id'])) {
            $query->where(function ($q) use ($validated) {
                $q->where('kelas_id', $validated['rombel_id'])
                  ->orWhere('class_id', $validated['rombel_id']);
            });
        }

        $students = $query->with('parent')->get();
        if ($students->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ditemukan santri aktif pada unit atau rombel yang dipilih.',
            ], 422);
        }

        $createdCount = 0;
        $now = now();
        $departure = Carbon::parse($validated['scheduled_departure_at']);
        $return = Carbon::parse($validated['scheduled_return_at']);
        $existingStudentIds = DormitoryPermit::query()
            ->whereIn('student_id', $students->pluck('id'))
            ->whereDate('scheduled_departure_at', $departure->toDateString())
            ->whereIn('status', ['diajukan', 'disetujui', 'keluar'])
            ->pluck('student_id')
            ->flip();

        foreach ($students as $student) {
            if ($existingStudentIds->has($student->id)) {
                continue;
            }

            $permitNumber = CodeGeneratorService::generate('permit_number', $validated['unit_pendidikan_id']);
            DormitoryPermit::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'unit_pendidikan_id' => $validated['unit_pendidikan_id'],
                'permit_number' => $permitNumber,
                'permit_type' => $validated['permit_type'],
                'destination' => $validated['destination'] ?: 'Rumah Orang Tua / Wali',
                'scheduled_departure_at' => $departure,
                'scheduled_return_at' => $return,
                'original_scheduled_return_at' => $return,
                'guardian_name' => $student->parent?->nama_lengkap ?? 'Orang Tua / Wali',
                'guardian_phone' => $student->parent?->no_hp ?? '-',
                'guardian_relation' => 'Orang Tua',
                'status' => 'disetujui',
                'presence_status' => 'di_pondok',
                'deadline_status' => 'on_time',
                'return_status' => 'belum_kembali',
                'notes' => $validated['notes'] ?? '[Jadwal Kepulangan Massal Sekolah / TU]',
                'approved_by_musyrif_id' => $user?->employee?->id,
            ]);
            $createdCount++;
        }

        return response()->json([
            'status' => 'success',
            'message' => "Jadwal kepulangan massal berhasil diterbitkan untuk {$createdCount} santri.",
            'data' => [
                'total_santri_dibuat' => $createdCount,
                'scheduled_departure_at' => $departure->toIso8601String(),
                'scheduled_return_at' => $return->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Presensi Pengantaran Santri Kembali ke Boarding oleh Orang Tua (Mobile App)
     * Mengupdate Boarding Pass aktif santri saat orang tua tiba di gerbang pondok pesantren.
     */
    public function portalReturnDropoff(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'child_id' => 'required|uuid|exists:students,id',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'location' => 'nullable|string|max:255',
            'guardian_name' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $student = Student::with(['parent', 'kelas.unitPendidikan', 'educationUnit'])->findOrFail($validated['child_id']);

        $parent = ParentModel::where('user_id', $user->id)->first();
        if ($parent) {
            $childIds = $parent->students->concat($parent->studentsPivot)->pluck('id');
            abort_unless($childIds->contains($student->id), 403, 'Akses ditolak: Santri bukan anak Anda.');
        }

        $permit = DormitoryPermit::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['keluar', 'disetujui'])
            ->whereIn('presence_status', ['di_luar', 'berobat', 'pulang'])
            ->orderByDesc('created_at')
            ->first();

        $now = now();

        if (! $permit) {
            $permit = DormitoryPermit::query()
                ->where('student_id', $student->id)
                ->where('status', 'disetujui')
                ->orderByDesc('created_at')
                ->first();
        }

        if (! $permit) {
            $unitId = $student->unit_id ?: $student->kelas?->unit_pendidikan_id;
            $permitNumber = CodeGeneratorService::generate('permit_number', $unitId);
            $permit = DormitoryPermit::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'unit_pendidikan_id' => $unitId,
                'permit_number' => $permitNumber,
                'permit_type' => 'pulang_terjadwal',
                'destination' => 'Asrama Pondok Pesantren',
                'scheduled_departure_at' => $now,
                'actual_departure_at' => $now,
                'scheduled_return_at' => $now,
                'actual_return_at' => $now,
                'guardian_name' => $validated['guardian_name'] ?? ($parent?->nama_lengkap ?? 'Orang Tua / Wali'),
                'guardian_phone' => $parent?->no_hp ?? '-',
                'guardian_relation' => 'Orang Tua',
                'status' => 'kembali',
                'presence_status' => 'di_pondok',
                'return_status' => 'tepat_waktu',
                'deadline_status' => 'on_time',
                'notes' => trim('[Serah Terima Mandiri Ortu di Gerbang] ' . ($validated['notes'] ?? '') . ' | Lokasi: ' . ($validated['location'] ?? 'Gerbang Asrama')),
            ]);

            return response()->json([
                'status' => 'success',
                'message' => "Alhamdulillah, ananda {$student->full_name} berhasil dicatat tiba di asrama pondok pada pukul " . $now->format('H:i') . ' WIB.',
                'data' => $permit->load(['student', 'educationUnit']),
            ], 200);
        }

        $scheduledReturn = Carbon::parse($permit->scheduled_return_at);
        $isLate = $now->greaterThan($scheduledReturn);
        $lateMinutes = $isLate ? (int) round(abs($scheduledReturn->diffInMinutes($now))) : 0;

        $permitNotes = trim(
            ($permit->notes ? $permit->notes . "\n" : '') .
            '[Pengantaran Kembali Ortu] ' . ($validated['notes'] ?? 'Diantar orang tua') .
            ($validated['location'] ? " | Lokasi GPS: {$validated['location']}" : '')
        );

        $permit->update([
            'status' => 'kembali',
            'presence_status' => 'di_pondok',
            'actual_return_at' => $now,
            'return_status' => $isLate ? 'terlambat' : 'tepat_waktu',
            'deadline_status' => $isLate ? 'overdue' : 'on_time',
            'late_minutes' => $lateMinutes,
            'notes' => $permitNotes,
        ]);

        $statusMsg = $isLate
            ? "Ananda diserahterimakan TERLAMBAT {$lateMinutes} menit (Batas: " . $scheduledReturn->format('H:i') . ', Tiba: ' . $now->format('H:i') . ').'
            : "Ananda kembali TEPAT WAKTU pada pukul " . $now->format('H:i') . ' WIB.';

        // Kirim notifikasi real-time ke Musyrif / PIC terkait bahwa orang tua telah melaporkan pengantaran kembali
        $musyrifEmpIds = array_values(array_unique(array_filter([
            $permit->approved_by_musyrif_id,
            $permit->pic_employee_id,
        ])));
        $musyrifUserIds = ! empty($musyrifEmpIds)
            ? Employee::query()->whereIn('id', $musyrifEmpIds)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (string) $id)->all()
            : [];
        if ($permit->checked_out_by) {
            $musyrifUserIds[] = (string) $permit->checked_out_by;
        }
        $guardianLabel = $validated['guardian_name'] ?? ($parent?->nama_lengkap ?? 'Orang Tua / Wali');
        foreach (array_values(array_unique(array_filter($musyrifUserIds))) as $musyrifUserId) {
            try {
                \App\Models\Notification::deliver(
                    userId: $musyrifUserId,
                    title: $isLate ? 'Pengantaran Kembali Santri (Terlambat)' : 'Pengantaran Kembali Santri di Gerbang',
                    body: "{$guardianLabel} melaporkan pengantaran kembali {$student->full_name} (#{$permit->permit_number}). {$statusMsg}",
                    channel: 'dormitory_permit',
                    metadata: [
                        'type' => 'dormitory_parent_dropoff',
                        'permit_id' => (string) $permit->id,
                        'student_id' => (string) $student->id,
                        'is_late' => $isLate,
                        'late_minutes' => $lateMinutes,
                    ]
                );
            } catch (\Throwable) {
                // Jangan gagalkan transaksi pengantaran jika notifikasi gagal
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => "Pengantaran ananda {$student->full_name} ke asrama pondok berhasil dicatat. {$statusMsg}",
            'data' => $permit->fresh(['student', 'educationUnit']),
        ]);
    }
}
