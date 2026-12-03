<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\MasterArrayExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SimpanMasterKurikulumRequest;
use App\Http\Requests\V1\UbahMasterKurikulumRequest;
use App\Http\Resources\V1\MasterKurikulumResource;
use App\Services\MasterKurikulumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;

class MasterKurikulumController extends Controller
{
    public function __construct(
        protected MasterKurikulumService $service
    ) {}

    /**
     * Daftar Master Kurikulum (Paginated & Filtered).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->resolveUnitScopedFilters($request, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'jenis_kurikulum' => $request->query('jenis_kurikulum'),
            'jenjang' => $request->query('jenjang'),
            'program_type' => $request->query('program_type'),
            'approval_status' => $request->query('approval_status'),
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
            'dengan_sampah' => $request->query('dengan_sampah'),
        ]);

        $perPage = (int) $request->query('per_page', 15);
        $orderBy = (string) $request->query('order_by', 'created_at');
        $orderDir = (string) $request->query('order_dir', 'desc');

        $result = $this->service->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar data master kurikulum berhasil dimuat.',
            'data' => MasterKurikulumResource::collection($result),
            'meta' => [
                'current_page' => $result->currentPage(),
                'from' => $result->firstItem(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'to' => $result->lastItem(),
                'total' => $result->total(),
            ],
            'statistik' => $this->service->dapatkanStatistik($filters),
        ]);
    }

    /**
     * Dropdown pilihan kurikulum.
     */
    public function dropdown(Request $request): JsonResponse
    {
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        $unitId = $request->query('unit_pendidikan_id');

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if ($unitId) {
                $accessScope->assertEducationUnitAccess($user, (string) $unitId);
            } elseif (! empty($allowedUnitIds)) {
                $unitId = $allowedUnitIds[0];
            } else {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Data dropdown kurikulum berhasil dimuat.',
                    'data' => [],
                ]);
            }
        }

        $data = $this->service->dapatkanDropdown($unitId);

        return response()->json([
            'status' => 'success',
            'message' => 'Data dropdown kurikulum berhasil dimuat.',
            'data' => $data,
        ]);
    }

    /**
     * Ringkasan statistik master kurikulum.
     */
    public function stats(Request $request): JsonResponse
    {
        $filters = $this->resolveUnitScopedFilters($request, [
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
            'jenis_kurikulum' => $request->query('jenis_kurikulum'),
            'jenjang' => $request->query('jenjang'),
        ]);

        $stats = $this->service->dapatkanStatistik($filters);

        return response()->json([
            'status' => 'success',
            'data' => $stats,
        ]);
    }

    private function resolveUnitScopedFilters(Request $request, array $filters = []): array
    {
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if ($request->filled('unit_pendidikan_id')) {
                $requestedUnit = (string) $request->query('unit_pendidikan_id');
                $accessScope->assertEducationUnitAccess($user, $requestedUnit);
                $filters['unit_pendidikan_id'] = $requestedUnit;
            } else {
                $filters['unit_ids'] = $allowedUnitIds;
            }
        }

        return $filters;
    }

    /**
     * Simpan data master kurikulum baru.
     */
    public function store(SimpanMasterKurikulumRequest $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $kurikulum = $this->service->simpan($request->validated(), $userId);

        return response()->json([
            'status' => 'success',
            'message' => 'Data master kurikulum berhasil ditambahkan.',
            'data' => new MasterKurikulumResource($kurikulum),
        ], Response::HTTP_CREATED);
    }

    /**
     * Detail data master kurikulum.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        $kurikulum = $this->service->cariBerdasarkanId($id);

        if (! $kurikulum) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data master kurikulum tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($user && ! $accessScope->hasGlobalScope($user) && $kurikulum->unit_pendidikan_id) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            abort_unless(in_array($kurikulum->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Akses kurikulum di luar unit wewenang Anda tidak diizinkan.');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail data master kurikulum berhasil ditemukan.',
            'data' => new MasterKurikulumResource($kurikulum),
        ]);
    }

    /**
     * Perbarui data master kurikulum.
     */
    public function update(UbahMasterKurikulumRequest $request, string $id): JsonResponse
    {
        $userId = $request->user()?->id;
        $kurikulum = $this->service->ubah($id, $request->validated(), $userId);

        if (! $kurikulum) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data master kurikulum tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data master kurikulum berhasil diperbarui.',
            'data' => new MasterKurikulumResource($kurikulum),
        ]);
    }

    /**
     * Hapus data master kurikulum (Soft Delete).
     */
    public function destroy(string $id, Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $result = $this->service->hapus($id, $userId);

        if (! $result['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $result['message'],
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['message'],
        ]);
    }

    /**
     * Pulihkan data master kurikulum terhapus (Soft Delete Restore).
     */
    public function restore(string $id): JsonResponse
    {
        $berhasil = $this->service->pulihkan($id);

        if (! $berhasil) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan data master kurikulum.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data master kurikulum berhasil dipulihkan.',
        ]);
    }

    /**
     * Ajukan pengesahan kurikulum oleh unit pendidikan.
     */
    public function submitApproval(Request $request, string $id): JsonResponse
    {
        $kurikulum = \App\Models\MasterKurikulum::find($id);
        if (! $kurikulum) {
            return response()->json(['status' => 'error', 'message' => 'Data master kurikulum tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        if ($user && ! $accessScope->hasGlobalScope($user) && $kurikulum->unit_pendidikan_id) {
            $accessScope->assertEducationUnitAccess($user, (string) $kurikulum->unit_pendidikan_id);
        }

        $kurikulum->update([
            'approval_status' => 'submitted',
            'approval_notes' => $request->input('approval_notes', $kurikulum->approval_notes),
            'updated_by' => $user?->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Kurikulum berhasil diajukan untuk pengesahan.',
            'data' => new MasterKurikulumResource($kurikulum->fresh(['unitPendidikan', 'tahunAjaran', 'semester', 'approver', 'subjects'])),
        ]);
    }

    /**
     * Pengesahan / penolakan kurikulum oleh Yayasan / Divisi Pendidikan / Super Admin.
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        abort_unless($user && $accessScope->hasGlobalScope($user), 403, 'Hanya Yayasan, Divisi Pendidikan, atau Super Admin yang berwenang mengesahkan kurikulum.');

        $kurikulum = \App\Models\MasterKurikulum::find($id);
        if (! $kurikulum) {
            return response()->json(['status' => 'error', 'message' => 'Data master kurikulum tidak ditemukan.'], 404);
        }

        $decision = $request->input('decision', 'approved');
        abort_unless(in_array($decision, ['approved', 'rejected', 'archived'], true), 422, 'Status pengesahan tidak valid.');

        $kurikulum->update([
            'approval_status' => $decision,
            'approved_by' => $decision === 'approved' ? $user->id : $kurikulum->approved_by,
            'approved_at' => $decision === 'approved' ? now() : $kurikulum->approved_at,
            'approval_notes' => $request->input('approval_notes'),
            'status' => $decision === 'approved' ? true : ($decision === 'archived' ? false : $kurikulum->status),
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $decision === 'approved' ? 'Kurikulum berhasil disahkan.' : 'Status pengesahan kurikulum diperbarui.',
            'data' => new MasterKurikulumResource($kurikulum->fresh(['unitPendidikan', 'tahunAjaran', 'semester', 'approver', 'subjects'])),
        ]);
    }

    /**
     * Buat versi revisi baru tanpa merusak riwayat kurikulum / nilai lama.
     */
    public function createNewVersion(Request $request, string $id): JsonResponse
    {
        $source = \App\Models\MasterKurikulum::with('subjects')->find($id);
        if (! $source) {
            return response()->json(['status' => 'error', 'message' => 'Data master kurikulum tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        if ($user && ! $accessScope->hasGlobalScope($user) && $source->unit_pendidikan_id) {
            $accessScope->assertEducationUnitAccess($user, (string) $source->unit_pendidikan_id);
        }

        $nextVersion = ((int) ($source->version ?? 1)) + 1;
        $baseKode = preg_replace('/-V\d+$/i', '', (string) $source->kode_kurikulum);
        $newKode = $baseKode . '-V' . $nextVersion;
        while (\App\Models\MasterKurikulum::where('kode_kurikulum', $newKode)->exists()) {
            $newKode .= '-' . strtoupper(\Illuminate\Support\Str::random(3));
        }

        $newKur = \Illuminate\Support\Facades\DB::transaction(function () use ($source, $nextVersion, $newKode, $user, $request) {
            $created = \App\Models\MasterKurikulum::create([
                'kode_kurikulum' => $newKode,
                'nama_kurikulum' => $source->nama_kurikulum . ' (v' . $nextVersion . ')',
                'jenis_kurikulum' => $source->jenis_kurikulum,
                'unit_pendidikan_id' => $source->unit_pendidikan_id,
                'jenjang' => $source->jenjang,
                'program_type' => $source->program_type ?? 'fullday',
                'version' => $nextVersion,
                'parent_kurikulum_id' => $source->id,
                'tahun_ajaran_id' => $request->input('tahun_ajaran_id', $source->tahun_ajaran_id),
                'semester_id' => $request->input('semester_id', $source->semester_id),
                'tanggal_mulai' => $request->input('tanggal_mulai', now()->toDateString()),
                'tanggal_selesai' => $source->tanggal_selesai,
                'status' => false,
                'approval_status' => 'draft',
                'deskripsi' => $source->deskripsi,
                'created_by' => $user?->id,
                'updated_by' => $user?->id,
            ]);

            return $created;
        });

        return response()->json([
            'status' => 'success',
            'message' => "Versi baru (v{$nextVersion}) berhasil dibuat sebagai draft tanpa mengubah riwayat lama.",
            'data' => new MasterKurikulumResource($newKur->load(['unitPendidikan', 'tahunAjaran', 'semester', 'approver', 'subjects'])),
        ], 201);
    }

    /**
     * Impor batch data kurikulum.
     */
    public function import(Request $request): JsonResponse
    {
        $rows = $request->input('data', []);
        if (! is_array($rows) || empty($rows)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payload data impor tidak boleh kosong.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = $request->user()?->id;
        $hasil = $this->service->prosesImport($rows, $userId);

        return response()->json([
            'status' => 'success',
            'message' => "Proses impor selesai. Berhasil: {$hasil['berhasil']}, Gagal: {$hasil['gagal']}.",
            'data' => $hasil,
        ]);
    }

    /**
     * Ekspor data master kurikulum.
     */
    public function export(Request $request)
    {
        $filters = $this->resolveUnitScopedFilters($request, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'jenis_kurikulum' => $request->query('jenis_kurikulum'),
            'jenjang' => $request->query('jenjang'),
            'program_type' => $request->query('program_type'),
            'approval_status' => $request->query('approval_status'),
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
        ]);

        $data = $this->service->eksporData($filters);

        $format = strtolower($request->query('format', 'json'));
        if (in_array($format, ['xlsx', 'xls', 'csv'])) {
            $excelFormat = match ($format) {
                'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
                'xls' => \Maatwebsite\Excel\Excel::XLS,
                'csv' => \Maatwebsite\Excel\Excel::CSV,
            };
            $headings = [
                'No',
                'Kode Kurikulum',
                'Nama Kurikulum',
                'Jenis Kurikulum',
                'Jenjang',
                'Unit Pendidikan',
                'Tahun Ajaran',
                'Semester',
                'Tanggal Mulai',
                'Tanggal Selesai',
                'Status',
                'Deskripsi',
                'Tanggal Dibuat',
            ];
            $rows = collect($data)->map(fn ($r) => array_values($r));
            $filename = 'data_master_kurikulum_' . date('Ymd_His') . '.' . $format;
            return Excel::download(new MasterArrayExport($rows, $headings), $filename, $excelFormat);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data ekspor master kurikulum berhasil dibuat.',
            'data' => $data,
        ]);
    }
}
