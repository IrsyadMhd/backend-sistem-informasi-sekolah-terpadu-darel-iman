<?php

namespace Database\Seeders;

use App\Models\AcademicCalendarAuditLog;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CentralCalendarSeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::query()->where('is_active', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();

        if (! $academicYear) {
            $this->command?->warn('Tidak ada AcademicYear di database. Seeder dibatalkan.');
            return;
        }

        $semesters = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->orderBy('sequence')
            ->get();

        $sem1 = $semesters->firstWhere('sequence', 1) ?? $semesters->first();
        $sem2 = $semesters->firstWhere('sequence', 2) ?? $semesters->last();

        $actor = User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'Super Admin', 'yayasan']))->first()
            ?? User::query()->first();

        if (! $actor) {
            $this->command?->warn('Tidak ada User di database. Seeder dibatalkan.');
            return;
        }

        $sdit1 = EducationUnit::query()->where('code', 'SDIT-01')->first()
            ?? EducationUnit::query()->where('program_type', 'fullday')->first();
        $smpit1 = EducationUnit::query()->where('code', 'SMPIT-01')->first() ?? $sdit1;
        $ponpesPa = EducationUnit::query()->where('code', 'PONPES-PA')->first()
            ?? EducationUnit::query()->where('program_type', 'boarding')->first();
        $smait1 = EducationUnit::query()->where('code', 'SMAIT-01')->first() ?? $ponpesPa;

        $startYear = (int) $academicYear->start_date->timezone('Asia/Jakarta')->format('Y');
        $endYear = $startYear + 1;

        DB::transaction(function () use ($academicYear, $sem1, $sem2, $actor, $sdit1, $smpit1, $ponpesPa, $smait1, $startYear, $endYear) {
            // 1. Periode Kalender Operasional (1 Tahun Ajaran)
            $periods = [
                [
                    'seed_key' => 'period_kbm_ganjil',
                    'semester_id' => $sem1?->id,
                    'education_unit_id' => null,
                    'scope' => 'foundation',
                    'program_type' => 'all',
                    'period_type' => 'kbm',
                    'name' => "Periode KBM Semester Ganjil {$academicYear->name}",
                    'start_date' => "{$startYear}-07-13",
                    'end_date' => "{$startYear}-12-18",
                    'priority' => 10,
                    'is_instructional_day' => true,
                    'is_school_operational_day' => true,
                    'is_boarding_operational_day' => true,
                    'is_effective_day' => true,
                ],
                [
                    'seed_key' => 'period_kbm_genap',
                    'semester_id' => $sem2?->id,
                    'education_unit_id' => null,
                    'scope' => 'foundation',
                    'program_type' => 'all',
                    'period_type' => 'kbm',
                    'name' => "Periode KBM Semester Genap {$academicYear->name}",
                    'start_date' => "{$endYear}-01-04",
                    'end_date' => "{$endYear}-06-18",
                    'priority' => 10,
                    'is_instructional_day' => true,
                    'is_school_operational_day' => true,
                    'is_boarding_operational_day' => true,
                    'is_effective_day' => true,
                ],
                [
                    'seed_key' => 'period_ramadan',
                    'semester_id' => $sem2?->id,
                    'education_unit_id' => null,
                    'scope' => 'foundation',
                    'program_type' => 'all',
                    'period_type' => 'ramadan',
                    'name' => "Periode Pembelajaran Ramadan {$endYear}",
                    'start_date' => "{$endYear}-02-18",
                    'end_date' => "{$endYear}-03-19",
                    'priority' => 20,
                    'is_instructional_day' => true,
                    'is_school_operational_day' => true,
                    'is_boarding_operational_day' => true,
                    'is_effective_day' => true,
                ],
            ];

            $periodModels = [];
            foreach ($periods as $p) {
                $existingPeriod = AcademicCalendarPeriod::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('name', $p['name'])
                    ->first();

                if ($existingPeriod) {
                    $periodModels[$p['seed_key']] = $existingPeriod;
                    continue;
                }

                $createdP = AcademicCalendarPeriod::create([
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $p['semester_id'],
                    'education_unit_id' => $p['education_unit_id'],
                    'scope' => $p['scope'],
                    'program_type' => $p['program_type'],
                    'period_type' => $p['period_type'],
                    'name' => $p['name'],
                    'start_date' => $p['start_date'],
                    'end_date' => $p['end_date'],
                    'priority' => $p['priority'],
                    'is_instructional_day' => $p['is_instructional_day'],
                    'is_school_operational_day' => $p['is_school_operational_day'],
                    'is_boarding_operational_day' => $p['is_boarding_operational_day'],
                    'is_effective_day' => $p['is_effective_day'],
                    'approval_status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $periodModels[$p['seed_key']] = $createdP;
            }

            // 2. Agenda & Aturan Kalender 1 Tahun Ajaran (Juli - Juni)
            $events = [
                // JULI
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_07_mpls",
                    'semester_id' => $sem1?->id,
                    'period_id' => $periodModels['period_kbm_ganjil']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'mulai_kbm',
                    'title' => 'Awal Tahun Ajaran & MPLS Terpadu',
                    'description' => 'Hari pertama masuk sekolah, upacara pembukaan, dan Masa Pengenalan Lingkungan Sekolah.',
                    'start_date' => "{$startYear}-07-13",
                    'end_date' => "{$startYear}-07-15",
                    'time_start' => '07:30',
                    'time_end' => '12:00',
                    'color' => 'emerald',
                    'audience' => 'Semua Civitas',
                    'target_module' => '/dashboard/master-kurikulum',
                    'location' => 'Seluruh Kampus Dar el-Iman',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_07_boarding_checkin",
                    'semester_id' => $sem1?->id,
                    'scope' => $ponpesPa ? 'unit' : 'foundation',
                    'education_unit_id' => $ponpesPa?->id,
                    'program_type' => 'boarding',
                    'event_kind' => 'boarding_agenda',
                    'category_code' => 'kegiatan',
                    'title' => 'Kedatangan Santri & Penempatan Asrama',
                    'description' => 'Registrasi ulang santri mukim, pemeriksaan perlengkapan, dan pengarahan wali kamar.',
                    'start_date' => "{$startYear}-07-11",
                    'end_date' => "{$startYear}-07-12",
                    'time_start' => '08:00',
                    'time_end' => '16:00',
                    'color' => 'teal',
                    'audience' => 'Siswa & Orang Tua',
                    'location' => 'Kompleks Asrama Putra',
                ],
                // AGUSTUS
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_08_hut_ri",
                    'semester_id' => $sem1?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'national_holiday',
                    'category_code' => 'libur_sekolah',
                    'title' => 'Hari Kemerdekaan Republik Indonesia',
                    'description' => 'Upacara bendera pagi dan libur KBM reguler.',
                    'start_date' => "{$startYear}-08-17",
                    'end_date' => "{$startYear}-08-17",
                    'time_start' => '07:00',
                    'time_end' => '09:30',
                    'is_instructional_day' => false,
                    'is_school_operational_day' => false,
                    'is_boarding_operational_day' => true,
                    'is_effective_day' => false,
                    'color' => 'rose',
                    'audience' => 'Semua Civitas',
                    'location' => 'Lapangan Utama Yayasan',
                ],
                // SEPTEMBER
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_09_pts_ganjil",
                    'semester_id' => $sem1?->id,
                    'period_id' => $periodModels['period_kbm_ganjil']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'ujian',
                    'title' => 'Penilaian Tengah Semester (PTS) Ganjil',
                    'description' => 'Pelaksanaan asesmen sumatif tengah semester ganjil seluruh jenjang.',
                    'start_date' => "{$startYear}-09-21",
                    'end_date' => "{$startYear}-09-25",
                    'time_start' => '07:30',
                    'time_end' => '11:30',
                    'color' => 'purple',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/ujian',
                    'location' => 'Ruang Kelas & Lab CBT',
                ],
                // OKTOBER
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_10_ppdb_buka",
                    'semester_id' => $sem1?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'school_agenda',
                    'category_code' => 'ppdb_buka',
                    'title' => 'Pembukaan PPDB Gelombang 1',
                    'description' => 'Pendaftaran peserta didik dan santri baru tahun ajaran berikutnya.',
                    'start_date' => "{$startYear}-10-05",
                    'end_date' => "{$startYear}-10-31",
                    'color' => 'sky',
                    'audience' => 'Semua Civitas',
                    'target_module' => '/dashboard/berita-informasi',
                    'location' => 'Sekretariat PPDB & Online',
                ],
                // NOVEMBER (Termasuk pekan saat ini 2026-11-28)
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_11_rapat_pas",
                    'semester_id' => $sem1?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'kegiatan',
                    'title' => 'Rapat Koordinasi Persiapan PAS Ganjil',
                    'description' => 'Finalisasi kisi-kisi soal, jadwal pengawas, dan kesiapan CBT Yayasan.',
                    'start_date' => "{$startYear}-11-25",
                    'end_date' => "{$startYear}-11-25",
                    'time_start' => '09:00',
                    'time_end' => '11:30',
                    'color' => 'indigo',
                    'audience' => 'Guru & Tenaga Pendidik',
                    'location' => 'Aula Kantor Yayasan',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_11_mabit_smp",
                    'semester_id' => $sem1?->id,
                    'scope' => $smpit1 ? 'unit' : 'foundation',
                    'education_unit_id' => $smpit1?->id,
                    'program_type' => 'fullday',
                    'event_kind' => 'school_agenda',
                    'category_code' => 'kegiatan',
                    'title' => 'MABIT & Pembinaan Karakter Siswa',
                    'description' => 'Malam Bina Iman dan Taqwa serta tahsin Al-Quran intensif.',
                    'start_date' => "{$startYear}-11-28",
                    'end_date' => "{$startYear}-11-28",
                    'time_start' => '16:00',
                    'time_end' => '21:00',
                    'color' => 'cyan',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/tahfizh',
                    'location' => 'Masjid Kampus',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_11_tasmi_sdit",
                    'semester_id' => $sem1?->id,
                    'scope' => $sdit1 ? 'unit' : 'foundation',
                    'education_unit_id' => $sdit1?->id,
                    'program_type' => 'fullday',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'kegiatan',
                    'title' => 'Ujian Tasmi Juz 30 SDIT 1',
                    'description' => 'Sertifikasi hafalan Al-Quran juz 30 disaksikan orang tua.',
                    'start_date' => "{$startYear}-11-28",
                    'end_date' => "{$startYear}-11-28",
                    'time_start' => '08:00',
                    'time_end' => '11:00',
                    'color' => 'emerald',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/tahfizh',
                    'location' => 'Aula SDIT 1 Dar el-Iman',
                ],
                // DESEMBER
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_12_pas_ganjil",
                    'semester_id' => $sem1?->id,
                    'period_id' => $periodModels['period_kbm_ganjil']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'ujian',
                    'title' => 'Penilaian Akhir Semester (PAS) Ganjil',
                    'description' => 'Ujian akhir semester ganjil seluruh jenjang pendidikan.',
                    'start_date' => "{$startYear}-12-07",
                    'end_date' => "{$startYear}-12-12",
                    'time_start' => '07:30',
                    'time_end' => '12:00',
                    'color' => 'purple',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/ujian',
                    'location' => 'Ruang Kelas & CBT',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_12_rapor_ganjil",
                    'semester_id' => $sem1?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'terima_rapor',
                    'title' => 'Pembagian Rapor Semester Ganjil',
                    'description' => 'Pertemuan wali kelas dengan orang tua dan penyerahan laporan hasil belajar.',
                    'start_date' => "{$startYear}-12-19",
                    'end_date' => "{$startYear}-12-19",
                    'time_start' => '08:00',
                    'time_end' => '12:00',
                    'color' => 'indigo',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/rapor',
                    'location' => 'Kelas Masing-masing',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$startYear}_12_libur_sem1",
                    'semester_id' => $sem1?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'semester_holiday',
                    'category_code' => 'libur_semester',
                    'title' => 'Libur Akhir Semester Ganjil',
                    'description' => 'Libur jeda semester ganjil menuju semester genap.',
                    'start_date' => "{$startYear}-12-21",
                    'end_date' => "{$startYear}-12-31",
                    'is_instructional_day' => false,
                    'is_school_operational_day' => false,
                    'is_boarding_operational_day' => false,
                    'is_effective_day' => false,
                    'color' => 'amber',
                    'audience' => 'Semua Civitas',
                    'location' => 'Rumah Masing-masing',
                ],
                // JANUARI
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_01_mulai_genap",
                    'semester_id' => $sem2?->id,
                    'period_id' => $periodModels['period_kbm_genap']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'mulai_kbm',
                    'title' => 'Hari Pertama KBM Semester Genap',
                    'description' => 'Pembukaan pembelajaran semester genap seluruh unit pendidikan.',
                    'start_date' => "{$endYear}-01-04",
                    'end_date' => "{$endYear}-01-04",
                    'time_start' => '07:15',
                    'time_end' => '14:00',
                    'color' => 'emerald',
                    'audience' => 'Semua Civitas',
                    'target_module' => '/dashboard/master-kurikulum',
                    'location' => 'Seluruh Unit Pendidikan',
                ],
                // FEBRUARI - MARET (RAMADAN FULLDAY & BOARDING)
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_02_pesantren_kilat",
                    'semester_id' => $sem2?->id,
                    'period_id' => $periodModels['period_ramadan']->id ?? null,
                    'scope' => $sdit1 ? 'unit' : 'foundation',
                    'education_unit_id' => $sdit1?->id,
                    'program_type' => 'fullday',
                    'event_kind' => 'ramadan_agenda',
                    'category_code' => 'kegiatan',
                    'title' => 'Pesantren Kilat Ramadan SDIT',
                    'description' => 'Pembinaan ibadah harian, tadarus, dan buka bersama unit fullday.',
                    'start_date' => "{$endYear}-02-23",
                    'end_date' => "{$endYear}-02-26",
                    'time_start' => '08:00',
                    'time_end' => '13:30',
                    'color' => 'teal',
                    'audience' => 'Siswa & Orang Tua',
                    'location' => 'Kampus SDIT 1',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_03_itikaf_boarding",
                    'semester_id' => $sem2?->id,
                    'period_id' => $periodModels['period_ramadan']->id ?? null,
                    'scope' => $smait1 ? 'unit' : 'foundation',
                    'education_unit_id' => $smait1?->id,
                    'program_type' => 'boarding',
                    'event_kind' => 'ramadan_agenda',
                    'category_code' => 'kegiatan',
                    'title' => "Program I'tikaf 10 Malam Terakhir Boarding",
                    'description' => 'Qiyamul lail, khataman Al-Quran, dan sahur bersama asrama.',
                    'start_date' => "{$endYear}-03-09",
                    'end_date' => "{$endYear}-03-18",
                    'time_start' => '20:00',
                    'time_end' => '05:30',
                    'color' => 'emerald',
                    'audience' => 'Semua Civitas',
                    'location' => 'Masjid & Asrama Boarding',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_03_libur_idul_fitri",
                    'semester_id' => $sem2?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'national_holiday',
                    'category_code' => 'libur_sekolah',
                    'title' => 'Libur Hari Raya Idul Fitri & Cuti Bersama',
                    'description' => 'Libur hari raya Idul Fitri seluruh unit fullday dan boarding.',
                    'start_date' => "{$endYear}-03-19",
                    'end_date' => "{$endYear}-03-27",
                    'is_instructional_day' => false,
                    'is_school_operational_day' => false,
                    'is_boarding_operational_day' => false,
                    'is_effective_day' => false,
                    'color' => 'rose',
                    'audience' => 'Semua Civitas',
                    'location' => 'Nasional',
                ],
                // APRIL
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_04_pts_genap",
                    'semester_id' => $sem2?->id,
                    'period_id' => $periodModels['period_kbm_genap']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'ujian',
                    'title' => 'Penilaian Tengah Semester (PTS) Genap',
                    'description' => 'Evaluasi tengah semester genap seluruh jenjang.',
                    'start_date' => "{$endYear}-04-13",
                    'end_date' => "{$endYear}-04-17",
                    'time_start' => '07:30',
                    'time_end' => '11:30',
                    'color' => 'purple',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/ujian',
                    'location' => 'Ruang Kelas',
                ],
                // MEI
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_05_ppdb_ulang",
                    'semester_id' => $sem2?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'school_agenda',
                    'category_code' => 'ppdb_ulang',
                    'title' => 'Daftar Ulang & Pemetaan Kelas Baru',
                    'description' => 'Verifikasi berkas daftar ulang dan pengumuman penempatan rombel.',
                    'start_date' => "{$endYear}-05-11",
                    'end_date' => "{$endYear}-05-22",
                    'time_start' => '08:00',
                    'time_end' => '14:00',
                    'color' => 'teal',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/berita-informasi',
                    'location' => 'Tata Usaha Unit',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_05_override_pending",
                    'semester_id' => $sem2?->id,
                    'scope' => $ponpesPa ? 'unit' : 'foundation',
                    'education_unit_id' => $ponpesPa?->id,
                    'program_type' => 'boarding',
                    'event_kind' => 'semester_holiday',
                    'category_code' => 'libur_sekolah',
                    'title' => 'Usulan Libur Khusus Pasca Ujian Ponpes',
                    'description' => 'Contoh pengajuan perubahan hari efektif unit yang menunggu persetujuan Yayasan.',
                    'start_date' => "{$endYear}-05-29",
                    'end_date' => "{$endYear}-05-30",
                    'is_instructional_day' => false,
                    'is_school_operational_day' => false,
                    'is_boarding_operational_day' => true,
                    'is_effective_day' => false,
                    'approval_status' => $ponpesPa ? 'pending_approval' : 'approved',
                    'color' => 'amber',
                    'audience' => 'Semua Civitas',
                    'location' => 'PONPES Putra Dar el-Iman',
                ],
                // JUNI
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_06_pat_genap",
                    'semester_id' => $sem2?->id,
                    'period_id' => $periodModels['period_kbm_genap']->id ?? null,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'ujian',
                    'title' => 'Penilaian Akhir Tahun (PAT) / Kenaikan Kelas',
                    'description' => 'Ujian kenaikan kelas akhir tahun ajaran.',
                    'start_date' => "{$endYear}-06-07",
                    'end_date' => "{$endYear}-06-12",
                    'time_start' => '07:30',
                    'time_end' => '12:00',
                    'color' => 'purple',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/ujian',
                    'location' => 'Ruang Kelas & CBT',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_06_rapor_genap",
                    'semester_id' => $sem2?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'academic_agenda',
                    'category_code' => 'terima_rapor',
                    'title' => 'Pembagian Rapor Kenaikan Kelas & Wisuda Tahfizh',
                    'description' => 'Penyerahan rapor akhir tahun ajaran dan apresiasi santri berprestasi.',
                    'start_date' => "{$endYear}-06-19",
                    'end_date' => "{$endYear}-06-19",
                    'time_start' => '08:00',
                    'time_end' => '12:30',
                    'color' => 'indigo',
                    'audience' => 'Siswa & Orang Tua',
                    'target_module' => '/dashboard/lms/rapor',
                    'location' => 'Aula Utama Yayasan',
                ],
                [
                    'legacy_source_type' => 'central_seed',
                    'legacy_source_id' => "seed_{$endYear}_06_libur_kenaikan",
                    'semester_id' => $sem2?->id,
                    'scope' => 'foundation',
                    'education_unit_id' => null,
                    'program_type' => 'all',
                    'event_kind' => 'semester_holiday',
                    'category_code' => 'libur_semester',
                    'title' => 'Libur Kenaikan Kelas Akhir Tahun Ajaran',
                    'description' => 'Libur panjang akhir tahun ajaran sebelum masuk tahun ajaran baru.',
                    'start_date' => "{$endYear}-06-21",
                    'end_date' => "{$endYear}-06-30",
                    'is_instructional_day' => false,
                    'is_school_operational_day' => false,
                    'is_boarding_operational_day' => false,
                    'is_effective_day' => false,
                    'color' => 'amber',
                    'audience' => 'Semua Civitas',
                    'location' => 'Seluruh Unit',
                ],
            ];

            $seededCount = 0;
            foreach ($events as $item) {
                $exists = AcademicCalendarEvent::withTrashed()
                    ->where('legacy_source_type', $item['legacy_source_type'])
                    ->where('legacy_source_id', $item['legacy_source_id'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $status = $item['approval_status'] ?? 'approved';
                $created = AcademicCalendarEvent::create([
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $item['semester_id'] ?? null,
                    'period_id' => $item['period_id'] ?? null,
                    'education_unit_id' => $item['education_unit_id'] ?? null,
                    'scope' => $item['scope'],
                    'program_type' => $item['program_type'],
                    'event_kind' => $item['event_kind'],
                    'category_code' => $item['category_code'],
                    'title' => $item['title'],
                    'description' => $item['description'] ?? null,
                    'start_date' => $item['start_date'],
                    'end_date' => $item['end_date'],
                    'time_start' => $item['time_start'] ?? null,
                    'time_end' => $item['time_end'] ?? null,
                    'is_instructional_day' => $item['is_instructional_day'] ?? null,
                    'is_school_operational_day' => $item['is_school_operational_day'] ?? null,
                    'is_boarding_operational_day' => $item['is_boarding_operational_day'] ?? null,
                    'is_effective_day' => $item['is_effective_day'] ?? null,
                    'color' => $item['color'] ?? 'emerald',
                    'audience' => $item['audience'] ?? 'Semua Civitas',
                    'target_module' => $item['target_module'] ?? null,
                    'location' => $item['location'] ?? null,
                    'approval_status' => $status,
                    'approved_by' => $status === 'approved' ? $actor->id : null,
                    'approved_at' => $status === 'approved' ? now() : null,
                    'legacy_source_type' => $item['legacy_source_type'],
                    'legacy_source_id' => $item['legacy_source_id'],
                    'metadata' => ['ui_category' => $item['category_code'], 'seeded' => true],
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                AcademicCalendarAuditLog::create([
                    'entity_type' => 'event',
                    'entity_id' => $created->id,
                    'academic_year_id' => $created->academic_year_id,
                    'education_unit_id' => $created->education_unit_id,
                    'action' => 'created',
                    'actor_id' => $actor->id,
                    'before_data' => null,
                    'after_data' => $created->toArray(),
                    'reason' => 'Seeder agenda kalender 1 tahun ajaran (CentralCalendarSeeder).',
                    'created_at' => now(),
                ]);

                $seededCount++;
            }

            $this->command?->info("CentralCalendarSeeder selesai: {$seededCount} agenda baru ditambahkan untuk Tahun Ajaran {$academicYear->name}.");
        });
    }
}

