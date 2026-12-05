<?php

namespace App\Support;

use App\Events\SchoolRealtimeUpdated;
use Illuminate\Support\Facades\Log;

class RealtimeBroadcaster
{
    /**
     * @param  array<int, string>  $channels
     * @param  array<string, mixed>  $payload
     */
    public static function dispatch(array $channels, string $module, array $payload = []): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        $cleanChannels = array_values(array_unique(array_filter($channels)));
        if (empty($cleanChannels)) {
            return;
        }

        try {
            broadcast(new SchoolRealtimeUpdated($cleanChannels, $module, $payload));
        } catch (\Throwable $e) {
            // Non-blocking: kegagalan WebSocket tidak boleh menggagalkan proses utama API.
            Log::debug('Realtime broadcast skipped/failed: '.$e->getMessage(), [
                'module' => $module,
                'channels' => $cleanChannels,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function student(string $studentId, string $module, ?string $unitId = null, array $payload = []): void
    {
        $channels = ["student.{$studentId}"];
        if ($unitId) {
            $channels[] = "unit.{$unitId}";
        }
        self::dispatch($channels, $module, array_merge(['student_id' => $studentId], $payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function unit(string $unitId, string $module, array $payload = []): void
    {
        self::dispatch(["unit.{$unitId}"], $module, array_merge(['unit_id' => $unitId], $payload));
    }
}

