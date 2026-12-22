<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Direktori Sumber Master Data Spreadsheet (Dinamis, Tanpa Hardcode)
    |--------------------------------------------------------------------------
    | Seeder master data akan memindai folder ini secara rekursif untuk
    | mengimpor Pegawai, Kelas/Rombel, Mata Pelajaran, Penugasan Guru,
    | Ruangan (classrooms), dan Jadwal PBM tanpa hardcode di kode PHP.
    */
    'master_dir' => env('IMPORTS_MASTER_DIR', storage_path('app/imports/master_data')),

    /*
    |--------------------------------------------------------------------------
    | Penanda Sumber Data Riil (metadata.source & is_dummy = false)
    |--------------------------------------------------------------------------
    */
    'source_tag' => env('IMPORTS_SOURCE_TAG', 'gdrive_master_data_2026'),
];

