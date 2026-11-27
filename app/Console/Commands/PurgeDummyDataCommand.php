<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurgeDummyDataCommand extends Command
{
    protected $signature = 'dummy:purge
        {--dry-run : Tampilkan jumlah data dummy yang akan dihapus tanpa menghapus}
        {--force : Jalankan penghapusan tanpa konfirmasi interaktif}';

    protected $description = 'Hapus seluruh data dummy (metadata.is_dummy = true) dengan aman tanpa menyentuh data riil.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $dummyStudentIds = DB::table('students')
            ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
            ->pluck('id')
            ->all();

        $dummyEmployeeIds = DB::table('employees')
            ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
            ->pluck('id')
            ->all();

        $dummySubjectIds = DB::table('subjects')
            ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
            ->pluck('id')
            ->all();

        $dummyScheduleIds = DB::table('class_schedules')
            ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
            ->pluck('id')
            ->all();

        $dummyUserIds = DB::table('users')
            ->where('email', 'like', '%@dummy.dareliman.sch.id')
            ->pluck('id')
            ->all();

        $dummyParentIds = Schema::hasTable('parents')
            ? DB::table('parents')->whereIn('user_id', $dummyUserIds)->pluck('id')->all()
            : [];

        $counts = [
            'tahfizh_ayah_achievements' => $this->countByMetaOrStudent('tahfizh_ayah_achievements', $dummyStudentIds),
            'tahfizh_daily_logs' => $this->countByMetaOrStudent('tahfizh_daily_logs', $dummyStudentIds),
            'tahfizh_exams' => Schema::hasTable('tahfizh_exams') ? DB::table('tahfizh_exams')->whereIn('student_id', $dummyStudentIds)->count() : 0,
            'munaqasyah_tahfizhs' => $this->countByMetaOrStudent('munaqasyah_tahfizhs', $dummyStudentIds),
            'mutabaah_daily_details' => Schema::hasTable('mutabaah_daily_details')
                ? DB::table('mutabaah_daily_details')->whereIn('daily_header_id', function ($q) use ($dummyStudentIds) {
                    $q->select('id')->from('mutabaah_daily_headers')->whereIn('student_id', $dummyStudentIds);
                })->count()
                : 0,
            'mutabaah_daily_headers' => Schema::hasTable('mutabaah_daily_headers')
                ? DB::table('mutabaah_daily_headers')->whereIn('student_id', $dummyStudentIds)->count()
                : 0,
            'mutabaah_activity_logs' => Schema::hasTable('mutabaah_activity_logs')
                ? DB::table('mutabaah_activity_logs')->whereIn('user_id', $dummyUserIds)->count()
                : 0,
            'worship_attendance_details' => Schema::hasTable('worship_attendance_details')
                ? DB::table('worship_attendance_details')->whereIn('student_id', $dummyStudentIds)->count()
                : 0,
            'worship_attendance_sessions' => Schema::hasTable('worship_attendance_sessions')
                ? DB::table('worship_attendance_sessions')->where('location_name', 'like', '%[DUMMY]%')->count()
                : 0,
            'dormitory_permits' => Schema::hasTable('dormitory_permits')
                ? DB::table('dormitory_permits')->whereIn('student_id', $dummyStudentIds)->count()
                : 0,
            'attendances' => $this->countByMetaOrStudent('attendances', $dummyStudentIds),
            'student_notes' => $this->countByMetaOrStudent('student_notes', $dummyStudentIds),
            'lesson_attendance_sessions' => Schema::hasTable('lesson_attendance_sessions')
                ? DB::table('lesson_attendance_sessions')->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")->count()
                : 0,
            'lms_pengumpulan_tugas' => Schema::hasTable('lms_pengumpulan_tugas')
                ? DB::table('lms_pengumpulan_tugas')->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")->count()
                : 0,
            'lms_penugasan' => Schema::hasTable('lms_penugasan')
                ? DB::table('lms_penugasan')->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")->count()
                : 0,
            'lms_ujian_sesi' => Schema::hasTable('lms_ujian_sesi')
                ? DB::table('lms_ujian_sesi')->whereIn('ujian_id', function ($q) {
                    $q->select('id')->from('lms_ujian')->where('judul_ujian', 'like', '[DUMMY]%');
                })->count()
                : 0,
            'lms_ujian' => Schema::hasTable('lms_ujian')
                ? DB::table('lms_ujian')->where('judul_ujian', 'like', '[DUMMY]%')->count()
                : 0,
            'lms_bank_soal' => Schema::hasTable('lms_bank_soal')
                ? DB::table('lms_bank_soal')->where('kode_soal', 'like', 'DMY-SOAL-%')->count()
                : 0,
            'lms_kisi_kisi' => Schema::hasTable('lms_kisi_kisi')
                ? DB::table('lms_kisi_kisi')->where('judul_kisi', 'like', '[DUMMY]%')->count()
                : 0,
            'lms_rapor' => Schema::hasTable('lms_rapor')
                ? DB::table('lms_rapor')->where('catatan_wali_kelas', 'like', '[DUMMY]%')->count()
                : 0,
            'class_schedules' => count($dummyScheduleIds),
            'subjects' => count($dummySubjectIds),
            'students' => count($dummyStudentIds),
            'employees' => count($dummyEmployeeIds),
            'parents' => count($dummyParentIds),
            'users' => count($dummyUserIds),
        ];

        $this->info('Ringkasan Data Dummy Terdeteksi:');
        $rows = [];
        $total = 0;
        foreach ($counts as $table => $cnt) {
            $rows[] = [$table, $cnt];
            $total += $cnt;
        }
        $this->table(['Tabel', 'Jumlah Record Dummy'], $rows);
        $this->line("Total record dummy: {$total}");

        if ($dryRun) {
            $this->warn('Mode --dry-run aktif. Tidak ada data yang dihapus.');
            return self::SUCCESS;
        }

        if ($total === 0) {
            $this->info('Tidak ada data dummy yang perlu dihapus.');
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Yakin ingin menghapus seluruh data dummy di atas? Data riil TIDAK akan tersentuh.')) {
            $this->warn('Dibatalkan.');
            return self::SUCCESS;
        }

        DB::transaction(function () use (
            $dummyStudentIds,
            $dummyEmployeeIds,
            $dummySubjectIds,
            $dummyScheduleIds,
            $dummyUserIds,
            $dummyParentIds
        ) {
            if (Schema::hasTable('tahfizh_ayah_achievements')) {
                DB::table('tahfizh_ayah_achievements')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('tahfizh_daily_logs')) {
                DB::table('tahfizh_daily_logs')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('tahfizh_exams') && $dummyStudentIds) {
                DB::table('tahfizh_exams')->whereIn('student_id', $dummyStudentIds)->delete();
            }

            if (Schema::hasTable('munaqasyah_tahfizhs')) {
                DB::table('munaqasyah_tahfizhs')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('mutabaah_daily_headers') && $dummyStudentIds) {
                $headerIds = DB::table('mutabaah_daily_headers')->whereIn('student_id', $dummyStudentIds)->pluck('id')->all();
                if ($headerIds && Schema::hasTable('mutabaah_daily_details')) {
                    DB::table('mutabaah_daily_details')->whereIn('daily_header_id', $headerIds)->delete();
                }
                DB::table('mutabaah_daily_headers')->whereIn('id', $headerIds)->delete();
            }

            if (Schema::hasTable('mutabaah_activity_logs') && $dummyUserIds) {
                DB::table('mutabaah_activity_logs')->whereIn('user_id', $dummyUserIds)->delete();
            }

            if (Schema::hasTable('worship_attendance_details') && $dummyStudentIds) {
                DB::table('worship_attendance_details')->whereIn('student_id', $dummyStudentIds)->delete();
            }

            if (Schema::hasTable('worship_attendance_sessions')) {
                $sessIds = DB::table('worship_attendance_sessions')->where('location_name', 'like', '%[DUMMY]%')->pluck('id')->all();
                if ($sessIds && Schema::hasTable('worship_attendance_details')) {
                    DB::table('worship_attendance_details')->whereIn('session_id', $sessIds)->delete();
                }
                if ($sessIds) {
                    DB::table('worship_attendance_sessions')->whereIn('id', $sessIds)->delete();
                }
            }

            if (Schema::hasTable('dormitory_permits') && $dummyStudentIds) {
                DB::table('dormitory_permits')->whereIn('student_id', $dummyStudentIds)->delete();
            }

            if (Schema::hasTable('attendances')) {
                DB::table('attendances')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('student_notes')) {
                DB::table('student_notes')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('lesson_attendance_sessions')) {
                DB::table('lesson_attendance_sessions')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->delete();
            }

            if (Schema::hasTable('lms_pengumpulan_tugas')) {
                DB::table('lms_pengumpulan_tugas')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->delete();
            }

            if (Schema::hasTable('lms_penugasan')) {
                DB::table('lms_penugasan')
                    ->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE")
                    ->delete();
            }

            if (Schema::hasTable('lms_ujian_sesi')) {
                $dummyUjianIds = DB::table('lms_ujian')->where('judul_ujian', 'like', '[DUMMY]%')->pluck('id')->all();
                if ($dummyUjianIds) {
                    DB::table('lms_ujian_sesi')->whereIn('ujian_id', $dummyUjianIds)->delete();
                }
            }

            if (Schema::hasTable('lms_ujian')) {
                DB::table('lms_ujian')->where('judul_ujian', 'like', '[DUMMY]%')->delete();
            }

            if (Schema::hasTable('lms_bank_soal')) {
                DB::table('lms_bank_soal')->where('kode_soal', 'like', 'DMY-SOAL-%')->delete();
            }

            if (Schema::hasTable('lms_kisi_kisi')) {
                DB::table('lms_kisi_kisi')->where('judul_kisi', 'like', '[DUMMY]%')->delete();
            }

            if (Schema::hasTable('lms_rapor')) {
                DB::table('lms_rapor')->where('catatan_wali_kelas', 'like', '[DUMMY]%')->delete();
            }

            if ($dummyScheduleIds) {
                DB::table('class_schedules')->whereIn('id', $dummyScheduleIds)->delete();
            }

            if ($dummySubjectIds) {
                DB::table('class_schedules')->whereIn('subject_id', $dummySubjectIds)->delete();
                DB::table('subjects')->whereIn('id', $dummySubjectIds)->delete();
            }

            if ($dummyStudentIds) {
                if (Schema::hasTable('student_parents')) {
                    DB::table('student_parents')->whereIn('student_id', $dummyStudentIds)->delete();
                }
                DB::table('students')->whereIn('id', $dummyStudentIds)->delete();
            }

            if ($dummyEmployeeIds) {
                DB::table('tbl_kelas')->whereIn('wali_kelas_id', $dummyEmployeeIds)->update(['wali_kelas_id' => null]);
                DB::table('subjects')->whereIn('guru_pengampu_id', $dummyEmployeeIds)->update(['guru_pengampu_id' => null]);
                DB::table('class_schedules')->whereIn('employee_id', $dummyEmployeeIds)->delete();
                DB::table('employees')->whereIn('id', $dummyEmployeeIds)->delete();
            }

            if ($dummyParentIds && Schema::hasTable('parents')) {
                DB::table('parents')->whereIn('id', $dummyParentIds)->delete();
            }

            if ($dummyUserIds) {
                if (Schema::hasTable('model_has_roles')) {
                    DB::table('model_has_roles')->whereIn('model_id', $dummyUserIds)->delete();
                }
                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')->whereIn('tokenable_id', $dummyUserIds)->delete();
                }
                DB::table('users')->whereIn('id', $dummyUserIds)->delete();
            }
        });

        $this->info('Seluruh data dummy berhasil dihapus. Data riil tetap aman.');

        return self::SUCCESS;
    }

    private function countByMetaOrStudent(string $table, array $dummyStudentIds): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)
            ->where(function ($q) use ($dummyStudentIds) {
                $q->whereRaw("(metadata->>'is_dummy')::boolean IS TRUE");
                if ($dummyStudentIds) {
                    $q->orWhereIn('student_id', $dummyStudentIds);
                }
            })
            ->count();
    }
}

