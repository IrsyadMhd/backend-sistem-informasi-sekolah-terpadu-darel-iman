<?php

namespace App\Console\Commands;

use App\Services\Simulation\SimulationClockService;
use Illuminate\Console\Command;

class SimulationClockCommand extends Command
{
    protected $signature = 'simulation:clock
        {action=status : status|start|pause|resume|speed|jump|reset}
        {--start= : Waktu awal simulasi (ISO8601 / Y-m-d H:i:s)}
        {--speed=1 : Kecepatan clock (mis. 1, 60, 1440)}
        {--to= : Waktu tujuan untuk action jump}';

    protected $description = 'Kontrol Accelerated Simulation Clock pada environment simulation';

    public function handle(SimulationClockService $clock): int
    {
        if (! $clock->isSimulationEnv()) {
            $this->error('Perintah ini hanya diizinkan pada environment simulation (--env=simulation).');
            return self::FAILURE;
        }

        $action = $this->argument('action');
        $result = match ($action) {
            'status' => $clock->status(),
            'start' => $clock->start($this->option('start'), (float) $this->option('speed')),
            'pause' => $clock->pause(),
            'resume' => $clock->resume(),
            'speed' => $clock->setSpeed((float) $this->option('speed')),
            'jump' => $clock->jumpTo((string) ($this->option('to') ?: now()->toIso8601String())),
            'reset' => $clock->reset(),
            default => null,
        };

        if ($result === null) {
            $this->error("Aksi tidak dikenal: {$action}");
            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }
}

