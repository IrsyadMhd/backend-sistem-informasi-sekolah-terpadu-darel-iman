<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\MutabaahCrudExport;
use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\MutabaahAnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;

class MutabaahAnalyticsController extends Controller
{
    public function __construct(
        private MutabaahAnalyticsService $service,
        private readonly AccessScopeService $accessScope
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'mutabaah.dashboard.view');
        $filters = $this->filters($request) + ['_user' => $request->user()];
        $cacheKey = 'mutabaah_dash_' . $request->user()->id . '_' . md5(json_encode($request->all()));

        $data = Cache::remember($cacheKey, 300, fn () => $this->service->dashboard($filters));

        return $this->ok('Dashboard berhasil dimuat.', $data);
    }

    public function recap(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'mutabaah.recap.view');
        $filters = $this->filters($request) + ['_user' => $request->user()];
        $cacheKey = 'mutabaah_recap_' . $request->user()->id . '_' . md5(json_encode($request->all()));

        $data = Cache::remember($cacheKey, 300, fn () => $this->service->recap($filters));

        return $this->ok('Rekap berhasil dimuat.', $data);
    }

    public function export(Request $request)
    {
        $this->authorizePermission($request, 'mutabaah.report.export');
        $filters = $this->filters($request) + ['_user' => $request->user()];
        $rows = $this->service->exportRows($filters);
        $columns = ['nama_siswa', 'nis', 'unit', 'kelas', 'baik', 'kurang', 'belum', 'na', 'progress', 'finalisasi', 'paraf_orang_tua'];
        $filename = 'rekap-mutabaah-'.now()->format('Ymd-His');
        if ($request->string('format')->toString() === 'pdf') {
            return Pdf::loadView('exports.mutabaah-crud', ['title' => 'Rekap Mutaba’ah', 'rows' => $rows, 'headings' => $columns])->setPaper('a4', 'landscape')->download($filename.'.pdf');
        }

        return Excel::download(new MutabaahCrudExport($rows, $columns), $filename.'.xlsx');
    }
    private function filters(Request $request): array
    {
        return $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'education_unit_id' => ['nullable', 'uuid'],
            'education_level' => ['nullable', 'string', 'max:30'],
            'academic_year_id' => ['nullable', 'uuid'],
            'semester_id' => ['nullable', 'uuid'],
            'kelas_id' => ['nullable', 'uuid'],
            'class_id' => ['nullable', 'uuid'],
            'rombel_id' => ['nullable', 'uuid'],
            'supervisor_assignment_id' => ['nullable', 'uuid'],
            'agenda_item_id' => ['nullable', 'uuid'],
            'signature_status' => ['nullable', 'in:signed,unsigned'],
            'evaluation_category' => ['nullable', 'in:target_met,needing_guidance,critical'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort' => ['nullable', 'in:s.full_name,c.name,progress,progress_today,progress_week,supervisor,today_status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        $user = $request->user();
        $hasRoleAccess = $this->accessScope->isStaffOrTeacher($user);

        abort_unless($hasRoleAccess || $user->can($permission), 403);
    }

    private function ok(string $message, mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []]);
    }
}
