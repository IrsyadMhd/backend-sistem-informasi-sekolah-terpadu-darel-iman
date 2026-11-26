<?php

namespace Database\Seeders\StagingDummy;

use App\Models\ClassSchedule;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Subject;
use Illuminate\Database\Seeder;

class StagingDummyScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get()->keyBy('id');
        $classes = Kelas::whereIn('unit_pendidikan_id', $units->keys())->orderBy('kode_kelas')->get();

        $createdCount = 0;

        // Slot waktu: Fullday (Senin-Jumat), Boarding (Senin-Sabtu + sesi malam/subuh)
        $fulldaySlots = [
            ['07:30', '08:45'],
            ['08:45', '10:00'],
            ['10:15', '11:30'],
            ['13:00', '14:15'],
        ];

        $boardingSlots = [
            ['05:30', '06:30'], // Halaqah Tahfizh Subuh
            ['07:30', '08:45'],
            ['08:45', '10:00'],
            ['10:15', '11:30'],
            ['13:30', '14:45'],
            ['19:30', '20:30'], // Diniyah / Murajaah Malam
        ];

        // Track slot guru agar tidak bentrok antar rombel di hari & jam yang sama
        $teacherBusy = [];

        foreach ($classes as $kIdx => $kelas) {
            $unit = $units->get($kelas->unit_pendidikan_id);
            if (! $unit) {
                continue;
            }

            $teachers = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->pluck('id')
                ->values();

            // Lengkapi jadwal existing di kelas ini yang belum punya employee_id
            if ($teachers->isNotEmpty()) {
                $missingTeacherSchedules = ClassSchedule::where('kelas_id', $kelas->id)
                    ->whereNull('employee_id')
                    ->get();
                foreach ($missingTeacherSchedules as $mIdx => $sched) {
                    $subjTeacher = $sched->subject_id
                        ? Subject::where('id', $sched->subject_id)->value('guru_pengampu_id')
                        : null;
                    $sched->update(['employee_id' => $subjTeacher ?: $teachers[$mIdx % $teachers->count()]]);
                }
            }

            if (ClassSchedule::where('kelas_id', $kelas->id)->exists()) {
                continue;
            }

            $subjects = Subject::where('unit_pendidikan_id', $unit->id)->orderBy('urutan_tampil')->get();
            if ($subjects->isEmpty()) {
                continue;
            }

            $legacyClassId = \Illuminate\Support\Facades\DB::table('classes')->where('id', $kelas->id)->value('id')
                ?? \Illuminate\Support\Facades\DB::table('classes')
                    ->where('academic_year_id', $kelas->tahun_ajaran_id)
                    ->where('semester_id', $kelas->semester_id)
                    ->where('name', $kelas->nama_kelas)
                    ->value('id');

            $isBoarding = ($unit->program_type === 'boarding');
            $days = $isBoarding ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5];
            $slots = $isBoarding ? $boardingSlots : $fulldaySlots;

            $subjIdx = $kIdx; // rotasi awal agar tidak semua kelas mulai dari mapel yang sama
            foreach ($days as $day) {
                foreach ($slots as [$start, $end]) {
                    $subject = $subjects[$subjIdx % $subjects->count()];
                    $subjIdx++;

                    // Pilih guru pengampu atau fallback guru unit yang tidak bentrok di slot ini
                    $teacherId = $this->pickAvailableTeacher(
                        $subject->guru_pengampu_id,
                        $teachers->all(),
                        $day,
                        $start,
                        $teacherBusy
                    );

                    if ($teacherId) {
                        $teacherBusy["{$teacherId}|{$day}|{$start}"] = true;
                    }

                    ClassSchedule::create([
                        'kelas_id' => $kelas->id,
                        'class_id' => $legacyClassId,
                        'subject_id' => $subject->id,
                        'employee_id' => $teacherId,
                        'teacher_id' => null,
                        'academic_year_id' => $kelas->tahun_ajaran_id,
                        'semester_id' => $kelas->semester_id,
                        'day_of_week' => $day,
                        'time_start' => $start,
                        'time_end' => $end,
                        'week_type' => 'every_week',
                        'is_active' => true,
                        'activity_type' => 'kbm',
                        'activity_name' => $subject->nama_mapel ?? $subject->name,
                        'metadata' => [
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            'program_type' => $unit->program_type ?? 'fullday',
                        ],
                    ]);

                    $createdCount++;
                }
            }
        }

        $this->command?->info("StagingDummyScheduleSeeder selesai: {$createdCount} jadwal pelajaran dummy dibuat.");
    }

    private function pickAvailableTeacher(?string $preferredId, array $pool, int $day, string $start, array $busy): ?string
    {
        if ($preferredId && empty($busy["{$preferredId}|{$day}|{$start}"])) {
            return $preferredId;
        }

        foreach ($pool as $id) {
            if (empty($busy["{$id}|{$day}|{$start}"])) {
                return $id;
            }
        }

        return $preferredId ?? ($pool[0] ?? null);
    }
}

