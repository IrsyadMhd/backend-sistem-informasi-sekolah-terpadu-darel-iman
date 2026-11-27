<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Simulation\SimulationClockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimulationClockController extends Controller
{
    public function __construct(private readonly SimulationClockService $clock) {}

    public function status(): JsonResponse
    {
        if (! $this->clock->isSimulationEnv()) {
            abort(404);
        }

        return response()->json(['success' => true, 'data' => $this->clock->status()]);
    }

    public function control(Request $request): JsonResponse
    {
        if (! $this->clock->isSimulationEnv()) {
            abort(404);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:start,pause,resume,set_speed,jump_to,reset'],
            'sim_start' => ['nullable', 'date'],
            'speed' => ['nullable', 'numeric', 'min:0.1', 'max:10080'],
            'target_time' => ['nullable', 'date'],
        ]);

        $data = match ($validated['action']) {
            'start' => $this->clock->start($validated['sim_start'] ?? null, (float) ($validated['speed'] ?? 1.0)),
            'pause' => $this->clock->pause(),
            'resume' => $this->clock->resume(),
            'set_speed' => $this->clock->setSpeed((float) ($validated['speed'] ?? 1.0)),
            'jump_to' => $this->clock->jumpTo((string) ($validated['target_time'] ?? now()->toIso8601String())),
            'reset' => $this->clock->reset(),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }
}

