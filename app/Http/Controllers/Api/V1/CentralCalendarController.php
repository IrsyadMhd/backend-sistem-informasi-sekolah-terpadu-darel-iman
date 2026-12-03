<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreAcademicCalendarEventRequest;
use App\Http\Requests\V1\StoreAcademicCalendarPeriodRequest;
use App\Http\Requests\V1\UpdateAcademicCalendarEventRequest;
use App\Http\Requests\V1\UpdateAcademicCalendarPeriodRequest;
use App\Http\Resources\V1\AcademicCalendarAuditLogResource;
use App\Http\Resources\V1\AcademicCalendarEventResource;
use App\Http\Resources\V1\AcademicCalendarPeriodResource;
use App\Services\CentralCalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CentralCalendarController extends Controller
{
    public function __construct(
        protected CentralCalendarService $service
    ) {}

    // =========================================================================
    // PERIODS
    // =========================================================================

    public function indexPeriods(Request $request): JsonResponse
    {
        $filters = $request->only([
            'academic_year_id', 'semester_id', 'scope', 'education_unit_id',
            'program_type', 'period_type', 'approval_status', 'search', 'dengan_sampah',
        ]);
        $result = $this->service->listPeriods($request->user(), $filters, (int) $request->query('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => AcademicCalendarPeriodResource::collection($result),
            'meta' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ]);
    }

    public function showPeriod(Request $request, string $id): JsonResponse
    {
        $period = $this->service->getPeriod($request->user(), $id);
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['status' => 'success', 'data' => new AcademicCalendarPeriodResource($period)]);
    }

    public function storePeriod(StoreAcademicCalendarPeriodRequest $request): JsonResponse
    {
        $period = $this->service->createPeriod($request->user(), $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender berhasil disimpan.',
            'data' => new AcademicCalendarPeriodResource($period),
        ], Response::HTTP_CREATED);
    }

    public function updatePeriod(UpdateAcademicCalendarPeriodRequest $request, string $id): JsonResponse
    {
        $period = $this->service->updatePeriod($request->user(), $id, $request->validated());
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender berhasil diperbarui.',
            'data' => new AcademicCalendarPeriodResource($period),
        ]);
    }

    public function submitPeriod(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $period = $this->service->submitPeriod($request->user(), $id, $validated['reason'] ?? null);
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender berhasil diajukan untuk persetujuan Yayasan.',
            'data' => new AcademicCalendarPeriodResource($period),
        ]);
    }

    public function approvePeriod(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $period = $this->service->approvePeriod($request->user(), $id, $validated['reason'] ?? null);
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender berhasil disetujui.',
            'data' => new AcademicCalendarPeriodResource($period),
        ]);
    }

    public function rejectPeriod(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $period = $this->service->rejectPeriod($request->user(), $id, $validated['reason']);
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender ditolak.',
            'data' => new AcademicCalendarPeriodResource($period),
        ]);
    }

    public function archivePeriod(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $period = $this->service->archivePeriod($request->user(), $id, $validated['reason'] ?? null);
        if (! $period) {
            return response()->json(['status' => 'error', 'message' => 'Periode kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Periode kalender berhasil diarsipkan.',
        ]);
    }

    // =========================================================================
    // EVENTS
    // =========================================================================

    public function indexEvents(Request $request): JsonResponse
    {
        $filters = $request->only([
            'academic_year_id', 'semester_id', 'period_id', 'scope', 'education_unit_id',
            'program_type', 'event_kind', 'approval_status', 'start_date', 'end_date',
            'search', 'dengan_sampah',
        ]);
        $result = $this->service->listEvents($request->user(), $filters, (int) $request->query('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => AcademicCalendarEventResource::collection($result),
            'meta' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ]);
    }

    public function showEvent(Request $request, string $id): JsonResponse
    {
        $event = $this->service->getEvent($request->user(), $id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['status' => 'success', 'data' => new AcademicCalendarEventResource($event)]);
    }

    public function storeEvent(StoreAcademicCalendarEventRequest $request): JsonResponse
    {
        $event = $this->service->createEvent($request->user(), $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender berhasil disimpan.',
            'data' => new AcademicCalendarEventResource($event),
        ], Response::HTTP_CREATED);
    }

    public function updateEvent(UpdateAcademicCalendarEventRequest $request, string $id): JsonResponse
    {
        $event = $this->service->updateEvent($request->user(), $id, $request->validated());
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender berhasil diperbarui.',
            'data' => new AcademicCalendarEventResource($event),
        ]);
    }

    public function submitEvent(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $event = $this->service->submitEvent($request->user(), $id, $validated['reason'] ?? null);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender berhasil diajukan untuk persetujuan Yayasan.',
            'data' => new AcademicCalendarEventResource($event),
        ]);
    }

    public function approveEvent(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $event = $this->service->approveEvent($request->user(), $id, $validated['reason'] ?? null);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender berhasil disetujui.',
            'data' => new AcademicCalendarEventResource($event),
        ]);
    }

    public function rejectEvent(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $event = $this->service->rejectEvent($request->user(), $id, $validated['reason']);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender ditolak.',
            'data' => new AcademicCalendarEventResource($event),
        ]);
    }

    public function archiveEvent(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $event = $this->service->archiveEvent($request->user(), $id, $validated['reason'] ?? null);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Agenda kalender tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Agenda kalender berhasil diarsipkan.',
        ]);
    }

    // =========================================================================
    // AUDIT LOGS (READ-ONLY)
    // =========================================================================

    public function indexAuditLogs(Request $request): JsonResponse
    {
        $filters = $request->only(['entity_type', 'entity_id', 'academic_year_id', 'education_unit_id', 'action']);
        $result = $this->service->listAuditLogs($request->user(), $filters, (int) $request->query('per_page', 25));

        return response()->json([
            'status' => 'success',
            'data' => AcademicCalendarAuditLogResource::collection($result),
            'meta' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ]);
    }
}

