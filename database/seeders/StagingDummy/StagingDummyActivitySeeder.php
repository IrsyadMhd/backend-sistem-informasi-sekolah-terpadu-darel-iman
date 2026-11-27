<?php

namespace Database\Seeders\StagingDummy;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MunaqasyahTahfizh;
use App\Models\MutabaahDailyHeader;
use App\Models\MutabaahTemplate;
use App\Models\Semester;
use App\Models\Student;
use App\Models\TahfizhAyahAchievement;
use App\Models\TahfizhDailyLog;
use App\Models\TahfizhExam;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StagingDummyActivitySeeder extends Seeder
{
    public function run(): void
    {
        $academicYear = AcademicYear::where('is_active', true)->first();
        $semester = $academicYear
            ? Semester::where('academic_year_id', $academicYear->id)->where('is_active', true)->first()
            : null;
        $mutabaahTemplateId = MutabaahTemplate::value('id');
        $supervisorAssignmentId = DB::table('mutabaah_supervisor_assignments')->value('id');
        $worshipTemplateId = DB::table('worship_attendance_templates')->value('id');
        $fallbackClassId = DB::table('classes')->value('id');
        $fallbackLegacyTeacherId = DB::table('teachers')->value('id');

        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get();

        $tahfizhLogs = 0;
        $mutabaahCount = 0;
        $worshipCount = 0;
        $permitCount = 0;
        $attendanceCount = 0;
        $noteCount = 0;

        $surahSamples = [
            [78, 'An-Naba', 1, 20, 30],
            [79, 'An-Naziat', 1, 25, 30],
            [80, 'Abasa', 1, 20, 30],
            [87, 'Al-Ala', 1, 19, 30],
            [88, 'Al-Ghasyiyah', 1, 26, 30],
            [89, 'Al-Fajr', 1, 15, 30],
            [67, 'Al-Mulk', 1, 15, 29],
            [68, 'Al-Qalam', 1, 20, 29],
        ];

        $teacherNotes = [
            'Lancar, tajwid dan makhraj sudah baik',
            'Murajaah konsisten, siap lanjut ayat berikutnya',
            'Perlu penguatan mad thabi\'i, secara umum baik',
            'Sangat lancar dan tartil',
        ];

        $days = [
            Carbon::today(),
            Carbon::today()->subDay(),
            Carbon::today()->subDays(2),
        ];

        foreach ($units as $uIdx => $unit) {
            $isBoarding = ($unit->program_type === 'boarding');
            $teacher = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->first();

            $classes = Kelas::where('unit_pendidikan_id', $unit->id)->orderBy('kode_kelas')->get();
            if ($classes->isEmpty()) {
                continue;
            }

            // Sesi Presensi Ibadah per unit
            $worshipSessionId = null;
            if ($worshipTemplateId && $teacher) {
                $sessDay = Carbon::today()->subDays($uIdx + 1);
                $existingSessId = DB::table('worship_attendance_sessions')
                    ->where('template_id', $worshipTemplateId)
                    ->where('session_date', $sessDay->toDateString())
                    ->value('id');

                if ($existingSessId) {
                    $worshipSessionId = $existingSessId;
                } else {
                    $worshipSessionId = (string) Str::uuid();
                    DB::table('worship_attendance_sessions')->insert([
                        'id' => $worshipSessionId,
                        'template_id' => $worshipTemplateId,
                        'session_date' => $sessDay->toDateString(),
                        'scheduled_start_at' => $sessDay->copy()->setTime(12, 0),
                        'scheduled_end_at' => $sessDay->copy()->setTime(12, 45),
                        'opened_at' => $sessDay->copy()->setTime(12, 5),
                        'location_name' => "[DUMMY] Masjid {$unit->name}",
                        'supervisor_id' => $teacher->id,
                        'status' => 'closed',
                        'generated_automatically' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Loop SELURUH rombel di unit ini agar setiap kelas terasa hidup
            foreach ($classes as $cIdx => $kelas) {
                $students = Student::where('kelas_id', $kelas->id)->take(10)->get();
                $validClassId = ($kelas->id && DB::table('classes')->where('id', $kelas->id)->exists())
                    ? $kelas->id
                    : $fallbackClassId;

                foreach ($students as $sIdx => $student) {
                    $studentClassId = ($student->class_id && DB::table('classes')->where('id', $student->class_id)->exists())
                        ? $student->class_id
                        : $validClassId;

                    // A. Presensi Harian Siswa (10 siswa per rombel × 3 hari)
                    foreach ($days as $dIdx => $day) {
                        $dateStr = $day->toDateString();
                        if (! DB::table('attendances')->where('student_id', $student->id)->where('attendance_date', $dateStr)->exists()) {
                            $roll = ($uIdx + $cIdx + $sIdx + $dIdx) % 20;
                            $status = match (true) {
                                $roll === 0 => 'TERLAMBAT',
                                $roll === 1 => 'IZIN',
                                $roll === 2 => 'SAKIT',
                                default => 'HADIR',
                            };
                            DB::table('attendances')->insert([
                                'id' => (string) Str::uuid(),
                                'academic_year_id' => $academicYear?->id,
                                'semester_id' => $semester?->id,
                                'month' => (int) $day->format('n'),
                                'attendance_date' => $dateStr,
                                'student_id' => $student->id,
                                'class_id' => $studentClassId,
                                'unit_pendidikan_id' => $unit->id,
                                'tipe_presensi' => 'Siswa',
                                'status' => $status,
                                'attendance_method' => $sIdx % 2 === 0 ? 'RFID' : 'MANUAL',
                                'check_in_time' => $status === 'HADIR' ? $day->copy()->setTime(7, 10) : ($status === 'TERLAMBAT' ? $day->copy()->setTime(7, 40) : null),
                                'check_out_time' => in_array($status, ['HADIR', 'TERLAMBAT'], true) ? $day->copy()->setTime($isBoarding ? 15 : 14, 30) : null,
                                'keterangan' => $status === 'HADIR' ? 'Hadir tepat waktu [DUMMY]' : "Status {$status} [DUMMY]",
                                'metadata' => json_encode([
                                    'is_dummy' => true,
                                    'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                                ]),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $attendanceCount++;
                        }
                    }

                    // Untuk Tahfizh, Mutabaah, dan Ibadah: 5 siswa per rombel
                    if ($sIdx >= 5) {
                        continue;
                    }

                    $surah = $surahSamples[($uIdx + $cIdx + $sIdx) % count($surahSamples)];

                    // B. Tahfizh Daily Logs (3 hari riwayat per siswa)
                    foreach ($days as $dIdx => $day) {
                        $recordDate = $day->toDateString();
                        $log = TahfizhDailyLog::firstOrCreate(
                            [
                                'student_id' => $student->id,
                                'record_date' => $recordDate,
                                'hafalan_surah_number' => $surah[0],
                            ],
                            [
                                'academic_year_id' => $academicYear?->id,
                                'semester_id' => $semester?->id,
                                'class_id' => $studentClassId,
                                'teacher_id' => $teacher?->id,
                                'day_name' => $day->locale('id')->dayName,
                                'tilawah_text' => "QS. {$surah[1]} ayat {$surah[2]}-{$surah[3]}",
                                'tilawah_baris' => 12 + ($sIdx * 2),
                                'hafalan_surah_name' => $surah[1],
                                'hafalan_ayah_start' => $surah[2],
                                'hafalan_ayah_end' => $surah[3],
                                'hafalan_baris' => 10 + $dIdx,
                                'murajaah_text' => "Murajaah Juz {$surah[4]} ({$surah[1]})",
                                'murajaah_lembar' => 1,
                                'notes_teacher' => $teacherNotes[($sIdx + $dIdx) % count($teacherNotes)] . ' [DUMMY]',
                                'status' => 'finalized',
                                'metadata' => [
                                    'is_dummy' => true,
                                    'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                                ],
                            ]
                        );
                        if ($log->wasRecentlyCreated) {
                            $tahfizhLogs++;
                        }

                        if ($dIdx === 0) {
                            for ($ayah = $surah[2]; $ayah <= min($surah[2] + 2, $surah[3]); $ayah++) {
                                TahfizhAyahAchievement::firstOrCreate(
                                    [
                                        'student_id' => $student->id,
                                        'surah_number' => $surah[0],
                                        'ayah_number' => $ayah,
                                    ],
                                    [
                                        'academic_year_id' => $academicYear?->id,
                                        'semester_id' => $semester?->id,
                                        'class_id' => $kelas->id,
                                        'source_log_id' => $log->id,
                                        'juz_number' => $surah[4],
                                        'status' => 'hafal',
                                        'validated_at' => now(),
                                        'metadata' => [
                                            'is_dummy' => true,
                                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                                        ],
                                    ]
                                );
                            }
                        }
                    }

                    // C. Tahfizh Exam & Munaqasyah (siswa pertama tiap rombel)
                    if ($sIdx === 0 && $teacher) {
                        TahfizhExam::firstOrCreate(
                            [
                                'student_id' => $student->id,
                                'juz_number' => $surah[4],
                                'exam_type' => 'tasmi_1_juz',
                            ],
                            [
                                'examiner_id' => $teacher->id,
                                'tajwid_grade' => 'A',
                                'makhraj_grade' => 'A',
                                'final_score' => 88 + ($cIdx % 10),
                                'notes' => "Lulus tasmi Juz {$surah[4]} [DUMMY]",
                            ]
                        );

                        MunaqasyahTahfizh::firstOrCreate(
                            [
                                'nomor_munaqasyah' => sprintf('DMY-MNQ-%03d-%02d', $uIdx + 1, $cIdx + 1),
                            ],
                            [
                                'student_id' => $student->id,
                                'nama_santri' => $student->full_name,
                                'nis' => $student->nis,
                                'education_unit_id' => $unit->id,
                                'kelas_id' => $kelas->id,
                                'nama_kelas' => $kelas->nama_kelas,
                                'juz_diuji' => $surah[4],
                                'tanggal_ujian' => Carbon::today()->toDateString(),
                                'penguji_employee_id' => $teacher->id,
                                'nama_penguji' => $teacher->nama_lengkap,
                                'nilai_tajwid' => 88,
                                'nilai_fashahah' => 90,
                                'nilai_kelancaran' => 91,
                                'nilai_akhir' => 90,
                                'predikat' => 'Mumtaz',
                                'status' => 'lulus',
                                'catatan_dewan_penguji' => 'Sangat baik [DUMMY]',
                                'metadata' => [
                                    'is_dummy' => true,
                                    'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                                ],
                            ]
                        );
                    }

                    // D. Mutabaah Yaumiyyah (5 siswa per rombel × 3 hari)
                    if ($mutabaahTemplateId && $supervisorAssignmentId) {
                        foreach ($days as $dIdx => $day) {
                            $good = 7 + (($sIdx + $dIdx) % 4); // 7..10
                            $less = 10 - $good;
                            $header = MutabaahDailyHeader::firstOrCreate(
                                [
                                    'student_id' => $student->id,
                                    'activity_date' => $day->toDateString(),
                                ],
                                [
                                    'template_id' => $mutabaahTemplateId,
                                    'supervisor_assignment_id' => $supervisorAssignmentId,
                                    'education_unit_id' => $unit->id,
                                    'kelas_id' => $studentClassId,
                                    'rombel_id' => $kelas->id,
                                    'academic_year_id' => $academicYear?->id,
                                    'semester_id' => $semester?->id,
                                    'status' => $dIdx === 2 ? 'parent_signed' : 'finalized',
                                    'total_items' => 10,
                                    'good_count' => $good,
                                    'less_count' => $less,
                                    'not_done_count' => 0,
                                    'na_count' => 0,
                                    'score' => 75 + ($good * 2.3),
                                    'supervisor_notes' => 'Mutabaah harian konsisten [DUMMY]',
                                    'finalized_at' => now(),
                                ]
                            );
                            if ($header->wasRecentlyCreated) {
                                $mutabaahCount++;
                            }
                        }
                    }

                    // E. Presensi Ibadah
                    if ($worshipSessionId && ! DB::table('worship_attendance_details')->where('session_id', $worshipSessionId)->where('student_id', $student->id)->exists()) {
                        DB::table('worship_attendance_details')->insert([
                            'id' => (string) Str::uuid(),
                            'session_id' => $worshipSessionId,
                            'student_id' => $student->id,
                            'attendance_status' => $sIdx === 4 ? 'excused' : 'present',
                            'attended_at' => now(),
                            'method' => 'manual',
                            'notes' => '[DUMMY] Shalat berjamaah',
                            'is_private' => false,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $worshipCount++;
                    }

                    // F. Buku Penghubung / Catatan Siswa (2 siswa pertama tiap rombel)
                    if ($sIdx < 2 && $fallbackLegacyTeacherId) {
                        $title = $sIdx === 0
                            ? 'Perkembangan Hafalan & Kedisiplinan [DUMMY]'
                            : 'Apresiasi Keaktifan Kelas [DUMMY]';
                        if (! DB::table('student_notes')->where('student_id', $student->id)->where('title', $title)->exists()) {
                            DB::table('student_notes')->insert([
                                'id' => (string) Str::uuid(),
                                'student_id' => $student->id,
                                'teacher_id' => $fallbackLegacyTeacherId,
                                'education_unit_id' => $unit->id,
                                'academic_year_id' => $academicYear?->id,
                                'semester_id' => $semester?->id,
                                'date' => Carbon::today()->toDateString(),
                                'category' => $sIdx === 0 ? 'Tahfizh' : 'Akademik',
                                'title' => $title,
                                'content' => 'Ananda menunjukkan perkembangan positif dalam KBM dan murajaah pekan ini.',
                                'note' => 'Ananda menunjukkan perkembangan positif dalam KBM dan murajaah pekan ini.',
                                'priority' => 'medium',
                                'visible_to_parent' => true,
                                'visible_to_student' => true,
                                'metadata' => json_encode([
                                    'is_dummy' => true,
                                    'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                                ]),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $noteCount++;
                        }
                    }

                    // G. Izin Asrama (khusus Boarding, 2 siswa pertama tiap rombel)
                    if ($isBoarding && $sIdx < 2 && $teacher) {
                        $permitNum = sprintf('DMY-IZN-%03d-%02d-%d', $uIdx + 1, $cIdx + 1, $sIdx + 1);
                        if (! DB::table('dormitory_permits')->where('permit_number', $permitNum)->exists()) {
                            DB::table('dormitory_permits')->insert([
                                'id' => (string) Str::uuid(),
                                'student_id' => $student->id,
                                'unit_pendidikan_id' => $unit->id,
                                'permit_number' => $permitNum,
                                'permit_type' => $sIdx === 0 ? 'pulang_berkala' : 'pesiar_mingguan',
                                'destination' => $sIdx === 0 ? 'Rumah Orang Tua (Padang)' : 'Area Sekitar Pondok',
                                'scheduled_departure_at' => Carbon::today()->addDays(2)->setTime(16, 0),
                                'scheduled_return_at' => Carbon::today()->addDays($sIdx === 0 ? 4 : 2)->setTime(17, 0),
                                'guardian_name' => 'Wali Santri',
                                'guardian_phone' => '081300000001',
                                'guardian_relation' => 'Ayah',
                                'notes' => '[DUMMY] Izin santri terverifikasi musyrif',
                                'approved_by_musyrif_id' => $teacher->id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $permitCount++;
                        }
                    }
                }
            }
        }

        $this->command?->info(
            "StagingDummyActivitySeeder selesai: {$attendanceCount} presensi siswa, {$tahfizhLogs} log tahfizh, {$mutabaahCount} mutabaah, {$worshipCount} presensi ibadah, {$noteCount} catatan siswa, {$permitCount} izin asrama."
        );
    }
}
