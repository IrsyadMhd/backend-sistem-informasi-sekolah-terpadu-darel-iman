<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTujuanPembelajaranRequest;
use App\Http\Requests\UpdateTujuanPembelajaranRequest;
use App\Http\Resources\TujuanPembelajaranResource;
use App\Models\CapaianPembelajaran;
use App\Models\TujuanPembelajaran;
use App\Services\AccessScopeService;
use App\Services\TujuanPembelajaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TujuanPembelajaranController extends Controller
{
    public function __construct(
        protected TujuanPembelajaranService $tpService,
        protected AccessScopeService $accessScope
    ) {}

    private function assertTpUnitAccess(Request $request, ?TujuanPembelajaran $tp): void
    {
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds === null || ! $tp) {
            return;
        }

        $cp = $tp->capaianPembelajaran;
        $unitId = $cp?->unit_pendidikan_id ?? $cp?->subject?->unit_pendidikan_id;
        abort_unless(
            $unitId && in_array((string) $unitId, $allowedUnitIds, true),
            403,
            'Akses ditolak: Tujuan Pembelajaran berada di luar unit pendidikan Anda.'
        );
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->only(['search', 'cp_id', 'status', 'dengan_sampah']);
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds !== null) {
            $filters['allowed_unit_ids'] = $allowedUnitIds;
        }

        $perPage = (int) $request->get('per_page', 15);
        $orderBy = $request->get('order_by', 'urutan');
        $orderDir = $request->get('order_dir', 'asc');

        $tps = $this->tpService->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        return TujuanPembelajaranResource::collection($tps);
    }

    public function store(StoreTujuanPembelajaranRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds !== null && ! empty($validated['cp_id'])) {
            $cp = CapaianPembelajaran::with('subject')->find($validated['cp_id']);
            $unitId = $cp?->unit_pendidikan_id ?? $cp?->subject?->unit_pendidikan_id;
            abort_unless(
                ! $cp || ($unitId && in_array((string) $unitId, $allowedUnitIds, true)),
                403,
                'Akses ditolak: Tidak dapat menambah Tujuan Pembelajaran untuk unit lain.'
            );
        }

        $tp = $this->tpService->simpan($validated);

        return response()->json([
            'success' => true,
            'message' => 'Tujuan Pembelajaran berhasil ditambahkan.',
            'data' => new TujuanPembelajaranResource($tp->load(['capaianPembelajaran.subject', 'creator'])),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $tp = $this->tpService->cariBerdasarkanId($id, true);

        if (! $tp) {
            return response()->json([
                'success' => false,
                'message' => 'Tujuan Pembelajaran tidak ditemukan.',
            ], 404);
        }

        $this->assertTpUnitAccess($request, $tp);

        return response()->json([
            'success' => true,
            'data' => new TujuanPembelajaranResource($tp),
        ]);
    }

    public function update(UpdateTujuanPembelajaranRequest $request, string $id): JsonResponse
    {
        $existing = $this->tpService->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'success' => false,
                'message' => 'Tujuan Pembelajaran tidak ditemukan.',
            ], 404);
        }

        $this->assertTpUnitAccess($request, $existing);

        $tp = $this->tpService->ubah($id, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Tujuan Pembelajaran berhasil diperbarui.',
            'data' => new TujuanPembelajaranResource($tp),
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $existing = $this->tpService->cariBerdasarkanId($id);
        if (! $existing) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus Tujuan Pembelajaran.',
            ], 404);
        }

        $this->assertTpUnitAccess($request, $existing);
        $this->tpService->hapus($id);

        return response()->json([
            'success' => true,
            'message' => 'Tujuan Pembelajaran berhasil dihapus (soft delete).',
        ]);
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        $existing = $this->tpService->cariBerdasarkanId($id, true);
        if (! $existing) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memulihkan Tujuan Pembelajaran.',
            ], 404);
        }

        $this->assertTpUnitAccess($request, $existing);
        $this->tpService->pulihkan($id);

        return response()->json([
            'success' => true,
            'message' => 'Tujuan Pembelajaran berhasil dipulihkan.',
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $filters = $request->only([
            'unit_pendidikan_id',
            'tahun_ajaran_id',
            'kurikulum_id',
            'mata_pelajaran_id',
        ]);
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());
        if ($allowedUnitIds !== null) {
            $requestedUnit = (string) ($filters['unit_pendidikan_id'] ?? '');
            if ($requestedUnit !== '' && ! in_array($requestedUnit, ['semua', 'all'], true)) {
                abort_unless(in_array($requestedUnit, $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan Anda.');
            }
            $filters['allowed_unit_ids'] = $allowedUnitIds;
        }

        $cps = CapaianPembelajaran::with(['subject', 'kurikulum'])
            ->filter($filters)
            ->where('status', true)
            ->orderBy('kode_cp', 'asc')
            ->get(['id', 'kode_cp', 'nama_cp', 'fase', 'kelas_target', 'mata_pelajaran_id', 'kurikulum_id']);

        return response()->json([
            'success' => true,
            'data' => [
                'capaian_pembelajaran' => $cps->map(fn ($cp) => [
                    'id' => $cp->id,
                    'kode_cp' => $cp->kode_cp,
                    'nama_cp' => $cp->nama_cp,
                    'label' => "{$cp->kode_cp} - {$cp->nama_cp} (Fase {$cp->fase})",
                ]),
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $allowedUnitIds = $this->accessScope->resolveCurriculumUnitScope($request->user());

        return response()->json([
            'success' => true,
            'data' => $this->tpService->statistik($allowedUnitIds),
        ]);
    }
}
