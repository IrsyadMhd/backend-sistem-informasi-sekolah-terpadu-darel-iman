<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SuperAdminDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuperAdminDashboardController extends Controller
{
    protected SuperAdminDashboardService $service;

    public function __construct(SuperAdminDashboardService $service)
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

        $filters = [
            'academic_year_id' => $request->query('academic_year_id'),
            'semester_id' => $request->query('semester_id'),
            'unit_id' => $request->query('unit_id'),
            'status' => $request->query('status'),
            'period' => $request->query('period'),
        ];

        $cacheKey = 'super_admin_dash_' . $user->id . '_' . md5(json_encode($filters));
        $forceRefresh = $request->boolean('refresh') || $request->boolean('fresh') || app()->runningUnitTests();

        if ($forceRefresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            $data = $this->service->getDashboardOverview($filters);
        } else {
            $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 45, function () use ($filters) {
                return $this->service->getDashboardOverview($filters);
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Super Admin berhasil dimuat.',
            'data' => $data,
        ]);
    }
}
