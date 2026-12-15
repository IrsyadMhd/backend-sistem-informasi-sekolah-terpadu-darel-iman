<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\LmsPengumpulanTugasRequest;
use App\Http\Resources\V1\LmsPengumpulanTugasResource;
use App\Services\LmsPengumpulanTugasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LmsPengumpulanTugasController extends Controller
{
    public function __construct(
        protected LmsPengumpulanTugasService $service
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $filters = $request->only(['search', 'penugasan_id', 'siswa_id', 'status', 'is_graded']);
        $accessScope = app(\App\Services\AccessScopeService::class);
        if ($user && ! $accessScope->hasGlobalScope($user)) {
            if ($user->hasAnyRole(['Siswa', 'Orang Tua'])) {
                $allowedStudentIds = $accessScope->accessibleStudents($user)->pluck('id')->all();
                if (! empty($filters['siswa_id'])) {
                    abort_unless(in_array((string) $filters['siswa_id'], array_map('strval', $allowedStudentIds), true), 403, 'Akses ditolak: Siswa berada di luar cakupan akses Anda.');
                } elseif (! empty($allowedStudentIds)) {
                    $filters['siswa_id'] = $allowedStudentIds[0];
                }
            } else {
                $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
                $filters['unit_ids'] = $allowedUnitIds;
            }
        }
        $perPage = (int) $request->get('per_page', 15);
        $orderBy = $request->get('order_by', 'created_at');
        $orderDir = $request->get('order_dir', 'desc');

        $data = $this->service->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        return LmsPengumpulanTugasResource::collection($data);
    }

    public function store(LmsPengumpulanTugasRequest $request): JsonResponse
    {
        $pengumpulan = $this->service->simpan($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Pengumpulan tugas berhasil disimpan.',
            'data' => new LmsPengumpulanTugasResource($pengumpulan->load(['penugasan.subject', 'penugasan.kelas', 'siswa', 'penilai'])),
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $pengumpulan = $this->service->cariBerdasarkanId($id);

        if (! $pengumpulan) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumpulan tugas tidak ditemukan.',
            ], 404);
        }

        $this->assertCanAccessSubmission(request()->user(), $pengumpulan);

        return response()->json([
            'success' => true,
            'data' => new LmsPengumpulanTugasResource($pengumpulan),
        ]);
    }

    public function update(LmsPengumpulanTugasRequest $request, string $id): JsonResponse
    {
        $existing = $this->service->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumpulan tugas tidak ditemukan atau gagal diperbarui.',
            ], 404);
        }
        $this->assertCanAccessSubmission($request->user(), $existing);

        $pengumpulan = $this->service->ubah($id, $request->validated());

        if (! $pengumpulan) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumpulan tugas tidak ditemukan atau gagal diperbarui.',
            ], 404);
        }

        // Kirim notifikasi ke Orang Tua & Siswa jika tugas dinilai atau diberi umpan balik
        $validated = $request->validated();
        if (array_key_exists('nilai', $validated) && $validated['nilai'] !== null && ! empty($pengumpulan->siswa_id)) {
            try {
                $pengumpulan->loadMissing(['penugasan', 'siswa']);
                $judulTugas = $pengumpulan->penugasan?->judul ?? 'Tugas LMS';
                $studentName = $pengumpulan->siswa?->full_name ?? $pengumpulan->siswa?->nama_lengkap ?? 'Ananda';
                app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                    studentId: (string) $pengumpulan->siswa_id,
                    title: 'Tugas Dinilai Guru',
                    body: "Tugas \"{$judulTugas}\" milik {$studentName} telah dinilai dengan skor {$pengumpulan->nilai}.",
                    channel: 'assignment',
                    metadata: [
                        'type' => 'assignment_graded',
                        'submission_id' => (string) $pengumpulan->id,
                        'assignment_id' => (string) ($pengumpulan->penugasan_id ?? ''),
                        'score' => $pengumpulan->nilai,
                    ],
                    includeStudent: true
                );
            } catch (\Throwable) {}
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengumpulan tugas berhasil diperbarui.',
            'data' => new LmsPengumpulanTugasResource($pengumpulan),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $existing = $this->service->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumpulan tugas tidak ditemukan atau gagal dihapus.',
            ], 404);
        }
        $this->assertCanAccessSubmission(request()->user(), $existing);

        $deleted = $this->service->hapus($id);

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumpulan tugas tidak ditemukan atau gagal dihapus.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengumpulan tugas berhasil dihapus.',
        ]);
    }

    public function restore(string $id): JsonResponse
    {
        $restored = $this->service->pulihkan($id);

        if (! $restored) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memulihkan Pengumpulan tugas.',
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengumpulan tugas berhasil dipulihkan.',
        ]);
    }

    public function stats(): JsonResponse
    {
        $stats = $this->service->dapatkanStatistik();

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    public function options(): JsonResponse
    {
        $options = $this->service->dapatkanOpsi();

        return response()->json([
            'success' => true,
            'data' => $options,
        ]);
    }

    private function assertCanAccessSubmission(?\App\Models\User $user, $pengumpulan): void
    {
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $accessScope = app(\App\Services\AccessScopeService::class);
        if ($accessScope->hasGlobalScope($user)) {
            return;
        }

        $pengumpulan->loadMissing(['siswa', 'penugasan.kelas']);
        if ($user->hasAnyRole(['Siswa', 'Orang Tua'])) {
            $canSee = $accessScope->accessibleStudents($user)->where('id', $pengumpulan->siswa_id)->exists();
            abort_unless($canSee, 403, 'Akses ditolak: Pengumpulan tugas berada di luar cakupan akses Anda.');
            return;
        }

        $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
        $submissionUnitId = $pengumpulan->siswa?->unit_id ?: $pengumpulan->penugasan?->kelas?->unit_pendidikan_id;
        abort_unless(
            $submissionUnitId && in_array((string) $submissionUnitId, array_map('strval', $allowedUnitIds), true),
            403,
            'Akses ditolak: Pengumpulan tugas berada di luar cakupan unit pendidikan Anda.'
        );
    }
}
