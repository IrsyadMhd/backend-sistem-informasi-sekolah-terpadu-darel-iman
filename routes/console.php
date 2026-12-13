<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Auto-timeout sesi CBT yang melewati batas waktu pengerjaan.
Schedule::command('cbt:auto-timeout')->everyMinute();

// Auto-close sesi KBM yang belum ditutup pada sore hari dan akhir hari
Schedule::command('kbm:auto-close-sessions')->dailyAt('17:00');
Schedule::command('kbm:auto-close-sessions')->dailyAt('23:59');

// Sinkronisasi status top up saldo belanja yang masih MENUNGGU ke SIPDEI setiap 2 menit
Schedule::command('wallet:sync-pending-topups')->everyTwoMinutes()->withoutOverlapping();

// Sinkronisasi berkala snapshot tagihan & gate portal SIPDEI (dinamis via config/env)
Schedule::command('sipdei:sync-portal-gates')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('services.sipdei.portal_sync_enabled', true));

// Pantau tenggat jam kembali izin asrama (30 menit sebelum & saat melewati batas)
Schedule::command('dormitory:monitor-permit-deadlines')
    ->everyFiveMinutes()
    ->withoutOverlapping();
