<?php

namespace App\Console\Commands;

use App\Models\WalletTopup;
use App\Services\StudentWalletService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncPendingWalletTopupsCommand extends Command
{
    protected $signature = 'wallet:sync-pending-topups';

    protected $description = 'Sinkronisasi status top up saldo belanja siswa yang masih MENUNGGU ke API SIPDEI';

    public function handle(StudentWalletService $walletService): int
    {
        $pendingTopups = WalletTopup::query()
            ->with('student')
            ->where('status', 'MENUNGGU')
            ->whereNotNull('sipdei_topup_id')
            ->where('created_at', '>=', now()->subHours(26))
            ->orderBy('updated_at')
            ->limit(15)
            ->get();

        if ($pendingTopups->isEmpty()) {
            $this->info('Tidak ada top up MENUNGGU untuk disinkronkan.');
            return self::SUCCESS;
        }

        $synced = 0;
        $credited = 0;

        foreach ($pendingTopups as $topup) {
            if (! $topup->student) {
                continue;
            }

            try {
                $result = $walletService->checkTopupStatus($topup->student, $topup);
                $synced++;
                if (($result['data']['status'] ?? null) === 'SUKSES') {
                    $credited++;
                }
            } catch (\Throwable $e) {
                Log::warning('wallet:sync-pending-topups failed for topup', [
                    'topup_id' => $topup->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Sinkronisasi selesai: {$synced} dicek, {$credited} sukses dikreditkan.");
        return self::SUCCESS;
    }
}

