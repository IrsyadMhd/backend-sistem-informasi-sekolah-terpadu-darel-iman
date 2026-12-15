<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SimpanMateriRequest;
use App\Http\Requests\V1\UbahMateriRequest;
use App\Http\Resources\V1\LmsMateriResource;
use App\Http\Resources\V1\LmsMateriSupervisiLogResource;
use App\Models\Employee;
use App\Models\LmsMateriSupervisiLog;
use App\Models\LmsModulAjar;
use App\Models\User;
use App\Services\AccessScopeService;
use App\Services\LmsMateriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LmsMateriController extends Controller
{
    public function __construct(
        protected LmsMateriService $materiService,
        protected AccessScopeService $accessScope
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user);

        $filters = [
            'search' => $request->query('search'),
            'modul_ajar_id' => $request->query('modul_ajar_id'),
            'mata_pelajaran_id' => $request->query('mata_pelajaran_id'),
            'tipe' => $request->query('tipe'),
            'status' => $request->query('status'),
            'status_supervisi' => $request->query('status_supervisi'),
            'dengan_sampah' => $request->query('dengan_sampah'),
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
        ];
        if ($this->isTeacher($user)) {
            $filters['guru_id'] = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                if (! empty($filters['unit_pendidikan_id']) && $filters['unit_pendidikan_id'] !== $employee->unit_id) {
                    abort(403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                }
                $filters['unit_pendidikan_id'] = $employee->unit_id;
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (empty($filters['unit_pendidikan_id'])) {
                $filters['unit_ids'] = $allowedUnitIds;
            } else {
                abort_unless(in_array($filters['unit_pendidikan_id'], $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
            }
        }

        $perPage = (int) $request->query('per_page', 15);
        $allowedOrderBy = ['id', 'urutan', 'judul', 'tipe', 'created_at'];
        $rawOrderBy = (string) $request->query('order_by', 'urutan');
        $orderBy = in_array(strtolower($rawOrderBy), $allowedOrderBy, true) ? strtolower($rawOrderBy) : 'urutan';

        $rawOrderDir = strtolower((string) $request->query('order_dir', 'asc'));
        $orderDir = in_array($rawOrderDir, ['asc', 'desc'], true) ? $rawOrderDir : 'asc';

        $materis = $this->materiService->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        $statsFilters = [];
        if (! empty($filters['unit_pendidikan_id'])) {
            $statsFilters['unit_pendidikan_id'] = $filters['unit_pendidikan_id'];
        }
        if (! empty($filters['unit_ids'])) {
            $statsFilters['unit_ids'] = $filters['unit_ids'];
        }
        if (! empty($filters['guru_id'])) {
            $statsFilters['guru_id'] = $filters['guru_id'];
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Materi Pembelajaran berhasil dimuat.',
            'data' => LmsMateriResource::collection($materis),
            'meta' => [
                'current_page' => $materis->currentPage(),
                'from' => $materis->firstItem(),
                'last_page' => $materis->lastPage(),
                'per_page' => $materis->perPage(),
                'to' => $materis->lastItem(),
                'total' => $materis->total(),
            ],
            'statistik' => $this->materiService->statistik($statsFilters),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorizeView(request()->user());

        $materi = $this->materiService->cariBerdasarkanId($id, true);

        if (! $materi) {
            return response()->json([
                'status' => 'error',
                'message' => 'Materi Pembelajaran tidak ditemukan.',
            ], 404);
        }

        $this->assertCanViewMateri(request()->user(), $materi);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail Materi Pembelajaran berhasil dimuat.',
            'data' => new LmsMateriResource($materi),
        ]);
    }

    public function store(SimpanMateriRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, 'create');
        $data = $request->validated();
        $file = $request->file('file');

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            $data['guru_id'] = $employeeId;
            $modul = LmsModulAjar::find($data['modul_ajar_id']);
            if ($modul) {
                abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            $modul = LmsModulAjar::find($data['modul_ajar_id']);
            if ($modul && ! empty($allowedUnitIds)) {
                abort_unless(in_array($modul->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Akses ditolak: Modul Ajar di luar unit wewenang Anda.');
            }
        }

        $materi = $this->materiService->simpan($data, $file);

        $targetKelasId = $materi->kelas_id ?? $materi->modulAjar?->kelas_id ?? ($data['kelas_id'] ?? null);
        if ($targetKelasId && ($materi->status_publikasi ?? 'published') !== 'draft') {
            $judul = $materi->judul_materi ?? $materi->judul ?? 'Materi Baru';
            $mapel = $materi->mataPelajaran?->nama ?? $materi->subject?->name ?? null;
            app(\App\Services\ParentStudentNotificationService::class)->notifyForClass(
                kelasId: (string) $targetKelasId,
                title: 'Materi Pembelajaran Baru',
                body: 'Guru menerbitkan materi baru' . ($mapel ? " ({$mapel})" : '') . ": {$judul}.",
                channel: 'lms_materi',
                metadata: [
                    'type' => 'lms_materi_new',
                    'materi_id' => (string) $materi->id,
                ],
                includeStudent: true
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Materi Pembelajaran berhasil disimpan.',
            'data' => new LmsMateriResource($materi),
        ], 201);
    }

    public function update(UbahMateriRequest $request, string $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, 'update');
        $materi = $this->materiService->cariBerdasarkanId($id);

        if (! $materi) {
            return response()->json([
                'status' => 'error',
                'message' => 'Materi Pembelajaran tidak ditemukan.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($materi->guru_id === $employeeId, 403, 'Akses ditolak: Materi milik guru lain.');
        }

        $this->assertCanViewMateri($user, $materi);

        $data = $request->validated();
        $file = $request->file('file');

        $updated = $this->materiService->ubah($id, $data, $file);

        return response()->json([
            'status' => 'success',
            'message' => 'Materi Pembelajaran berhasil diperbarui.',
            'data' => new LmsMateriResource($updated),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $user = request()->user();
        $this->authorizeManage($user, 'delete');
        $materi = $this->materiService->cariBerdasarkanId($id);

        if (! $materi) {
            return response()->json([
                'status' => 'error',
                'message' => 'Materi Pembelajaran tidak ditemukan.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($materi->guru_id === $employeeId, 403, 'Akses ditolak: Materi milik guru lain.');
        }

        $berhasil = $this->materiService->hapus($id);

        if (! $berhasil) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus Materi Pembelajaran atau data tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Materi Pembelajaran berhasil dihapus (soft delete).',
        ]);
    }

    public function restore(string $id): JsonResponse
    {
        $this->authorizeManage(request()->user(), 'restore');
        $berhasil = $this->materiService->pulihkan($id);

        if (! $berhasil) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan Materi Pembelajaran atau data tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Materi Pembelajaran berhasil dipulihkan.',
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user);

        $statsFilters = [];
        $unitId = $request->query('unit_pendidikan_id');
        if ($this->isTeacher($user)) {
            $statsFilters['guru_id'] = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                if (! empty($unitId) && $unitId !== $employee->unit_id) {
                    abort(403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                }
                $statsFilters['unit_pendidikan_id'] = $employee->unit_id;
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (empty($unitId)) {
                $statsFilters['unit_ids'] = $allowedUnitIds;
            } else {
                if (in_array($unitId, $allowedUnitIds, true)) {
                    $statsFilters['unit_pendidikan_id'] = $unitId;
                } else {
                    $statsFilters['unit_ids'] = $allowedUnitIds;
                }
            }
        } elseif (! empty($unitId)) {
            $statsFilters['unit_pendidikan_id'] = $unitId;
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->materiService->statistik($statsFilters),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user);

        $isTeacher = $this->isTeacher($user);
        $search = $request->query('search');
        $includeId = $request->query('include_id') ?: $request->query('modul_ajar_id');

        if ($request->has('limit')) {
            $rawLimit = $request->query('limit');
            $limit = ($rawLimit === 'all' || $rawLimit === '0') ? null : max(1, min(1000, (int) $rawLimit));
        } else {
            $limit = $isTeacher ? null : 100;
        }

        $unitId = $request->query('unit_pendidikan_id');
        $unitIds = [];
        if ($isTeacher) {
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                if (! empty($unitId) && $unitId !== $employee->unit_id) {
                    abort(403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                }
                $unitId = $employee->unit_id;
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (empty($unitId)) {
                $unitIds = $allowedUnitIds;
            } else {
                abort_unless(in_array($unitId, $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->materiService->opsi($user, $search, $limit, $includeId, $unitId, $unitIds),
        ]);
    }

    private function authorizeView(User $user): void
    {
        abort_unless(
            $this->canAccessAllUnits($user)
            || $user->hasAnyPermission([
                'academic.view',
                'academic.view_any',
                'pembelajaran.kurikulum.view',
                'pembelajaran.materi',
                'teacher.material.view',
            ])
            || $user->hasAnyRole([
                'Guru',
                'guru',
                'Guru Mata Pelajaran',
                'guru_mata_pelajaran',
                'Kepala Sekolah',
                'kepala_sekolah',
                'Waka Kurikulum',
                'waka_kurikulum',
                'Waka Kesiswaan',
                'waka_kesiswaan',
                'Wakil Kesiswaan',
                'wakil_kesiswaan',
                'Tata Usaha',
                'tata_usaha',
            ]),
            403
        );
    }

    private function authorizeManage(User $user, string $action): void
    {
        abort_unless(
            $this->canAccessAllUnits($user)
            || $user->hasAnyPermission([
                'pembelajaran.materi',
                "teacher.material.{$action}",
            ]),
            403
        );
    }

    private function canAccessAllUnits(User $user): bool
    {
        return $this->accessScope->hasGlobalScope($user);
    }

    private function isTeacher(User $user): bool
    {
        if ($this->canAccessAllUnits($user) || $user->hasAnyRole(['Admin Unit', 'admin_unit', 'Admin Sekolah', 'admin_sekolah', 'Kepala Sekolah', 'kepala_sekolah', 'Waka Kurikulum', 'waka_kurikulum', 'Waka Kesiswaan', 'waka_kesiswaan', 'Wakil Kesiswaan', 'wakil_kesiswaan', 'Tata Usaha', 'tata_usaha'])) {
            return false;
        }

        return $user->hasAnyRole([
            'Guru',
            'guru',
            'Guru Mata Pelajaran',
            'guru_mata_pelajaran',
            'Wali Kelas',
            'wali_kelas',
            'Guru Tahfizh',
            'guru_tahfizh',
        ]);
    }

    private function teacherEmployeeId(User $user): string
    {
        $employeeId = Employee::query()
            ->where('user_id', $user->id)
            ->value('id');

        abort_unless($employeeId, 403);

        return $employeeId;
    }

    private function assertCanViewMateri(User $user, $materi): void
    {
        if ($this->isTeacher($user)) {
            $employee = Employee::query()->where('user_id', $user->id)->first();
            abort_unless($employee && $materi->guru_id === $employee->id, 403);
            $materiUnitId = $materi->modulAjar?->unit_pendidikan_id ?: $materi->subject?->unit_pendidikan_id;
            if ($employee->unit_id && $materiUnitId) {
                abort_unless($materiUnitId === $employee->unit_id, 403, 'Akses ditolak: Materi di luar unit wewenang Anda.');
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            $materiUnitId = $materi->modulAjar?->unit_pendidikan_id ?: $materi->subject?->unit_pendidikan_id;
            if ($materiUnitId && ! empty($allowedUnitIds)) {
                abort_unless(in_array($materiUnitId, $allowedUnitIds, true), 403, 'Akses ditolak: Materi di luar unit wewenang Anda.');
            }
        }
    }

    public function ajukanTelaah(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $materi = $this->materiService->cariBerdasarkanId($id);
        if (! $materi) {
            return response()->json(['status' => 'error', 'message' => 'Materi Pembelajaran tidak ditemukan.'], 404);
        }

        if ($this->isTeacher($user)) {
            abort_unless($materi->guru_id === $this->teacherEmployeeId($user), 403, 'Akses ditolak: Hanya guru pemilik materi yang dapat mengajukan.');
        }

        $oldStatus = $materi->status_supervisi ?? 'draft';
        $catatan = $request->input('catatan', 'Guru mengajukan materi untuk telaah supervisi.');

        $materi->update([
            'status_supervisi' => 'diajukan',
        ]);

        LmsMateriSupervisiLog::create([
            'materi_id' => $materi->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => 'Guru Pengampu',
            'status_sebelumnya' => $oldStatus,
            'status_baru' => 'diajukan',
            'catatan' => $catatan,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Materi berhasil diajukan untuk telaah supervisi Kepala Sekolah dan Divisi Pendidikan.',
            'data' => new LmsMateriResource($materi->fresh(['supervisor', 'supervisiLogs', 'guru', 'subject', 'modulAjar'])),
        ]);
    }

    public function supervisi(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeSupervisi($user);

        $statusInput = $request->input('status') ?? $request->input('status_supervisi');
        $catatanInput = $request->input('catatan') ?? $request->input('catatan_koreksi');

        $request->merge([
            'status' => $statusInput,
            'catatan' => $catatanInput,
        ]);

        $validated = $request->validate([
            'status' => 'required|in:perlu_revisi,disetujui',
            'catatan' => ($statusInput === 'perlu_revisi')
                ? 'required|string|min:3|max:3000'
                : 'nullable|string|max:3000',
        ], [
            'status.required' => 'Status supervisi wajib ditentukan.',
            'status.in' => 'Status supervisi harus salah satu dari: perlu_revisi, disetujui.',
            'catatan.required' => 'Catatan koreksi / ulasan supervisi wajib diisi jika materi perlu direvisi.',
            'catatan.min' => 'Catatan koreksi minimal 3 karakter.',
        ]);

        $materi = $this->materiService->cariBerdasarkanId($id);
        if (! $materi) {
            return response()->json(['status' => 'error', 'message' => 'Materi Pembelajaran tidak ditemukan.'], 404);
        }

        $this->assertCanViewMateri($user, $materi);

        $oldStatus = $materi->status_supervisi ?? 'diajukan';
        $newStatus = $validated['status'];
        $roleName = $user->roles->pluck('name')->first() ?? 'Supervisor Pendidikan';
        $catatan = ! empty($validated['catatan'])
            ? $validated['catatan']
            : ($newStatus === 'disetujui' ? "Materi telah disetujui oleh {$roleName}." : 'Perlu perbaikan materi.');

        $updateData = [
            'status_supervisi' => $newStatus,
            'catatan_koreksi' => $catatan,
            'supervisor_id' => $user->id,
            'supervisor_role' => $roleName,
            'tanggal_supervisi' => now(),
        ];

        if ($newStatus === 'disetujui') {
            $updateData['is_published'] = true;
            $updateData['status'] = 'published';
            $updateData['tanggal_publish'] = now();
        } else {
            $updateData['is_published'] = false;
            $updateData['status'] = 'draft';
        }

        $materi->update($updateData);

        LmsMateriSupervisiLog::create([
            'materi_id' => $materi->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $roleName,
            'status_sebelumnya' => $oldStatus,
            'status_baru' => $newStatus,
            'catatan' => $catatan,
        ]);

        $statusLabel = $newStatus === 'disetujui' ? 'disetujui' : 'dikembalikan untuk direvisi';

        return response()->json([
            'status' => 'success',
            'message' => "Materi Pembelajaran berhasil {$statusLabel} oleh {$roleName}.",
            'data' => new LmsMateriResource($materi->fresh(['supervisor', 'supervisiLogs', 'guru', 'subject', 'modulAjar'])),
        ]);
    }

    public function supervisiLogs(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user);

        $materi = $this->materiService->cariBerdasarkanId($id);
        if (! $materi) {
            return response()->json(['status' => 'error', 'message' => 'Materi Pembelajaran tidak ditemukan.'], 404);
        }

        $this->assertCanViewMateri($user, $materi);

        $logs = LmsMateriSupervisiLog::query()
            ->where('materi_id', $materi->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => LmsMateriSupervisiLogResource::collection($logs),
        ]);
    }

    private function authorizeSupervisi(User $user): void
    {
        if ($this->canAccessAllUnits($user) || $user->hasAnyRole([
            'Kepala Sekolah',
            'kepala_sekolah',
            'Waka Kurikulum',
            'waka_kurikulum',
            'Waka Kesiswaan',
            'waka_kesiswaan',
            'Wakil Kesiswaan',
            'wakil_kesiswaan',
        ])) {
            return;
        }

        abort(403, 'Akses ditolak: Hanya Kepala Sekolah, Waka Kurikulum, atau Divisi Pendidikan yang berwenang melakukan supervisi materi.');
    }
}
