<?php

namespace Database\Seeders\StagingDummy;

use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MasterKurikulum;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StagingDummySemesterSeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::where('is_active', true)->first();
        $semester = $academicYear
            ? Semester::where('academic_year_id', $academicYear->id)->where('is_active', true)->first()
            : null;
        $kurikulumId = MasterKurikulum::value('id');

        if (! $academicYear || ! $semester || ! $kurikulumId) {
            $this->command?->warn('StagingDummySemesterSeeder dilewati: Tahun ajaran / semester / kurikulum aktif belum tersedia.');

            return;
        }

        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get()->keyBy('id');
        $classes = Kelas::whereIn('unit_pendidikan_id', $units->keys())->orderBy('kode_kelas')->get();

        $penugasanCount = 0;
        $pengumpulanCount = 0;
        $kisiCount = 0;
        $soalCount = 0;
        $ujianCount = 0;
        $sesiCount = 0;
        $raporCount = 0;
        $kbmCount = 0;

        foreach ($classes as $cIdx => $kelas) {
            $unit = $units->get($kelas->unit_pendidikan_id);
            if (! $unit) {
                continue;
            }

            $subjects = Subject::where('unit_pendidikan_id', $unit->id)->orderBy('urutan_tampil')->get();
            if ($subjects->isEmpty()) {
                continue;
            }

            $teachers = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->pluck('id')
                ->values();
            $defaultTeacherId = $kelas->wali_kelas_id ?? ($teachers->first() ?: null);
            if (! $defaultTeacherId) {
                continue;
            }

            $students = Student::where('kelas_id', $kelas->id)->take(10)->get();
            if ($students->isEmpty()) {
                continue;
            }

            // 1. LMS Penugasan (2 tugas per rombel) + Pengumpulan Tugas (8 siswa/tugas)
            for ($tIdx = 0; $tIdx < 2; $tIdx++) {
                $subj = $subjects[($cIdx + $tIdx) % $subjects->count()];
                $guruId = $subj->guru_pengampu_id ?? $defaultTeacherId;
                $judulTugas = sprintf('[DUMMY] %s - Tugas %d (%s)', $subj->nama_mapel ?? $subj->name, $tIdx + 1, $kelas->kode_kelas);

                $existingTaskId = DB::table('lms_penugasan')
                    ->where('kelas_id', $kelas->id)
                    ->where('judul_tugas', $judulTugas)
                    ->value('id');

                if (! $existingTaskId) {
                    $existingTaskId = (string) Str::uuid();
                    DB::table('lms_penugasan')->insert([
                        'id' => $existingTaskId,
                        'mata_pelajaran_id' => $subj->id,
                        'kelas_id' => $kelas->id,
                        'guru_id' => $guruId,
                        'semester_id' => $semester->id,
                        'tahun_ajaran_id' => $academicYear->id,
                        'judul_tugas' => $judulTugas,
                        'deskripsi' => "Latihan pemahaman materi {$subj->nama_mapel} semester ganjil untuk rombel {$kelas->nama_kelas}.",
                        'instruksi' => 'Kerjakan dengan jujur, rapi, dan kumpulkan sebelum tenggat waktu.',
                        'tipe_tugas' => 'both',
                        'jenis_tugas' => $tIdx === 0 ? 'tugas' : 'proyek',
                        'nilai_maksimal' => 100,
                        'bobot_persen' => 20,
                        'tanggal_mulai' => Carbon::today()->subDays(5 - $tIdx),
                        'deadline' => Carbon::today()->addDays(5 + $tIdx),
                        'izin_kumpul_terlambat' => true,
                        'is_published' => true,
                        'metadata' => json_encode([
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                        ]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $penugasanCount++;
                }

                foreach ($students->take(8) as $sIdx => $student) {
                    if (! DB::table('lms_pengumpulan_tugas')->where('penugasan_id', $existingTaskId)->where('siswa_id', $student->id)->exists()) {
                        $isGraded = $sIdx < 6;
                        DB::table('lms_pengumpulan_tugas')->insert([
                            'id' => (string) Str::uuid(),
                            'penugasan_id' => $existingTaskId,
                            'siswa_id' => $student->id,
                            'jawaban_teks' => "Jawaban tugas {$subj->nama_singkat} oleh {$student->full_name}. [DUMMY]",
                            'status' => $isGraded ? 'dinilai' : 'dikumpulkan',
                            'waktu_kumpul' => Carbon::today()->subDays(1),
                            'nilai_guru' => $isGraded ? (78 + (($cIdx + $sIdx * 3) % 20)) : null,
                            'catatan_guru' => $isGraded ? 'Bagus, pertahankan ketelitian.' : null,
                            'waktu_dinilai' => $isGraded ? now() : null,
                            'dinilai_oleh' => $isGraded ? $guruId : null,
                            'metadata' => json_encode([
                                'is_dummy' => true,
                                'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $pengumpulanCount++;
                    }
                }
            }

            // 2. LMS Kisi-Kisi + Bank Soal (5 soal PG) + Ujian CBT + Sesi Ujian
            $examSubj = $subjects[$cIdx % $subjects->count()];
            $examGuruId = $examSubj->guru_pengampu_id ?? $defaultTeacherId;
            $judulKisi = sprintf('[DUMMY] Kisi-Kisi STS Ganjil %s - %s', $examSubj->nama_mapel ?? $examSubj->name, $kelas->kode_kelas);

            $kisiId = DB::table('lms_kisi_kisi')
                ->where('kelas_id', $kelas->id)
                ->where('judul_kisi', $judulKisi)
                ->value('id');

            if (! $kisiId) {
                $kisiId = (string) Str::uuid();
                DB::table('lms_kisi_kisi')->insert([
                    'id' => $kisiId,
                    'kurikulum_id' => $kurikulumId,
                    'mata_pelajaran_id' => $examSubj->id,
                    'kelas_id' => $kelas->id,
                    'semester_id' => $semester->id,
                    'tahun_ajaran_id' => $academicYear->id,
                    'guru_id' => $examGuruId,
                    'judul_kisi' => $judulKisi,
                    'jenis_ujian' => 'STS',
                    'jumlah_soal' => 5,
                    'alokasi_waktu_menit' => 60,
                    'kompetensi_dasar' => 'Memahami konsep inti dan penerapan materi semester ganjil.',
                    'level_kognitif' => 'C2-C4',
                    'distribusi_bobot' => json_encode(['mudah' => 2, 'sedang' => 2, 'sulit' => 1]),
                    'status' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $kisiCount++;

                // 5 Butir Bank Soal PG per Kisi-Kisi
                for ($q = 1; $q <= 5; $q++) {
                    DB::table('lms_bank_soal')->insert([
                        'id' => (string) Str::uuid(),
                        'kisi_kisi_id' => $kisiId,
                        'mata_pelajaran_id' => $examSubj->id,
                        'kode_soal' => sprintf('DMY-SOAL-%03d-%d', $cIdx + 1, $q),
                        'pertanyaan' => "[DUMMY] Pertanyaan {$q} untuk {$examSubj->nama_mapel} ({$kelas->nama_kelas}): Manakah pernyataan yang paling tepat?",
                        'tipe_soal' => 'pilihan_ganda',
                        'opsi_a' => 'Pilihan A (Konsep dasar yang benar)',
                        'opsi_b' => 'Pilihan B (Alternatif kurang tepat)',
                        'opsi_c' => 'Pilihan C (Pernyataan pembanding)',
                        'opsi_d' => 'Pilihan D (Pernyataan pengecoh)',
                        'opsi_e' => 'Pilihan E (Tidak relevan)',
                        'kunci_jawaban' => 'A',
                        'pembahasan' => 'Jawaban A paling sesuai dengan indikator pembelajaran semester ganjil.',
                        'poin' => 20,
                        'tingkat_kesulitan' => $q <= 2 ? 'mudah' : ($q <= 4 ? 'sedang' : 'sulit'),
                        'indikator' => "Indikator {$q} {$examSubj->nama_singkat}",
                        'status' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $soalCount++;
                }
            }

            $judulUjian = sprintf('[DUMMY] STS Ganjil %s - %s', $examSubj->nama_mapel ?? $examSubj->name, $kelas->kode_kelas);
            $ujianId = DB::table('lms_ujian')
                ->where('kelas_id', $kelas->id)
                ->where('judul_ujian', $judulUjian)
                ->value('id');

            if (! $ujianId) {
                $ujianId = (string) Str::uuid();
                DB::table('lms_ujian')->insert([
                    'id' => $ujianId,
                    'kisi_kisi_id' => $kisiId,
                    'kelas_id' => $kelas->id,
                    'semester_id' => $semester->id,
                    'guru_id' => $examGuruId,
                    'judul_ujian' => $judulUjian,
                    'instruksi' => 'Berdoalah sebelum mengerjakan. Waktu pengerjaan 60 menit.',
                    'waktu_mulai' => Carbon::today()->subDays(2)->setTime(8, 0),
                    'waktu_selesai' => Carbon::today()->addDays(5)->setTime(16, 0),
                    'durasi_menit' => 60,
                    'acak_soal' => true,
                    'acak_jawaban' => true,
                    'tampilkan_nilai_langsung' => true,
                    'nilai_kkm' => 75,
                    'max_attempt' => 1,
                    'status' => 'published',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $ujianCount++;
            }

            foreach ($students->take(8) as $sIdx => $student) {
                if (! DB::table('lms_ujian_sesi')->where('ujian_id', $ujianId)->where('siswa_id', $student->id)->exists()) {
                    $benar = 3 + ($sIdx % 3); // 3, 4, or 5
                    $nilai = $benar * 20;
                    DB::table('lms_ujian_sesi')->insert([
                        'id' => (string) Str::uuid(),
                        'ujian_id' => $ujianId,
                        'siswa_id' => $student->id,
                        'waktu_mulai' => Carbon::today()->subDay()->setTime(8, 5),
                        'waktu_selesai' => Carbon::today()->subDay()->setTime(8, 42),
                        'durasi_aktual_detik' => 2220,
                        'jumlah_benar' => $benar,
                        'jumlah_salah' => 5 - $benar,
                        'jumlah_kosong' => 0,
                        'nilai_raw' => $nilai,
                        'nilai_final' => $nilai,
                        'status' => 'selesai',
                        'ip_address' => '127.0.0.1',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $sesiCount++;
                }
            }

            // 3. LMS Rapor Semester Berjalan (10 siswa per rombel)
            foreach ($students as $sIdx => $student) {
                if (! DB::table('lms_rapor')->where('siswa_id', $student->id)->where('semester_id', $semester->id)->exists()) {
                    $avg = 80 + (($cIdx + $sIdx * 2) % 16);
                    DB::table('lms_rapor')->insert([
                        'id' => (string) Str::uuid(),
                        'siswa_id' => $student->id,
                        'kelas_id' => $kelas->id,
                        'semester_id' => $semester->id,
                        'tahun_ajaran_id' => $academicYear->id,
                        'guru_wali_id' => $defaultTeacherId,
                        'total_nilai' => $avg * $subjects->count(),
                        'rata_rata' => $avg,
                        'peringkat_kelas' => $sIdx + 1,
                        'total_siswa_kelas' => 20,
                        'total_mapel' => $subjects->count(),
                        'mapel_lulus' => $subjects->count(),
                        'mapel_tidak_lulus' => 0,
                        'total_hari_efektif' => 90,
                        'total_hadir' => 87 - ($sIdx % 3),
                        'total_izin' => $sIdx % 2,
                        'total_sakit' => 1,
                        'total_alpha' => 0,
                        'catatan_wali_kelas' => '[DUMMY] Ananda aktif mengikuti pembelajaran dan pembinaan karakter semester ganjil.',
                        'catatan_kepala_sekolah' => 'Terus tingkatkan prestasi akademik dan hafalan Al-Quran.',
                        'status_rapor' => $sIdx < 5 ? 'final' : 'draft',
                        'tanggal_terbit' => Carbon::today()->toDateString(),
                        'sudah_dilihat_ortu' => $sIdx < 4,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $raporCount++;
                }
            }

            // 4. Pertemuan KBM / Presensi Kelas (2 sesi pertemuan per rombel)
            $schedule = ClassSchedule::where('kelas_id', $kelas->id)->first();
            if ($schedule) {
                for ($m = 1; $m <= 2; $m++) {
                    $attDate = Carbon::today()->subDays($m)->toDateString();
                    if (! DB::table('lesson_attendance_sessions')->where('schedule_id', $schedule->id)->where('meeting_number', $m)->exists()) {
                        DB::table('lesson_attendance_sessions')->insert([
                            'id' => (string) Str::uuid(),
                            'schedule_id' => $schedule->id,
                            'attendance_date' => $attDate,
                            'meeting_number' => $m,
                            'learning_material' => "Materi Pertemuan ke-{$m} ({$kelas->nama_kelas})",
                            'learning_activity' => 'Diskusi interaktif dan evaluasi pemahaman siswa',
                            'meeting_notes' => "[DUMMY] KBM berjalan kondusif di {$kelas->nama_kelas}",
                            'topic' => "Topik Pertemuan {$m}",
                            'status' => 'final',
                            'attendance_method' => 'rollcall',
                            'finalized_at' => now(),
                            'metadata' => json_encode([
                                'is_dummy' => true,
                                'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $kbmCount++;
                    }
                }
            }
        }

        $this->command?->info(
            "StagingDummySemesterSeeder selesai: {$penugasanCount} penugasan, {$pengumpulanCount} pengumpulan, {$kisiCount} kisi-kisi, {$soalCount} bank soal, {$ujianCount} ujian CBT, {$sesiCount} sesi ujian, {$raporCount} rapor, {$kbmCount} sesi KBM."
        );
    }
}
