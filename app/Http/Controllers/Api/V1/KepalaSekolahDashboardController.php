<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\KepalaSekolahDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KepalaSekolahDashboardController extends Controller
{
    protected KepalaSekolahDashboardService $service;

    public function __construct(KepalaSekolahDashboardService $service)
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

        $cacheKey = 'kepsek_dashboard_' . $user->id . '_' . md5(json_encode($request->all()));
        if (app()->runningUnitTests()) {
            $data = $this->service->getDashboardData($user, $request->all());
        } else {
            $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 60, function () use ($user, $request) {
                return $this->service->getDashboardData($user, $request->all());
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Kepala Sekolah berhasil dimuat.',
            'data' => $data,
        ]);
    }
}
