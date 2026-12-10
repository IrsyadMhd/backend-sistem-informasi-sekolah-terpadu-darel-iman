<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SimpanCapaianPembelajaranRequest;
use App\Http\Requests\V1\UbahCapaianPembelajaranRequest;
use App\Models\CapaianPembelajaran;
use App\Services\AccessScopeService;
use App\Services\CapaianPembelajaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CapaianPembelajaranController extends Controller
{
    public function __construct(
        protected CapaianPembelajaranService $cpService,
        protected AccessScopeService $accessScope
    ) {}

    /**
     * Terapkan batas unit pendidikan untuk role non-global/non-cross-unit.
     *
     * @return array<string, mixed>
     */
    private function applyUnitScopeToFilters(Request $request, array $filters): array
    {
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds === null) {
            return $filters;
        }

        $requestedUnit = (string) ($filters['unit_pendidikan_id'] ?? '');
        if ($requestedUnit !== '' && ! in_array($requestedUnit, ['semua', 'all'], true)) {
            abort_unless(
                in_array($requestedUnit, $allowedUnitIds, true),
                403,
                'Akses ditolak: Unit pendidikan di luar cakupan Anda.'
            );
        }

        $filters['allowed_unit_ids'] = $allowedUnitIds;

        return $filters;
    }

    private function assertCpUnitAccess(Request $request, CapaianPembelajaran $cp): void
    {
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds === null) {
            return;
        }

        $unitId = $cp->unit_pendidikan_id ?? $cp->subject?->unit_pendidikan_id;
        abort_unless(
            $unitId && in_array((string) $unitId, $allowedUnitIds, true),
            403,
            'Akses ditolak: Capaian Pembelajaran berada di luar unit pendidikan Anda.'
        );
    }

    /**
     * GET /api/capaian-pembelajaran/dropdown
     * Parameter filter: unit_pendidikan_id, tahun_ajaran_id, kurikulum_id, mata_pelajaran_id
     * Returns active CP list with fields: id, kode_cp, nama_cp
     */
    public function dropdown(Request $request): JsonResponse
    {
        $filters = $this->applyUnitScopeToFilters($request, [
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
            'kurikulum_id' => $request->query('kurikulum_id'),
            'mata_pelajaran_id' => $request->query('mata_pelajaran_id'),
        ]);

        $cpList = $this->cpService->dapatkanDropdown($filters);

        $mappedData = $cpList->map(function ($cp) {
            return [
                'id' => $cp->id,
                'kode_cp' => $cp->kode_cp,
                'nama_cp' => $cp->nama_cp,
                'fase' => $cp->fase,
                'kelas_target' => $cp->kelas_target,
            ];
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar dropdown Capaian Pembelajaran berhasil dimuat.',
            'data' => $mappedData,
        ]);
    }

    /**
     * Dapatkan daftar terpaginasi Capaian Pembelajaran.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->applyUnitScopeToFilters($request, [
            'search' => $request->query('search'),
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
            'kurikulum_id' => $request->query('kurikulum_id'),
            'mata_pelajaran_id' => $request->query('mata_pelajaran_id'),
            'status' => $request->query('status'),
        ]);

        $perPage = (int) $request->query('per_page', 15);
        $orderBy = (string) $request->query('order_by', 'urutan');
        $orderDir = (string) $request->query('order_dir', 'asc');

        $cpPaginator = $this->cpService->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar Capaian Pembelajaran berhasil dimuat.',
            'data' => $cpPaginator->items(),
            'meta' => [
                'current_page' => $cpPaginator->currentPage(),
                'from' => $cpPaginator->firstItem(),
                'last_page' => $cpPaginator->lastPage(),
                'per_page' => $cpPaginator->perPage(),
                'to' => $cpPaginator->lastItem(),
                'total' => $cpPaginator->total(),
            ],
            'statistik' => $this->cpService->statistik($filters['allowed_unit_ids'] ?? null),
        ]);
    }

    /**
     * Dapatkan statistik Capaian Pembelajaran.
     */
    public function stats(Request $request): JsonResponse
    {
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());

        return response()->json([
            'status' => 'success',
            'data' => $this->cpService->statistik($allowedUnitIds),
        ]);
    }

    /**
     * Simpan data Capaian Pembelajaran baru.
     */
    public function store(SimpanCapaianPembelajaranRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds !== null && ! empty($validated['unit_pendidikan_id'])) {
            abort_unless(
                in_array((string) $validated['unit_pendidikan_id'], $allowedUnitIds, true),
                403,
                'Akses ditolak: Tidak dapat menambah Capaian Pembelajaran untuk unit lain.'
            );
        }

        $cp = $this->cpService->simpan($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Capaian Pembelajaran berhasil ditambahkan.',
            'data' => $cp,
        ], Response::HTTP_CREATED);
    }

    /**
     * Detail data Capaian Pembelajaran.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $cp = $this->cpService->cariBerdasarkanId($id);

        if (! $cp) {
            return response()->json([
                'status' => 'error',
                'message' => 'Capaian Pembelajaran tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->assertCpUnitAccess($request, $cp);

        return response()->json([
            'status' => 'success',
            'data' => $cp,
        ]);
    }

    /**
     * Ubah data Capaian Pembelajaran.
     */
    public function update(UbahCapaianPembelajaranRequest $request, string $id): JsonResponse
    {
        $existing = $this->cpService->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui. Capaian Pembelajaran tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->assertCpUnitAccess($request, $existing);

        $cp = $this->cpService->ubah($id, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Capaian Pembelajaran berhasil diperbarui.',
            'data' => $cp,
        ]);
    }

    /**
     * Hapus data Capaian Pembelajaran (Soft Delete).
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $existing = $this->cpService->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus. Capaian Pembelajaran tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->assertCpUnitAccess($request, $existing);
        $this->cpService->hapus($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Capaian Pembelajaran berhasil dihapus.',
        ]);
    }

    /**
     * Pulihkan data Capaian Pembelajaran yang dihapus.
     */
    public function restore(Request $request, string $id): JsonResponse
    {
        $existing = $this->cpService->cariBerdasarkanId($id, true);
        if (! $existing) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan. Capaian Pembelajaran tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->assertCpUnitAccess($request, $existing);
        $this->cpService->pulihkan($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Capaian Pembelajaran berhasil dipulihkan.',
        ]);
    }
}
