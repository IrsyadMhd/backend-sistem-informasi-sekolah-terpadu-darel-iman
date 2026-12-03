<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MutabaahDailyRequest;
use App\Services\MutabaahDailyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MutabaahDailyController extends Controller
{
    public function __construct(private MutabaahDailyService $service) {}

    public function context(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        $data = $request->validate(['date' => ['required', 'date'], 'unit_id' => ['nullable', 'uuid'], 'kelas_id' => ['nullable', 'uuid'], 'rombel_id' => ['nullable', 'uuid'], 'supervisor_assignment_id' => ['nullable', 'uuid']]);

        return $this->ok('Konteks input berhasil dimuat.', $this->service->context($request->user(), $data));
    }

    public function students(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        $data = $request->validate(['date' => ['required', 'date'], 'supervisor_assignment_id' => ['required', 'uuid'], 'search' => ['nullable', 'string', 'max:100']]);

        return $this->ok('Daftar siswa berhasil dimuat.', $this->service->students($request->user(), $data));
    }

    public function show(Request $request, string $studentId): JsonResponse
    {
        $this->authorizeView($request);
        $data = $request->validate(['date' => ['required', 'date'], 'supervisor_assignment_id' => ['required', 'uuid']]);

        return $this->ok('Detail siswa berhasil dimuat.', $this->service->detail($request->user(), $studentId, $data));
    }

    public function saveCell(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Perubahan tersimpan.', $this->service->saveCell($request->user(), $request->validated(), $request));
    }

    public function bulkSave(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Input massal tersimpan.', ['updated' => $this->service->bulkSave($request->user(), $request->validated(), $request)]);
    }

    public function copyPreviousDay(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Data hari sebelumnya berhasil disalin.', ['copied' => $this->service->copyPrevious($request->user(), $request->validated(), $request)]);
    }

    public function finalizeStudent(MutabaahDailyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['student_ids'] = [$data['student_id']];

        return $this->ok('Data siswa berhasil difinalisasi.', ['finalized' => $this->service->finalize($request->user(), $data)]);
    }

    public function finalizeBulk(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Finalisasi massal berhasil.', ['finalized' => $this->service->finalize($request->user(), $request->validated())]);
    }

    public function verifyHome(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Amalan rumah berhasil diverifikasi.', ['verified_count' => $this->service->verifyHomeItems($request->user(), $request->validated())]);
    }

    public function reopen(MutabaahDailyRequest $request): JsonResponse
    {
        return $this->ok('Data berhasil dibuka kembali.', $this->service->reopen($request->user(), $request->validated(), $request));
    }

    public function studentSheet(Request $request, string $studentId): JsonResponse
    {
        $this->authorizeView($request);
        $data = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        return $this->ok('Lembar mutabaah santri berhasil dimuat.', $this->service->studentSheet($request->user(), $studentId, $data['date_from'], $data['date_to']));
    }

    public function saveStudentSheet(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(
            $u->hasRole('Super Admin')
            || $u->can('mutabaah.daily.input')
            || $u->can('teacher.mutabaah.update')
            || $u->can('tahfizh.mutabaah_yaumiyah'),
            403
        );
        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'cells' => ['required', 'array', 'min:1'],
            'cells.*.activity_date' => ['required', 'date'],
            'cells.*.template_item_id' => ['required', 'uuid', 'exists:mutabaah_template_items,id'],
            'cells.*.status_value' => ['nullable', 'in:good,less,not_done,na'],
        ]);

        return $this->ok('Lembar mutabaah santri berhasil disimpan.', $this->service->saveStudentSheet($u, $data));
    }

    public function classSheet(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        $data = $request->validate([
            'education_unit_id' => ['required', 'uuid', 'exists:education_units,id'],
            'kelas_id' => ['required', 'uuid'],
            'activity_date' => ['required', 'date'],
        ]);

        return $this->ok(
            'Lembar mutabaah kelas berhasil dimuat.',
            $this->service->classSheet($request->user(), $data['education_unit_id'], $data['kelas_id'], $data['activity_date'])
        );
    }

    public function saveClassSheet(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(
            $u->hasRole('Super Admin')
            || $u->can('mutabaah.daily.input')
            || $u->can('teacher.mutabaah.update')
            || $u->can('tahfizh.mutabaah_yaumiyah'),
            403
        );
        $data = $request->validate([
            'education_unit_id' => ['required', 'uuid', 'exists:education_units,id'],
            'activity_date' => ['required', 'date'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'uuid', 'exists:students,id'],
            'entries.*.template_item_id' => ['required', 'uuid', 'exists:mutabaah_template_items,id'],
            'entries.*.status_value' => ['required', 'in:good,less,not_done,na'],
        ]);

        return $this->ok('Data mutabaah kelas berhasil disimpan.', $this->service->saveClassSheet($u, $data));
    }

    public function quickAddAgenda(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(
            $u->hasRole('Super Admin')
            || $u->can('mutabaah.agenda.create')
            || $u->can('mutabaah.daily.input')
            || $u->can('teacher.mutabaah.update')
            || $u->can('tahfizh.mutabaah_yaumiyah'),
            403
        );
        $data = $request->validate([
            'category_id' => ['required', 'uuid', 'exists:mutabaah_categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:60'],
            'scope' => ['nullable', 'in:home,school,boarding'],
            'unit_id' => ['nullable', 'uuid', 'exists:education_units,id'],
            'student_id' => ['nullable', 'uuid', 'exists:students,id'],
        ]);

        return $this->ok('Item agenda berhasil ditambahkan.', $this->service->quickAddAgenda($u, $data));
    }

    private function ok(string $message, mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []]);
    }

    private function authorizeView(Request $request): void
    {
        $u = $request->user();
        abort_unless(
            $u->hasRole('Super Admin')
            || $u->can('mutabaah.daily.view')
            || $u->can('teacher.mutabaah.view')
            || $u->can('tahfizh.mutabaah_yaumiyah'),
            403
        );
    }
}
