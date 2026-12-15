<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MutabaahPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MutabaahPortalController extends Controller
{
    public function __construct(private MutabaahPortalService $service) {}

    public function children(Request $request): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view', 'mutabaah.parent.monitor', 'mutabaah.dashboard.view', 'mutabaah.report.view');
        $filters = $request->only(['unit_id', 'class_id', 'search']);

        return $this->ok('Daftar anak berhasil dimuat.', $this->service->children($request->user(), $filters));
    }

    public function parentOverview(Request $request, string $studentId): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view', 'mutabaah.parent.monitor', 'mutabaah.dashboard.view', 'mutabaah.report.view');
        $data = $request->validate(['date' => ['nullable', 'date']]);

        return $this->ok('Mutaba’ah anak berhasil dimuat.', $this->service->overview($this->service->parentStudent($request->user(), $studentId), $data));
    }

    public function parentHistory(Request $request, string $studentId): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view', 'mutabaah.parent.monitor', 'mutabaah.dashboard.view', 'mutabaah.report.view');
        $data = $this->historyFilters($request);

        return $this->ok('Riwayat anak berhasil dimuat.', $this->service->history($this->service->parentStudent($request->user(), $studentId), $data));
    }

    public function signature(Request $request, string $dailyHeaderId): JsonResponse
    {
        $this->allow($request, 'mutabaah.parent.sign');
        $data = $request->validate(['signature_status' => ['required', Rule::in(['approved', 'clarification_requested', 'unable_to_verify'])], 'comment' => ['nullable', 'string', 'max:1000'], 'pin' => ['nullable', 'string', 'max:20'], 'device_info' => ['nullable', 'array'], 'device_info.platform' => ['nullable', 'string', 'max:100'], 'device_info.app' => ['nullable', 'string', 'max:100']]);

        return $this->ok('Paraf orang tua berhasil disimpan.', $this->service->sign($request->user(), $dailyHeaderId, $data, $request));
    }

    public function studentOverview(Request $request): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view');
        $data = $request->validate(['date' => ['nullable', 'date']]);

        return $this->ok('Mutaba’ah siswa berhasil dimuat.', $this->service->overview($this->service->ownStudent($request->user()), $data));
    }

    public function studentHistory(Request $request): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view');

        return $this->ok('Riwayat siswa berhasil dimuat.', $this->service->history($this->service->ownStudent($request->user()), $this->historyFilters($request)));
    }

    public function reportPreview(Request $request, string $studentId): JsonResponse
    {
        $this->allow($request, 'mutabaah.daily.view', 'mutabaah.parent.monitor');
        $student = $this->service->parentStudent($request->user(), $studentId);
        $data = $this->service->buildWeeklyPdfData(
            $student,
            $request->query('date'),
            (string) $request->query('range', 'pekanan'),
            $request->query('date_from'),
            $request->query('date_to'),
            (string) $request->query('scope', 'all')
        );

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function exportWeeklyPdf(Request $request, string $studentId)
    {
        $this->allow($request, 'mutabaah.daily.view', 'mutabaah.parent.monitor');
        $student = $this->service->parentStudent($request->user(), $studentId);
        $range = (string) $request->query('range', 'pekanan');
        $data = $this->service->buildWeeklyPdfData(
            $student,
            $request->query('date'),
            $range,
            $request->query('date_from'),
            $request->query('date_to'),
            (string) $request->query('scope', 'all')
        );
        $filename = "mutabaah-{$range}-" . \Illuminate\Support\Str::slug($student->full_name) . '-' . now()->format('Ymd') . '.pdf';

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.mutabaah-weekly-report', $data)
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }

    public function exportOwnWeeklyPdf(Request $request)
    {
        $this->allow($request, 'mutabaah.daily.view');
        $student = $this->service->ownStudent($request->user());
        $range = (string) $request->query('range', 'pekanan');
        $data = $this->service->buildWeeklyPdfData(
            $student,
            $request->query('date'),
            $range,
            $request->query('date_from'),
            $request->query('date_to'),
            (string) $request->query('scope', 'all')
        );
        $filename = "mutabaah-{$range}-" . \Illuminate\Support\Str::slug($student->full_name) . '-' . now()->format('Ymd') . '.pdf';

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.mutabaah-weekly-report', $data)
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }

    public function exportPortalWeeklyPdf(Request $request)
    {
        $this->allow($request, 'mutabaah.daily.view');
        $studentId = $request->query('student_id') ?: $request->query('child_id');
        if ($studentId) {
            $student = $this->service->parentStudent($request->user(), $studentId);
        } else {
            $student = $this->service->ownStudent($request->user());
        }
        $range = (string) $request->query('range', 'pekanan');
        $data = $this->service->buildWeeklyPdfData(
            $student,
            $request->query('date'),
            $range,
            $request->query('date_from'),
            $request->query('date_to'),
            (string) $request->query('scope', 'all')
        );
        $filename = "mutabaah-{$range}-" . \Illuminate\Support\Str::slug($student->full_name) . '-' . now()->format('Ymd') . '.pdf';

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.mutabaah-weekly-report', $data)
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }


    private function historyFilters(Request $request): array
    {
        return $request->validate(['from' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:from'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:60']]);
    }

    private function ok(string $message, mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []]);
    }

    private function allow(Request $request, string ...$permissions): void
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if ($user->hasRole('Super Admin') || $user->hasRole('super_admin') || $user->hasRole('Superadmin')) {
            return;
        }

        foreach ($permissions as $permission) {
            try {
                if ($user->can($permission)) {
                    return;
                }
            } catch (\Throwable) {
            }
        }

        abort(403);
    }
}

