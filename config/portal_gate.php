<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Child Portal Payment Gate Policy Configuration
    |--------------------------------------------------------------------------
    | Kebijakan resmi sekolah terkait penguncian menu operasional anak
    | berdasarkan validasi NIS SIPDEI dan status SPP bulan berjalan.
    | Dapat dikonfigurasi via env tanpa mengubah kode sumber.
    */
    'enabled' => (bool) env('PORTAL_PAYMENT_GATE_ENABLED', true),
    'timezone' => env('PORTAL_PAYMENT_GATE_TIMEZONE', 'Asia/Jakarta'),

    // Kebijakan per kondisi pembayaran & NIS SIPDEI
    'lock_on_unpaid' => (bool) env('PORTAL_GATE_LOCK_ON_UNPAID', true),
    'lock_on_previous_unpaid' => (bool) env('PORTAL_GATE_LOCK_ON_PREVIOUS_UNPAID', true),
    'lock_on_partial' => (bool) env('PORTAL_GATE_LOCK_ON_PARTIAL', true),
    'lock_on_nis_not_found' => (bool) env('PORTAL_GATE_LOCK_ON_NIS_NOT_FOUND', true),
    'lock_on_ambiguous_nis' => (bool) env('PORTAL_GATE_LOCK_ON_AMBIGUOUS_NIS', true),

    // Kebijakan sementara saat belum ada tagihan atau SIPDEI sedang gangguan
    'allow_on_no_bills' => (bool) env('PORTAL_GATE_ALLOW_ON_NO_BILLS', true),
    'allow_on_service_unavailable' => (bool) env('PORTAL_GATE_ALLOW_ON_SERVICE_UNAVAILABLE', true),

    // Masa tenggang (hari setelah tanggal jatuh tempo) sebelum penguncian aktif
    'grace_period_days' => (int) env('PORTAL_GATE_GRACE_PERIOD_DAYS', 0),
];

