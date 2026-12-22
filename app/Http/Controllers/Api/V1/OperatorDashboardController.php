<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\OperatorDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorDashboardController extends Controller
{
    protected OperatorDashboardService $service;

    public function __construct(OperatorDashboardService $service)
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
            'message' => 'Dashboard Operator Sekolah berhasil dimuat.',
            'data' => $data,
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk membuka halaman ini.',
            ], 401);
        }

        $result = $this->service->getUnitUsers($user, $request->all());

        return response()->json([
            'success' => true,
            'data' => $result['paginator'],
            'summary' => $result['summary'],
        ]);
    }
}
