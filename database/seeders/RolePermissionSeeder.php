<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Permission cache is shared by the application cache store, so it can
        // contain IDs from another database during local/test seeding.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = [
            'Super Admin',
            'Admin',
            'Operator',
            'Tata Usaha',
            'Kepala Sekolah',
            'Yayasan',
            'Ketua Yayasan',
            'Sekretaris Yayasan',
            'Bendahara Yayasan',
            'Pengurus Yayasan',
            'Wakil Kepala Sekolah',
            'Waka Kurikulum',
            'Wakil Kurikulum',
            'Waka Kesiswaan',
            'Wakil Kesiswaan',
            'Wakil Humas dan Program Khusus',
            'Divisi Pendidikan',
            'Kepala Bidang Pendidikan',
            'Divisi Kurikulum',
            'Divisi Kesiswaan',
            'Divisi Bahasa',
            'Divisi Program Khusus',
            'Guru',
            'Guru Mata Pelajaran',
            'Wali Kelas',
            'Guru Tahfizh',
            'Guru BK',
            'Guru PAI',
            'Pembimbing',
            'Musyrif',
            'Musyrifah',
            'Orang Tua',
            'Siswa',
            'Alumni',
        ];

        $roleLevels = [
            'Super Admin' => 1,
            'Admin' => 1,
            'Ketua Yayasan' => 2,
            'Sekretaris Yayasan' => 2,
            'Bendahara Yayasan' => 2,
            'Pengurus Yayasan' => 2,
            'Operator' => 3,
            'Tata Usaha' => 3,
            'Kepala Sekolah' => 4,
            'Wakil Kepala Sekolah' => 4,
            'Waka Kurikulum' => 4,
            'Waka Kesiswaan' => 4,
            'Wakil Humas dan Program Khusus' => 4,
            'Divisi Pendidikan' => 4,
            'Kepala Bidang Pendidikan' => 4,
            'Divisi Kurikulum' => 4,
            'Divisi Kesiswaan' => 4,
            'Divisi Bahasa' => 4,
            'Divisi Program Khusus' => 4,
            'Guru' => 5,
            'Guru Mata Pelajaran' => 5,
            'Wali Kelas' => 5,
            'Guru Tahfizh' => 5,
            'Guru BK' => 5,
            'Guru PAI' => 5,
            'Pembimbing' => 5,
            'Musyrif' => 6,
            'Musyrifah' => 6,
            'Orang Tua' => 7,
            'Siswa' => 8,
            'Alumni' => 9,
        ];

        $permissions = [
            // Vocabulary permission lintas-modul. Permission granular lama
            // tetap dipertahankan untuk menjaga kontrak API dan business flow.
            'dashboard.manage',
            'master.view',
            'master.create',
            'master.update',
            'master.delete',
            'academic.view',
            'academic.manage',
            'academic.calendar.approve',
            'attendance.view',
            'attendance.manage',
            'worship_attendance.view',
            'worship_attendance.template.manage',
            'worship_attendance.session.manage',
            'worship_attendance.scan',
            'worship_attendance.verify',
            'worship_attendance.private_status.view',
            'worship_attendance.export',
            'lms.view',
            'lms.manage',
            'cbt.manage',
            'grades.manage',
            'assessment_formula.view',
            'assessment_formula.create',
            'assessment_formula.update',
            'assessment_formula.submit',
            'assessment_formula.approve',
            'assessment_formula.activate',
            'assessment_formula.archive',
            'report.view',
            'report.export',
            'portal.view',
            'approval.manage',
            'notification.manage',
            'chat.manage',
            'setting.manage',
            'user.manage',
            'permission.manage',
            'role.manage',
            'audit.view',
            'activity.view',

            // Dashboard & Pemantauan
            'dashboard.view',
            'dashboard.super-admin.view',
            'dashboard.kepala-sekolah.view',
            'dashboard.divisi-pendidikan.view',
            'dashboard.waka-kurikulum.view',
            'dashboard.waka-kesiswaan.view',
            'dashboard.tata-usaha.view',
            'dashboard.guru.view',
            'dashboard.guru-tahfizh.view',
            'dashboard.guru-bk.view',
            'dashboard.musyrif.view',
            'dashboard.operator.view',
            'dashboard.pemantauan.lihat',
            'dashboard.pemantauan.kelola',
            'divisi.monitoring',
            'divisi.laporan_bulanan',

            // Keasramaan & Ke-Musyrif-an (Dormitory & Boarding Management)
            'dormitory.view',
            'dormitory.manage',
            'mutabaah.boarding.input',
            'mutabaah.school_hours.input',
            'discipline.point.view',
            'discipline.point.manage',
            'clinic.health.view',
            'clinic.health.manage',
            'dormitory.permission.approve',
            'dormitory.deposit.manage',

            // Dashboard Pengurus Yayasan (Foundation Monitoring)
            'foundation.dashboard.view',
            'foundation.unit.view',
            'foundation.employee.view',
            'foundation.teacher.view',
            'foundation.student.view',
            'foundation.student_new.view',
            'foundation.student_mutation.view',
            'foundation.graduation.view',
            'foundation.alumni.view',
            'foundation.information.view',
            'foundation.report.view',
            'foundation.report.export',
            'foundation.notification.view',
            'foundation.notification.read',
            'foundation.notification.read_all',
            'foundation.profile.view',
            'foundation.profile.update',
            'foundation.profile.change_password',

            // Kehadiran & Absensi Siswa
            'kehadiran.siswa.monitoring',
            'kehadiran.siswa.absensi_digital',
            'kehadiran.siswa.rekap_keterlambatan',
            'kehadiran.siswa.rekap_ketidakhadiran',
            'kehadiran.siswa.barcode_kartu',
            'kehadiran.siswa.izin_sakit',

            // Presensi Pembelajaran berbasis jadwal
            'lesson_attendance.view',
            'lesson_attendance.view_own',
            'lesson_attendance.create',
            'lesson_attendance.update',
            'lesson_attendance.finalize',
            'lesson_attendance.unlock',
            'lesson_attendance.cancel',
            'lesson_attendance.correct',
            'lesson_attendance.export',
            'homeroom_attendance.dashboard',
            'homeroom_attendance.view',
            'homeroom_attendance.follow_up',
            'homeroom_attendance.verify_permission',
            'homeroom_attendance.export',
            'student_attendance.view_own',
            'student_attendance.permission.create',
            'student_attendance.permission.update',
            'student_attendance.permission.cancel',
            'lesson_attendance.manual',
            'lesson_attendance.qr_scan',
            'lesson_attendance.barcode_scan',
            'lesson_attendance.face_scan',
            'lesson_attendance.fingerprint_scan',
            'lesson_attendance.session.start',
            'lesson_attendance.session.close',
            'lesson_attendance.scan_logs.view',
            'attendance_device.view',
            'attendance_device.manage',
            'attendance_device.receive_event',

            // Step 04: teacher card, teaching attendance, session, presence.
            'teaching_attendance.scan',
            'teaching_attendance.view_own',
            'teaching_session.start',
            'teaching_session.close',
            'teacher_presence.heartbeat',
            'teacher_monitoring.view',

            // Tahfizh & Mutabaah
            'tahfizh.monitoring_target',
            'tahfizh.input_setoran_harian',
            'tahfizh.hitung_baris',
            'tahfizh.rekap_harian',
            'tahfizh.rekap_mingguan',
            'tahfizh.rekap_bulanan',
            'tahfizh.rekap_tahunan',
            'tahfizh.mutabaah_yaumiyah',
            'tahfizh.laporan_target',
            'tahfizh.perhitungan_tercapai',
            'tahfizh.hafalan_terbanyak',
            'tahfizh.total_hafalan',
            'mutabaah.view',
            'mutabaah.create',
            'mutabaah.update',
            'mutabaah.delete',
            'mutabaah.restore',
            'mutabaah.daily.reopen',
            'mutabaah.export',
            'mutabaah.import',
            'mutabaah.approve',
            'mutabaah.print',
            'mutabaah.input',
            'mutabaah.agenda.manage',
            'mutabaah.dashboard.view',
            'mutabaah.category.view', 'mutabaah.category.create', 'mutabaah.category.update', 'mutabaah.category.delete', 'mutabaah.category.restore',
            'mutabaah.agenda.view', 'mutabaah.agenda.create', 'mutabaah.agenda.update', 'mutabaah.agenda.delete', 'mutabaah.agenda.restore',
            'mutabaah.template.view', 'mutabaah.template.create', 'mutabaah.template.update', 'mutabaah.template.delete', 'mutabaah.template.assign',
            'mutabaah.supervisor.view', 'mutabaah.supervisor.create', 'mutabaah.supervisor.update', 'mutabaah.supervisor.delete',
            'mutabaah.daily.view', 'mutabaah.daily.input', 'mutabaah.daily.update', 'mutabaah.daily.finalize', 'mutabaah.daily.reopen',
            'mutabaah.recap.view', 'mutabaah.report.view', 'mutabaah.report.export',
            'mutabaah.parent.monitor', 'mutabaah.parent.sign',
            'mutabaah.parent.input_home',
            'worship_assessment.setting.view', 'worship_assessment.setting.manage',

            // Kesiswaan & Kelulusan
            'kesiswaan.rekap_prestasi',
            'kesiswaan.kelulusan_per_unit',
            'kesiswaan.kelulusan_per_tahun',
            'kesiswaan.alumni_tujuan_lanjut',
            'kesiswaan.data_lengkap_siswa',
            'kesiswaan.kelas_rombel',
            'kesiswaan.laporan_masuk_keluar',
            'kesiswaan.penugasan_siswa',
            'kesiswaan.catatan_siswa',

            // Pembelajaran & Kurikulum
            'pembelajaran.kurikulum.view',
            'pembelajaran.kurikulum.create',
            'pembelajaran.kurikulum.edit',
            'pembelajaran.kurikulum.delete',
            'pembelajaran.kurikulum.restore',
            'pembelajaran.kurikulum.export',
            'pembelajaran.kurikulum.import',
            'pembelajaran.materi',
            'pembelajaran.kisi_kisi_ujian',
            'pembelajaran.bank_soal',
            'pembelajaran.jadwal_pelajaran',
            'pembelajaran.kalender_pendidikan',

            // Informasi Sekolah & Data Pribadi
            'sekolah.data_pribadi_siswa',
            'sekolah.informasi_sekolah',

            // Administrasi sistem (khusus Super Admin)
            'sistem.hak_akses',
            'employee.role_access.manage',
            'employee.position.manage',
            'sistem.pengaturan',
            'sistem.master_data',

            // Portal Guru
            'teacher.dashboard.view',
            'teacher.schedule.view',
            'teacher.attendance.view',
            'teacher.attendance.create',
            'teacher.attendance.update',
            'teacher.material.view',
            'teacher.material.create',
            'teacher.material.update',
            'teacher.material.delete',
            'teacher.assignment.view',
            'teacher.assignment.create',
            'teacher.assignment.update',
            'teacher.assignment.delete',
            'teacher.submission.view',
            'teacher.grade.view',
            'teacher.grade.create',
            'teacher.grade.update',
            'teacher.tahfizh.view',
            'teacher.tahfizh.create',
            'teacher.tahfizh.update',
            'teacher.mutabaah.view',
            'teacher.mutabaah.create',
            'teacher.mutabaah.update',
            'teacher.student_note.view',
            'teacher.student_note.create',
            'teacher.student_note.update',

            // Portal Orang Tua
            'parent.portal.view',
            'parent.child.view',
            'parent.attendance.view',
            'parent.permission.create',
            'parent.assignment.view',
            'parent.grade.view',
            'parent.tahfizh.view',
            'parent.mutabaah.view',
            'parent.notification.view',

            // Portal Siswa
            'student.portal.view',
            'student.profile.view',
            'student.attendance.view',
            'student.material.view',
            'student.assignment.view',
            'student.submission.create',
            'student.submission.update',
            'student.grade.view',
            'student.tahfizh.view',
            'student.mutabaah.view',
            'student.mutabaah.create',
            'student.notification.view',

            // Komunikasi Sekolah & Chat Guru
            'chat.conversation.view',
            'chat.conversation.create',
            'chat.conversation.archive',
            'chat.message.view',
            'chat.message.send',
            'chat.message.read',
            'chat.message.attachment',
            'chat.homeroom.view',
            'chat.subject_teacher.view',
            'chat.analytics.view',
            'chat.configuration.manage',

            // Standard Granular Permission Format module.action
            'student.view', 'student.view_all', 'student.view_own', 'student.create', 'student.update', 'student.delete', 'student.export', 'student.import',
            'employee.view', 'employee.view_all', 'employee.create', 'employee.update', 'employee.delete', 'employee.export', 'employee.import',
            'unit.view', 'unit.view_all', 'unit.create', 'unit.update', 'unit.delete',
            'academic.subject.view', 'academic.subject.create', 'academic.subject.update', 'academic.subject.delete',
            'academic.schedule.view', 'academic.schedule.create', 'academic.schedule.update', 'academic.schedule.delete',
            'academic.curriculum.view', 'academic.curriculum.create', 'academic.curriculum.update', 'academic.curriculum.delete',
            'academic.grade.view', 'academic.grade.create', 'academic.grade.update', 'academic.grade.finalize', 'academic.grade.publish',
            'academic.rapor.view', 'academic.rapor.create', 'academic.rapor.update', 'academic.rapor.publish',
            'tahfizh.deposit.view', 'tahfizh.deposit.create', 'tahfizh.deposit.update', 'tahfizh.deposit.finalize',
            'kesiswaan.violation.view', 'kesiswaan.violation.create', 'kesiswaan.violation.update',
            'kesiswaan.achievement.view', 'kesiswaan.achievement.create', 'kesiswaan.achievement.update',
            'bk.counseling.view', 'bk.counseling.create', 'bk.counseling.update',
            'asrama.activity.view', 'asrama.activity.manage',
            'alumni.view', 'alumni.update_own', 'alumni.tracer_study.create',
            'report.student.view', 'report.student.export',
            'report.academic.view', 'report.academic.export',
            'report.attendance.view', 'report.attendance.export',
            'report.tahfizh.view', 'report.tahfizh.export',
            'report.cross_unit.view', 'report.cross_unit.export',
        ];

        foreach ($permissions as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissionMap = [
            'Super Admin' => $permissions,
            'super_admin' => $permissions,
            'Admin' => [
                'dashboard.view',
                'dashboard.super-admin.view',
                'dashboard.pemantauan.lihat',
                'master.view', 'master.create', 'master.update', 'master.delete',
                'employee.view', 'employee.view_all', 'employee.create', 'employee.update',
                'employee.delete', 'employee.export', 'employee.import',
                'unit.view', 'unit.view_all',
                'sistem.hak_akses', 'sistem.master_data',
                'academic.schedule.view',
                'permission.manage', 'role.manage',
            ],
            'Kepala Sekolah' => [
                'dashboard.view',
                'dashboard.pemantauan.lihat',
                'dashboard.pemantauan.kelola',
                'employee.view',
                'divisi.monitoring',
                'divisi.laporan_bulanan',
                'kehadiran.siswa.monitoring',
                'kehadiran.siswa.absensi_digital',
                'kehadiran.siswa.rekap_keterlambatan',
                'kehadiran.siswa.rekap_ketidakhadiran',
                'tahfizh.monitoring_target',
                'tahfizh.input_setoran_harian',
                'tahfizh.hitung_baris',
                'tahfizh.rekap_harian',
                'tahfizh.rekap_mingguan',
                'tahfizh.rekap_bulanan',
                'tahfizh.rekap_tahunan',
                'tahfizh.mutabaah_yaumiyah',
                'tahfizh.perhitungan_tercapai',
                'tahfizh.hafalan_terbanyak',
                'tahfizh.total_hafalan',
                'kesiswaan.rekap_prestasi',
                'kesiswaan.kelulusan_per_unit',
                'kesiswaan.kelulusan_per_tahun',
                'kesiswaan.alumni_tujuan_lanjut',
                'kesiswaan.data_lengkap_siswa',
                'kesiswaan.kelas_rombel',
                'kesiswaan.laporan_masuk_keluar',
                'kesiswaan.penugasan_siswa',
                'kesiswaan.catatan_siswa',
                'pembelajaran.materi',
                'pembelajaran.kisi_kisi_ujian',
                'pembelajaran.bank_soal',
                'pembelajaran.jadwal_pelajaran',
                'pembelajaran.kalender_pendidikan',
            ],
            'Yayasan' => [
                'dashboard.view',
                'dashboard.pemantauan.lihat',
                'divisi.monitoring',
                'divisi.laporan_bulanan',
                'kesiswaan.rekap_prestasi',
                'kesiswaan.kelulusan_per_tahun',
            ],
            'Divisi Pendidikan' => [
                'dashboard.view',
                'dashboard.pemantauan.lihat',
                'dashboard.pemantauan.kelola',
                'employee.view',
                'divisi.monitoring',
                'divisi.laporan_bulanan',
                'kesiswaan.rekap_prestasi',
                'tahfizh.monitoring_target',
                'tahfizh.input_setoran_harian',
                'tahfizh.hitung_baris',
                'tahfizh.rekap_harian',
                'tahfizh.rekap_mingguan',
                'tahfizh.rekap_bulanan',
                'tahfizh.rekap_tahunan',
                'tahfizh.mutabaah_yaumiyah',
                'tahfizh.perhitungan_tercapai',
                'tahfizh.hafalan_terbanyak',
                'tahfizh.total_hafalan',
                'kesiswaan.kelulusan_per_unit',
                'kesiswaan.kelulusan_per_tahun',
                'kesiswaan.alumni_tujuan_lanjut',
                'kesiswaan.data_lengkap_siswa',
                'kesiswaan.kelas_rombel',
                'kesiswaan.laporan_masuk_keluar',
                'pembelajaran.jadwal_pelajaran',
                'pembelajaran.kalender_pendidikan',
            ],
            'Tata Usaha' => [
                'dashboard.view',
                'dashboard.pemantauan.lihat',
                'dashboard.pemantauan.kelola',
                'kehadiran.siswa.absensi_digital',
                'kehadiran.siswa.rekap_keterlambatan',
                'kehadiran.siswa.rekap_ketidakhadiran',
                'kesiswaan.kelulusan_per_tahun',
                'kesiswaan.alumni_tujuan_lanjut',
                'kesiswaan.penugasan_siswa',
                'kesiswaan.catatan_siswa',
                'pembelajaran.materi',
                'pembelajaran.kisi_kisi_ujian',
                'pembelajaran.bank_soal',
                'pembelajaran.jadwal_pelajaran',
                'pembelajaran.kalender_pendidikan',
            ],
            'Guru' => [
                'dashboard.view',
                'lesson_attendance.view_own',
                'lesson_attendance.create',
                'lesson_attendance.update',
                'lesson_attendance.finalize',
                'lesson_attendance.cancel',
                'lesson_attendance.correct',
                'lesson_attendance.export',
                'lesson_attendance.manual',
                'lesson_attendance.qr_scan',
                'lesson_attendance.barcode_scan',
                'lesson_attendance.face_scan',
                'lesson_attendance.fingerprint_scan',
                'lesson_attendance.session.start',
                'lesson_attendance.session.close',
                'lesson_attendance.scan_logs.view',
                'teaching_attendance.scan',
                'teaching_attendance.view_own',
                'teaching_session.start',
                'teaching_session.close',
                'teacher_presence.heartbeat',
                'chat.conversation.view',
                'chat.message.view',
                'chat.message.send',
                'chat.message.read',
                'chat.message.attachment',
                'chat.subject_teacher.view',
            ],
            'Wali Kelas' => [
                'dashboard.view',
                'kehadiran.siswa.monitoring',
                'kehadiran.siswa.absensi_digital',
                'tahfizh.monitoring_target',
                'tahfizh.input_setoran_harian',
                'tahfizh.hitung_baris',
                'tahfizh.rekap_harian',
                'tahfizh.rekap_mingguan',
                'tahfizh.rekap_bulanan',
                'tahfizh.rekap_tahunan',
                'tahfizh.mutabaah_yaumiyah',
                'kesiswaan.penugasan_siswa',
                'kesiswaan.catatan_siswa',
                'pembelajaran.materi',
                'pembelajaran.jadwal_pelajaran',
                'homeroom_attendance.dashboard',
                'homeroom_attendance.view',
                'homeroom_attendance.follow_up',
                'homeroom_attendance.verify_permission',
                'homeroom_attendance.export',
                'lesson_attendance.correct',
                'chat.conversation.view',
                'chat.message.view',
                'chat.message.send',
                'chat.message.read',
                'chat.message.attachment',
                'chat.homeroom.view',
            ],
            'Orang Tua' => [
                'dashboard.view',
                'parent.portal.view',
                'parent.child.view',
                'parent.attendance.view',
                'parent.permission.create',
                'parent.assignment.view',
                'parent.grade.view',
                'parent.tahfizh.view',
                'parent.mutabaah.view',
                'parent.notification.view',
                'kehadiran.siswa.barcode_kartu',
                'kehadiran.siswa.izin_sakit',
                'tahfizh.laporan_target',
                'sekolah.data_pribadi_siswa',
                'sekolah.informasi_sekolah',
                'kesiswaan.penugasan_siswa',
                'pembelajaran.materi',
                'pembelajaran.kisi_kisi_ujian',
                'pembelajaran.bank_soal',
                'chat.conversation.view',
                'chat.conversation.create',
                'chat.message.view',
                'chat.message.send',
                'chat.message.read',
                'chat.message.attachment',
                'chat.homeroom.view',
                'chat.subject_teacher.view',
            ],
            'Siswa' => [
                'dashboard.view',
                'student.portal.view',
                'student.profile.view',
                'student.attendance.view',
                'student.material.view',
                'student.assignment.view',
                'student.submission.create',
                'student.submission.update',
                'student.grade.view',
                'student.tahfizh.view',
                'student.mutabaah.view',
                'student.mutabaah.create',
                'student.notification.view',
                'kehadiran.siswa.barcode_kartu',
                'tahfizh.laporan_target',
                'sekolah.data_pribadi_siswa',
                'sekolah.informasi_sekolah',
                'kesiswaan.penugasan_siswa',
                'pembelajaran.materi',
                'pembelajaran.kisi_kisi_ujian',
                'pembelajaran.bank_soal',
                'student_attendance.view_own',
            ],
        ];

        $foundationPerms = [
            'dashboard.view',
            'dashboard.pemantauan.lihat',
            'foundation.dashboard.view',
            'foundation.unit.view',
            'foundation.employee.view',
            'foundation.teacher.view',
            'foundation.student.view',
            'foundation.student_new.view',
            'foundation.student_mutation.view',
            'foundation.graduation.view',
            'foundation.alumni.view',
            'foundation.information.view',
            'foundation.report.view',
            'foundation.report.export',
            'foundation.notification.view',
            'foundation.notification.read',
            'foundation.notification.read_all',
            'foundation.profile.view',
            'foundation.profile.update',
            'foundation.profile.change_password',
            'employee.view',
            'report.cross_unit.view',
            'report.cross_unit.export',
            'teacher_monitoring.view',
        ];
        $readAll = ['mutabaah.dashboard.view', 'mutabaah.recap.view', 'mutabaah.report.view', 'mutabaah.report.export'];

        foreach (['Ketua Yayasan', 'Yayasan', 'ketua_yayasan', 'Sekretaris Yayasan', 'sekretaris_yayasan', 'Bendahara Yayasan', 'bendahara_yayasan', 'pengurus_yayasan', 'Pengurus Yayasan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap[$roleName] ?? ['dashboard.view'], $readAll, $foundationPerms, [
                'pembelajaran.jadwal_pelajaran',
                'academic.schedule.view', 'academic.schedule.create', 'academic.schedule.update', 'academic.schedule.delete',
            ])));
        }

        // Hanya Admin dan Pengurus Yayasan yang mendapat kemampuan mutasi
        // global. Role yayasan lain tetap bersifat monitoring/read-only.
        $globalPersonnelPermissions = [
            'sistem.hak_akses', 'sistem.master_data',
            'master.view', 'master.create', 'master.update', 'master.delete',
            'employee.view', 'employee.view_all', 'employee.create', 'employee.update',
            'employee.delete', 'employee.export', 'employee.import',
            'unit.view', 'unit.view_all', 'permission.manage', 'role.manage',
        ];
        foreach (['Admin', 'Pengurus Yayasan', 'pengurus_yayasan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $globalPersonnelPermissions,
            )));
        }
        foreach (['Pengurus Yayasan', 'pengurus_yayasan', 'Ketua Yayasan', 'ketua_yayasan'] as $yayasanApprover) {
            $rolePermissionMap[$yayasanApprover] = array_values(array_unique(array_merge(
                $rolePermissionMap[$yayasanApprover] ?? ['dashboard.view'],
                ['academic.calendar.approve'],
            )));
        }

        $principalMasterPermissions = [
            'sistem.master_data',
            'employee.view', 'employee.view_all', 'employee.create', 'employee.update', 'employee.delete', 'employee.export', 'employee.import',
            'student.view', 'student.view_all', 'student.create', 'student.update', 'student.delete', 'student.export', 'student.import',
            'master.view', 'master.create', 'master.update', 'master.delete',
            'kesiswaan.data_lengkap_siswa', 'kesiswaan.kelas_rombel',
            'academic.schedule.create', 'academic.schedule.update', 'academic.schedule.delete',
            'employee.position.manage',
        ];
        foreach (['Kepala Sekolah', 'kepala_sekolah', 'kepsek'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Kepala Sekolah'] ?? [], [
                ...$readAll, ...$principalMasterPermissions, 'mutabaah.supervisor.view', 'mutabaah.parent.monitor', 'report.academic.view', 'report.student.view',
                'teacher.tahfizh.view', 'teacher.mutabaah.view', 'mutabaah.daily.view', 'dashboard.guru-tahfizh.view', 'report.tahfizh.view', 'mutabaah.report.view', 'mutabaah.recap.view',
            ])));
        }
        foreach (['Waka Kurikulum', 'waka_kurikulum'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Waka Kurikulum'] ?? [], [
                'pembelajaran.kurikulum.view', 'pembelajaran.kurikulum.create', 'pembelajaran.kurikulum.edit',
                'academic.curriculum.view', 'academic.curriculum.create', 'academic.curriculum.update',
                'academic.subject.view', 'academic.subject.create', 'academic.schedule.view', 'academic.schedule.create',
                'pembelajaran.materi', 'pembelajaran.kisi_kisi_ujian', 'pembelajaran.bank_soal', 'pembelajaran.jadwal_pelajaran',
            ])));
        }
        foreach (['Waka Kesiswaan', 'waka_kesiswaan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Waka Kesiswaan'] ?? [], [
                'kesiswaan.rekap_prestasi', 'kesiswaan.data_lengkap_siswa', 'kesiswaan.kelas_rombel', 'kesiswaan.penugasan_siswa', 'kesiswaan.catatan_siswa',
                'kesiswaan.violation.view', 'kesiswaan.violation.create', 'kesiswaan.violation.update',
                'kesiswaan.achievement.view', 'kesiswaan.achievement.create', 'kesiswaan.achievement.update',
            ])));
        }
        $tuPermissions = [
            'mutabaah.dashboard.view', 'mutabaah.recap.view', 'mutabaah.report.view', 'mutabaah.report.export', 'mutabaah.parent.monitor',
            'mutabaah.category.view', 'mutabaah.category.create', 'mutabaah.category.update', 'mutabaah.category.delete', 'mutabaah.category.restore',
            'mutabaah.agenda.view', 'mutabaah.agenda.create', 'mutabaah.agenda.update', 'mutabaah.agenda.delete', 'mutabaah.agenda.restore',
            'mutabaah.template.view', 'mutabaah.template.create', 'mutabaah.template.update', 'mutabaah.template.delete', 'mutabaah.template.assign',
            'mutabaah.supervisor.view', 'mutabaah.supervisor.create', 'mutabaah.supervisor.update', 'mutabaah.supervisor.delete',
            'student.view', 'student.create', 'student.update', 'student.delete', 'student.export', 'student.import',
            'employee.view', 'employee.create', 'employee.update', 'employee.export',
            'teacher.student_note.view',
            'discipline.point.view', 'discipline.point.manage',
            'dormitory.view', 'dormitory.manage', 'dormitory.permission.approve', 'dashboard.musyrif.view',
            'academic.subject.view', 'academic.subject.create', 'academic.subject.update', 'academic.subject.delete',
            'academic.schedule.view', 'academic.schedule.create', 'academic.schedule.update', 'academic.schedule.delete',
        ];
        foreach (['Tata Usaha', 'TU', 'tu', 'operator', 'tata_usaha', 'Operator'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Tata Usaha'] ?? ['dashboard.view'], $tuPermissions)));
        }
        $dailyPermissions = ['mutabaah.daily.view', 'mutabaah.daily.input', 'mutabaah.daily.update', 'mutabaah.daily.finalize', 'mutabaah.recap.view'];
        foreach (['Pembimbing', 'Guru Tahfizh', 'guru_tahfizh', 'Musyrif', 'musyrif', 'Musyrifah', 'Musyrif / Musyrifah'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap[$roleName] ?? ['dashboard.view'], $dailyPermissions)));
        }
        foreach (['Guru BK', 'guru_bk'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Guru BK'] ?? ['dashboard.view'], [
                'bk.counseling.view', 'bk.counseling.create', 'bk.counseling.update', 'kesiswaan.catatan_siswa', 'student.view',
            ])));
        }
        foreach (['Orang Tua', 'orang_tua', 'Orangtua', 'Wali Murid', 'parent'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Orang Tua'] ?? [], ['mutabaah.daily.view', 'mutabaah.parent.sign', 'mutabaah.parent.input_home'])));
        }
        foreach (['Siswa', 'siswa', 'student'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Siswa'] ?? [], ['mutabaah.daily.view'])));
        }
        foreach (['Alumni', 'alumni'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Alumni'] ?? [], ['alumni.view', 'alumni.update_own', 'alumni.tracer_study.create'])));
        }
        foreach (['Divisi Pendidikan', 'divisi_pendidikan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap['Divisi Pendidikan'] ?? [], ['divisi.monitoring', 'divisi.laporan_bulanan', 'report.cross_unit.view', 'employee.view', 'worship_assessment.setting.view', 'worship_assessment.setting.manage'])));
        }
        foreach (['Kepala Sekolah', 'kepala_sekolah', 'Pengurus Yayasan', 'pengurus_yayasan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap[$roleName] ?? [], ['worship_assessment.setting.view', 'worship_assessment.setting.manage'])));
        }
        foreach (['Tata Usaha', 'TU', 'tu', 'tata_usaha'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap[$roleName] ?? [], ['worship_assessment.setting.view'])));
        }

        // Perubahan jabatan operasional tetap dibatasi pada pegawai unit.
        // Pengelolaan assignment role memakai permission dinamis yang diberikan
        // melalui editor role Admin Unit, bukan role struktural Kepala Sekolah.
        $unitPositionPermissions = ['employee.position.manage', 'employee.update', 'unit.view'];
        foreach ([
            'Kepala Sekolah', 'kepala_sekolah', 'kepsek',
            'Divisi Pendidikan', 'divisi_pendidikan', 'Kepala Bidang Pendidikan',
            'Tata Usaha', 'TU', 'tu', 'tata_usaha', 'Operator', 'operator',
        ] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $unitPositionPermissions,
            )));
        }

        // Role kanonik baru mewarisi capability role lama yang ekuivalen.
        // Alias lama tidak dihapus supaya route dan kontrak otorisasi tetap utuh.
        $canonicalRoleTemplates = [
            'Kepala Bidang Pendidikan' => 'Divisi Pendidikan',
            'Divisi Kurikulum' => 'Waka Kurikulum',
            'Divisi Kesiswaan' => 'Waka Kesiswaan',
            'Divisi Bahasa' => 'Divisi Pendidikan',
            'Divisi Program Khusus' => 'Divisi Pendidikan',
            'Wakil Kepala Sekolah' => 'Waka Kurikulum',
            'Wakil Kurikulum' => 'Waka Kurikulum',
            'Wakil Kesiswaan' => 'Waka Kesiswaan',
            'Operator' => 'Tata Usaha',
            'Guru Tahfizh' => 'Guru',
            'Guru BK' => 'Guru',
            'Musyrif' => 'Guru',
            'Alumni' => 'Siswa',
        ];

        foreach ($canonicalRoleTemplates as $roleName => $templateRole) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$templateRole] ?? ['dashboard.view'],
                $rolePermissionMap[$roleName] ?? [],
            )));
        }

        // Portal guru tetap role-scoped, sedangkan setiap aksi dilindungi
        // permission granular agar capability dapat dicabut tanpa mengganti role.
        $teacherPortalCommon = [
            'teacher.dashboard.view',
            'teacher.schedule.view',
            'chat.conversation.view',
            'chat.message.view',
            'chat.message.send',
        ];
        $teacherAcademicPermissions = [
            'teacher.attendance.view', 'teacher.attendance.create', 'teacher.attendance.update',
            'teacher.material.view', 'teacher.material.create', 'teacher.material.update', 'teacher.material.delete',
            'pembelajaran.materi', 'pembelajaran.kisi_kisi_ujian', 'pembelajaran.bank_soal',
            'teacher.assignment.view', 'teacher.assignment.create', 'teacher.assignment.update', 'teacher.assignment.delete',
            'teacher.submission.view',
            'teacher.grade.view', 'teacher.grade.create', 'teacher.grade.update',
            'teacher.student_note.view', 'teacher.student_note.create', 'teacher.student_note.update',
        ];

        foreach (['Guru', 'guru', 'Guru Mata Pelajaran', 'guru_mata_pelajaran', 'Guru PAI'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                $teacherAcademicPermissions,
                [
                    'teacher.tahfizh.view', 'teacher.tahfizh.create', 'teacher.tahfizh.update',
                    'teacher.mutabaah.view', 'teacher.mutabaah.create', 'teacher.mutabaah.update',
                    'discipline.point.view', 'discipline.point.manage',
                ],
            )));
        }

        foreach (['Wali Kelas', 'walas', 'wali_kelas'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                $teacherAcademicPermissions,
                [
                    'homeroom_attendance.verify_permission',
                    'teacher.tahfizh.view', 'teacher.tahfizh.create', 'teacher.tahfizh.update',
                    'teacher.mutabaah.view', 'teacher.mutabaah.create', 'teacher.mutabaah.update',
                    'discipline.point.view', 'discipline.point.manage',
                ],
            )));
        }

        foreach (['Guru Tahfizh', 'guru_tahfizh'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                $teacherAcademicPermissions,
                ['teacher.tahfizh.view', 'teacher.tahfizh.create', 'teacher.tahfizh.update',
                    'teacher.mutabaah.view', 'teacher.mutabaah.create', 'teacher.mutabaah.update',
                    'discipline.point.view', 'discipline.point.manage'],
            )));
        }

        foreach (['Musyrif', 'musyrif', 'Musyrifah', 'Musyrif / Musyrifah'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                ['teacher.tahfizh.view', 'teacher.tahfizh.create', 'teacher.tahfizh.update',
                    'teacher.mutabaah.view', 'teacher.mutabaah.create', 'teacher.mutabaah.update',
                    'dashboard.musyrif.view', 'dormitory.view', 'dormitory.manage',
                    'mutabaah.boarding.input', 'mutabaah.school_hours.input',
                    'discipline.point.view', 'discipline.point.manage',
                    'clinic.health.view', 'clinic.health.manage',
                    'dormitory.permission.approve', 'dormitory.deposit.manage',
                    'worship_attendance.view', 'worship_attendance.scan', 'worship_attendance.verify', 'worship_attendance.session.manage', 'worship_attendance.private_status.view'],
            )));
        }

        foreach (['Pembimbing'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                ['teacher.mutabaah.view', 'teacher.mutabaah.create', 'teacher.mutabaah.update'],
            )));
        }

        foreach (['Guru BK', 'guru_bk'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $teacherPortalCommon,
                ['teacher.student_note.view', 'teacher.student_note.create', 'teacher.student_note.update',
                    'discipline.point.view', 'discipline.point.manage'],
            )));
        }

        foreach ([
            'Kepala Sekolah', 'kepala_sekolah', 'kepsek',
            'Divisi Pendidikan', 'divisi_pendidikan', 'Kepala Bidang Pendidikan',
            'Divisi Kurikulum', 'Divisi Kesiswaan', 'Divisi Bahasa', 'Divisi Program Khusus',
            'Waka Kesantrian', 'waka_kesantrian', 'Wakil Kesantrian', 'Kepala Asrama',
            'Waka Kesiswaan', 'waka_kesiswaan', 'Wakil Kesiswaan',
        ] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                ['academic.grade.view', 'discipline.point.view', 'discipline.point.manage'],
            )));
        }

        foreach (['Waka Kurikulum', 'waka_kurikulum', 'Wakil Kurikulum'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                ['academic.grade.view', 'academic.grade.create', 'academic.grade.update',
                    'academic.grade.finalize', 'academic.grade.publish'],
            )));
        }

        $formulaDraftPermissions = [
            'assessment_formula.view', 'assessment_formula.create',
            'assessment_formula.update', 'assessment_formula.submit',
        ];
        foreach (['Tata Usaha', 'TU', 'tu', 'tata_usaha', 'Operator', 'operator', 'Waka Kurikulum', 'waka_kurikulum', 'Wakil Kurikulum'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $formulaDraftPermissions,
            )));
        }
        foreach (['Kepala Sekolah', 'Divisi Pendidikan', 'Kepala Bidang Pendidikan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                [...$formulaDraftPermissions, 'assessment_formula.approve', 'assessment_formula.activate', 'assessment_formula.archive'],
            )));
        }
        foreach (['Super Admin', 'Admin', 'Pengurus Yayasan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                [...$formulaDraftPermissions, 'assessment_formula.approve', 'assessment_formula.activate', 'assessment_formula.archive'],
            )));
        }

        foreach (['Kepala Sekolah', 'Ketua Yayasan', 'Pengurus Yayasan', 'Sekretaris Yayasan', 'Bendahara Yayasan', 'Divisi Pendidikan', 'Kepala Bidang Pendidikan', 'Divisi Kurikulum', 'Divisi Kesiswaan', 'Divisi Bahasa', 'Divisi Program Khusus', 'Wakil Kepala Sekolah', 'Waka Kurikulum', 'Waka Kesiswaan'] as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                ['teacher_monitoring.view'],
            )));
        }

        $genericRead = ['portal.view', 'activity.view'];
        $genericReport = ['report.view', 'report.export', 'audit.view'];
        $genericAcademic = ['master.view', 'academic.view', 'attendance.view', 'lms.view'];
        $genericManage = ['dashboard.manage', 'master.create', 'master.update', 'academic.manage', 'attendance.manage', 'lms.manage', 'cbt.manage', 'grades.manage', 'approval.manage', 'notification.manage', 'chat.manage'];
        $foundationRoles = ['Ketua Yayasan', 'Pengurus Yayasan', 'Sekretaris Yayasan', 'Bendahara Yayasan'];
        $educationLeaders = ['Kepala Bidang Pendidikan', 'Divisi Kurikulum', 'Divisi Kesiswaan', 'Divisi Bahasa', 'Divisi Program Khusus', 'Kepala Sekolah', 'Wakil Kepala Sekolah', 'Waka Kurikulum', 'Waka Kesiswaan'];
        $unitOperators = ['Tata Usaha', 'Operator'];
        $educators = ['Guru', 'Guru Mata Pelajaran', 'Guru Tahfizh', 'Guru BK', 'Wali Kelas', 'Musyrif', 'Musyrifah'];

        foreach ($roles as $roleName) {
            if (! isset($rolePermissionMap[$roleName])) {
                continue;
            }

            $generic = $genericRead;
            if (in_array($roleName, [...$foundationRoles, ...$educationLeaders], true)) {
                $generic = [...$generic, ...$genericReport, ...$genericAcademic];
            }
            if (in_array($roleName, [...$educationLeaders, ...$unitOperators, ...$educators], true)) {
                $generic = [...$generic, ...$genericAcademic];
            }
            if (in_array($roleName, $unitOperators, true)) {
                $generic = [...$generic, ...$genericManage];
            }

            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge($rolePermissionMap[$roleName], $generic)));
        }

        // Pastikan seluruh role pendidik, pembimbing, TU/Operator, dan Waka di satuan pendidikan
        // memiliki akses terukur ke modul Tahfizh, Mutaba'ah, dan Tata Tertib (terisolasi per unit).
        $schoolCharacterPermissions = [
            // Tahfizh
            'tahfizh.input_setoran_harian',
            'tahfizh.monitoring_target',
            'tahfizh.rekap_harian',
            'tahfizh.rekap_mingguan',
            'tahfizh.rekap_bulanan',
            'tahfizh.total_hafalan',
            'report.tahfizh.view',
            'teacher.tahfizh.view',
            'teacher.tahfizh.create',
            'teacher.tahfizh.update',
            // Mutaba'ah
            'mutabaah.dashboard.view',
            'mutabaah.daily.view',
            'mutabaah.recap.view',
            'mutabaah.report.view',
            'mutabaah.parent.monitor',
            'teacher.mutabaah.view',
            'teacher.mutabaah.create',
            'teacher.mutabaah.update',
            // Tata Tertib
            'discipline.point.view',
            'discipline.point.manage',
        ];
        $schoolCharacterRoles = [
            'Waka Kesiswaan', 'Wakil Kesiswaan',
            'Waka Kurikulum', 'Wakil Kurikulum',
            'Wakil Kepala Sekolah',
            'Wakil Humas dan Program Khusus',
            'Tata Usaha', 'Operator',
            'Guru BK', 'Pembimbing',
        ];
        foreach ($schoolCharacterRoles as $roleName) {
            $rolePermissionMap[$roleName] = array_values(array_unique(array_merge(
                $rolePermissionMap[$roleName] ?? ['dashboard.view'],
                $schoolCharacterPermissions,
            )));
        }

        // Lengkapi izin baseline Wakil Humas dan Program Khusus (monitoring unit + komunikasi)
        $rolePermissionMap['Wakil Humas dan Program Khusus'] = array_values(array_unique(array_merge(
            $rolePermissionMap['Wakil Humas dan Program Khusus'] ?? ['dashboard.view'],
            ['dashboard.view', 'portal.view', 'activity.view', 'academic.view', 'report.view'],
        )));

        // Lengkapi izin Divisi Pendidikan untuk supervisi LMS & Mutaba'ah lintas unit
        $rolePermissionMap['Divisi Pendidikan'] = array_values(array_unique(array_merge(
            $rolePermissionMap['Divisi Pendidikan'] ?? ['dashboard.view'],
            ['lms.view', 'academic.view', 'pembelajaran.kurikulum.view', 'mutabaah.dashboard.view', 'mutabaah.daily.view', 'mutabaah.report.view'],
        )));

        // Lengkapi izin Yayasan & Ketua Yayasan untuk pemantauan Tata Tertib/Kedisiplinan Yayasan
        foreach (['Yayasan', 'Ketua Yayasan', 'Pengurus Yayasan', 'Sekretaris Yayasan', 'Bendahara Yayasan'] as $yRole) {
            $rolePermissionMap[$yRole] = array_values(array_unique(array_merge(
                $rolePermissionMap[$yRole] ?? ['dashboard.view'],
                ['discipline.point.view'],
            )));
        }

        $rolePermissionMap['Super Admin'] = $permissions;

        // These permissions were previously assigned through a broad leader
        // template even though canonical leaders are monitoring-only unless a
        // granular capability is listed above. Revoke only this known legacy
        // overgrant; administrator-managed unrelated permissions stay intact.
        $monitoringOnlyRevocations = [
            ...$genericManage,
            'dashboard.pemantauan.kelola',
            'divisi.laporan_bulanan',
        ];
        $monitoringOnlyRoles = [
            'Kepala Sekolah',
            'Kepala Bidang Pendidikan', 'Divisi Kurikulum', 'Divisi Kesiswaan',
            'Divisi Bahasa', 'Divisi Program Khusus', 'Wakil Kepala Sekolah',
            'Waka Kurikulum', 'Waka Kesiswaan',
        ];
        $tuRestrictedPermissions = [
            'employee.role_access.manage',
            'sistem.hak_akses',
            'permission.manage',
            'role.manage',
            'user.manage',
        ];
        $tuAndOperatorRoles = [
            'Tata Usaha', 'TU', 'tu', 'tata_usaha', 'Operator', 'operator',
            'Divisi Pendidikan', 'divisi_pendidikan', 'Kepala Bidang Pendidikan',
            'Divisi Kurikulum', 'Divisi Kesiswaan', 'Divisi Bahasa', 'Divisi Program Khusus',
        ];

        // Dashboard role-based access: setiap role hanya menerima permission dashboard
        // sesuai kewenangannya (sesuai DASHBOARD_ROLE_ROUTE_MATRIX).
        $dashboardAccessMap = [
            'dashboard.kepala-sekolah.view' => ['Kepala Sekolah'],
            'dashboard.divisi-pendidikan.view' => ['Divisi Pendidikan', 'Kepala Bidang Pendidikan', 'Divisi Bahasa', 'Divisi Program Khusus'],
            'dashboard.waka-kurikulum.view' => ['Waka Kurikulum', 'Wakil Kurikulum', 'Wakil Kepala Sekolah', 'Divisi Kurikulum'],
            'dashboard.waka-kesiswaan.view' => ['Waka Kesiswaan', 'Wakil Kesiswaan', 'Divisi Kesiswaan'],
            'dashboard.tata-usaha.view' => ['Tata Usaha'],
            'dashboard.operator.view' => ['Operator', 'Tata Usaha'],
            'dashboard.pemantauan.lihat' => ['Admin'],
            'dashboard.guru.view' => ['Guru', 'Guru Mata Pelajaran', 'Wali Kelas', 'Guru PAI', 'Pembimbing', 'Guru Tahfizh', 'Musyrif', 'Musyrifah', 'Guru BK'],
            'dashboard.guru-tahfizh.view' => ['Guru Tahfizh', 'Musyrif', 'Musyrifah', 'Kepala Sekolah'],
            'dashboard.musyrif.view' => ['Musyrif', 'Musyrifah'],
            'dashboard.guru-bk.view' => ['Guru BK'],
            'teacher.dashboard.view' => ['Guru', 'Guru Mata Pelajaran', 'Wali Kelas', 'Guru PAI', 'Pembimbing', 'Guru Tahfizh', 'Musyrif', 'Musyrifah', 'Guru BK'],
        ];

        foreach ($dashboardAccessMap as $dashboardPermission => $dashboardRoles) {
            foreach ($dashboardRoles as $dashboardRole) {
                $rolePermissionMap[$dashboardRole] = array_values(array_unique(array_merge(
                    $rolePermissionMap[$dashboardRole] ?? ['dashboard.view'],
                    [$dashboardPermission],
                )));
            }
        }

        foreach ($roles as $roleName) {
            $policyDefaults = \App\Support\RolePolicyDefaults::forRoleName($roleName, $roleLevels[$roleName] ?? 5);
            $hasPolicyColumns = \Illuminate\Support\Facades\Schema::hasColumn('roles', 'scope_type');

            $createAttrs = ['level' => $roleLevels[$roleName] ?? 99];
            if ($hasPolicyColumns) {
                $createAttrs = array_merge($createAttrs, [
                    'description' => $policyDefaults['description'] ?? null,
                    'scope_type' => $policyDefaults['scope_type'],
                    'portal_group' => $policyDefaults['portal_group'],
                    'default_route' => $policyDefaults['default_route'],
                    'is_read_only' => (bool) $policyDefaults['is_read_only'],
                    'can_switch_unit' => (bool) $policyDefaults['can_switch_unit'],
                    'is_above_tu' => (bool) $policyDefaults['is_above_tu'],
                    'can_manage_global_access' => (bool) $policyDefaults['can_manage_global_access'],
                    'is_system_protected' => (bool) $policyDefaults['is_system_protected'],
                ]);
            }

            $role = Role::query()->firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                $createAttrs
            );

            if (isset($roleLevels[$roleName]) && (int) $role->level === 99) {
                $role->update(['level' => $roleLevels[$roleName]]);
            }

            if ($roleName !== 'Super Admin' && isset($rolePermissionMap[$roleName])) {
                if (in_array($roleName, $monitoringOnlyRoles, true)) {
                    $role->revokePermissionTo($monitoringOnlyRevocations);
                }
                // Seeder hanya memastikan baseline. Permission tambahan yang
                // dikelola administrator/integrasi tidak boleh terhapus saat re-seed.
                $role->givePermissionTo($rolePermissionMap[$roleName]);
            }
        }

        // Apply the monitoring-only revocation after the baseline grant as
        // well; otherwise the broad role template would add it back.
        foreach ($monitoringOnlyRoles as $roleName) {
            Role::query()->where('name', $roleName)->first()?->revokePermissionTo($monitoringOnlyRevocations);
        }
        foreach ($tuAndOperatorRoles as $roleName) {
            Role::query()->where('name', $roleName)->first()?->revokePermissionTo($tuRestrictedPermissions);
        }

        // Super Admin wajib memiliki seluruh permission tanpa terkecuali
        $superAdminRole = Role::query()->firstOrCreate(
            ['name' => 'Super Admin', 'guard_name' => 'web'],
            ['level' => 1]
        );
        $superAdminRole->update(['level' => 1]);
        $superAdminRole->syncPermissions(
            Permission::where('guard_name', 'web')->get()
        );

        // Admin Unit — akses penuh setara Super Admin tetapi terkunci khusus di dalam Unit Pendidikannya sendiri.
        // Permission global (yayasan, lintas unit, kelola unit baru, system monitor, dan kelola hak akses global) dikecualikan.
        $adminUnitRole = Role::query()->firstOrCreate(
            ['name' => 'Admin Unit', 'guard_name' => 'web'],
            [
                'level' => 3,
                'scope_type' => 'education_unit',
                'portal_group' => 'admin_unit',
                'default_route' => '/dashboard/kepala-sekolah',
                'is_read_only' => false,
                'can_switch_unit' => false,
                'is_above_tu' => true,
                'can_manage_global_access' => false,
                'is_system_protected' => false,
                'description' => 'Admin Unit Pendidikan — akses penuh operasional, akademik, keuangan, & hak akses khusus dalam cakupan unit pendidikannya sendiri.',
            ]
        );
        $adminUnitRole->update([
            'level' => 3,
            'scope_type' => 'education_unit',
            'portal_group' => 'admin_unit',
            'default_route' => '/dashboard/kepala-sekolah',
            'is_read_only' => false,
            'can_switch_unit' => false,
            'is_above_tu' => true,
            'can_manage_global_access' => false,
            'description' => 'Admin Unit Pendidikan — akses penuh operasional, akademik, keuangan, & hak akses khusus dalam cakupan unit pendidikannya sendiri.',
        ]);

        $globalOnlyExcludedPermissions = [
            // Hak akses & sistem global
            'sistem.hak_akses',
            'sistem.master_data',
            'sistem.pengaturan',
            'sistem.monitor',
            'system.monitor',
            'permission.manage',
            'role.manage',
            'setting.manage',
            'audit.view',
            // Lintas unit & yayasan
            'unit.view_all',
            'unit.create',
            'unit.delete',
            'student.view_all',
            'employee.view_all',
            'report.cross_unit.view',
            'report.cross_unit.export',
            'dashboard.super-admin.view',
            'dashboard.yayasan.view',
            'dashboard.divisi-pendidikan.view',
            'dashboard.pemantauan.lihat',
            'dashboard.pemantauan.kelola',
            'dashboard.manage',
            'divisi.monitoring',
            'divisi.laporan_bulanan',
            // Portal eksternal (Orang Tua / Siswa / Alumni)
            'portal.view',
            'student.portal.view',
            'student.profile.view',
            'student.view_own',
            'student.submission.create',
            'student.submission.update',
            'student.mutabaah.create',
            'student.mutabaah.view',
            'student.assignment.view',
            'student.attendance.view',
            'student.grade.view',
            'student.material.view',
            'student.notification.view',
            'student.tahfizh.view',
            'attendance.student.view_own',
            'attendance_permission.view_own',
            'mutabaah.parent.input_home',
            'mutabaah.parent.monitor',
            'mutabaah.parent.sign',
            'alumni.tracer_study.create',
            'alumni.update_own',
        ];
        $adminUnitPermissions = Permission::where('guard_name', 'web')
            ->get()
            ->filter(function (Permission $perm) use ($globalOnlyExcludedPermissions) {
                $name = (string) $perm->name;
                if (in_array($name, $globalOnlyExcludedPermissions, true)) {
                    return false;
                }
                if (
                    str_starts_with($name, 'foundation.')
                    || str_starts_with($name, 'yayasan.')
                    || str_starts_with($name, 'parent.')
                    || str_starts_with($name, 'divisi.')
                ) {
                    return false;
                }
                return true;
            });
        $adminUnitRole->syncPermissions($adminUnitPermissions);
    }
}
