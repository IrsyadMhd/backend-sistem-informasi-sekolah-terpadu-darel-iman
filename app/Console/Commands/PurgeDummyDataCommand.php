<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurgeDummyDataCommand extends Command
{
    protected $signature = 'dummy:purge
        {--dry-run : Tampilkan jumlah data dummy yang akan dihapus tanpa menghapus}
        {--force : Jalankan penghapusan tanpa konfirmasi interaktif}
        {--allow-non-production : Izinkan eksekusi penghapusan di environment non-production (local/staging)}
        {--with-test-accounts : Ikut hapus akun uji coba multi-peran (*.test@dareliman*) saat cutover production}';

    protected $description = 'Hapus seluruh data dummy (metadata.is_dummy = true & marker QA/test) dengan aman tanpa menyentuh data riil.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! app()->environment('production') && ! $this->option('allow-non-production')) {
            $env = app()->environment();
            $this->error("Ditolak: APP_ENV saat ini '{$env}'. Data dummy dipertahankan di local/staging.");
            $this->line('Gunakan --dry-run untuk inspeksi, atau --allow-non-production jika benar-benar ingin membersihkan dummy di non-production.');

            return self::FAILURE;
        }

        $dummyStudentIds = $this->applyIsDummyFilter(DB::table('students'))
            ->pluck('id')
            ->all();

        $dummyEmployeeIds = $this->applyIsDummyFilter(DB::table('employees'))
            ->pluck('id')
            ->all();

        $dummySubjectIds = DB::table('subjects')
            ->where(function ($q) {
                $this->applyIsDummyFilter($q)
                    ->orWhere('kode_mapel', 'like', 'DMY-%')
                    ->orWhere('code', 'like', 'DMY-%');
            })
            ->pluck('id')
            ->all();

        $dummyScheduleIds = $this->applyIsDummyFilter(DB::table('class_schedules'))
            ->pluck('id')
            ->all();

        $dummyKelasIds = [];
        if (Schema::hasTable('tbl_kelas')) {
            $hasKelasMeta = Schema::hasColumn('tbl_kelas', 'metadata');
            $dummyKelasIds = DB::table('tbl_kelas')
                ->where(function ($q) use ($hasKelasMeta) {
                    if ($hasKelasMeta) {
                        $this->applyIsDummyFilter($q);
                    }
                    $q->orWhereRaw('LOWER(nama_kelas) LIKE ?', ['qa %'])
                        ->orWhereRaw('LOWER(nama_kelas) LIKE ?', ['%[dummy]%'])
                        ->orWhere('nama_kelas', '=', 'Kelas Belum Ditentukan');
                })
                ->when($hasKelasMeta, function ($q) {
                    if (DB::getDriverName() === 'pgsql') {
                        $q->whereRaw("COALESCE(metadata->>'source', '') = ''");
                    } else {
                        $q->where(fn ($sub) => $sub->whereNull('metadata->source')->orWhere('metadata->source', ''));
                    }
                })
                ->pluck('id')
                ->all();
        }

        $dummyPositionIds = Schema::hasTable('positions')
            ? DB::table('positions')
                ->where(function ($q) {
                    $this->applyIsDummyFilter($q)
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%qa%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%[uat]%']);
                })
                ->pluck('id')
                ->all()
            : [];

        $dummyKurikulumIds = Schema::hasTable('master_kurikulum')
            ? DB::table('master_kurikulum')
                ->where(function ($q) {
                    $q->where('kode_kurikulum', 'like', 'TEST-DEMO-%')
                        ->orWhereRaw('LOWER(kode_kurikulum) LIKE ?', ['%qa%'])
                        ->orWhereRaw('LOWER(nama_kurikulum) LIKE ?', ['%qa %']);
                })
                ->pluck('id')
                ->all()
            : [];

        $dummyUserQuery = DB::table('users')
            ->where(function ($q) {
                $q->where('email', 'like', '%@dummy.dareliman.sch.id');
                if ($this->option('with-test-accounts')) {
                    $q->orWhere('email', 'like', '%.test@dareliman%');
                }
            });
        $dummyUserIds = $dummyUserQuery->pluck('id')->all();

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
                ? $this->applyIsDummyFilter(DB::table('lesson_attendance_sessions'))->count()
                : 0,
            'lms_pengumpulan_tugas' => Schema::hasTable('lms_pengumpulan_tugas')
                ? $this->applyIsDummyFilter(DB::table('lms_pengumpulan_tugas'))->count()
                : 0,
            'lms_penugasan' => Schema::hasTable('lms_penugasan')
                ? $this->applyIsDummyFilter(DB::table('lms_penugasan'))->count()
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
            'tbl_kelas' => count($dummyKelasIds),
            'subjects' => count($dummySubjectIds),
            'master_kurikulum' => count($dummyKurikulumIds),
            'positions' => count($dummyPositionIds),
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
            $dummyKelasIds,
            $dummyPositionIds,
            $dummyKurikulumIds,
            $dummyUserIds,
            $dummyParentIds
        ) {
            if (Schema::hasTable('tahfizh_ayah_achievements')) {
                $this->applyIsDummyFilter(DB::table('tahfizh_ayah_achievements'))
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('tahfizh_daily_logs')) {
                $this->applyIsDummyFilter(DB::table('tahfizh_daily_logs'))
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('tahfizh_exams') && $dummyStudentIds) {
                DB::table('tahfizh_exams')->whereIn('student_id', $dummyStudentIds)->delete();
            }

            if (Schema::hasTable('munaqasyah_tahfizhs')) {
                $this->applyIsDummyFilter(DB::table('munaqasyah_tahfizhs'))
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
                $this->applyIsDummyFilter(DB::table('attendances'))
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('student_notes')) {
                $this->applyIsDummyFilter(DB::table('student_notes'))
                    ->when($dummyStudentIds, fn ($q) => $q->orWhereIn('student_id', $dummyStudentIds))
                    ->delete();
            }

            if (Schema::hasTable('lesson_attendance_sessions')) {
                $this->applyIsDummyFilter(DB::table('lesson_attendance_sessions'))->delete();
            }

            if (Schema::hasTable('lms_pengumpulan_tugas')) {
                $this->applyIsDummyFilter(DB::table('lms_pengumpulan_tugas'))->delete();
            }

            if (Schema::hasTable('lms_penugasan')) {
                $this->applyIsDummyFilter(DB::table('lms_penugasan'))->delete();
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
                if (Schema::hasTable('class_schedule_teachers')) {
                    DB::table('class_schedule_teachers')->whereIn('class_schedule_id', $dummyScheduleIds)->delete();
                }
                DB::table('class_schedules')->whereIn('id', $dummyScheduleIds)->delete();
            }

            if ($dummySubjectIds) {
                DB::table('class_schedules')->whereIn('subject_id', $dummySubjectIds)->delete();
                if (Schema::hasTable('employee_teachings')) {
                    DB::table('employee_teachings')->whereIn('subject_id', $dummySubjectIds)->delete();
                }
                if (Schema::hasTable('subject_teachers')) {
                    DB::table('subject_teachers')->whereIn('subject_id', $dummySubjectIds)->delete();
                }
                DB::table('subjects')->whereIn('id', $dummySubjectIds)->delete();
            }

            if ($dummyKurikulumIds) {
                DB::table('subjects')->whereIn('kurikulum_id', $dummyKurikulumIds)->update(['kurikulum_id' => null]);
                DB::table('master_kurikulum')->whereIn('id', $dummyKurikulumIds)->delete();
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
                if (Schema::hasTable('employee_teachings')) {
                    DB::table('employee_teachings')->whereIn('employee_id', $dummyEmployeeIds)->delete();
                }
                if (Schema::hasTable('class_schedule_teachers')) {
                    DB::table('class_schedule_teachers')->whereIn('employee_id', $dummyEmployeeIds)->delete();
                }
                DB::table('class_schedules')->whereIn('employee_id', $dummyEmployeeIds)->delete();
                DB::table('employees')->whereIn('id', $dummyEmployeeIds)->delete();
            }

            if ($dummyKelasIds) {
                DB::table('students')->whereIn('kelas_id', $dummyKelasIds)->update(['kelas_id' => null]);
                DB::table('class_schedules')->whereIn('kelas_id', $dummyKelasIds)->delete();
                DB::table('tbl_kelas')->whereIn('id', $dummyKelasIds)->delete();
            }

            if ($dummyPositionIds) {
                DB::table('employees')->whereIn('jabatan_id', $dummyPositionIds)->update(['jabatan_id' => null]);
                DB::table('positions')->whereIn('id', $dummyPositionIds)->delete();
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

    private function applyIsDummyFilter($query, bool $or = false)
    {
        $method = $or ? 'orWhereRaw' : 'whereRaw';
        if (DB::getDriverName() === 'pgsql') {
            return $query->{$method}("(metadata->>'is_dummy')::boolean IS TRUE");
        }

        return $or ? $query->orWhere('metadata->is_dummy', true) : $query->where('metadata->is_dummy', true);
    }

    private function countByMetaOrStudent(string $table, array $dummyStudentIds): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)
            ->where(function ($q) use ($dummyStudentIds) {
                $this->applyIsDummyFilter($q);
                if ($dummyStudentIds) {
                    $q->orWhereIn('student_id', $dummyStudentIds);
                }
            })
            ->count();
    }
}

