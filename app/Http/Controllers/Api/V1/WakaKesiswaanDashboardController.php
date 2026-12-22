<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WakaKesiswaanDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WakaKesiswaanDashboardController extends Controller
{
    protected WakaKesiswaanDashboardService $service;

    public function __construct(WakaKesiswaanDashboardService $service)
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

        $isAuthorized = $user->is_superadmin
            || $user->can('dashboard.waka-kesiswaan.view')
            || \App\Support\RoleName::userHasAny($user, [
                'super admin', 'admin', 'kepala sekolah', 'kepsek',
                'divisi pendidikan', 'kepala bidang pendidikan', 'divisi kesiswaan',
                'waka kesiswaan', 'wakil kesiswaan', 'wakil kepala sekolah',
            ]);
        abort_unless($isAuthorized, 403, 'Anda tidak memiliki izin Dashboard Waka Kesiswaan.');

        $data = $this->service->getDashboardOverview($user, $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Dashboard Waka Kesiswaan berhasil dimuat.',
            'data' => $data,
        ]);
    }
}
