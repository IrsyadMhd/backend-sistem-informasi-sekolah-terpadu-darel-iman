<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DivisiPendidikanDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DivisiPendidikanDashboardController extends Controller
{
    protected DivisiPendidikanDashboardService $service;

    public function __construct(DivisiPendidikanDashboardService $service)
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

        $params = $request->except(['refresh', 'fresh', '_t']);
        $cacheKey = 'divisi_pendidikan_dash_' . $user->id . '_' . md5(json_encode($params));
        $forceRefresh = $request->boolean('refresh') || $request->boolean('fresh') || app()->runningUnitTests();

        if ($forceRefresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            $data = $this->service->getDashboardOverview($user, $request->all());
        } else {
            $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 45, function () use ($user, $request) {
                return $this->service->getDashboardOverview($user, $request->all());
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Divisi Pendidikan berhasil dimuat.',
            'data' => $data,
        ]);
    }

    public function kpiDetail(Request $request, string $type): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk membuka halaman ini.',
            ], 401);
        }

        $data = $this->service->getKpiDetail($user, $type, $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Detail KPI Divisi Pendidikan berhasil dimuat.',
            'data' => $data,
        ]);
    }
}

