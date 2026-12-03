<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SimpanSemesterRequest;
use App\Http\Requests\V1\UbahSemesterRequest;
use App\Http\Resources\V1\SemesterResource;
use App\Services\SemesterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SemesterController extends Controller
{
    public function __construct(
        protected SemesterService $service
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = [
            'search' => $request->query('search'),
            'academic_year_id' => $request->query('academic_year_id'),
            'sequence' => $request->query('sequence'),
            'status' => $request->query('status'),
            'dengan_sampah' => $request->query('dengan_sampah'),
        ];

        $perPage = (int) $request->query('per_page', 15);
        $orderBy = (string) $request->query('order_by', 'start_date');
        $orderDir = (string) $request->query('order_dir', 'desc');

        $result = $this->service->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar data semester berhasil dimuat.',
            'data' => SemesterResource::collection($result),
            'meta' => [
                'current_page' => $result->currentPage(),
                'from' => $result->firstItem(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'to' => $result->lastItem(),
                'total' => $result->total(),
            ],
            'statistik' => $this->service->dapatkanStatistik($request->query('academic_year_id')),
        ]);
    }

    public function dropdown(Request $request): JsonResponse
    {
        $data = $this->service->dapatkanDropdown($request->query('academic_year_id'));

        return response()->json([
            'status' => 'success',
            'message' => 'Data opsi dropdown semester berhasil dimuat.',
            'data' => $data,
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->dapatkanStatistik($request->query('academic_year_id')),
        ]);
    }

    public function store(SimpanSemesterRequest $request): JsonResponse
    {
        $item = $this->service->simpan($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Data semester berhasil ditambahkan.',
            'data' => new SemesterResource($item),
        ], Response::HTTP_CREATED);
    }

    public function show(string $id): JsonResponse
    {
        $item = $this->service->dapatkanBerdasarkanId($id);
        if (! $item) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data semester tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail data semester berhasil dimuat.',
            'data' => new SemesterResource($item),
        ]);
    }

    public function update(UbahSemesterRequest $request, string $id): JsonResponse
    {
        $item = $this->service->ubah($id, $request->validated());
        if (! $item) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data semester tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data semester berhasil diperbarui.',
            'data' => new SemesterResource($item),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $success = $this->service->hapus($id);
        if (! $success) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengarsipkan data semester.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data semester berhasil diarsipkan.',
        ]);
    }

    public function restore(string $id): JsonResponse
    {
        $success = $this->service->pulihkan($id);
        if (! $success) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan data semester.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data semester berhasil dipulihkan.',
        ]);
    }

    public function setAktif(string $id): JsonResponse
    {
        $item = $this->service->setAktif($id);
        if (! $item) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data semester tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Semester berhasil diaktifkan sebagai periode berjalan.',
            'data' => new SemesterResource($item),
        ]);
    }
}

