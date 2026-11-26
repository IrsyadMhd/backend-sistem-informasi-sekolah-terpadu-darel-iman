<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\EducationProgramSetting;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\EmployeeTeaching;
use App\Models\Kelas;
use App\Models\MutabaahAgendaItem;
use App\Models\MutabaahAssessmentPeriod;
use App\Models\MutabaahCategory;
use App\Models\MutabaahInputRule;
use App\Models\MutabaahSupervisorAssignment;
use App\Models\MutabaahTemplate;
use App\Models\MutabaahTemplateAssignment;
use App\Models\MutabaahTemplateItem;
use App\Models\ParentModel;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class IntegratedOperationalSimulationSeeder extends Seeder
{
    public const DATASET_ID = 'simsit_integrated_ops_2026';
    public const PASSWORD_PLAIN = 'SimsitOps2026!';

    public function run(): void
    {
        if (! app()->environment('simulation')) {
            throw new \RuntimeException('IntegratedOperationalSimulationSeeder hanya boleh dijalankan pada environment simulation.');
        }

        $manifest = [
            'dataset_id' => self::DATASET_ID,
            'seeded_at' => now()->toIso8601String(),
            'users' => [],
            'employees' => [],
            'parents' => [],
            'students' => [],
            'schedules' => [],
            'mutabaah' => [],
        ];

        DB::transaction(function () use (&$manifest) {
            $ay = AcademicYear::where('is_active', true)->first() ?? AcademicYear::firstOrFail();
            $sem = Semester::where('is_active', true)->first() ?? Semester::firstOrFail();
            $passwordHash = Hash::make(self::PASSWORD_PLAIN);

            $units = [
                'SDIT' => EducationUnit::where('code', 'SDIT-01')->firstOrFail(),
                'SMPIT' => EducationUnit::where('code', 'SMPIT-01')->firstOrFail(),
                'SMAIT' => EducationUnit::where('code', 'SMAIT-01')->firstOrFail(),
                'PONPES' => EducationUnit::where('code', 'PONPES-PA')->firstOrFail(),
            ];

            $classes = [
                'SDIT' => Kelas::where('unit_pendidikan_id', $units['SDIT']->id)->orderBy('nama_kelas')->firstOrFail(),
                'SMPIT' => Kelas::where('unit_pendidikan_id', $units['SMPIT']->id)->orderBy('nama_kelas')->firstOrFail(),
                'SMAIT' => Kelas::where('unit_pendidikan_id', $units['SMAIT']->id)->orderBy('nama_kelas')->firstOrFail(),
                'PONPES' => Kelas::where('unit_pendidikan_id', $units['PONPES']->id)->orderBy('nama_kelas')->firstOrFail(),
            ];

            // 1. Seed Staff Accounts
            $staffSpecs = [
                ['email' => 'abdul.rahman@simsit.id', 'name' => 'Abdul Rahman', 'role' => 'Pengurus Yayasan', 'unit_key' => null, 'niy' => 'NIY-OPS-001', 'phone' => '081270002001'],
                ['email' => 'hendra.wijaya@simsit.id', 'name' => 'Hendra Wijaya', 'role' => 'Divisi Pendidikan', 'unit_key' => null, 'niy' => 'NIY-OPS-002', 'phone' => '081270002002'],
                ['email' => 'siti.rahmawati@simsit.id', 'name' => 'Siti Rahmawati', 'role' => 'Kepala Sekolah', 'unit_key' => 'SDIT', 'niy' => 'NIY-OPS-003', 'phone' => '081270002003'],
                ['email' => 'm.arifin@simsit.id', 'name' => 'Muhammad Arifin', 'role' => 'Kepala Sekolah', 'unit_key' => 'PONPES', 'niy' => 'NIY-OPS-004', 'phone' => '081270002004'],
                ['email' => 'fitria.nabila@simsit.id', 'name' => 'Fitria Nabila', 'role' => 'Tata Usaha', 'unit_key' => 'SDIT', 'niy' => 'NIY-OPS-005', 'phone' => '081270002005'],
                ['email' => 'ahmad.fadli@simsit.id', 'name' => 'Ahmad Fadli', 'role' => 'Tata Usaha', 'unit_key' => 'PONPES', 'niy' => 'NIY-OPS-006', 'phone' => '081270002006'],
                ['email' => 'dewi.sdit@simsit.id', 'name' => 'Dewi Anggraini', 'role' => 'Wali Kelas', 'unit_key' => 'SDIT', 'niy' => 'NIY-OPS-007', 'phone' => '081270002007', 'walas_of' => 'SDIT'],
                ['email' => 'budi.smpit@simsit.id', 'name' => 'Budi Hartono', 'role' => 'Wali Kelas', 'unit_key' => 'SMPIT', 'niy' => 'NIY-OPS-008', 'phone' => '081270002008', 'walas_of' => 'SMPIT'],
                ['email' => 'rina.smait@simsit.id', 'name' => 'Rina Marlina', 'role' => 'Wali Kelas', 'unit_key' => 'SMAIT', 'niy' => 'NIY-OPS-009', 'phone' => '081270002009', 'walas_of' => 'SMAIT'],
                ['email' => 'zulkifli.ponpes@simsit.id', 'name' => 'Zulkifli Hasan', 'role' => 'Wali Kelas', 'unit_key' => 'PONPES', 'niy' => 'NIY-OPS-010', 'phone' => '081270002010', 'walas_of' => 'PONPES'],
                ['email' => 'nurul.sdit@simsit.id', 'name' => 'Nurul Hidayah', 'role' => 'Guru', 'unit_key' => 'SDIT', 'niy' => 'NIY-OPS-011', 'phone' => '081270002011', 'teach_of' => 'SDIT'],
                ['email' => 'fajar.smpit@simsit.id', 'name' => 'Fajar Nugroho', 'role' => 'Guru', 'unit_key' => 'SMPIT', 'niy' => 'NIY-OPS-012', 'phone' => '081270002012', 'teach_of' => 'SMPIT'],
                ['email' => 'eko.smait@simsit.id', 'name' => 'Eko Prasetyo', 'role' => 'Guru', 'unit_key' => 'SMAIT', 'niy' => 'NIY-OPS-013', 'phone' => '081270002013', 'teach_of' => 'SMAIT'],
                ['email' => 'lukman.ponpes@simsit.id', 'name' => 'Lukman Hakim', 'role' => 'Guru', 'unit_key' => 'PONPES', 'niy' => 'NIY-OPS-014', 'phone' => '081270002014', 'teach_of' => 'PONPES'],
                ['email' => 'umar.musyrif@simsit.id', 'name' => 'Umar Faruq', 'role' => 'Musyrif', 'unit_key' => 'PONPES', 'niy' => 'NIY-OPS-015', 'phone' => '081270002015'],
                ['email' => 'hafiz.tahfizh@simsit.id', 'name' => 'Hafiz Maulana', 'role' => 'Guru Tahfizh', 'unit_key' => 'SDIT', 'niy' => 'NIY-OPS-016', 'phone' => '081270002016'],
            ];

            $staffMap = [];
            foreach ($staffSpecs as $spec) {
                $role = Role::where('name', $spec['role'])->first();
                if (! $role) {
                    throw new \RuntimeException("Role [{$spec['role']}] tidak ditemukan.");
                }
                $unitId = $spec['unit_key'] ? $units[$spec['unit_key']]->id : null;

                $user = User::updateOrCreate(
                    ['email' => $spec['email']],
                    [
                        'name' => $spec['name'],
                        'password' => $passwordHash,
                        'is_active' => true,
                        'phone' => $spec['phone'],
                        'metadata' => ['dataset_id' => self::DATASET_ID, 'unit_id' => $unitId],
                        'email_verified_at' => now(),
                    ]
                );
                $user->syncRoles([$role]);

                $emp = Employee::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'niy' => $spec['niy'],
                        'nama_lengkap' => $spec['name'],
                        'nama_panggilan' => Str::before($spec['name'], ' '),
                        'jenis_kelamin' => in_array($spec['name'], ['Siti Rahmawati', 'Fitria Nabila', 'Dewi Anggraini', 'Rina Marlina', 'Nurul Hidayah']) ? 'P' : 'L',
                        'unit_id' => $unitId,
                        'status_pegawai' => 'Tetap',
                        'status' => 'Aktif',
                        'no_hp' => $spec['phone'],
                        'email' => $spec['email'],
                        'role_id' => $role->id,
                        'metadata' => ['dataset_id' => self::DATASET_ID],
                    ]
                );

                if (! empty($spec['walas_of'])) {
                    $k = $classes[$spec['walas_of']];
                    $k->update(['wali_kelas_id' => $emp->id]);
                }

                if (! empty($spec['teach_of'])) {
                    $u = $units[$spec['teach_of']];
                    $k = $classes[$spec['teach_of']];
                    $subj = Subject::where('unit_pendidikan_id', $u->id)->first();
                    if ($subj) {
                        EmployeeTeaching::firstOrCreate([
                            'employee_id' => $emp->id,
                            'subject_id' => $subj->id,
                            'academic_year_id' => $ay->id,
                            'semester_id' => $sem->id,
                        ], [
                            'aktif' => true,
                        ]);
                    }
                }

                $staffMap[$spec['email']] = ['user' => $user, 'employee' => $emp];
                $manifest['users'][] = $user->id;
                $manifest['employees'][] = $emp->id;
            }

            // 2. Seed 1 Parent Account (Ahmad Fauzan)
            $parentRole = Role::where('name', 'Orang Tua')->firstOrFail();
            $parentUser = User::updateOrCreate(
                ['email' => 'ahmad.fauzan@simsit.id'],
                [
                    'name' => 'Ahmad Fauzan',
                    'password' => $passwordHash,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );
            $parentUser->syncRoles([$parentRole]);
            $manifest['users'][] = $parentUser->id;

            $parent = ParentModel::updateOrCreate(
                ['user_id' => $parentUser->id],
                [
                    'full_name' => 'Ahmad Fauzan',
                    'phone' => '081270001001',
                    'email' => 'ahmad.fauzan@simsit.id',
                    'occupation' => 'Wiraswasta',
                    'address' => 'Jl. Khatib Sulaiman No. 45, Kota Padang',
                    'metadata' => ['dataset_id' => self::DATASET_ID],
                ]
            );
            $manifest['parents'][] = $parent->id;

            // 3. Seed 8 Students linked to Ahmad Fauzan
            $studentRole = Role::where('name', 'Siswa')->firstOrFail();
            $studentSpecs = [
                ['unit_key' => 'SDIT', 'nis' => '260101001', 'nisn' => '0016010001', 'pay_nis' => 'PAY260101001', 'name' => 'Muhammad Arkan', 'gender' => 'male', 'email' => 'arkan.sdit@simsit.id', 'bill_status' => 'UNPAID'],
                ['unit_key' => 'SDIT', 'nis' => '260101002', 'nisn' => '0016010002', 'pay_nis' => 'PAY260101002', 'name' => 'Aisyah Humaira', 'gender' => 'female', 'email' => 'aisyah.sdit@simsit.id', 'bill_status' => 'PAID'],
                ['unit_key' => 'SMPIT', 'nis' => '260201001', 'nisn' => '0012010001', 'pay_nis' => 'PAY260201001', 'name' => 'Fadhilaturrahman', 'gender' => 'male', 'email' => 'fadhil.smpit@simsit.id', 'bill_status' => 'UNPAID'],
                ['unit_key' => 'SMPIT', 'nis' => '260201002', 'nisn' => '0012010002', 'pay_nis' => 'PAY260201002', 'name' => 'Zahra Nabila', 'gender' => 'female', 'email' => 'zahra.smpit@simsit.id', 'bill_status' => 'PAID'],
                ['unit_key' => 'SMAIT', 'nis' => '260301001', 'nisn' => '0009010001', 'pay_nis' => 'PAY260301001', 'name' => 'Rizki Pratama', 'gender' => 'male', 'email' => 'rizki.smait@simsit.id', 'bill_status' => 'UNPAID'],
                ['unit_key' => 'SMAIT', 'nis' => '260301002', 'nisn' => '0009010002', 'pay_nis' => 'PAY260301002', 'name' => 'Salma Khairunnisa', 'gender' => 'female', 'email' => 'salma.smait@simsit.id', 'bill_status' => 'PAID'],
                ['unit_key' => 'PONPES', 'nis' => '260401001', 'nisn' => '0010010001', 'pay_nis' => 'PAY260401001', 'name' => 'Hendra Saputra', 'gender' => 'male', 'email' => 'hendra.ponpes@simsit.id', 'bill_status' => 'UNPAID'],
                ['unit_key' => 'PONPES', 'nis' => '260401002', 'nisn' => '0010010002', 'pay_nis' => 'PAY260401002', 'name' => 'Ibrahim Al-Farizi', 'gender' => 'male', 'email' => 'ibrahim.ponpes@simsit.id', 'bill_status' => 'PAID'],
            ];

            foreach ($studentSpecs as $spec) {
                $unit = $units[$spec['unit_key']];
                $kelas = $classes[$spec['unit_key']];

                $sUser = User::updateOrCreate(
                    ['email' => $spec['email']],
                    [
                        'name' => $spec['name'],
                        'password' => $passwordHash,
                        'is_active' => true,
                        'metadata' => ['dataset_id' => self::DATASET_ID, 'unit_id' => $unit->id],
                        'email_verified_at' => now(),
                    ]
                );
                $sUser->syncRoles([$studentRole]);
                $manifest['users'][] = $sUser->id;

                $student = Student::updateOrCreate(
                    ['nis' => $spec['nis']],
                    [
                        'user_id' => $sUser->id,
                        'parent_id' => $parent->id,
                        'unit_id' => $unit->id,
                        'kelas_id' => $kelas->id,
                        'nisn' => $spec['nisn'],
                        'full_name' => $spec['name'],
                        'gender' => $spec['gender'],
                        'birth_date' => '2012-05-15',
                        'birth_place' => 'Padang',
                        'address' => 'Jl. Khatib Sulaiman No. 45, Kota Padang',
                        'tahun_masuk' => 2026,
                        'is_active' => true,
                        'metadata' => [
                            'dataset_id' => self::DATASET_ID,
                            'nis_pembayaran' => $spec['pay_nis'],
                            'pembiayaan' => ['nis_pembayaran' => $spec['pay_nis']],
                            'simulation_bill_scenario' => $spec['bill_status'],
                        ],
                    ]
                );
                $manifest['students'][] = $student->id;

                DB::table('student_parents')->updateOrInsert(
                    ['student_id' => $student->id, 'parent_id' => $parent->id],
                    [
                        'id' => (string) Str::uuid(),
                        'relationship_type' => 'father',
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            // 4. Seed Full Monday-Saturday (1..6) Operational Schedules for each unit's class
            $scheduleTemplates = [
                'fullday' => [
                    ['07:00:00', '07:15:00', 'routine', 'Kedatangan & Penyambutan Siswa'],
                    ['07:15:00', '07:30:00', 'routine', 'Presensi Pagi & Doa'],
                    ['07:30:00', '08:00:00', 'activity', 'Pembiasaan Pagi & Shalat Dhuha'],
                    ['08:00:00', '09:00:00', 'activity', 'Tahfizh & Murajaah Al-Qur\'an'],
                    ['09:00:00', '09:30:00', 'break', 'Istirahat Pertama'],
                    ['09:30:00', '11:30:00', 'kbm', null],
                    ['11:30:00', '12:45:00', 'routine', 'Shalat Zuhur Berjamaah & Makan Siang'],
                    ['12:45:00', '14:15:00', 'kbm', null],
                    ['14:15:00', '15:00:00', 'activity', 'Penugasan, Evaluasi & Kepulangan'],
                ],
                'boarding' => [
                    ['04:30:00', '05:30:00', 'routine', 'Bangun Pagi, Qiyamul Lail & Shalat Subuh'],
                    ['05:30:00', '06:30:00', 'activity', 'Halaqah Tahfizh & Murajaah Pagi'],
                    ['06:30:00', '07:15:00', 'break', 'Mandi & Sarapan Pagi Asrama'],
                    ['07:15:00', '09:30:00', 'kbm', null],
                    ['09:30:00', '10:00:00', 'break', 'Istirahat Pagi'],
                    ['10:00:00', '12:00:00', 'kbm', null],
                    ['12:00:00', '13:30:00', 'routine', 'Shalat Zuhur, Makan Siang & Qailulah'],
                    ['13:30:00', '15:00:00', 'kbm', null],
                    ['15:00:00', '17:30:00', 'activity', 'Kegiatan Asrama & Ekstrakurikuler Sore'],
                    ['18:00:00', '19:30:00', 'activity', 'Shalat Maghrib, Murajaah & Mutabaah Yaumiyah'],
                    ['19:30:00', '21:00:00', 'activity', 'Evaluasi Malam & Belajar Mandiri Asrama'],
                    ['21:30:00', '04:30:00', 'routine', 'Istirahat Malam Asrama'],
                ],
            ];

            $teacherEmails = [
                'SDIT' => 'nurul.sdit@simsit.id',
                'SMPIT' => 'fajar.smpit@simsit.id',
                'SMAIT' => 'eko.smait@simsit.id',
                'PONPES' => 'lukman.ponpes@simsit.id',
            ];
            $walasEmails = [
                'SDIT' => 'dewi.sdit@simsit.id',
                'SMPIT' => 'budi.smpit@simsit.id',
                'SMAIT' => 'rina.smait@simsit.id',
                'PONPES' => 'zulkifli.ponpes@simsit.id',
            ];

            foreach ($units as $key => $unit) {
                $kelas = $classes[$key];
                $subj = Subject::where('unit_pendidikan_id', $unit->id)->first();
                $teacherEmp = $staffMap[$teacherEmails[$key]]['employee'];
                $walasEmp = $staffMap[$walasEmails[$key]]['employee'];
                $musyrifEmp = $staffMap['umar.musyrif@simsit.id']['employee'];
                $slots = $key === 'PONPES' ? $scheduleTemplates['boarding'] : $scheduleTemplates['fullday'];

                foreach ([1, 2, 3, 4, 5, 6] as $day) {
                    foreach ($slots as $slot) {
                        [$start, $end, $type, $actName] = $slot;
                        $pic = $type === 'kbm' ? $teacherEmp : ($key === 'PONPES' && $type !== 'kbm' ? $musyrifEmp : $walasEmp);
                        $sched = ClassSchedule::firstOrCreate(
                            [
                                'kelas_id' => $kelas->id,
                                'day_of_week' => $day,
                                'time_start' => $start,
                                'time_end' => $end,
                            ],
                            [
                                'employee_id' => $pic->id,
                                'subject_id' => $type === 'kbm' ? $subj?->id : null,
                                'academic_year_id' => $ay->id,
                                'semester_id' => $sem->id,
                                'activity_type' => $type,
                                'activity_name' => $actName ?? ($subj?->name ?? 'Pembelajaran KBM'),
                                'is_active' => true,
                                'metadata' => ['dataset_id' => self::DATASET_ID],
                            ]
                        );
                        $manifest['schedules'][] = $sched->id;
                    }
                }
            }

            // 5. Seed Mutabaah Categories, Agenda Items, Templates, Period, Rules, & Supervisor Assignments
            $catHome = MutabaahCategory::firstOrCreate(
                ['code' => 'OPS-HOME'],
                ['name' => 'Amalan Rumah & Ibadah Harian', 'description' => 'Kegiatan ibadah dan belajar anak di rumah', 'sort_order' => 1, 'is_active' => true]
            );
            $catBoarding = MutabaahCategory::firstOrCreate(
                ['code' => 'OPS-ASRAMA'],
                ['name' => 'Pembinaan Asrama & Kepesantrenan', 'description' => 'Kegiatan asrama santri bersama Musyrif', 'sort_order' => 2, 'is_active' => true]
            );

            $homeItemsSpec = [
                ['code' => 'OPS-SHOLAT-WAJIB', 'name' => 'Salat Wajib 5 Waktu', 'input_type' => 'status'],
                ['code' => 'OPS-TILAWAH', 'name' => 'Tilawah Al-Qur\'an', 'input_type' => 'status'],
                ['code' => 'OPS-HAFALAN', 'name' => 'Hafalan Baru', 'input_type' => 'status'],
                ['code' => 'OPS-MURAJAAH', 'name' => 'Murajaah Hafalan', 'input_type' => 'status'],
                ['code' => 'OPS-BELAJAR', 'name' => 'Belajar Mandiri di Rumah', 'input_type' => 'status'],
                ['code' => 'OPS-TUGAS', 'name' => 'Penyelesaian Tugas Sekolah', 'input_type' => 'status'],
                ['code' => 'OPS-ADAB', 'name' => 'Adab kepada Orang Tua & Guru', 'input_type' => 'status'],
                ['code' => 'OPS-MANDIRI', 'name' => 'Kemandirian & Kebersihan Diri', 'input_type' => 'status'],
            ];

            $homeAgendaItems = [];
            foreach ($homeItemsSpec as $idx => $spec) {
                $homeAgendaItems[] = MutabaahAgendaItem::firstOrCreate(
                    ['code' => $spec['code']],
                    [
                        'category_id' => $catHome->id,
                        'name' => $spec['name'],
                        'input_type' => $spec['input_type'],
                        'sort_order' => $idx + 1,
                        'is_active' => true,
                    ]
                );
            }

            $boardingAgenda = MutabaahAgendaItem::firstOrCreate(
                ['code' => 'OPS-QIYAMUL-LAIL'],
                [
                    'category_id' => $catBoarding->id,
                    'name' => 'Qiyamul Lail & Shalat Subuh Berjamaah',
                    'input_type' => 'status',
                    'sort_order' => 1,
                    'is_active' => true,
                ]
            );

            foreach ($units as $key => $unit) {
                $kelas = $classes[$key];
                $isBoarding = $key === 'PONPES';

                EducationProgramSetting::updateOrCreate(
                    ['education_unit_id' => $unit->id, 'class_id' => null],
                    [
                        'program_type' => $isBoarding ? 'boarding' : 'fullday',
                        'effective_from' => '2026-07-01',
                        'effective_until' => '2027-06-30',
                        'is_active' => true,
                        'created_by' => $staffMap['fitria.nabila@simsit.id']['user']->id,
                    ]
                );

                $tpl = MutabaahTemplate::firstOrCreate(
                    ['code' => "OPS-TPL-{$unit->code}"],
                    [
                        'education_unit_id' => $unit->id,
                        'unit_id' => $unit->id,
                        'name' => "Template Mutabaah Operasional {$unit->code}",
                        'academic_year_id' => $ay->id,
                        'semester_id' => $sem->id,
                        'is_active' => true,
                        'description' => 'Template operasional simulasi',
                    ]
                );

                $itemsForTpl = $isBoarding ? array_merge($homeAgendaItems, [$boardingAgenda]) : $homeAgendaItems;
                foreach ($itemsForTpl as $idx => $ag) {
                    MutabaahTemplateItem::firstOrCreate(
                        ['template_id' => $tpl->id, 'agenda_item_id' => $ag->id],
                        ['sort_order' => $idx + 1, 'is_required' => true, 'weight' => 10, 'is_active' => true]
                    );
                }

                MutabaahTemplateAssignment::firstOrCreate(
                    ['template_id' => $tpl->id, 'education_unit_id' => $unit->id, 'rombel_id' => $kelas->id],
                    [
                        'academic_year_id' => $ay->id,
                        'semester_id' => $sem->id,
                        'kelas_id' => $kelas->id,
                        'start_date' => '2026-07-01',
                        'end_date' => '2027-06-30',
                        'priority' => 100,
                        'is_active' => true,
                    ]
                );

                $period = MutabaahAssessmentPeriod::firstOrCreate(
                    ['education_unit_id' => $unit->id, 'name' => "Periode Harian Operasional {$unit->code}"],
                    [
                        'template_id' => $tpl->id,
                        'academic_year_id' => $ay->id,
                        'semester_id' => $sem->id,
                        'period_type' => 'daily',
                        'scope' => 'unit',
                        'start_date' => '2026-07-01',
                        'end_date' => '2027-06-30',
                        'priority' => 100,
                        'is_active' => true,
                        'created_by' => $staffMap['fitria.nabila@simsit.id']['user']->id,
                    ]
                );

                foreach ($itemsForTpl as $ag) {
                    MutabaahInputRule::updateOrCreate(
                        [
                            'assessment_period_id' => $period->id,
                            'agenda_item_id' => $ag->id,
                        ],
                        [
                            'program_type' => $isBoarding ? 'boarding' : 'fullday',
                            'location' => $isBoarding ? 'boarding' : 'home',
                            'input_source' => $isBoarding ? 'musyrif' : 'parent',
                            'requires_verification' => ! $isBoarding,
                            'priority' => 100,
                            'is_active' => true,
                            'created_by' => $staffMap['fitria.nabila@simsit.id']['user']->id,
                        ]
                    );
                }

                $supEmp = $isBoarding
                    ? $staffMap['umar.musyrif@simsit.id']['employee']
                    : $staffMap[$walasEmails[$key]]['employee'];

                MutabaahSupervisorAssignment::firstOrCreate(
                    [
                        'employee_id' => $supEmp->id,
                        'education_unit_id' => $unit->id,
                        'rombel_id' => $kelas->id,
                    ],
                    [
                        'supervisor_type' => $isBoarding ? 'musyrif' : 'wali_kelas',
                        'kelas_id' => $kelas->id,
                        'academic_year_id' => $ay->id,
                        'semester_id' => $sem->id,
                        'template_id' => $tpl->id,
                        'start_date' => '2026-07-01',
                        'end_date' => '2027-06-30',
                        'can_input' => true,
                        'can_finalize' => true,
                        'status' => 'active',
                    ]
                );
            }
        });

        // Copy JSON fixture to runtime simulation storage if not present
        $seedJson = database_path('seeders/fixtures/sipdei_billing_fixtures.json');
        $runtimeJson = (string) config('services.sipdei.simulation_fixture_path', storage_path('app/simulation/sipdei_billing_fixtures.json'));
        if (! is_dir(dirname($runtimeJson))) {
            mkdir(dirname($runtimeJson), 0775, true);
        }
        if (file_exists($seedJson) && ! file_exists($runtimeJson)) {
            copy($seedJson, $runtimeJson);
        }

        // Write rollback/ID manifest
        $manifestPath = storage_path('app/simulation/integrated_ops_manifest.json');
        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->command?->info('IntegratedOperationalSimulationSeeder selesai. Manifest: ' . $manifestPath);
    }
}
