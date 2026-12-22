<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\GuruBkDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuruBkDashboardController extends Controller
{
    protected GuruBkDashboardService $service;

    public function __construct(GuruBkDashboardService $service)
    {
        $this->service = $service;
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk membuka halaman ini.',
            ], 401);
        }

        $data = $this->service->getDashboardOverview($user, $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Guru BK berhasil dimuat.',
            'data' => $data,
        ]);
    }
}
