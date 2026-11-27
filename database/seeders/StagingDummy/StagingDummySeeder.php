<?php

namespace Database\Seeders\StagingDummy;

use Illuminate\Database\Seeder;

class StagingDummySeeder extends Seeder
{
    public const DUMMY_BATCH = 'staging_fullday_boarding_2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Dilewati: StagingDummySeeder tidak boleh berjalan di Production.');

            return;
        }

        if (! filter_var(env('SEED_DUMMY_DATA', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('Dilewati: Set SEED_DUMMY_DATA=true di .env untuk menjalankan StagingDummySeeder.');

            return;
        }

        $this->call([
            StagingDummyEmployeeSeeder::class,
            StagingDummySubjectSeeder::class,
            StagingDummyStudentSeeder::class,
            StagingDummyScheduleSeeder::class,
            StagingDummyActivitySeeder::class,
            StagingDummySemesterSeeder::class,
        ]);
    }
}

