<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\IndexRequest;
use App\Models\SchoolClass;
use App\Repositories\Contracts\ClassRepositoryInterface;
use App\Services\AccessScopeService;
use Illuminate\Http\JsonResponse;

class ClassController extends Controller
{
    public function __construct(
        private readonly ClassRepositoryInterface $classRepository,
        private readonly AccessScopeService $accessScope
    ) {}

    public function index(IndexRequest $request): JsonResponse
    {
        $user = $request->user();
        $search = (string) $request->validated('search', '');
        $perPage = (int) $request->validated('per_page', 15);

        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $allowedClassIds = $this->accessScope->accessibleRombels($user)->pluck('id')->all();
            $data = SchoolClass::query()
                ->whereIn('id', $allowedClassIds)
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($subQuery) use ($search) {
                        $subQuery
                            ->where('name', 'ilike', "%{$search}%")
                            ->orWhere('level', 'ilike', "%{$search}%");
                    });
                })
                ->orderBy('level')
                ->orderBy('name')
                ->paginate($perPage);

            return response()->json($data);
        }

        $data = $this->classRepository->paginate(
            search: $search,
            perPage: $perPage
        );

        return response()->json($data);
    }
}
