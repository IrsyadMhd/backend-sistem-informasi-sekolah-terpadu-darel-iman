<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DocumentIdentityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentIdentityController extends Controller
{
    public function __construct(
        protected DocumentIdentityService $identityService
    ) {}

    /**
     * GET /api/v1/document-identity?unit_id=...
     *
     * Returns fresh, database-driven letterhead & document identity
     * with authoritative role-based unit logo policy.
     */
    public function show(Request $request): JsonResponse
    {
        $unitId = $request->query('unit_id');
        $payload = $this->identityService->resolve(
            $request->user(),
            is_string($unitId) ? $unitId : null
        );

        return response()
            ->json(['data' => $payload])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}

