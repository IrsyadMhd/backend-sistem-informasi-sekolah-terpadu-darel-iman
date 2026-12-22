<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WaliKelasDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaliKelasDashboardController extends Controller
{
    protected WaliKelasDashboardService $service;

    public function __construct(WaliKelasDashboardService $service)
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

        $data = $this->service->getDashboardData($user, $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Wali Kelas berhasil dimuat.',
            'data' => $data,
        ]);
    }
}
