<?php

namespace App\Services\Simulation;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Accelerated Simulation Clock untuk environment `simulation`.
 * Menyimpan state pada storage/app/simulation/clock_state.json tanpa mengubah jam OS.
 */
class SimulationClockService
{
    private string $statePath;

    public function __construct(?string $statePath = null)
    {
        $this->statePath = $statePath ?: storage_path('app/simulation/clock_state.json');
    }

    public function isSimulationEnv(): bool
    {
        return app()->environment('simulation');
    }

    public function isEnabled(): bool
    {
        if (! $this->isSimulationEnv()) {
            return false;
        }
        $state = $this->readState();
        return (bool) ($state['enabled'] ?? false);
    }

    public function realNow(): CarbonImmutable
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        return CarbonImmutable::createFromTimestamp(microtime(true), $tz);
    }

    public function now(): CarbonImmutable
    {
        $real = $this->realNow();
        if (! $this->isSimulationEnv()) {
            return $real;
        }

        $state = $this->readState();
        if (! ($state['enabled'] ?? false)) {
            return $real;
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        if (! empty($state['paused']) && ! empty($state['paused_sim_at'])) {
            return CarbonImmutable::parse($state['paused_sim_at'], $tz);
        }

        $baseReal = CarbonImmutable::parse($state['base_real_at'] ?? $real->toIso8601String(), $tz);
        $baseSim = CarbonImmutable::parse($state['base_sim_at'] ?? $real->toIso8601String(), $tz);
        $speed = max(0.1, (float) ($state['speed'] ?? 1.0));

        $elapsedRealMs = max(0, $baseReal->diffInMilliseconds($real, false));
        $simAdvanceMs = (int) round($elapsedRealMs * $speed);

        return $baseSim->addMilliseconds($simAdvanceMs);
    }

    public function applyToCarbon(): void
    {
        if ($this->isEnabled()) {
            $simNow = $this->now();
            Carbon::setTestNow($simNow);
            CarbonImmutable::setTestNow($simNow);
        }
    }

    public function clearFromCarbon(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function status(): array
    {
        $state = $this->readState();
        $real = $this->realNow();
        $sim = $this->now();

        return [
            'environment' => app()->environment(),
            'enabled' => $this->isEnabled(),
            'paused' => (bool) ($state['paused'] ?? false),
            'speed' => (float) ($state['speed'] ?? 1.0),
            'real_now' => $real->toIso8601String(),
            'sim_now' => $sim->toIso8601String(),
            'sim_date' => $sim->toDateString(),
            'sim_time' => $sim->format('H:i:s'),
            'updated_at' => $state['updated_at'] ?? null,
        ];
    }

    public function start(?string $simStart = null, float $speed = 1.0): array
    {
        $this->assertSimulationEnv();
        $real = $this->realNow();
        $tz = config('app.timezone', 'Asia/Jakarta');
        $baseSim = $simStart ? CarbonImmutable::parse($simStart, $tz) : $real;

        $this->writeState([
            'enabled' => true,
            'paused' => false,
            'speed' => max(0.1, $speed),
            'base_real_at' => $real->toIso8601String(),
            'base_sim_at' => $baseSim->toIso8601String(),
            'paused_sim_at' => null,
            'updated_at' => $real->toIso8601String(),
        ]);

        return $this->status();
    }

    public function pause(): array
    {
        $this->assertSimulationEnv();
        $state = $this->readState();
        if (! ($state['enabled'] ?? false)) {
            return $this->status();
        }
        $currentSim = $this->now();
        $real = $this->realNow();

        $state['paused'] = true;
        $state['paused_sim_at'] = $currentSim->toIso8601String();
        $state['base_sim_at'] = $currentSim->toIso8601String();
        $state['base_real_at'] = $real->toIso8601String();
        $state['updated_at'] = $real->toIso8601String();
        $this->writeState($state);

        return $this->status();
    }

    public function resume(): array
    {
        $this->assertSimulationEnv();
        $state = $this->readState();
        if (! ($state['enabled'] ?? false)) {
            return $this->status();
        }
        $real = $this->realNow();
        $resumeSim = ! empty($state['paused_sim_at'])
            ? CarbonImmutable::parse($state['paused_sim_at'], config('app.timezone', 'Asia/Jakarta'))
            : $this->now();

        $state['paused'] = false;
        $state['paused_sim_at'] = null;
        $state['base_real_at'] = $real->toIso8601String();
        $state['base_sim_at'] = $resumeSim->toIso8601String();
        $state['updated_at'] = $real->toIso8601String();
        $this->writeState($state);

        return $this->status();
    }

    public function setSpeed(float $speed): array
    {
        $this->assertSimulationEnv();
        $state = $this->readState();
        if (! ($state['enabled'] ?? false)) {
            return $this->start(null, $speed);
        }
        $currentSim = $this->now();
        $real = $this->realNow();

        $state['speed'] = max(0.1, $speed);
        $state['base_real_at'] = $real->toIso8601String();
        $state['base_sim_at'] = $currentSim->toIso8601String();
        if (! empty($state['paused'])) {
            $state['paused_sim_at'] = $currentSim->toIso8601String();
        }
        $state['updated_at'] = $real->toIso8601String();
        $this->writeState($state);

        return $this->status();
    }

    public function jumpTo(string $targetTime): array
    {
        $this->assertSimulationEnv();
        $state = $this->readState();
        $real = $this->realNow();
        $tz = config('app.timezone', 'Asia/Jakarta');
        $target = CarbonImmutable::parse($targetTime, $tz);

        $state['enabled'] = true;
        $state['base_real_at'] = $real->toIso8601String();
        $state['base_sim_at'] = $target->toIso8601String();
        $state['paused_sim_at'] = ! empty($state['paused']) ? $target->toIso8601String() : null;
        $state['speed'] = (float) ($state['speed'] ?? 1.0);
        $state['updated_at'] = $real->toIso8601String();
        $this->writeState($state);

        return $this->status();
    }

    public function reset(): array
    {
        $this->assertSimulationEnv();
        $real = $this->realNow();
        $this->writeState([
            'enabled' => false,
            'paused' => false,
            'speed' => 1.0,
            'base_real_at' => null,
            'base_sim_at' => null,
            'paused_sim_at' => null,
            'updated_at' => $real->toIso8601String(),
        ]);

        return $this->status();
    }

    private function assertSimulationEnv(): void
    {
        if (! $this->isSimulationEnv()) {
            throw new RuntimeException('SimulationClockService hanya diizinkan pada environment simulation.');
        }
    }

    private function readState(): array
    {
        if (! File::exists($this->statePath)) {
            return ['enabled' => false, 'paused' => false, 'speed' => 1.0];
        }
        $decoded = json_decode((string) File::get($this->statePath), true);
        return is_array($decoded) ? $decoded : ['enabled' => false, 'paused' => false, 'speed' => 1.0];
    }

    private function writeState(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->statePath));
        File::put($this->statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
