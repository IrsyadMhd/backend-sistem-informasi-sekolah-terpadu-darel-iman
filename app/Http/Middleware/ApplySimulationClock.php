<?php

namespace App\Http\Middleware;

use App\Services\Simulation\SimulationClockService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menerapkan Accelerated Simulation Clock pada setiap HTTP request di environment `simulation`.
 */
class ApplySimulationClock
{
    public function __construct(private readonly SimulationClockService $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->clock->isSimulationEnv()) {
            return $next($request);
        }

        if (! $this->clock->isEnabled()) {
            $response = $next($request);
            $response->headers->set('X-Simulation-Clock', 'off');
            return $response;
        }

        $status = $this->clock->status();
        $this->clock->applyToCarbon();
        try {
            $response = $next($request);
            $response->headers->set('X-Simulation-Clock', $status['sim_now']);
            $response->headers->set('X-Simulation-Clock-Speed', (string) $status['speed']);
            $response->headers->set('X-Simulation-Clock-Paused', $status['paused'] ? '1' : '0');
            return $response;
        } finally {
            $this->clock->clearFromCarbon();
        }
    }
}

