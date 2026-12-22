<?php

use App\Http\Controllers\Api\V1\PrayerAssessmentController;
use App\Http\Controllers\Api\Approval\DeleteRequestController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\QrCredentialController;
use App\Http\Controllers\Api\LmsBankSoalController;
use App\Http\Controllers\Api\LmsKisiKisiController;
use App\Http\Controllers\Api\LmsPenilaianController;
use App\Http\Controllers\Api\LmsUjianController;
use App\Http\Controllers\Api\V1\AlumniController;
use App\Http\Controllers\Api\V1\AlumniPortalController;
use App\Http\Controllers\Api\V1\AttendanceCaptureController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AttendanceWorkflowController;
use App\Http\Controllers\Api\V1\BusinessOptionController;
use App\Http\Controllers\Api\V1\CodeGeneratorController;
use App\Http\Controllers\Api\V1\CapaianPembelajaranController;
use App\Http\Controllers\Api\V1\CentralCalendarController;
use App\Http\Controllers\Api\V1\ClassController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DashboardPemantauanController;
use App\Http\Controllers\Api\V1\DivisionController;
use App\Http\Controllers\Api\V1\DocumentIdentityController;
use App\Http\Controllers\Api\V1\EducationUnitController;
use App\Http\Controllers\Api\V1\EmployeeChatController;
use App\Http\Controllers\Api\V1\RealtimeController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EQuranController;
use App\Http\Controllers\Api\V1\FeaturePlaceholderController;
use App\Http\Controllers\Api\V1\DivisiPendidikanDashboardController;
use App\Http\Controllers\Api\V1\VocabularyController;
use App\Http\Controllers\Api\V1\FoundationDashboardController;
use App\Http\Controllers\Api\V1\GuruBkDashboardController;
use App\Http\Controllers\Api\V1\GuruTahfizhDashboardController;
use App\Http\Controllers\Api\V1\KepalaSekolahDashboardController;
use App\Http\Controllers\Api\V1\OperatorDashboardController;
use App\Http\Controllers\Api\V1\SuperAdminDashboardController;
use App\Http\Controllers\Api\V1\TataUsahaDashboardController;
use App\Http\Controllers\Api\V1\WakaKesiswaanDashboardController;
use App\Http\Controllers\Api\V1\WakaKurikulumDashboardController;
use App\Http\Controllers\Api\V1\WaliKelasDashboardController;
use App\Http\Controllers\Api\V1\FoundationReportController;
use App\Http\Controllers\Api\V1\GateAttendanceController;
use App\Http\Controllers\Api\V1\GradeController;
use App\Http\Controllers\Api\V1\AssessmentFormulaController;
use App\Http\Controllers\Api\V1\WorshipAssessmentSettingController;
use App\Http\Controllers\Api\V1\ParentWorshipInputController;
use App\Http\Controllers\Api\V1\ParentController;
use App\Http\Controllers\Api\V1\HakAksesController;
use App\Http\Controllers\Api\V1\HelpController;
use App\Http\Controllers\Api\V1\JabatanController;
use App\Http\Controllers\Api\V1\JenisUnitPendidikanController;
use App\Http\Controllers\Api\V1\KelasController;
use App\Http\Controllers\Api\V1\LmsAktivitasBelajarController;
use App\Http\Controllers\Api\V1\LmsDiskusiController;
use App\Http\Controllers\Api\V1\LmsMateriController;
use App\Http\Controllers\Api\V1\LmsMediaController;
use App\Http\Controllers\Api\V1\LmsModulAjarController;
use App\Http\Controllers\Api\V1\LmsPengumpulanTugasController;
use App\Http\Controllers\Api\V1\LmsPenugasanController;
use App\Http\Controllers\Api\V1\LmsPresensiController;
use App\Http\Controllers\Api\V1\MobileAppConfigController;
use App\Http\Controllers\Api\V1\NavigationModuleController;
use App\Http\Controllers\Api\V1\AdminNavigationController;

use App\Http\Controllers\Api\V1\LmsRaporController;
use App\Http\Controllers\Api\V1\LmsReferensiController;
use App\Http\Controllers\Api\V1\MasterKurikulumController;
use App\Http\Controllers\Api\V1\ModulSemesterController;
use App\Http\Controllers\Api\V1\MutabaahAnalyticsController;
use App\Http\Controllers\Api\V1\MutabaahDailyController;
use App\Http\Controllers\Api\V1\MutabaahEnterpriseController;
use App\Http\Controllers\Api\V1\MutabaahPortalController;
use App\Http\Controllers\Api\V1\MusyrifModuleController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\SemesterController;
use App\Http\Controllers\Api\V1\ExamScheduleController;
use App\Http\Controllers\Api\V1\ModaTransportasiController;
use App\Http\Controllers\Api\V1\SiteSettingController;
use App\Http\Controllers\Api\V1\Step04TeacherController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentMutationController;
use App\Http\Controllers\Api\V1\StudentStatusController;
use App\Http\Controllers\Api\V1\StudentParentPortalController;
use App\Http\Controllers\Api\V1\SubjectController;
use App\Http\Controllers\Api\V1\TahfizhController;
use App\Http\Controllers\Api\V1\TahfizhKpiTargetController;
use App\Http\Controllers\Api\V1\TahunAjaranController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\TeacherPortalController;
use App\Http\Controllers\Api\V1\TujuanPembelajaranController;
use App\Http\Controllers\Api\V1\UserAccountController;
use App\Http\Controllers\Api\V1\SystemMaintenanceController;
use App\Http\Controllers\Api\V1\SystemMonitorController;
use App\Http\Controllers\Api\V1\SupervisiKbmController;
use App\Http\Controllers\Api\V1\KurasiSoalController;
use App\Http\Controllers\Api\V1\MunaqasyahTahfizhController;
use App\Http\Controllers\Api\V1\PelatihanGuruController;
use App\Http\Controllers\Api\V1\WilayahController;
use App\Http\Controllers\Api\V1\StudentWalletPortalController;
use App\Http\Controllers\Api\V1\SipdeiWalletWebhookController;
use App\Http\Controllers\Api\V1\KoperasiWalletApiController;
use App\Http\Controllers\Api\V1\WalletGovernanceController;
use App\Http\Controllers\Api\V1\WorshipAttendanceController;
use Illuminate\Support\Facades\Route;

Route::get('/site-settings', [SiteSettingController::class, 'show']);
Route::get('/mobile/config', [MobileAppConfigController::class, 'show']);
Route::get('/public/branding-media/{path}', [MobileAppConfigController::class, 'serveBrandingMedia'])->where('path', '.*');
Route::get('/equran/surah', [EQuranController::class, 'surahs']);
Route::get('/equran/surah/{id}', [EQuranController::class, 'show']);
Route::get('/equran/juz', [EQuranController::class, 'juzCatalog']);
Route::get('/equran/jadwal-sholat', [EQuranController::class, 'jadwalSholat']);

// Wilayah / Region Endpoints
Route::get('/v1/wilayah/provinsi', [WilayahController::class, 'provinsi']);
Route::get('/v1/wilayah/kota', [WilayahController::class, 'kota']);
Route::get('/v1/wilayah/kecamatan', [WilayahController::class, 'kecamatan']);
Route::get('/v1/wilayah/kelurahan', [WilayahController::class, 'kelurahan']);

Route::get('/wilayah/provinsi', [WilayahController::class, 'provinsi']);
Route::get('/wilayah/kota', [WilayahController::class, 'kota']);
Route::get('/wilayah/kecamatan', [WilayahController::class, 'kecamatan']);
Route::get('/wilayah/kelurahan', [WilayahController::class, 'kelurahan']);

// Doa & Dzikir Endpoints (Standard /api/doa & /api/equran/doa)
Route::get('/doa', [EQuranController::class, 'doas']);
Route::get('/doa/remote-catalog', [EQuranController::class, 'remoteDoas']);
Route::get('/doa/{id}', [EQuranController::class, 'doaDetail']);

Route::get('/equran/doa', [EQuranController::class, 'doas']);
Route::get('/equran/doa/{id}', [EQuranController::class, 'doaDetail']);

// Shalat Master Data & EQuran API v2 Compatibility Endpoints
Route::get('/v2/shalat/provinsi', [EQuranController::class, 'provinsi']);
Route::get('/shalat/provinsi', [EQuranController::class, 'provinsi']);
Route::post('/v2/shalat/kabkota', [EQuranController::class, 'kabkota']);
Route::post('/shalat/kabkota', [EQuranController::class, 'kabkota']);
Route::post('/v2/shalat', [EQuranController::class, 'shalat']);
Route::post('/shalat', [EQuranController::class, 'shalat']);

Route::get('/v2/shalat/master-list', [EQuranController::class, 'masterList']);
Route::get('/shalat/master-list', [EQuranController::class, 'masterList']);

Route::middleware([
    'auth:sanctum',
    'role_or_permission:Super Admin|Admin|Tata Usaha|Operator|Kepala Sekolah|Guru|Guru Tahfizh|Musyrif|sistem.master_data|master.view|tahfizh.view|teacher.tahfizh.view|tahfizh.monitoring_target'
])->group(function () {
    Route::post('/equran/sync-surah', [EQuranController::class, 'syncSurah']);
    Route::post('/equran/sync-doa', [EQuranController::class, 'syncDoa']);
});

Route::middleware(['auth:sanctum', 'can:sistem.master_data'])->group(function () {
    Route::post('/equran/surah', [EQuranController::class, 'store']);
    Route::put('/equran/surah/{id}', [EQuranController::class, 'update']);
    Route::delete('/equran/surah/{id}', [EQuranController::class, 'destroy']);

    Route::post('/doa', [EQuranController::class, 'storeDoa']);
    Route::delete('/doa', [EQuranController::class, 'destroyAllDoas']);
    Route::post('/doa/import/{id}', [EQuranController::class, 'importRemoteDoa']);
    Route::put('/doa/{id}', [EQuranController::class, 'updateDoa']);
    Route::delete('/doa/{id}', [EQuranController::class, 'destroyDoa']);
    Route::post('/doa/sync', [EQuranController::class, 'syncDoa']);

    Route::post('/equran/doa', [EQuranController::class, 'storeDoa']);
    Route::put('/equran/doa/{id}', [EQuranController::class, 'updateDoa']);
    Route::delete('/equran/doa/{id}', [EQuranController::class, 'destroyDoa']);

    Route::post('/v2/shalat/save-master', [EQuranController::class, 'saveMaster']);
    Route::post('/shalat/save-master', [EQuranController::class, 'saveMaster']);
    Route::delete('/v2/shalat/master-list/{id}', [EQuranController::class, 'deleteMaster']);
    Route::delete('/shalat/master-list/{id}', [EQuranController::class, 'deleteMaster']);
});

Route::get('/realtime/config', function () {
    $enabled = config('broadcasting.default') === 'reverb' && ! empty(config('broadcasting.connections.reverb.key'));
    $options = config('broadcasting.connections.reverb.options', []);
    return response()->json([
        'enabled' => $enabled,
        'driver' => config('broadcasting.default'),
        'key' => $enabled ? config('broadcasting.connections.reverb.key') : null,
        'ws_host' => $enabled ? ($options['host'] ?? request()->getHost()) : null,
        'ws_port' => $enabled ? (int) ($options['port'] ?? 8080) : null,
        'scheme' => $enabled ? ($options['scheme'] ?? 'http') : 'http',
        'auth_endpoint' => '/api/broadcasting/auth',
    ]);
});

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/login/admin', [AuthController::class, 'loginAdmin'])->middleware('throttle:10,1');
    Route::post('/login/employee', [AuthController::class, 'loginEmployee'])->middleware('throttle:10,1');
    Route::post('/login/employee-qr', [AuthController::class, 'loginEmployeeQr'])->middleware('throttle:10,1');
    Route::post('/login/biometric', [AuthController::class, 'loginBiometric'])->middleware('throttle:10,1');
    Route::post('/login/parent-student', [AuthController::class, 'loginParentStudent'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/biometric/token', [AuthController::class, 'issueBiometricToken']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::get('/me', [AuthController::class, 'profile']);
        Route::post('/impersonate', [AuthController::class, 'impersonate']);

        Route::middleware('can:sistem.master_data')->group(function () {
            Route::post('/qr/employee/{employeeId}', [QrCredentialController::class, 'generateEmployeeQr']);
            Route::post('/qr/student/{studentId}', [QrCredentialController::class, 'generateStudentQr']);
            Route::post('/qr/{id}/revoke', [QrCredentialController::class, 'revokeQr']);
        });
    });
});

Route::prefix('v2/auth')->group(function () {
    Route::post('/login/admin', [AuthController::class, 'loginAdmin'])->middleware('throttle:10,1');
    Route::post('/login/employee', [AuthController::class, 'loginEmployee'])->middleware('throttle:10,1');
    Route::post('/login/employee-qr', [AuthController::class, 'loginEmployeeQr'])->middleware('throttle:10,1');
    Route::post('/login/parent-student', [AuthController::class, 'loginParentStudent'])->middleware('throttle:10,1');
});

Route::middleware('auth:sanctum')->prefix('v2/approval')->group(function () {
    Route::get('/delete-requests', [DeleteRequestController::class, 'index']);
    Route::post('/delete-requests', [DeleteRequestController::class, 'store']);
    Route::post('/delete-requests/{id}/approve', [DeleteRequestController::class, 'approve']);
    Route::post('/delete-requests/{id}/reject', [DeleteRequestController::class, 'reject']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/v1/navigation/modules', [NavigationModuleController::class, 'index']);
    Route::post('/export/pdf', [\App\Http\Controllers\Api\V1\ExportPdfController::class, 'export']);
    Route::post('/upload', [\App\Http\Controllers\Api\V1\FileUploadController::class, 'upload']);
    Route::post('/v1/upload', [\App\Http\Controllers\Api\V1\FileUploadController::class, 'upload']);

    // Informasi & Pengumuman Sekolah (Dapat diakses oleh seluruh civitas sekolah terautentikasi: TU, Guru, Siswa, Orang Tua, Yayasan)
    Route::get('/foundation/information', [FoundationDashboardController::class, 'information']);
    Route::get('/school/information', [FoundationDashboardController::class, 'information']);

    // Foundation Board Dashboard Monitoring Endpoints
    Route::prefix('foundation')->middleware('permission:foundation.dashboard.view|dashboard.kepala-sekolah.view|dashboard.divisi-pendidikan.view')->group(function () {
        Route::get('/dashboard', [FoundationDashboardController::class, 'index']);
        Route::get('/units', [FoundationDashboardController::class, 'units']);
        Route::get('/units/{id}', [FoundationDashboardController::class, 'unitDetail']);
        Route::get('/units/{id}/structure', [FoundationDashboardController::class, 'unitStructure']);
        Route::get('/structure', [FoundationDashboardController::class, 'structure']);
        Route::get('/employees', [FoundationDashboardController::class, 'employees']);
        Route::get('/employees/{id}', [FoundationDashboardController::class, 'employeeDetail']);
        Route::get('/teachers', [FoundationDashboardController::class, 'teachers']);
        Route::get('/teachers/{id}', [FoundationDashboardController::class, 'teacherDetail']);
        Route::get('/students', [FoundationDashboardController::class, 'students']);
        Route::get('/students/{id}', [FoundationDashboardController::class, 'studentDetail']);
        Route::get('/new-students', [FoundationDashboardController::class, 'newStudents']);
        Route::get('/student-mutations', [FoundationDashboardController::class, 'studentMutations']);
        Route::get('/graduations', [FoundationDashboardController::class, 'graduations']);
        Route::get('/alumni', [FoundationDashboardController::class, 'alumni']);
        Route::get('/alumni/{id}', [FoundationDashboardController::class, 'alumniDetail']);
        Route::get('/parents', [FoundationDashboardController::class, 'parents']);
        Route::get('/parents/{id}', [FoundationDashboardController::class, 'parentDetail']);
        Route::get('/classes', [FoundationDashboardController::class, 'classes']);
        Route::get('/classes/{id}', [FoundationDashboardController::class, 'classDetail']);
        Route::get('/rombel', [FoundationDashboardController::class, 'rombel']);
        Route::get('/rombel/{id}', [FoundationDashboardController::class, 'rombelDetail']);
        Route::get('/reports', [FoundationDashboardController::class, 'reports'])
            ->middleware('permission:foundation.report.view|report.cross_unit.view');

        // Comprehensive Foundation Reports
        Route::prefix('laporan')->middleware('permission:foundation.report.view|report.cross_unit.view')->group(function () {
            Route::get('/sdm', [FoundationReportController::class, 'sdm']);
            Route::get('/sdm/detail/{id}', [FoundationReportController::class, 'sdmDetail']);
            Route::get('/siswa', [FoundationReportController::class, 'siswa']);
            Route::get('/siswa/detail/{id}', [FoundationReportController::class, 'siswaDetail']);
            Route::get('/mutasi', [FoundationReportController::class, 'mutasi']);
            Route::get('/mutasi/detail/{id}', [FoundationReportController::class, 'mutasiDetail']);
            Route::get('/kelulusan', [FoundationReportController::class, 'kelulusan']);
            Route::get('/kelulusan/detail/{id}', [FoundationReportController::class, 'kelulusanDetail']);
            Route::get('/alumni', [FoundationReportController::class, 'alumni']);
            Route::get('/alumni/detail/{id}', [FoundationReportController::class, 'alumniDetail']);
            Route::get('/lintas-unit', [FoundationReportController::class, 'lintasUnit']);
            Route::get('/prestasi', [FoundationReportController::class, 'prestasi']);
            Route::get('/prestasi/detail/{id}', [FoundationReportController::class, 'prestasiDetail']);
            Route::get('/{type}/export', [FoundationReportController::class, 'export'])
                ->middleware('can:foundation.report.export');
        });
    });

    Route::prefix('parent/mutabaah')->group(function () {
        Route::get('/children', [MutabaahPortalController::class, 'children']);
        Route::post('/{dailyHeaderId}/signature', [MutabaahPortalController::class, 'signature'])->whereUuid('dailyHeaderId')->middleware('child.portal.gate');
        Route::get('/{studentId}/history', [MutabaahPortalController::class, 'parentHistory'])->whereUuid('studentId')->middleware('child.portal.gate');
        Route::get('/{studentId}/report-preview', [MutabaahPortalController::class, 'reportPreview'])->whereUuid('studentId')->middleware('child.portal.gate');
        Route::get('/{studentId}/weekly-pdf', [MutabaahPortalController::class, 'exportWeeklyPdf'])->whereUuid('studentId')->middleware('child.portal.gate');
        Route::get('/{studentId}', [MutabaahPortalController::class, 'parentOverview'])->whereUuid('studentId')->middleware('child.portal.gate');
    });
    Route::prefix('student/mutabaah')->middleware('child.portal.gate')->group(function () {
        Route::get('/', [MutabaahPortalController::class, 'studentOverview']);
        Route::get('/history', [MutabaahPortalController::class, 'studentHistory']);
        Route::get('/weekly-pdf', [MutabaahPortalController::class, 'exportOwnWeeklyPdf']);
    });

    Route::prefix('mutabaah')->group(function () {
        Route::get('/analytics/dashboard', [MutabaahAnalyticsController::class, 'dashboard']);
        Route::get('/analytics/recap', [MutabaahAnalyticsController::class, 'recap']);
        Route::get('/analytics/recap/export', [MutabaahAnalyticsController::class, 'export']);
        Route::get('/daily/context', [MutabaahDailyController::class, 'context']);
        Route::get('/daily/students', [MutabaahDailyController::class, 'students']);
        Route::post('/daily/save-cell', [MutabaahDailyController::class, 'saveCell']);
        Route::post('/daily/bulk-save', [MutabaahDailyController::class, 'bulkSave']);
        Route::post('/daily/copy-previous-day', [MutabaahDailyController::class, 'copyPreviousDay']);
        Route::post('/daily/finalize-student', [MutabaahDailyController::class, 'finalizeStudent']);
        Route::post('/daily/finalize-bulk', [MutabaahDailyController::class, 'finalizeBulk']);
        Route::post('/daily/verify-home', [MutabaahDailyController::class, 'verifyHome']);
        Route::post('/daily/reopen', [MutabaahDailyController::class, 'reopen']);
        Route::get('/daily/student-sheet/{studentId}', [MutabaahDailyController::class, 'studentSheet'])->whereUuid('studentId');
        Route::post('/daily/save-student-sheet', [MutabaahDailyController::class, 'saveStudentSheet']);
        Route::get('/daily/class-sheet', [MutabaahDailyController::class, 'classSheet']);
        Route::post('/daily/save-class-sheet', [MutabaahDailyController::class, 'saveClassSheet']);
        Route::post('/daily/quick-add-agenda', [MutabaahDailyController::class, 'quickAddAgenda']);
        Route::get('/daily/{studentId}', [MutabaahDailyController::class, 'show'])->whereUuid('studentId');

        // Compatibility alias for the existing dashboard client. Keep this
        // scoped through the enterprise handler instead of the legacy options
        // endpoint, which returned every student and employee.
        Route::get('/options', [MutabaahEnterpriseController::class, 'options']);
        Route::get('/enterprise/options', [MutabaahEnterpriseController::class, 'options']);
        Route::get('/enterprise/audit', [MutabaahEnterpriseController::class, 'audit']);
        Route::get('/enterprise/{resource}/export', [MutabaahEnterpriseController::class, 'export']);
        Route::post('/enterprise/{resource}/import', [MutabaahEnterpriseController::class, 'import']);
        Route::delete('/enterprise/{resource}/bulk', [MutabaahEnterpriseController::class, 'bulkDelete']);
        Route::post('/enterprise/{resource}/{id}/restore', [MutabaahEnterpriseController::class, 'restore']);
        Route::delete('/enterprise/{resource}/{id}/force', [MutabaahEnterpriseController::class, 'forceDelete']);
        Route::get('/enterprise/{resource}', [MutabaahEnterpriseController::class, 'index']);
        Route::post('/enterprise/{resource}', [MutabaahEnterpriseController::class, 'store']);
        Route::get('/enterprise/{resource}/{id}', [MutabaahEnterpriseController::class, 'show']);
        Route::put('/enterprise/{resource}/{id}', [MutabaahEnterpriseController::class, 'update']);
        Route::delete('/enterprise/{resource}/{id}', [MutabaahEnterpriseController::class, 'destroy']);

        foreach (['categories', 'agendas', 'templates', 'template-assignments', 'supervisor-assignments'] as $resource) {
            Route::get("/{$resource}", [MutabaahEnterpriseController::class, 'index'])->defaults('resource', $resource);
            Route::post("/{$resource}", [MutabaahEnterpriseController::class, 'store'])->defaults('resource', $resource);
            Route::delete("/{$resource}/bulk", [MutabaahEnterpriseController::class, 'bulkDelete'])->defaults('resource', $resource);
            Route::post("/{$resource}/bulk-restore", [MutabaahEnterpriseController::class, 'bulkRestore'])->defaults('resource', $resource);
            Route::get("/{$resource}/{id}", [MutabaahEnterpriseController::class, 'show'])->defaults('resource', $resource);
            Route::put("/{$resource}/{id}", [MutabaahEnterpriseController::class, 'update'])->defaults('resource', $resource);
            Route::delete("/{$resource}/{id}", [MutabaahEnterpriseController::class, 'destroy'])->defaults('resource', $resource);
            Route::post("/{$resource}/{id}/restore", [MutabaahEnterpriseController::class, 'restore'])->defaults('resource', $resource);
            Route::delete("/{$resource}/{id}/force", [MutabaahEnterpriseController::class, 'forceDelete'])->defaults('resource', $resource);
        }
        Route::post('/templates/{id}/items', [MutabaahEnterpriseController::class, 'storeTemplateItem'])->defaults('resource', 'template-items');
        Route::put('/template-items/{id}', [MutabaahEnterpriseController::class, 'updateTemplateItem'])->defaults('resource', 'template-items');
        Route::delete('/template-items/{id}', [MutabaahEnterpriseController::class, 'destroyTemplateItem']);
        Route::post('/templates/{id}/reorder', [MutabaahEnterpriseController::class, 'reorderTemplate']);

    });
    Route::get('/document-identity', [DocumentIdentityController::class, 'show']);
    Route::get('/v1/document-identity', [DocumentIdentityController::class, 'show']);
    Route::post('/site-settings', [SiteSettingController::class, 'update'])
        ->middleware('can:sistem.pengaturan');
    Route::get('/admin/mobile-config', [MobileAppConfigController::class, 'adminShow'])
        ->middleware('can:sistem.pengaturan');
    Route::put('/admin/mobile-config', [MobileAppConfigController::class, 'update'])
        ->middleware('can:sistem.pengaturan');
    Route::post('/admin/mobile-config/media', [MobileAppConfigController::class, 'uploadMedia'])
        ->middleware('can:sistem.pengaturan');
    Route::delete('/admin/mobile-config/media/{type}', [MobileAppConfigController::class, 'deleteMedia'])
        ->middleware('can:sistem.pengaturan');

    foreach (['admin/navigation', 'v1/admin/navigation'] as $navPrefix) {
        Route::prefix($navPrefix)->middleware('can:sistem.pengaturan')->group(function () {
            Route::get('/', [AdminNavigationController::class, 'index']);
            Route::get('/modules', [AdminNavigationController::class, 'index']);
            Route::get('/icon-registries', [AdminNavigationController::class, 'iconRegistries']);
            Route::post('/modules', [AdminNavigationController::class, 'storeModule']);
            Route::put('/modules/{id}', [AdminNavigationController::class, 'updateModule']);
            Route::delete('/modules/{id}', [AdminNavigationController::class, 'destroyModule']);
            Route::post('/menus', [AdminNavigationController::class, 'storeMenu']);
            Route::put('/menus/{id}', [AdminNavigationController::class, 'updateMenu']);
            Route::delete('/menus/{id}', [AdminNavigationController::class, 'destroyMenu']);
            Route::post('/reorder', [AdminNavigationController::class, 'reorder']);
            Route::post('/sync-mobile-config', [AdminNavigationController::class, 'syncMobileConfig']);
            Route::post('/reset-defaults', [AdminNavigationController::class, 'resetDefaults']);
        });
    }

    // Pusat Data, Impor-Ekspor Terpadu, Cache & Reset Database (Super Admin & Admin Only)
    foreach (['system-maintenance', 'v1/system-maintenance'] as $smPrefix) {
        Route::prefix($smPrefix)->middleware('role_or_permission:Super Admin|super_admin|Admin|admin|sistem.pengaturan')->group(function () {
            Route::get('/status', [SystemMaintenanceController::class, 'status']);
            Route::post('/optimize-clear', [SystemMaintenanceController::class, 'optimizeClear']);
            Route::post('/reset-database', [SystemMaintenanceController::class, 'resetDatabase']);
            Route::post('/cleanup-test-data', [SystemMaintenanceController::class, 'cleanupTestData']);
            Route::get('/export/{table}', [SystemMaintenanceController::class, 'export']);
            Route::post('/import/{table}', [SystemMaintenanceController::class, 'import']);
            Route::get('/template/{table}', [SystemMaintenanceController::class, 'template']);
        });
    }

    // Pusat Monitoring Sistem & Log (Khusus Super Admin)
    foreach (['system-monitor', 'v1/system-monitor'] as $monitorPrefix) {
        Route::prefix($monitorPrefix)->middleware('role:Super Admin|super_admin')->group(function () {
            Route::get('/overview', [SystemMonitorController::class, 'overview']);
            Route::get('/logs', [SystemMonitorController::class, 'logs']);
            Route::get('/audit-trail', [SystemMonitorController::class, 'auditTrail']);
            Route::post('/actions/clear-cache', [SystemMonitorController::class, 'clearCache']);
            Route::post('/actions/retry-failed-jobs', [SystemMonitorController::class, 'retryFailedJobs']);
        });
    }

    foreach (['dashboard', 'v1/dashboard'] as $dashPrefix) {
        $dashSuffix = $dashPrefix === 'v1/dashboard' ? '.v1' : '';
        Route::prefix($dashPrefix)->group(function () use ($dashSuffix) {
            Route::get('/', [DashboardPemantauanController::class, 'ringkasan'])
                ->middleware('can:dashboard.pemantauan.lihat')
                ->name('dashboard.ringkasan' . $dashSuffix);
            Route::get('/super-admin', [SuperAdminDashboardController::class, 'index'])
                ->middleware('role:Super Admin|super_admin|Admin|admin|Administrator')
                ->name('dashboard.super-admin' . $dashSuffix);
            Route::get('/kepala-sekolah', [KepalaSekolahDashboardController::class, 'index'])
                ->middleware('can:dashboard.kepala-sekolah.view')
                ->name('dashboard.kepala-sekolah' . $dashSuffix);
            Route::get('/divisi-pendidikan', [DivisiPendidikanDashboardController::class, 'index'])
                ->middleware('role_or_permission:Super Admin|Admin|Yayasan|Ketua Yayasan|Pengurus Yayasan|Divisi Pendidikan|Kepala Bidang Pendidikan|dashboard.divisi-pendidikan.view|foundation.dashboard.view|divisi.monitoring')
                ->name('dashboard.divisi-pendidikan' . $dashSuffix);
            Route::get('/divisi-pendidikan/kpi/{type}', [DivisiPendidikanDashboardController::class, 'kpiDetail'])
                ->middleware('role_or_permission:Super Admin|Admin|Yayasan|Ketua Yayasan|Pengurus Yayasan|Divisi Pendidikan|Kepala Bidang Pendidikan|dashboard.divisi-pendidikan.view|foundation.dashboard.view|divisi.monitoring')
                ->name('dashboard.divisi-pendidikan.kpi' . $dashSuffix);
        });
    }

    Route::middleware('role:Super Admin|super_admin|Admin|admin|Yayasan|Ketua Yayasan|ketua_yayasan|Pengurus Yayasan|Sekretaris Yayasan|Bendahara Yayasan|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Divisi Kurikulum|Divisi Kesiswaan|Divisi Bahasa|Divisi Program Khusus|Kepala Sekolah|kepala_sekolah|Admin Unit|admin_unit|Waka Kurikulum|waka_kurikulum')->group(function () {
        // Supervisi Kelas & Pembelajaran (KBM) Divisi Pendidikan
        Route::apiResource('/divisi/supervisi-kbm', SupervisiKbmController::class);

        // Standarisasi Bank Soal & Kurasi Ujian Bersama Divisi Pendidikan
        Route::get('/divisi/kurasi-soal-options', [KurasiSoalController::class, 'options']);
        Route::post('/divisi/kurasi-soal/{id}/approve', [KurasiSoalController::class, 'approve']);
        Route::apiResource('/divisi/kurasi-soal', KurasiSoalController::class);

        // Penjaminan Mutu & Munaqasyah Akbar Tahfizh Divisi Pendidikan
        Route::get('/divisi/munaqasyah-tahfizh-options', [MunaqasyahTahfizhController::class, 'options']);
        Route::apiResource('/divisi/munaqasyah-tahfizh', MunaqasyahTahfizhController::class);

        // Manajemen Pelatihan Guru & Pemenuhan Jam Pelatihan (JP) Divisi Pendidikan
        Route::get('/divisi/pelatihan-guru-options', [PelatihanGuruController::class, 'options']);
        Route::apiResource('/divisi/pelatihan-guru', PelatihanGuruController::class);

        // Workflow Review & Catatan Revisi Laporan Bulanan Unit Divisi Pendidikan
        Route::get('/divisi/revisi-laporan-options', [\App\Http\Controllers\Api\V1\ReviewLaporanBulananController::class, 'options']);
        Route::post('/divisi/revisi-laporan/{id}/review', [\App\Http\Controllers\Api\V1\ReviewLaporanBulananController::class, 'review']);
        Route::apiResource('/divisi/revisi-laporan', \App\Http\Controllers\Api\V1\ReviewLaporanBulananController::class);

        // Radar Kesiapan Akreditasi & Rapor Mutu SNP Unit Divisi Pendidikan
        Route::get('/divisi/radar-akreditasi-options', [\App\Http\Controllers\Api\V1\RadarAkreditasiController::class, 'options']);
        Route::post('/divisi/radar-akreditasi/{id}/standar', [\App\Http\Controllers\Api\V1\RadarAkreditasiController::class, 'updateStandar']);
        Route::apiResource('/divisi/radar-akreditasi', \App\Http\Controllers\Api\V1\RadarAkreditasiController::class);
    });

    // Bank Kosakata & Setoran Pembiasaan Bahasa (Arab & Inggris)
    Route::get('/vocabulary/banks', [VocabularyController::class, 'index']);
    Route::post('/vocabulary/banks', [VocabularyController::class, 'store']);
    Route::put('/vocabulary/banks/{id}/approve-principal', [VocabularyController::class, 'approveByPrincipal']);
    Route::put('/vocabulary/banks/{id}/approve-divisi', [VocabularyController::class, 'approveByDivisi']);
    Route::get('/vocabulary/submissions', [VocabularyController::class, 'submissions']);
    Route::post('/vocabulary/submissions', [VocabularyController::class, 'storeSubmission']);
    foreach (['dashboard', 'v1/dashboard'] as $dashPrefix) {
        Route::get("/{$dashPrefix}/waka-kurikulum", [WakaKurikulumDashboardController::class, 'index']);
        Route::get("/{$dashPrefix}/waka-kesiswaan", [WakaKesiswaanDashboardController::class, 'index']);
        Route::get("/{$dashPrefix}/tata-usaha", [TataUsahaDashboardController::class, 'index'])
            ->middleware('can:dashboard.tata-usaha.view');
        Route::get("/{$dashPrefix}/tata-usaha/kpi/{type}", [TataUsahaDashboardController::class, 'kpiDetail'])
            ->middleware('can:dashboard.tata-usaha.view');
        Route::get("/{$dashPrefix}/wali-kelas", [WaliKelasDashboardController::class, 'index'])
            ->middleware('permission:homeroom_attendance.dashboard|attendance.homeroom.dashboard');
        Route::get("/{$dashPrefix}/guru-tahfizh", [GuruTahfizhDashboardController::class, 'index'])
            ->middleware('permission:dashboard.guru-tahfizh.view|dashboard.kepala-sekolah.view');
        Route::get("/{$dashPrefix}/guru-bk", [GuruBkDashboardController::class, 'index'])
            ->middleware('can:dashboard.guru-bk.view');
        Route::get("/{$dashPrefix}/operator", [OperatorDashboardController::class, 'index'])
            ->middleware('can:dashboard.operator.view');
        Route::get("/{$dashPrefix}/operator/users", [OperatorDashboardController::class, 'users'])
            ->middleware('can:dashboard.operator.view');
        Route::get("/{$dashPrefix}/musyrif", [MusyrifModuleController::class, 'dashboard']);
    }
    Route::get('/dashboard-v1', DashboardController::class)
        ->middleware('can:dashboard.view');

    Route::prefix('dashboard-pemantauan')->group(function () {
        Route::middleware('permission:dashboard.pemantauan.lihat|dashboard.kepala-sekolah.view|dashboard.divisi-pendidikan.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|dashboard.tata-usaha.view|dashboard.operator.view|kesiswaan.rekap_prestasi')->group(function () {
            Route::get('/ringkasan', [DashboardPemantauanController::class, 'ringkasan']);
            Route::get('/pemantauan-divisi', [DashboardPemantauanController::class, 'daftarPemantauanDivisi']);
            Route::get('/pemantauan-divisi/{id}', [DashboardPemantauanController::class, 'detailPemantauanDivisi']);
            Route::get('/laporan-bulanan', [DashboardPemantauanController::class, 'daftarLaporanBulanan']);
            Route::get('/laporan-bulanan/{id}', [DashboardPemantauanController::class, 'detailLaporanBulanan']);
            Route::get('/rekap-prestasi-siswa', [DashboardPemantauanController::class, 'daftarRekapPrestasiSiswa']);
            Route::get('/rekap-prestasi-siswa/{id}', [DashboardPemantauanController::class, 'detailRekapPrestasiSiswa']);
            Route::get('/pengumuman-sekolah', [DashboardPemantauanController::class, 'daftarPengumumanSekolah']);
            Route::get('/pengumuman-sekolah/{id}', [DashboardPemantauanController::class, 'detailPengumumanSekolah']);
            Route::get('/indikator-kinerja-utama', [DashboardPemantauanController::class, 'daftarIndikatorKinerjaUtama']);
            Route::get('/indikator-kinerja-utama/{id}', [DashboardPemantauanController::class, 'detailIndikatorKinerjaUtama']);
        });

        Route::middleware(['can:divisi.monitoring'])->group(function () {
            Route::post('/pemantauan-divisi', [DashboardPemantauanController::class, 'simpanPemantauanDivisi']);
            Route::put('/pemantauan-divisi/{id}', [DashboardPemantauanController::class, 'ubahPemantauanDivisi']);
            Route::delete('/pemantauan-divisi/{id}', [DashboardPemantauanController::class, 'hapusPemantauanDivisi']);
        });

        Route::middleware(['can:divisi.laporan_bulanan'])->group(function () {
            Route::post('/laporan-bulanan', [DashboardPemantauanController::class, 'simpanLaporanBulanan']);
            Route::put('/laporan-bulanan/{id}', [DashboardPemantauanController::class, 'ubahLaporanBulanan']);
            Route::delete('/laporan-bulanan/{id}', [DashboardPemantauanController::class, 'hapusLaporanBulanan']);
        });

        Route::middleware('role_or_permission:Super Admin|Kepala Sekolah|Divisi Pendidikan|Admin|dashboard.pemantauan.kelola')->group(function () {
            Route::post('/rekap-prestasi-siswa', [DashboardPemantauanController::class, 'simpanRekapPrestasiSiswa']);
            Route::put('/rekap-prestasi-siswa/{id}', [DashboardPemantauanController::class, 'ubahRekapPrestasiSiswa']);
            Route::delete('/rekap-prestasi-siswa/{id}', [DashboardPemantauanController::class, 'hapusRekapPrestasiSiswa']);
            Route::post('/pengumuman-sekolah', [DashboardPemantauanController::class, 'simpanPengumumanSekolah']);
            Route::put('/pengumuman-sekolah/{id}', [DashboardPemantauanController::class, 'ubahPengumumanSekolah']);
            Route::delete('/pengumuman-sekolah/{id}', [DashboardPemantauanController::class, 'hapusPengumumanSekolah']);
            Route::post('/indikator-kinerja-utama', [DashboardPemantauanController::class, 'simpanIndikatorKinerjaUtama']);
            Route::put('/indikator-kinerja-utama/{id}', [DashboardPemantauanController::class, 'ubahIndikatorKinerjaUtama']);
            Route::delete('/indikator-kinerja-utama/{id}', [DashboardPemantauanController::class, 'hapusIndikatorKinerjaUtama']);
        });
    });

    Route::get('/teacher-monitoring', [Step04TeacherController::class, 'monitoring'])
        ->middleware('can:teacher_monitoring.view');

    // Direct Database Read Endpoints for Master Data
    Route::get('/employees/dashboard', [EmployeeController::class, 'dashboard'])
        ->middleware('permission:employee.view|employee.view_all|foundation.employee.view|sistem.master_data');
    Route::get('/employees/positions', [EmployeeController::class, 'positions'])
        ->middleware('permission:employee.view|employee.view_all|foundation.employee.view|sistem.master_data');
    Route::get('/employees/export', [EmployeeController::class, 'export'])
        ->middleware('permission:employee.export|foundation.employee.view|sistem.master_data');
    Route::get('/employees/import-template', [EmployeeController::class, 'template'])
        ->middleware('permission:employee.view|employee.view_all|sistem.master_data');
    Route::get('/employees', [EmployeeController::class, 'index'])
        ->middleware('permission:employee.view|employee.view_all|foundation.employee.view|sistem.master_data|attendance_permission.view|lesson_attendance.view|teacher.attendance.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|academic.subject.view|academic.view');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])
        ->middleware('permission:employee.view|employee.view_all|foundation.employee.view|sistem.master_data');

    Route::post('/employees/import', [EmployeeController::class, 'import'])
        ->middleware('permission:employee.import|sistem.master_data');
    Route::post('/employees/{id}/teachings', [EmployeeController::class, 'assignTeaching'])
        ->middleware('permission:employee.update|academic.schedule.update|sistem.master_data');
    Route::post('/employees/{id}/assign-teaching', [EmployeeController::class, 'assignTeaching'])
        ->middleware('permission:employee.update|academic.schedule.update|sistem.master_data');
    Route::post('/employees', [EmployeeController::class, 'store'])
        ->middleware('permission:employee.create|sistem.master_data');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])
        ->middleware('permission:employee.update|sistem.master_data');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
        ->middleware('permission:employee.delete|sistem.master_data');

    Route::get('/students/dashboard', [StudentController::class, 'dashboard'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::get('/students/export', [StudentController::class, 'export'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::get('/students/import-template', [StudentController::class, 'template'])
        ->middleware('permission:student.view|student.view_all|sistem.master_data');
    Route::post('/students/import', [StudentController::class, 'import'])
        ->middleware('permission:student.create|sistem.master_data');
    Route::post('/students/generate-va-bsi', [StudentController::class, 'generateVaBsi'])
        ->middleware('permission:student.create|student.update|student.edit|academic.manage|sistem.master_data');
    Route::post('/students/{student}/portal-gate-override', [StudentController::class, 'portalGateOverride'])
        ->middleware('permission:student.update|student.edit|academic.manage|sistem.master_data');
    Route::get('/students', [StudentController::class, 'index'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data|attendance_permission.view|lesson_attendance.view|worship_attendance.view|teacher.attendance.view');
    Route::get('/students/{student}', [StudentController::class, 'show'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::apiResource('students', StudentController::class)->only(['store'])
        ->middleware('permission:student.create|sistem.master_data');
    Route::apiResource('students', StudentController::class)->only(['update'])
        ->middleware('permission:student.update|student.edit|academic.manage|sistem.master_data');
    Route::apiResource('students', StudentController::class)->only(['destroy'])
        ->middleware('permission:student.delete|sistem.master_data');

    // Student Statuses CRUD & Dropdown (SSOT Master Data Status Siswa)
    Route::get('/student-statuses/dropdown', [StudentStatusController::class, 'dropdown']);
    Route::get('/student-statuses/import-template', [StudentStatusController::class, 'importTemplate']);
    Route::post('/student-statuses/import', [StudentStatusController::class, 'import']);
    Route::apiResource('student-statuses', StudentStatusController::class);

    // Student Mutations & Internal Transfers (Alur Dua Arah & Approval TU)
    Route::get('/student-mutations', [StudentMutationController::class, 'index'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::get('/student-mutations/incoming', [StudentMutationController::class, 'incoming'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::post('/student-mutations', [StudentMutationController::class, 'store'])
        ->middleware('permission:student.create|student.update|sistem.master_data');
    Route::post('/student-mutations/{id}/approve', [StudentMutationController::class, 'approve'])
        ->middleware('permission:student.create|student.update|sistem.master_data');
    Route::post('/student-mutations/{id}/reject', [StudentMutationController::class, 'reject'])
        ->middleware('permission:student.create|student.update|sistem.master_data');

    // Parents / Orang Tua & Wali
    Route::get('/parents/export', [ParentController::class, 'export'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data|report.export');
    Route::post('/parents/import', [ParentController::class, 'import'])
        ->middleware('permission:student.create|sistem.master_data');
    Route::apiResource('parents', ParentController::class)->only(['index', 'show'])
        ->middleware('permission:student.view|student.view_all|kesiswaan.data_lengkap_siswa|foundation.student.view|sistem.master_data');
    Route::apiResource('parents', ParentController::class)->only(['store'])
        ->middleware('permission:student.create|sistem.master_data');
    Route::apiResource('parents', ParentController::class)->only(['update'])
        ->middleware('permission:student.update|student.edit|academic.manage|sistem.master_data');
    Route::apiResource('parents', ParentController::class)->only(['destroy'])
        ->middleware('permission:student.delete|sistem.master_data');
    Route::get('/student-card-settings', [\App\Http\Controllers\Api\V1\StudentCardSettingController::class, 'show']);
    Route::post('/student-card-settings', [\App\Http\Controllers\Api\V1\StudentCardSettingController::class, 'store'])
        ->middleware('permission:student.update|student.edit|sistem.master_data');
    Route::get('/education-units/export', [EducationUnitController::class, 'export'])
        ->middleware('permission:unit.view|unit.view_all|foundation.unit.view|sistem.master_data');
    Route::get('/education-units/import-template', [EducationUnitController::class, 'template'])
        ->middleware('permission:unit.view|unit.view_all|sistem.master_data');
    Route::post('/education-units/import', [EducationUnitController::class, 'import'])
        ->middleware('permission:unit.create|unit.update|sistem.master_data');
    Route::apiResource('education-units', EducationUnitController::class)->only(['index', 'show'])
        ->middleware('permission:unit.view|unit.view_all|foundation.unit.view|sistem.master_data|dashboard.musyrif.view|dashboard.guru-tahfizh.view|dashboard.guru.view|tahfizh.view|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|dashboard.tata-usaha.view');
    Route::apiResource('education-units', EducationUnitController::class)->only(['store'])
        ->middleware('permission:unit.create|sistem.master_data');
    Route::apiResource('education-units', EducationUnitController::class)->only(['update'])
        ->middleware('permission:unit.update|sistem.master_data');
    Route::apiResource('education-units', EducationUnitController::class)->only(['destroy'])
        ->middleware('permission:unit.delete|sistem.master_data');
    Route::apiResource('teachers', TeacherController::class)->only(['index'])
        ->middleware('permission:employee.view|employee.view_all|foundation.teacher.view|sistem.master_data');
    Route::apiResource('classes', ClassController::class)->only(['index'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|sistem.master_data|dashboard.musyrif.view|dashboard.guru-tahfizh.view|dashboard.guru.view|tahfizh.view');

    // Rute Master Data Kelas / Rombongan Belajar (Rombel)
    Route::get('/kelas/options', [KelasController::class, 'options'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|sistem.master_data');
    Route::get('/kelas/stats', [KelasController::class, 'stats'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|sistem.master_data');
    Route::get('/kelas/export', [KelasController::class, 'export'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|master.view|sistem.master_data|report.export');
    Route::get('/kelas/import-template', [KelasController::class, 'template'])
        ->middleware('permission:master.create|academic.schedule.create|sistem.master_data');
    Route::post('/kelas/import', [KelasController::class, 'import'])
        ->middleware('permission:master.create|academic.schedule.create|sistem.master_data');
    Route::post('/kelas/{id}/restore', [KelasController::class, 'restore'])
        ->middleware('permission:master.update|academic.schedule.update|sistem.master_data');
    Route::get('/kelas/{id}/siswa', [KelasController::class, 'siswa'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|sistem.master_data|tahfizh.view|dashboard.guru-tahfizh.view|dashboard.guru.view|master.view');
    Route::apiResource('kelas', KelasController::class)->only(['index', 'show'])
        ->middleware('permission:kesiswaan.kelas_rombel|academic.schedule.view|master.view|sistem.master_data');
    Route::apiResource('kelas', KelasController::class)->only(['store'])
        ->middleware('permission:master.create|academic.schedule.create|sistem.master_data');
    Route::apiResource('kelas', KelasController::class)->only(['update'])
        ->middleware('permission:master.update|academic.schedule.update|sistem.master_data');
    Route::apiResource('kelas', KelasController::class)->only(['destroy'])
        ->middleware('permission:master.delete|academic.schedule.delete|sistem.master_data');
    // Rute Master Data Jabatan
    Route::get('/jabatan/options', [JabatanController::class, 'options'])
        ->middleware('permission:master.view|sistem.master_data');
    Route::get('/jabatan/stats', [JabatanController::class, 'stats'])
        ->middleware('permission:master.view|sistem.master_data');
    Route::get('/jabatan/export', [JabatanController::class, 'export'])
        ->middleware('permission:master.view|report.export|sistem.master_data');
    Route::post('/jabatan/import', [JabatanController::class, 'import'])
        ->middleware('permission:master.create|master.update|sistem.master_data');
    Route::post('/jabatan/batch-delete', [JabatanController::class, 'batchDelete'])
        ->middleware('permission:master.delete|employee.position.manage|sistem.master_data');
    Route::post('/jabatan/{id}/restore', [JabatanController::class, 'restore'])
        ->middleware('permission:master.update|employee.position.manage|sistem.master_data');
    Route::apiResource('jabatan', JabatanController::class)->only(['index', 'show'])
        ->middleware('permission:master.view|sistem.master_data');
    Route::apiResource('jabatan', JabatanController::class)->only(['store'])
        ->middleware('permission:master.create|sistem.master_data');
    Route::apiResource('jabatan', JabatanController::class)->only(['update'])
        ->middleware('permission:master.update|employee.position.manage|sistem.master_data');
    Route::apiResource('jabatan', JabatanController::class)->only(['destroy'])
        ->middleware('permission:master.delete|employee.position.manage|sistem.master_data');

    // Rute Code & Sequence Generator
    Route::get('/code-generator/preview', [CodeGeneratorController::class, 'preview']);
    Route::get('/code-generator/configs', [CodeGeneratorController::class, 'configs']);
    Route::post('/code-generator/configs', [CodeGeneratorController::class, 'saveConfig']);
    Route::prefix('v1')->group(function () {
        Route::get('/code-generator/preview', [CodeGeneratorController::class, 'preview']);
        Route::get('/code-generator/configs', [CodeGeneratorController::class, 'configs']);
        Route::post('/code-generator/configs', [CodeGeneratorController::class, 'saveConfig']);
        Route::prefix('master')->group(function () {
            Route::get('/moda-transportasi/dropdown', [ModaTransportasiController::class, 'dropdown']);
            Route::get('/options/dropdown/{group}', [BusinessOptionController::class, 'dropdown']);
            Route::match(['post', 'patch'], '/options/{id}/toggle-status', [BusinessOptionController::class, 'toggleStatus']);
            Route::apiResource('options', BusinessOptionController::class)->names('v1.master.options');
        });
    });

    // Rute Master Jenis Unit Pendidikan & Mata Pelajaran
    Route::prefix('master')->group(function () {
        Route::get('/jenis-unit/dropdown', [JenisUnitPendidikanController::class, 'dropdown'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::get('/jenis-unit/stats', [JenisUnitPendidikanController::class, 'stats'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::get('/jenis-unit/export', [JenisUnitPendidikanController::class, 'export'])
            ->middleware('permission:master.view|report.export|sistem.master_data');
        Route::post('/jenis-unit/import', [JenisUnitPendidikanController::class, 'import'])
            ->middleware('permission:master.create|master.update|sistem.master_data');
        Route::post('/jenis-unit/{id}/restore', [JenisUnitPendidikanController::class, 'restore'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('jenis-unit', JenisUnitPendidikanController::class)->only(['index', 'show'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::apiResource('jenis-unit', JenisUnitPendidikanController::class)->only(['store'])
            ->middleware('permission:master.create|sistem.master_data');
        Route::apiResource('jenis-unit', JenisUnitPendidikanController::class)->only(['update'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('jenis-unit', JenisUnitPendidikanController::class)->only(['destroy'])
            ->middleware('permission:master.delete|sistem.master_data');

        // Subjects (Mata Pelajaran)
        Route::get('/subjects/dropdown', [SubjectController::class, 'dropdown'])
            ->middleware('permission:academic.subject.view|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|master.view|sistem.master_data');
        Route::get('/subjects/stats', [SubjectController::class, 'stats'])
            ->middleware('permission:academic.subject.view|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|master.view|sistem.master_data');
        Route::post('/subjects/bulk-status', [SubjectController::class, 'bulkStatus'])
            ->middleware('permission:academic.subject.update|sistem.master_data');
        Route::post('/subjects/bulk-delete', [SubjectController::class, 'bulkDelete'])
            ->middleware('permission:academic.subject.delete|sistem.master_data');
        Route::get('/subjects/export/excel', [SubjectController::class, 'exportExcel'])
            ->middleware('permission:academic.subject.view|report.export|sistem.master_data');
        Route::get('/subjects/export/pdf', [SubjectController::class, 'exportPdf'])
            ->middleware('permission:academic.subject.view|report.export|sistem.master_data');
        Route::post('/subjects/import', [SubjectController::class, 'import'])
            ->middleware('permission:academic.subject.create|academic.subject.update|sistem.master_data');
        Route::post('/subjects/{id}/restore', [SubjectController::class, 'restore'])
            ->middleware('permission:academic.subject.update|sistem.master_data');
        Route::apiResource('subjects', SubjectController::class)->only(['index', 'show'])
            ->middleware('permission:academic.subject.view|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|master.view|sistem.master_data');
        Route::apiResource('subjects', SubjectController::class)->only(['store'])
            ->middleware('permission:academic.subject.create|sistem.master_data');
        Route::apiResource('subjects', SubjectController::class)->only(['update'])
            ->middleware('permission:academic.subject.update|sistem.master_data');
        Route::apiResource('subjects', SubjectController::class)->only(['destroy'])
            ->middleware('permission:academic.subject.delete|sistem.master_data');

        // Tahun Ajaran (Academic Year)
        Route::get('/tahun-ajaran/dropdown', [TahunAjaranController::class, 'dropdown'])
            ->middleware('permission:master.view|sistem.master_data|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|dashboard.kepala-sekolah.view|dashboard.tata-usaha.view|dashboard.operator.view|dashboard.guru.view|teacher.workspace.view');
        Route::get('/tahun-ajaran/stats', [TahunAjaranController::class, 'stats'])
            ->middleware('permission:master.view|sistem.master_data|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view');
        Route::get('/tahun-ajaran/export', [TahunAjaranController::class, 'export'])
            ->middleware('permission:master.view|report.export|sistem.master_data');
        Route::post('/tahun-ajaran/import', [TahunAjaranController::class, 'import'])
            ->middleware('permission:master.create|master.update|sistem.master_data');
        Route::get('/tahun-ajaran/import-template', [TahunAjaranController::class, 'importTemplate'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::post('/tahun-ajaran/{id}/set-aktif', [TahunAjaranController::class, 'setAktif'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::post('/tahun-ajaran/{id}/restore', [TahunAjaranController::class, 'restore'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('tahun-ajaran', TahunAjaranController::class)->only(['index', 'show'])
            ->middleware('permission:master.view|sistem.master_data|academic.view|academic.curriculum.view|dashboard.waka-kurikulum.view|dashboard.waka-kesiswaan.view|dashboard.kepala-sekolah.view|dashboard.tata-usaha.view|dashboard.operator.view|dashboard.guru.view|teacher.workspace.view');
        Route::apiResource('tahun-ajaran', TahunAjaranController::class)->only(['store'])
            ->middleware('permission:master.create|sistem.master_data');
        Route::apiResource('tahun-ajaran', TahunAjaranController::class)->only(['update'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('tahun-ajaran', TahunAjaranController::class)->only(['destroy'])
            ->middleware('permission:master.delete|sistem.master_data');

        // Master Semester (Ganjil / Genap)
        Route::get('/semester/dropdown', [SemesterController::class, 'dropdown'])
            ->middleware('permission:master.view|sistem.master_data|academic.view');
        Route::get('/semester/stats', [SemesterController::class, 'stats'])
            ->middleware('permission:master.view|sistem.master_data|academic.view');
        Route::post('/semester/{id}/set-aktif', [SemesterController::class, 'setAktif'])
            ->middleware('permission:master.update|sistem.master_data|academic.manage');
        Route::post('/semester/{id}/restore', [SemesterController::class, 'restore'])
            ->middleware('permission:master.update|sistem.master_data|academic.manage');
        Route::apiResource('semester', SemesterController::class)->only(['index', 'show'])
            ->middleware('permission:master.view|sistem.master_data|academic.view');
        Route::apiResource('semester', SemesterController::class)->only(['store'])
            ->middleware('permission:master.create|sistem.master_data|academic.manage');
        Route::apiResource('semester', SemesterController::class)->only(['update'])
            ->middleware('permission:master.update|sistem.master_data|academic.manage');
        Route::apiResource('semester', SemesterController::class)->only(['destroy'])
            ->middleware('permission:master.delete|sistem.master_data|academic.manage');

        // Master Moda Transportasi
        Route::get('/moda-transportasi/dropdown', [ModaTransportasiController::class, 'dropdown']);
        Route::match(['post', 'patch'], '/moda-transportasi/{id}/toggle-status', [ModaTransportasiController::class, 'toggleStatus'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('moda-transportasi', ModaTransportasiController::class)
            ->middleware('permission:master.view|sistem.master_data');

        // Master Business Options (Pilihan Bisnis Dinamis)
        Route::get('/options/dropdown/{group}', [BusinessOptionController::class, 'dropdown']);
        Route::match(['post', 'patch'], '/options/{id}/toggle-status', [BusinessOptionController::class, 'toggleStatus'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('options', BusinessOptionController::class)
            ->middleware('permission:master.view|sistem.master_data');

        // Master Modul Semester
        Route::get('/modul-semester/options', [ModulSemesterController::class, 'options'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::get('/modul-semester/stats', [ModulSemesterController::class, 'stats'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::post('/modul-semester/{id}/restore', [ModulSemesterController::class, 'restore'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::post('/modul-semester/{id}/duplicate', [ModulSemesterController::class, 'duplicate'])
            ->middleware('permission:master.create|sistem.master_data');
        Route::match(['post', 'patch'], '/modul-semester/{id}/toggle-status', [ModulSemesterController::class, 'toggleStatus'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('modul-semester', ModulSemesterController::class)->only(['index', 'show'])
            ->middleware('permission:master.view|sistem.master_data');
        Route::apiResource('modul-semester', ModulSemesterController::class)->only(['store'])
            ->middleware('permission:master.create|sistem.master_data');
        Route::apiResource('modul-semester', ModulSemesterController::class)->only(['update'])
            ->middleware('permission:master.update|sistem.master_data');
        Route::apiResource('modul-semester', ModulSemesterController::class)->only(['destroy'])
            ->middleware('permission:master.delete|sistem.master_data');

        // Master Kurikulum
        Route::get('/kurikulum/dropdown', [MasterKurikulumController::class, 'dropdown'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::get('/kurikulum/stats', [MasterKurikulumController::class, 'stats'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::get('/kurikulum/export', [MasterKurikulumController::class, 'export'])
            ->middleware('permission:academic.curriculum.view|report.export|sistem.master_data');
        Route::post('/kurikulum/import', [MasterKurikulumController::class, 'import'])
            ->middleware('permission:academic.curriculum.create|academic.curriculum.update|sistem.master_data');
        Route::post('/kurikulum/{id}/restore', [MasterKurikulumController::class, 'restore'])
            ->middleware('permission:academic.curriculum.update|sistem.master_data');
        Route::post('/kurikulum/{id}/submit-approval', [MasterKurikulumController::class, 'submitApproval'])
            ->middleware('permission:academic.curriculum.update|academic.curriculum.create|sistem.master_data');
        Route::post('/kurikulum/{id}/approve', [MasterKurikulumController::class, 'approve'])
            ->middleware('permission:academic.curriculum.update|sistem.master_data');
        Route::post('/kurikulum/{id}/new-version', [MasterKurikulumController::class, 'createNewVersion'])
            ->middleware('permission:academic.curriculum.create|academic.curriculum.update|sistem.master_data');
        Route::apiResource('kurikulum', MasterKurikulumController::class)->only(['index', 'show'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::apiResource('kurikulum', MasterKurikulumController::class)->only(['store'])
            ->middleware('permission:academic.curriculum.create|sistem.master_data');
        Route::apiResource('kurikulum', MasterKurikulumController::class)->only(['update'])
            ->middleware('permission:academic.curriculum.update|sistem.master_data');
        Route::apiResource('kurikulum', MasterKurikulumController::class)->only(['destroy'])
            ->middleware('permission:academic.curriculum.delete|sistem.master_data');

        // Capaian Pembelajaran (CP)
        Route::get('/capaian-pembelajaran/dropdown', [CapaianPembelajaranController::class, 'dropdown'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::get('/capaian-pembelajaran/stats', [CapaianPembelajaranController::class, 'stats'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::post('/capaian-pembelajaran/{id}/restore', [CapaianPembelajaranController::class, 'restore'])
            ->middleware('permission:academic.curriculum.update|sistem.master_data');
        Route::apiResource('capaian-pembelajaran', CapaianPembelajaranController::class)->only(['index', 'show'])
            ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');
        Route::apiResource('capaian-pembelajaran', CapaianPembelajaranController::class)->only(['store'])
            ->middleware('permission:academic.curriculum.create|sistem.master_data');
        Route::apiResource('capaian-pembelajaran', CapaianPembelajaranController::class)->only(['update'])
            ->middleware('permission:academic.curriculum.update|sistem.master_data');
        Route::apiResource('capaian-pembelajaran', CapaianPembelajaranController::class)->only(['destroy'])
            ->middleware('permission:academic.curriculum.delete|sistem.master_data');

        // Master Prefix Aliases for Frontend Services
        Route::prefix('master')->group(function () {
            // Tahun Ajaran
            Route::get('/tahun-ajaran/dropdown', [TahunAjaranController::class, 'dropdown']);
            Route::get('/tahun-ajaran/stats', [TahunAjaranController::class, 'stats']);
            Route::get('/tahun-ajaran/export', [TahunAjaranController::class, 'export']);
            Route::post('/tahun-ajaran/import', [TahunAjaranController::class, 'import']);
            Route::post('/tahun-ajaran/{id}/set-aktif', [TahunAjaranController::class, 'setAktif']);
            Route::post('/tahun-ajaran/{id}/restore', [TahunAjaranController::class, 'restore']);
            Route::apiResource('tahun-ajaran', TahunAjaranController::class)->names('alias.tahun-ajaran');

            // Kurikulum
            Route::get('/kurikulum/dropdown', [MasterKurikulumController::class, 'dropdown']);
            Route::get('/kurikulum/stats', [MasterKurikulumController::class, 'stats']);
            Route::get('/kurikulum/export', [MasterKurikulumController::class, 'export']);
            Route::post('/kurikulum/import', [MasterKurikulumController::class, 'import']);
            Route::post('/kurikulum/{id}/restore', [MasterKurikulumController::class, 'restore']);
            Route::apiResource('kurikulum', MasterKurikulumController::class)->names('alias.kurikulum');

            // Modul Semester
            Route::get('/modul-semester/options', [ModulSemesterController::class, 'options']);
            Route::get('/modul-semester/stats', [ModulSemesterController::class, 'stats']);
            Route::post('/modul-semester/{id}/restore', [ModulSemesterController::class, 'restore']);
            Route::post('/modul-semester/{id}/duplicate', [ModulSemesterController::class, 'duplicate']);
            Route::match(['post', 'patch'], '/modul-semester/{id}/toggle-status', [ModulSemesterController::class, 'toggleStatus']);
            Route::apiResource('modul-semester', ModulSemesterController::class)->names('alias.modul-semester');

            // Options
            Route::get('/options/dropdown/{group}', [BusinessOptionController::class, 'dropdown']);
            Route::match(['post', 'patch'], '/options/{id}/toggle-status', [BusinessOptionController::class, 'toggleStatus']);
            Route::apiResource('options', BusinessOptionController::class)->names('alias.options');

            // Subjects
            Route::get('/subjects/dropdown', [SubjectController::class, 'dropdown']);
            Route::get('/subjects/stats', [SubjectController::class, 'stats']);
            Route::apiResource('subjects', SubjectController::class)->names('alias.subjects');

            // Moda Transportasi
            Route::get('/moda-transportasi/dropdown', [ModaTransportasiController::class, 'dropdown']);
            Route::apiResource('moda-transportasi', ModaTransportasiController::class)->names('alias.moda-transportasi');
        });
    });

    // Rute Master Hak Akses (Role & Permission — Spatie)
    Route::prefix('hak-akses')->middleware(['auth:sanctum', 'permission:sistem.hak_akses|employee.role_access.manage'])->group(function () {
        Route::get('/stats', [HakAksesController::class, 'stats']);
        Route::get('/navigation-options', [HakAksesController::class, 'navigationOptions']);

        // Role CRUD
        Route::get('/roles', [HakAksesController::class, 'indexRoles']);
        Route::post('/roles', [HakAksesController::class, 'storeRole']);
        Route::get('/roles/{id}', [HakAksesController::class, 'showRole']);
        Route::put('/roles/{id}', [HakAksesController::class, 'updateRole']);
        Route::delete('/roles/{id}', [HakAksesController::class, 'destroyRole']);

        // Permission CRUD
        Route::get('/permissions', [HakAksesController::class, 'indexPermissions']);
        Route::post('/permissions', [HakAksesController::class, 'storePermission']);
        Route::delete('/permissions/{id}', [HakAksesController::class, 'destroyPermission']);

        // Pegawai Hak Akses (Menarik Data Pegawai)
        Route::get('/pegawai', [HakAksesController::class, 'indexPegawaiHakAkses']);
        Route::post('/pegawai/{id}/assign-role', [HakAksesController::class, 'assignPegawaiRole']);

        // CRUD akun login dan reset password
        Route::get('/users/import-template', [UserAccountController::class, 'importTemplate']);
        Route::post('/users/import', [UserAccountController::class, 'import']);
        Route::post('/users/sync-entities', [UserAccountController::class, 'syncEntities']);
        Route::get('/users', [UserAccountController::class, 'index']);
        Route::post('/users', [UserAccountController::class, 'store']);
        Route::get('/users/{user}', [UserAccountController::class, 'show']);
        Route::put('/users/{user}', [UserAccountController::class, 'update']);
        Route::put('/users/{user}/password', [UserAccountController::class, 'resetPassword']);
        Route::delete('/users/{user}', [UserAccountController::class, 'destroy']);
    });

    Route::get('/attendance/stats', [AttendanceController::class, 'stats']);
    Route::post('/attendance/checkin', [AttendanceController::class, 'absenMasuk']);
    Route::post('/attendance/checkout', [AttendanceController::class, 'absenPulang']);
    Route::get('/attendance/report', [AttendanceController::class, 'rekapKehadiran']);
    Route::apiResource('attendance', AttendanceController::class);

    // Presensi pembelajaran berbasis jadwal (route lama /lms/presensi tetap dipertahankan).
    Route::prefix('lesson-attendance')->group(function () {
        Route::get('/active-schedules', [AttendanceWorkflowController::class, 'activeSchedules']);
        Route::get('/my-schedules', [AttendanceWorkflowController::class, 'schedules']);
        Route::get('/my-schedules/{schedule}/students', [AttendanceWorkflowController::class, 'scheduleStudents']);
        Route::get('/sessions', [AttendanceWorkflowController::class, 'sessions']);
        Route::post('/sessions', [AttendanceWorkflowController::class, 'storeSession']);
        Route::get('/sessions/{session}', [AttendanceWorkflowController::class, 'showSession']);
        Route::post('/sessions/{session}/finalize', [AttendanceWorkflowController::class, 'finalize']);
        Route::post('/sessions/{session}/unlock', [AttendanceWorkflowController::class, 'unlock']);
        Route::post('/sessions/{session}/cancel', [AttendanceWorkflowController::class, 'cancelSession']);
        Route::get('/corrections', [AttendanceWorkflowController::class, 'corrections']);
        Route::post('/corrections', [AttendanceWorkflowController::class, 'correction']);
        Route::post('/corrections/{correction}/review', [AttendanceWorkflowController::class, 'reviewCorrection']);
        Route::post('/corrections/{correction}/cancel', [AttendanceWorkflowController::class, 'cancelCorrection']);
        Route::get('/report', [AttendanceWorkflowController::class, 'report']);
        Route::get('/kbm-live-status', [AttendanceWorkflowController::class, 'kbmLiveStatus']);
        Route::post('/schedules/{schedule}/assign-substitute', [AttendanceWorkflowController::class, 'assignSubstitute']);
        Route::post('/sessions/{session}/start-session', [AttendanceCaptureController::class, 'start']);
        Route::post('/sessions/{session}/close-session', [AttendanceCaptureController::class, 'close']);
        Route::post('/sessions/{session}/manual-check', [AttendanceCaptureController::class, 'manual']);
        Route::post('/sessions/{session}/scan/{method}', [AttendanceCaptureController::class, 'scan'])->whereIn('method', ['qr', 'rfid', 'barcode', 'face']);
        Route::post('/identify-card/{method}', [AttendanceCaptureController::class, 'identifyCard'])->whereIn('method', ['qr', 'rfid']);
        Route::get('/sessions/{session}/scan-logs', [AttendanceCaptureController::class, 'logs']);
        Route::get('/students/{student}/qr-token', [AttendanceCaptureController::class, 'studentToken']);
    });
    Route::get('/student-attendance/me', [AttendanceWorkflowController::class, 'myAttendance'])->middleware('role:Siswa|siswa|student');
    Route::get('/student-attendance/permissions', [AttendanceWorkflowController::class, 'permissions'])->middleware('role:Siswa|siswa|student|Orang Tua|orang_tua|Orangtua|Wali Murid|parent');
    // Siswa may read their history, but leave/sick transactions are parent-controlled.
    Route::post('/student-attendance/permissions', [AttendanceWorkflowController::class, 'permissions'])->middleware('role:Orang Tua|orang_tua|Orangtua|Wali Murid|parent');
    Route::put('/student-attendance/permissions/{permission}', [AttendanceWorkflowController::class, 'updatePermission'])->middleware('role:Orang Tua|orang_tua|Orangtua|Wali Murid|parent');
    Route::post('/student-attendance/permissions/{permission}/submit', [AttendanceWorkflowController::class, 'submitPermission'])->middleware('role:Orang Tua|orang_tua|Orangtua|Wali Murid|parent');
    Route::post('/student-attendance/permissions/{permission}/cancel', [AttendanceWorkflowController::class, 'cancelPermission'])->middleware('role:Orang Tua|orang_tua|Orangtua|Wali Murid|parent');
    Route::get('/homeroom-attendance/permissions', [AttendanceWorkflowController::class, 'homeroomPermissions']);
    Route::post('/homeroom-attendance/permissions/{permission}/review', [AttendanceWorkflowController::class, 'reviewPermission']);
    Route::get('/homeroom-attendance/dashboard', [AttendanceWorkflowController::class, 'homeroomDashboard']);
    Route::match(['get', 'post'], '/homeroom-attendance/follow-ups', [AttendanceWorkflowController::class, 'followUps']);
    Route::put('/homeroom-attendance/follow-ups/{followUp}', [AttendanceWorkflowController::class, 'updateFollowUp']);
    Route::post('/homeroom-attendance/follow-ups/{followUp}/complete', [AttendanceWorkflowController::class, 'completeFollowUp']);
    Route::post('/homeroom-attendance/follow-ups/{followUp}/close', [AttendanceWorkflowController::class, 'closeFollowUp']);

    Route::post('/attendance/devices/heartbeat', [AttendanceCaptureController::class, 'heartbeat'])->withoutMiddleware('auth:sanctum');
    Route::post('/attendance/devices/events/fingerprint', [AttendanceCaptureController::class, 'fingerprint'])->withoutMiddleware('auth:sanctum');

    // URL publik API Modul Absensi; route lama tetap aktif untuk kompatibilitas.
    Route::get('/attendance/teacher/dashboard', [AttendanceWorkflowController::class, 'teacherDashboard']);
    Route::get('/attendance/homeroom/dashboard', [AttendanceWorkflowController::class, 'homeroomDashboard']);
    Route::get('/attendance/student/me', [AttendanceWorkflowController::class, 'myAttendance']);
    Route::get('/attendance/teacher/schedules', [AttendanceWorkflowController::class, 'schedules']);
    Route::get('/attendance/schedules/{schedule}/students', [AttendanceWorkflowController::class, 'scheduleStudents']);

    Route::get('/lesson-attendances', [AttendanceWorkflowController::class, 'sessions']);
    Route::post('/lesson-attendances', [AttendanceWorkflowController::class, 'storeSession']);
    Route::get('/lesson-attendances/{session}', [AttendanceWorkflowController::class, 'showSession']);
    Route::put('/lesson-attendances/{session}', [AttendanceWorkflowController::class, 'updateSession']);
    Route::post('/lesson-attendances/{session}/finalize', [AttendanceWorkflowController::class, 'finalize']);
    Route::post('/lesson-attendances/{session}/unlock', [AttendanceWorkflowController::class, 'unlock']);
    Route::post('/lesson-attendances/{session}/cancel', [AttendanceWorkflowController::class, 'cancelSession']);

    Route::get('/attendance-permissions', [AttendanceWorkflowController::class, 'permissionIndex']);
    Route::post('/attendance-permissions', [AttendanceWorkflowController::class, 'permissionCreate']);
    Route::get('/attendance-permissions/{permission}', [AttendanceWorkflowController::class, 'showPermission']);
    Route::put('/attendance-permissions/{permission}', [AttendanceWorkflowController::class, 'updatePermission']);
    Route::post('/attendance-permissions/{permission}/submit', [AttendanceWorkflowController::class, 'submitPermission']);
    Route::post('/attendance-permissions/{permission}/{action}', [AttendanceWorkflowController::class, 'permissionReviewAction'])->whereIn('action', ['approve', 'reject', 'revision']);
    Route::post('/attendance-permissions/{permission}/cancel', [AttendanceWorkflowController::class, 'cancelPermission']);

    Route::get('/attendance-corrections', [AttendanceWorkflowController::class, 'corrections']);
    Route::post('/attendance-corrections', [AttendanceWorkflowController::class, 'correction']);
    Route::get('/attendance-corrections/{correction}', [AttendanceWorkflowController::class, 'showCorrection']);
    Route::post('/attendance-corrections/{correction}/{action}', [AttendanceWorkflowController::class, 'correctionReviewAction'])->whereIn('action', ['approve', 'reject']);
    Route::post('/attendance-corrections/{correction}/cancel', [AttendanceWorkflowController::class, 'cancelCorrection']);

    Route::get('/attendance-follow-ups', [AttendanceWorkflowController::class, 'followUps']);
    Route::post('/attendance-follow-ups', [AttendanceWorkflowController::class, 'followUps']);
    Route::get('/attendance-follow-ups/{followUp}', [AttendanceWorkflowController::class, 'showFollowUp']);
    Route::put('/attendance-follow-ups/{followUp}', [AttendanceWorkflowController::class, 'updateFollowUp']);
    Route::post('/attendance-follow-ups/{followUp}/complete', [AttendanceWorkflowController::class, 'completeFollowUp']);
    Route::post('/attendance-follow-ups/{followUp}/close', [AttendanceWorkflowController::class, 'closeFollowUp']);
    Route::get('/attendance/reports/summary', [AttendanceWorkflowController::class, 'report']);
    Route::get('/attendance/reports/export', [AttendanceWorkflowController::class, 'export']);

    Route::get('/tahfizh/weekly-sheet', [TahfizhController::class, 'getWeeklySheet']);
    Route::post('/tahfizh/daily-log', [TahfizhController::class, 'saveDailyLog'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');
    Route::delete('/tahfizh/daily-log/{id}', [TahfizhController::class, 'deleteDailyLog'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');
    Route::post('/tahfizh/upload-audio', [TahfizhController::class, 'uploadAudio']);
    Route::get('/tahfizh/student-progress/{studentId}', [TahfizhController::class, 'getStudentProgress']);
    Route::get('/tahfizh/last-hafalan/{studentId}', [TahfizhController::class, 'getLastHafalan']);
    Route::post('/tahfizh/store', [TahfizhController::class, 'inputSetoran'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');
    Route::get('/tahfizh/report', [TahfizhController::class, 'rekapTahfizh']);
    Route::get('/tahfizh/top-students', [TahfizhController::class, 'topStudents']);
    Route::get('/tahfizh/top-units', [TahfizhController::class, 'topUnits']);
    Route::get('/tahfizh/monitoring', [TahfizhController::class, 'monitoringOverview']);
    Route::get('/tahfizh/pending-murajaah', [StudentParentPortalController::class, 'pendingMurajaahReviewList'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');
    Route::post('/tahfizh/approve-murajaah/{id}', [StudentParentPortalController::class, 'approveMurajaahReview'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');
    Route::post('/tahfizh/reject-murajaah/{id}', [StudentParentPortalController::class, 'rejectMurajaahReview'])
        ->middleware('role:Super Admin|super_admin|Admin|admin|Yayasan|Ketua Yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kurikulum|waka_kurikulum|Waka Kesiswaan|waka_kesiswaan|Guru|guru|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|musyrifah|Wali Kelas|wali_kelas');

    Route::get('/tahfizh/targets/options', [TahfizhKpiTargetController::class, 'options']);
    Route::apiResource('/tahfizh/targets', TahfizhKpiTargetController::class);

    Route::get('/mutabaah', fn () => app(FeaturePlaceholderController::class)('mutabaah'));
    Route::get('/materials', fn () => app(FeaturePlaceholderController::class)('materials'));
    Route::get('/assignments', fn () => app(FeaturePlaceholderController::class)('assignments'));
    Route::middleware('role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|Ketua Yayasan|Pengurus Yayasan|Sekretaris Yayasan|Bendahara Yayasan|ketua_yayasan|pengurus_yayasan|sekretaris_yayasan|bendahara_yayasan|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Waka Kesiswaan|waka_kesiswaan|Tata Usaha|TU|tu|tata_usaha|Operator|operator')->group(function () {
        Route::get('/alumni/export', [AlumniController::class, 'export']);
        Route::get('/alumni/import-template', [AlumniController::class, 'template']);
        Route::post('/alumni/import', [AlumniController::class, 'import']);
        Route::get('/alumni', [AlumniController::class, 'index']);
        Route::get('/alumni/stats', [AlumniController::class, 'stats']);
        Route::post('/alumni', [AlumniController::class, 'store']);
        Route::put('/alumni/{id}', [AlumniController::class, 'update']);
        Route::post('/alumni/{id}/pindah-unit', [AlumniController::class, 'pindahUnit']);
        Route::post('/alumni/{id}/pindah-keluar', [AlumniController::class, 'pindahKeluar']);
        Route::delete('/alumni/{id}', [AlumniController::class, 'destroy']);
    });

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/push-token', [NotificationController::class, 'registerPushToken']);
    Route::delete('/notifications/push-token', [NotificationController::class, 'unregisterPushToken']);
    Route::get('/notifications/ntfy-subscription', [NotificationController::class, 'ntfySubscription']);

    // Foundation Notification Endpoints
    Route::get('/foundation/notifications', [NotificationController::class, 'index']);
    Route::get('/foundation/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/foundation/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/foundation/notifications/{id}/read', [NotificationController::class, 'markAsRead']);

    // Logged-in User Profile Management Endpoints
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar']);
    Route::put('/profile/password', [ProfileController::class, 'changePassword']);

    // Foundation Profile Endpoints
    Route::get('/foundation/profile', [ProfileController::class, 'show']);
    Route::put('/foundation/profile', [ProfileController::class, 'update']);
    Route::post('/foundation/profile/avatar', [ProfileController::class, 'updateAvatar']);
    Route::put('/foundation/profile/password', [ProfileController::class, 'changePassword']);

    // Profile Security, Active Sessions, Activity Logs, and 2FA
    Route::get('/profile/sessions', [ProfileController::class, 'sessions']);
    Route::delete('/profile/sessions/{id}', [ProfileController::class, 'destroySession']);
    Route::post('/profile/sessions/revoke-others', [ProfileController::class, 'destroyOtherSessions']);
    Route::get('/profile/activities', [ProfileController::class, 'activities']);
    Route::get('/profile/activities/export', [ProfileController::class, 'exportActivities']);
    Route::get('/profile/2fa/status', [ProfileController::class, 'twoFactorStatus']);
    Route::post('/profile/2fa/verify', [ProfileController::class, 'twoFactorVerify']);
    Route::post('/profile/2fa/disable', [ProfileController::class, 'twoFactorDisable']);

    // Help Center, FAQs, Feedback & Support Tickets
    Route::get('/help/faqs', [HelpController::class, 'faqs']);
    Route::post('/help/faqs/{id}/vote', [HelpController::class, 'voteFaq']);
    Route::post('/help/tickets', [HelpController::class, 'submitTicket']);
    Route::get('/help/manuals', [HelpController::class, 'manuals']);

    // =========================================================================
    // SAFE REFACTOR — Routes Baru (tidak mengubah routes di atas)
    // =========================================================================

    // Gate Attendance (Absensi Kedatangan & Pulang Sekolah)
    Route::prefix('gate-attendance')->group(function () {
        Route::get('/logs', [GateAttendanceController::class, 'index'])->middleware('permission:gate_attendance.view|attendance.view|dashboard.waka-kesiswaan.view');
        Route::get('/stats', [GateAttendanceController::class, 'stats'])->middleware('permission:gate_attendance.view|attendance.view|dashboard.waka-kesiswaan.view');
        Route::get('/schedule-config', [GateAttendanceController::class, 'getScheduleConfig'])->middleware('permission:gate_attendance.config|gate_attendance.view|attendance.view|dashboard.waka-kesiswaan.view');
        Route::get('/schedule-config/all', [GateAttendanceController::class, 'getAllScheduleConfigs'])->middleware('permission:gate_attendance.config|gate_attendance.view|attendance.view|dashboard.waka-kesiswaan.view');
        Route::post('/schedule-config', [GateAttendanceController::class, 'saveScheduleConfig'])->middleware('can:gate_attendance.config');
        Route::post('/scan-in', [GateAttendanceController::class, 'scanCheckIn'])->middleware('can:gate_attendance.scan');
        Route::post('/scan-out', [GateAttendanceController::class, 'scanCheckOut'])->middleware('can:gate_attendance.scan');
    });

    // Santri Worship Attendance (Absensi Ibadah Santri)
    Route::prefix('worship-attendance')->group(function () {
        Route::get('/templates', [WorshipAttendanceController::class, 'templates']);
        Route::post('/templates', [WorshipAttendanceController::class, 'storeTemplate']);
        Route::get('/sessions', [WorshipAttendanceController::class, 'sessions']);
        Route::get('/sessions/{session}', [WorshipAttendanceController::class, 'showSession']);
        Route::post('/sessions/{session}/scan', [WorshipAttendanceController::class, 'scan']);
        Route::post('/sessions/{session}/verify', [WorshipAttendanceController::class, 'verifyStudent']);
        Route::post('/sessions/{session}/close', [WorshipAttendanceController::class, 'closeSession']);
    });

    // Direct Capaian Pembelajaran Dropdown
    Route::get('/capaian-pembelajaran/dropdown', [CapaianPembelajaranController::class, 'dropdown'])
        ->middleware('permission:academic.curriculum.view|master.view|sistem.master_data');

    // Master Divisi
    Route::get('/divisions/dropdown', [DivisionController::class, 'dropdown'])
        ->middleware('permission:master.view|sistem.master_data|dashboard.pemantauan.lihat|divisi.monitoring');
    Route::apiResource('divisions', DivisionController::class)->only(['index', 'show'])
        ->middleware('permission:master.view|sistem.master_data');
    Route::apiResource('divisions', DivisionController::class)->only(['store'])
        ->middleware('permission:master.create|sistem.master_data');
    Route::apiResource('divisions', DivisionController::class)->only(['update'])
        ->middleware('permission:master.update|sistem.master_data');
    Route::apiResource('divisions', DivisionController::class)->only(['destroy'])
        ->middleware('permission:master.delete|sistem.master_data');

    // Jadwal Pelajaran
    Route::get('/schedules-options', [ScheduleController::class, 'options'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view');
    Route::get('/schedules/availability', [ScheduleController::class, 'availability'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view');
    Route::post('/schedules/check-conflict', [ScheduleController::class, 'checkConflict'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view');
    Route::get('/schedules/export', [ScheduleController::class, 'export'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view|report.export');
    Route::get('/schedules/import-template', [ScheduleController::class, 'importTemplate'])
        ->middleware('permission:academic.schedule.view|academic.schedule.create|sistem.master_data|pembelajaran.jadwal_pelajaran');
    Route::post('/schedules/import', [ScheduleController::class, 'import'])
        ->middleware('permission:academic.schedule.create|academic.manage|sistem.master_data');
    Route::get('/schedules/matrix', [ScheduleController::class, 'matrix'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view');
    Route::apiResource('schedules', ScheduleController::class)->only(['index', 'show'])
        ->middleware('permission:academic.schedule.view|sistem.master_data|pembelajaran.jadwal_pelajaran|teacher.schedule.view');
    Route::apiResource('schedules', ScheduleController::class)->only(['store'])
        ->middleware('permission:academic.schedule.create|academic.manage|sistem.master_data');
    Route::apiResource('schedules', ScheduleController::class)->only(['update'])
        ->middleware('permission:academic.schedule.update|academic.manage|sistem.master_data');
    Route::apiResource('schedules', ScheduleController::class)->only(['destroy'])
        ->middleware('permission:academic.schedule.delete|academic.manage|sistem.master_data');

    // Jadwal Ujian & Kategori Ujian
    Route::get('/exam-schedules-options', [ExamScheduleController::class, 'options']);
    Route::get('/exam-categories', [ExamScheduleController::class, 'categoriesIndex']);
    Route::post('/exam-categories', [ExamScheduleController::class, 'categoriesStore']);
    Route::put('/exam-categories/{id}', [ExamScheduleController::class, 'categoriesUpdate']);
    Route::delete('/exam-categories/{id}', [ExamScheduleController::class, 'categoriesDestroy']);
    Route::apiResource('exam-schedules', ExamScheduleController::class);

    // Nilai Siswa / Raport
    Route::prefix('assessment-formulas')->group(function () {
        Route::get('/', [AssessmentFormulaController::class, 'index'])->middleware('permission:assessment_formula.view');
        Route::get('/options', [AssessmentFormulaController::class, 'options'])->middleware('permission:assessment_formula.view');
        Route::post('/', [AssessmentFormulaController::class, 'store'])->middleware('permission:assessment_formula.create');
        Route::put('/{id}', [AssessmentFormulaController::class, 'update'])->middleware('permission:assessment_formula.update');
        Route::post('/{id}/{action}', [AssessmentFormulaController::class, 'transition']);
    });
    Route::prefix('worship-assessment-settings')->group(function () {
        Route::get('/', [WorshipAssessmentSettingController::class, 'index']);
        Route::get('/options', [WorshipAssessmentSettingController::class, 'options']);
        Route::post('/programs', [WorshipAssessmentSettingController::class, 'storeProgram']);
        Route::delete('/programs/{id}', [WorshipAssessmentSettingController::class, 'destroyProgram']);
        Route::post('/periods', [WorshipAssessmentSettingController::class, 'storePeriod']);
        Route::delete('/periods/{id}', [WorshipAssessmentSettingController::class, 'destroyPeriod']);
        Route::post('/rules', [WorshipAssessmentSettingController::class, 'storeRule']);
        Route::delete('/rules/{id}', [WorshipAssessmentSettingController::class, 'destroyRule']);
    });
    Route::get('/grades/rekap', [GradeController::class, 'rekap'])
        ->middleware('permission:academic.grade.view|teacher.grade.view');
    Route::apiResource('grades', GradeController::class)->only(['index', 'show'])
        ->middleware('permission:academic.grade.view|teacher.grade.view');
    Route::apiResource('grades', GradeController::class)->only(['store'])
        ->middleware('permission:academic.grade.create|teacher.grade.create');
    Route::apiResource('grades', GradeController::class)->only(['update'])
        ->middleware('permission:academic.grade.update|teacher.grade.update');

    // LMS Modul Ajar (RPP Digital)
    Route::prefix('lms')->group(function () {
        // Direct Dropdown Route for CP
        Route::get('/capaian-pembelajaran/dropdown', [CapaianPembelajaranController::class, 'dropdown']);
        Route::get('/capaian-pembelajaran/stats', [CapaianPembelajaranController::class, 'stats']);
        Route::post('/capaian-pembelajaran/{id}/restore', [CapaianPembelajaranController::class, 'restore']);
        Route::apiResource('capaian-pembelajaran', CapaianPembelajaranController::class)->names('lms.capaian-pembelajaran');

        Route::get('/modul-ajar/stats', [LmsModulAjarController::class, 'stats']);
        Route::get('/modul-ajar/options', [LmsModulAjarController::class, 'options']);
        Route::get('/modul-ajar/export/excel', [LmsModulAjarController::class, 'exportExcel']);
        Route::get('/modul-ajar/{id}/export/pdf', [LmsModulAjarController::class, 'exportPdf']);
        Route::post('/modul-ajar/import', [LmsModulAjarController::class, 'import']);
        Route::post('/modul-ajar/{id}/restore', [LmsModulAjarController::class, 'restore']);
        Route::post('/modul-ajar/{id}/publish', [LmsModulAjarController::class, 'publish']);
        Route::post('/modul-ajar/{id}/duplicate', [LmsModulAjarController::class, 'duplicate']);
        Route::get('/modul-ajar/{id}/revisions', [LmsModulAjarController::class, 'revisions']);
        Route::apiResource('modul-ajar', LmsModulAjarController::class);

        // Tujuan Pembelajaran (TP)
        Route::get('/tujuan-pembelajaran/stats', [TujuanPembelajaranController::class, 'stats']);
        Route::get('/tujuan-pembelajaran/options', [TujuanPembelajaranController::class, 'options']);
        Route::post('/tujuan-pembelajaran/{id}/restore', [TujuanPembelajaranController::class, 'restore']);
        Route::apiResource('tujuan-pembelajaran', TujuanPembelajaranController::class);

        // Materi Pembelajaran (Materi)
        Route::get('/materi/stats', [LmsMateriController::class, 'stats']);
        Route::get('/materi/options', [LmsMateriController::class, 'options']);
        Route::post('/materi/{id}/restore', [LmsMateriController::class, 'restore']);
        Route::post('/materi/{id}/ajukan-telaah', [LmsMateriController::class, 'ajukanTelaah']);
        Route::post('/materi/{id}/supervisi', [LmsMateriController::class, 'supervisi']);
        Route::get('/materi/{id}/supervisi-logs', [LmsMateriController::class, 'supervisiLogs']);
        Route::apiResource('materi', LmsMateriController::class);

        // Media Pembelajaran (Media)
        Route::get('/media/stats', [LmsMediaController::class, 'stats']);
        Route::get('/media/options', [LmsMediaController::class, 'options']);
        Route::post('/media/reorder', [LmsMediaController::class, 'reorder']);
        Route::apiResource('media', LmsMediaController::class);

        // Referensi Pembelajaran (Referensi)
        Route::get('/referensi/stats', [LmsReferensiController::class, 'stats']);
        Route::get('/referensi/options', [LmsReferensiController::class, 'options']);
        Route::post('/referensi/{id}/restore', [LmsReferensiController::class, 'restore']);
        Route::apiResource('referensi', LmsReferensiController::class);

        // Aktivitas Belajar (Aktivitas)
        Route::get('/aktivitas/stats', [LmsAktivitasBelajarController::class, 'stats']);
        Route::get('/aktivitas/options', [LmsAktivitasBelajarController::class, 'options']);
        Route::post('/aktivitas/{id}/restore', [LmsAktivitasBelajarController::class, 'restore']);
        Route::apiResource('aktivitas', LmsAktivitasBelajarController::class);

        // Diskusi Kelas (Diskusi)
        Route::get('/diskusi/stats', [LmsDiskusiController::class, 'stats']);
        Route::get('/diskusi/options', [LmsDiskusiController::class, 'options']);
        Route::post('/diskusi/import', [LmsDiskusiController::class, 'import']);
        Route::post('/diskusi/{id}/restore', [LmsDiskusiController::class, 'restore']);
        Route::post('/diskusi/{id}/toggle-pin', [LmsDiskusiController::class, 'togglePin']);
        Route::post('/diskusi/{id}/toggle-close', [LmsDiskusiController::class, 'toggleClose']);
        Route::post('/diskusi/{id}/komentar', [LmsDiskusiController::class, 'storeKomentar']);
        Route::delete('/diskusi/{diskusiId}/komentar/{komentarId}', [LmsDiskusiController::class, 'destroyKomentar']);
        Route::apiResource('diskusi', LmsDiskusiController::class);

        // Penugasan (Assignments)
        Route::middleware('permission:kesiswaan.penugasan_siswa|lms.view|teacher.assignment.view')->group(function () {
            Route::get('/penugasan/stats', [LmsPenugasanController::class, 'stats']);
            Route::get('/penugasan/options', [LmsPenugasanController::class, 'options']);
            Route::post('/penugasan/{id}/restore', [LmsPenugasanController::class, 'restore']);
            Route::post('/penugasan/{id}/toggle-publish', [LmsPenugasanController::class, 'togglePublish']);
            Route::post('/penugasan/{id}/nilai', [LmsPenugasanController::class, 'gradeSubmission']);
            Route::apiResource('penugasan', LmsPenugasanController::class);
        });

        // Pengumpulan Tugas (Assignment Submissions)
        Route::get('/pengumpulan-tugas/stats', [LmsPengumpulanTugasController::class, 'stats']);
        Route::get('/pengumpulan-tugas/options', [LmsPengumpulanTugasController::class, 'options']);
        Route::post('/pengumpulan-tugas/{id}/restore', [LmsPengumpulanTugasController::class, 'restore']);
        Route::apiResource('pengumpulan-tugas', LmsPengumpulanTugasController::class);

        // Presensi Pembelajaran (Learning Attendance)
        Route::get('/presensi/stats', [LmsPresensiController::class, 'stats']);
        Route::get('/presensi/options', [LmsPresensiController::class, 'options']);
        Route::post('/presensi/bulk', [LmsPresensiController::class, 'bulkStore']);
        Route::post('/presensi/{id}/restore', [LmsPresensiController::class, 'restore']);
        Route::apiResource('presensi', LmsPresensiController::class);

        // Kisi-kisi Ujian (Exam Blueprint)
        Route::get('/kisi-kisi/stats', [LmsKisiKisiController::class, 'stats']);
        Route::get('/kisi-kisi/options', [LmsKisiKisiController::class, 'options']);
        Route::post('/kisi-kisi/{id}/restore', [LmsKisiKisiController::class, 'restore']);
        Route::post('/kisi-kisi/{id}/duplicate', [LmsKisiKisiController::class, 'duplicate']);
        Route::apiResource('kisi-kisi', LmsKisiKisiController::class);

        // Bank Soal (Question Bank)
        Route::get('/bank-soal/stats', [LmsBankSoalController::class, 'stats']);
        Route::get('/bank-soal/options', [LmsBankSoalController::class, 'options']);
        Route::post('/bank-soal/import', [LmsBankSoalController::class, 'import']);
        Route::post('/bank-soal/{id}/restore', [LmsBankSoalController::class, 'restore']);
        Route::post('/bank-soal/{id}/duplicate', [LmsBankSoalController::class, 'duplicate']);
        Route::apiResource('bank-soal', LmsBankSoalController::class);

        // CBT Ujian Online Engine
        Route::get('/ujian/stats', [LmsUjianController::class, 'stats']);
        Route::get('/ujian/options', [LmsUjianController::class, 'options']);
        Route::post('/ujian/import', [LmsUjianController::class, 'import']);
        Route::post('/ujian/{id}/restore', [LmsUjianController::class, 'restore']);
        Route::post('/ujian/{id}/duplicate', [LmsUjianController::class, 'duplicate']);
        Route::post('/ujian/{id}/toggle-publish', [LmsUjianController::class, 'togglePublish']);
        Route::post('/ujian/{id}/start-session', [LmsUjianController::class, 'startSession']);
        Route::get('/ujian/{id}/results', [LmsUjianController::class, 'results']);
        Route::post('/ujian/sesi/{sesiId}/submit-answers', [LmsUjianController::class, 'submitAnswers']);
        Route::post('/ujian/sesi/{sesiId}/finish-session', [LmsUjianController::class, 'finishSession']);
        Route::post('/ujian/jawaban/{jawabanId}/grade-essay', [LmsUjianController::class, 'gradeEssay']);
        Route::apiResource('ujian', LmsUjianController::class);

        // Penilaian & Rekap Rapor (Configurable Weight & Formula Engine)
        Route::get('/penilaian/stats', [LmsPenilaianController::class, 'stats']);
        Route::get('/penilaian/options', [LmsPenilaianController::class, 'options']);
        Route::post('/penilaian/calculate-auto', [LmsPenilaianController::class, 'calculateAuto']);
        Route::post('/penilaian/import', [LmsPenilaianController::class, 'import']);
        Route::post('/penilaian/{id}/restore', [LmsPenilaianController::class, 'restore']);
        Route::apiResource('penilaian', LmsPenilaianController::class);

        // Rapor Digital & Cetak PDF
        Route::get('/rapor/stats', [LmsRaporController::class, 'stats']);
        Route::get('/rapor/options', [LmsRaporController::class, 'options']);
        Route::post('/rapor/generate-class', [LmsRaporController::class, 'generateClass']);
        Route::post('/rapor/import', [LmsRaporController::class, 'import']);
        Route::get('/rapor/{id}/pdf', [LmsRaporController::class, 'exportPdf']);
        Route::post('/rapor/{id}/restore', [LmsRaporController::class, 'restore']);
        Route::post('/rapor/{id}/approve', [LmsRaporController::class, 'approve']);
        Route::post('/rapor/{id}/publish', [LmsRaporController::class, 'publish']);
        Route::apiResource('rapor', LmsRaporController::class);
    });

    // Teacher Portal Routes (/api/teacher/*)
    Route::prefix('teacher')->middleware('role:Guru|guru|Guru Mata Pelajaran|guru_mata_pelajaran|Guru PAI|Pembimbing|Wali Kelas|walas|wali_kelas|Guru Tahfizh|guru_tahfizh|Musyrif|musyrif|Musyrifah|Musyrif / Musyrifah|Guru BK|guru_bk|Super Admin|super_admin|super-admin|Superadmin|Admin Unit|admin_unit|Kepala Sekolah|kepala_sekolah|KepalaSekolah|kepsek|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Yayasan|Ketua Yayasan|ketua_yayasan|sekretaris_yayasan|bendahara_yayasan|pengurus_yayasan|Pengurus Yayasan|Pengurus|Tata Usaha|tata_usaha|TU|tu|staf_tu|Staff TU|Admin TU|Operator|operator')->group(function () {
             Route::get('/step04/schedules', [Step04TeacherController::class, 'schedules'])
                 ->middleware('permission:teacher.schedule.view');
             Route::post('/teaching-attendance/scan', [Step04TeacherController::class, 'scan'])
                 ->middleware('permission:teaching_attendance.scan');
             Route::post('/teaching-sessions/{session}/start', [Step04TeacherController::class, 'startSession'])
                 ->middleware('permission:teaching_session.start');
             Route::post('/teaching-sessions/{session}/close', [Step04TeacherController::class, 'closeSession'])
                 ->middleware('permission:teaching_session.close');
             Route::post('/presence/heartbeat', [Step04TeacherController::class, 'heartbeat'])
                 ->middleware('permission:teacher_presence.heartbeat');
             Route::get('/dashboard', [TeacherPortalController::class, 'dashboard'])
                 ->middleware('permission:teacher.dashboard.view');
            Route::get('/schedules', [TeacherPortalController::class, 'schedules'])
                ->middleware('permission:teacher.schedule.view|academic.schedule.view|lesson_attendance.view|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/academic-calendar', [TeacherPortalController::class, 'academicCalendar'])
                ->middleware('permission:teacher.schedule.view|academic.schedule.view|academic.calendar.view|pembelajaran.kalender_pendidikan|tu.dashboard.view|dashboard.tata_usaha');
            Route::post('/academic-calendar', [TeacherPortalController::class, 'storeAcademicCalendar'])
                ->middleware('permission:academic.calendar.manage|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|tu.dashboard.view|dashboard.tata_usaha');
            Route::put('/academic-calendar/{id}', [TeacherPortalController::class, 'updateAcademicCalendar'])
                ->middleware('permission:academic.calendar.manage|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|tu.dashboard.view|dashboard.tata_usaha');
            Route::delete('/academic-calendar/{id}', [TeacherPortalController::class, 'deleteAcademicCalendar'])
                ->middleware('permission:academic.calendar.manage|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/announcements', [TeacherPortalController::class, 'announcements'])
                ->middleware('permission:teacher.dashboard.view|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/classes', [TeacherPortalController::class, 'classes'])
                ->middleware('permission:teacher.schedule.view|teacher.attendance.view|teacher.tahfizh.view|teacher.mutabaah.view|teacher.student_note.view|student.view|academic.class.view|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/subjects', [TeacherPortalController::class, 'subjects'])
                ->middleware('permission:teacher.schedule.view|teacher.material.view|teacher.material.create|pembelajaran.materi|academic.schedule.view|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/students', [TeacherPortalController::class, 'students'])
                ->middleware('permission:teacher.schedule.view|teacher.attendance.view|teacher.tahfizh.view|teacher.mutabaah.view|teacher.student_note.view|student.view|academic.student.view|tu.dashboard.view|dashboard.tata_usaha|kesiswaan.data_lengkap_siswa|kesiswaan.kelas_rombel|dashboard.pemantauan.lihat|kehadiran.siswa.monitoring');
            Route::get('/attendance', [TeacherPortalController::class, 'attendance'])
                ->middleware('permission:teacher.attendance.view|lesson_attendance.view|kehadiran.siswa.monitoring|kehadiran.siswa.absensi_digital|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/attendance-logs', [TeacherPortalController::class, 'attendanceLogs'])
                ->middleware('permission:teacher.attendance.view|teacher.dashboard.view|tu.dashboard.view|dashboard.tata_usaha|employee.view|staff.view');
            Route::post('/attendance', [TeacherPortalController::class, 'saveAttendance'])
                ->middleware('permission:teacher.attendance.create|lesson_attendance.create|kehadiran.siswa.absensi_digital|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/pending-journals', [TeacherPortalController::class, 'pendingJournals'])
                ->middleware('permission:teacher.attendance.view|lesson_attendance.view|teacher.dashboard.view|dashboard.tata_usaha');
            Route::post('/sessions/{session}/journal', [TeacherPortalController::class, 'saveSessionJournal'])
                ->middleware('permission:teacher.attendance.create|lesson_attendance.create|kehadiran.siswa.absensi_digital|tu.dashboard.view|dashboard.tata_usaha');
            Route::get('/permissions', [AttendanceWorkflowController::class, 'teacherPermissions'])
                ->middleware('permission:teacher.attendance.view|teacher.attendance.create|homeroom_attendance.verify_permission|kehadiran.siswa.monitoring|attendance.view|attendance_permission.review');
            Route::post('/permissions/{permission}/review', [AttendanceWorkflowController::class, 'reviewPermission'])
                ->middleware('permission:teacher.attendance.view|teacher.attendance.create|homeroom_attendance.verify_permission|kehadiran.siswa.monitoring|attendance.view|attendance_permission.review');
            Route::post('/permissions/{permission}/{action}', [AttendanceWorkflowController::class, 'permissionReviewAction'])
                ->whereIn('action', ['approve', 'reject', 'revision'])
                ->middleware('permission:teacher.attendance.view|teacher.attendance.create|homeroom_attendance.verify_permission|kehadiran.siswa.monitoring|attendance.view|attendance_permission.review');
            Route::get('/materials', [TeacherPortalController::class, 'materials'])
                ->middleware('permission:teacher.material.view|pembelajaran.materi');
            Route::post('/materials', [TeacherPortalController::class, 'saveMaterial'])
                ->middleware('permission:teacher.material.create');
            Route::put('/materials/{id}', [TeacherPortalController::class, 'updateMaterial'])
                ->middleware('permission:teacher.material.update|pembelajaran.materi');
            Route::delete('/materials/{id}', [TeacherPortalController::class, 'deleteMaterial'])
                ->middleware('permission:teacher.material.delete|pembelajaran.materi');
            Route::get('/assignments', [TeacherPortalController::class, 'assignments'])
                ->middleware('permission:teacher.assignment.view|kesiswaan.penugasan_siswa');
            Route::post('/assignments', [TeacherPortalController::class, 'saveAssignment'])
                ->middleware('permission:teacher.assignment.create|kesiswaan.penugasan_siswa');
            Route::match(['put', 'post'], '/assignments/{id}', [TeacherPortalController::class, 'updateAssignment'])
                ->middleware('permission:teacher.assignment.update|kesiswaan.penugasan_siswa');
            Route::delete('/assignments/{id}', [TeacherPortalController::class, 'deleteAssignment'])
                ->middleware('permission:teacher.assignment.delete|kesiswaan.penugasan_siswa');
            Route::get('/submissions', [TeacherPortalController::class, 'submissions'])
                ->middleware('permission:teacher.submission.view');
            Route::post('/submissions/{id}/grade', [TeacherPortalController::class, 'gradeSubmission'])
                ->middleware('permission:teacher.grade.create|teacher.grade.update');
            Route::get('/grades', [TeacherPortalController::class, 'grades'])
                ->middleware('permission:teacher.grade.view');
            Route::post('/grades', [TeacherPortalController::class, 'saveGrades'])
                ->middleware('permission:teacher.grade.create|teacher.grade.update');
            Route::get('/tahfizh', [TeacherPortalController::class, 'tahfizh'])
                ->middleware('permission:teacher.tahfizh.view');
            Route::post('/tahfizh', [TeacherPortalController::class, 'saveTahfizh'])
                ->middleware('permission:teacher.tahfizh.create|teacher.tahfizh.update');
            Route::get('/mutabaah', [TeacherPortalController::class, 'mutabaah'])
                ->middleware('permission:teacher.mutabaah.view');
            Route::post('/mutabaah/{id}/verify', [TeacherPortalController::class, 'verifyMutabaah'])
                ->middleware('permission:teacher.mutabaah.update');
            Route::get('/student-notes', [TeacherPortalController::class, 'studentNotes'])
                ->middleware('permission:teacher.student_note.view|kesiswaan.catatan_siswa');
            Route::post('/student-notes', [TeacherPortalController::class, 'saveStudentNote'])
                ->middleware('permission:teacher.student_note.create|kesiswaan.catatan_siswa');
            Route::get('/student-notes/{id}', [TeacherPortalController::class, 'showStudentNote'])
                ->middleware('permission:teacher.student_note.view|kesiswaan.catatan_siswa');
            Route::put('/student-notes/{id}', [TeacherPortalController::class, 'updateStudentNote'])
                ->middleware('permission:teacher.student_note.update|kesiswaan.catatan_siswa');
            Route::delete('/student-notes/{id}', [TeacherPortalController::class, 'deleteStudentNote'])
                ->middleware('permission:teacher.student_note.update|kesiswaan.catatan_siswa');

            // Teacher Discipline & Violations Tracking
            Route::get('/discipline-categories', [TeacherPortalController::class, 'disciplineCategories']);
            Route::get('/discipline-violations', [TeacherPortalController::class, 'disciplineViolations']);
            Route::post('/discipline-violations', [TeacherPortalController::class, 'storeDisciplineViolation']);

            Route::get('/notifications', [TeacherPortalController::class, 'notifications'])
                ->middleware('permission:teacher.dashboard.view');
            Route::get('/profile', [TeacherPortalController::class, 'profile'])
                ->middleware('permission:teacher.dashboard.view');
            Route::post('/profile', [TeacherPortalController::class, 'updateProfile'])
                ->middleware('permission:teacher.dashboard.view');

            // Teacher Chat Routes
            Route::get('/chat/conversations', [TeacherPortalController::class, 'chatConversations']);
            Route::get('/chat/parent/{parentUserId}/student/{studentId}', [TeacherPortalController::class, 'chatMessages']);
            Route::post('/chat/parent/{parentUserId}/student/{studentId}', [TeacherPortalController::class, 'sendChatMessage']);
        });

        // Portal Informasi Sekolah (kalender & pengumuman dibaca oleh portal siswa/ortu maupun civitas/TU/guru)
        Route::prefix('portal')->group(function () {
            Route::get('/school-information', [StudentParentPortalController::class, 'schoolInformation']);
            Route::get('/school-information/summary', [StudentParentPortalController::class, 'schoolInformationSummary']);
        });

        // Parent & Student Portal Routes (/api/portal/*)
        Route::prefix('portal')->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student')->group(function () {
            Route::get('/dashboard', [StudentParentPortalController::class, 'dashboard']);
            Route::get('/access-status', [StudentParentPortalController::class, 'accessStatus']);
            Route::get('/today-live-timeline', [StudentParentPortalController::class, 'todayLiveTimeline'])->middleware('child.portal.gate');
            Route::get('/parent/students/{id}/live-activity', [StudentParentPortalController::class, 'todayLiveTimeline'])->middleware('child.portal.gate');
            Route::get('/children', [StudentParentPortalController::class, 'children']);
            Route::put('/children/{childId}/password', [StudentParentPortalController::class, 'updateChildPassword'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent');
            Route::post('/children/{childId}/photo', [StudentParentPortalController::class, 'updateChildPhoto'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student');
             Route::get('/profile', [StudentParentPortalController::class, 'profile']);
             Route::get('/attendance-qr', [StudentParentPortalController::class, 'attendanceQr']);
             Route::get('/schedules', [StudentParentPortalController::class, 'schedules'])->middleware('child.portal.gate');
             Route::get('/dormitory-permits', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'portalIndex']);
             Route::get('/clinic-logs', [StudentParentPortalController::class, 'clinicLogs'])->middleware('child.portal.gate');
             Route::get('/deposits', [StudentParentPortalController::class, 'deposits'])->middleware('child.portal.gate');
             Route::post('/dormitory-permits/apply', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'portalApply'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student');
             Route::post('/dormitory-permits/return-dropoff', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'portalReturnDropoff'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student');
             Route::post('/dormitory-permits/{permit}/request-extension', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'portalRequestExtension'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student');
             Route::get('/academic-calendar', [StudentParentPortalController::class, 'academicCalendar']);
            Route::get('/attendance', [StudentParentPortalController::class, 'attendance'])->middleware('child.portal.gate');
            Route::get('/gate-attendance/today', [StudentParentPortalController::class, 'gateAttendanceToday']);
            Route::post('/gate-attendance/tap', [StudentParentPortalController::class, 'gateAttendanceTap']);
            Route::post('/permissions', [StudentParentPortalController::class, 'submitPermission'])->middleware('role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent');
            Route::get('/permissions', [StudentParentPortalController::class, 'permissionsHistory']);
            Route::get('/materials', [StudentParentPortalController::class, 'materials'])->middleware('child.portal.gate');
            Route::get('/assignments', [StudentParentPortalController::class, 'assignments'])->middleware('child.portal.gate');
            Route::post('/assignments/{id}/submit', [StudentParentPortalController::class, 'submitAssignment'])->middleware(['role:Siswa|siswa|student|Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/grades', [StudentParentPortalController::class, 'grades'])->middleware('child.portal.gate');
            Route::get('/tahfizh', [StudentParentPortalController::class, 'tahfizh'])->middleware('child.portal.gate');
            Route::post('/tahfizh/murajaah', [StudentParentPortalController::class, 'submitMurajaah'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent|Siswa|siswa|student', 'child.portal.gate']);
            Route::post('/tahfizh/{id}/sign', [StudentParentPortalController::class, 'signTahfizh'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/mutabaah', [StudentParentPortalController::class, 'mutabaah'])->middleware('child.portal.gate');
            Route::post('/mutabaah', [StudentParentPortalController::class, 'saveMutabaahStudent'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/mutabaah/weekly-pdf', [MutabaahPortalController::class, 'exportPortalWeeklyPdf'])->middleware('child.portal.gate');
            Route::get('/children/{studentId}/worship-input', [ParentWorshipInputController::class, 'context'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::post('/children/{studentId}/worship-input', [ParentWorshipInputController::class, 'store'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/children/{studentId}/tahfizh-achievement', [ParentWorshipInputController::class, 'tahfizhSummary'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/student-notes', [StudentParentPortalController::class, 'studentNotes'])->middleware('child.portal.gate');
            Route::post('/student-notes/{id}/sign', [StudentParentPortalController::class, 'signStudentNote'])->middleware(['role:Orang Tua|orang_tua|orang-tua|Orangtua|Wali Murid|parent', 'child.portal.gate']);
            Route::get('/discipline', [StudentParentPortalController::class, 'disciplineSummary'])->middleware('child.portal.gate');
            Route::get('/discipline-summary', [StudentParentPortalController::class, 'disciplineSummary'])->middleware('child.portal.gate');
            Route::get('/children/{studentId}/discipline-summary', [StudentParentPortalController::class, 'disciplineSummary'])->middleware('child.portal.gate');
            Route::get('/achievements', [StudentParentPortalController::class, 'achievements'])->middleware('child.portal.gate');
            Route::get('/announcements', [StudentParentPortalController::class, 'announcements']);
            Route::patch('/school-information/read-all', [StudentParentPortalController::class, 'markAllSchoolInformationRead']);
            Route::patch('/school-information/{informationId}/state', [StudentParentPortalController::class, 'updateSchoolInformationState']);
            Route::get('/notifications', [StudentParentPortalController::class, 'notifications']);
            Route::post('/notifications/mark-all-read', [StudentParentPortalController::class, 'markAllNotificationsRead']);
            Route::get('/bills', [StudentParentPortalController::class, 'bills']);
            Route::post('/bills/pay-va', [StudentParentPortalController::class, 'createVaPayment']);
            Route::post('/bills/simulate-pay-confirm', [StudentParentPortalController::class, 'confirmSimulatedVaPayment']);

            // Student Shopping Wallet / Saldo Belanja Routes (/api/portal/wallet/*)
            Route::middleware('child.portal.gate')->group(function () {
                Route::get('/wallet/summary', [StudentWalletPortalController::class, 'summary']);
                Route::get('/wallet/transactions', [StudentWalletPortalController::class, 'transactions']);
                Route::post('/wallet/topup', [StudentWalletPortalController::class, 'createTopup']);
                Route::get('/wallet/topup/{topupId}/status', [StudentWalletPortalController::class, 'checkTopupStatus']);
                Route::post('/wallet/topup/{topupId}/simulate-webhook', [StudentWalletPortalController::class, 'simulateWebhookSuccess']);
                Route::get('/wallet/limit-requests', [StudentWalletPortalController::class, 'limitRequests']);
                Route::post('/wallet/limit-requests', [StudentWalletPortalController::class, 'requestLimit']);
                Route::post('/wallet/pin', [StudentWalletPortalController::class, 'setPin']);
            });
            Route::get('/reports', [StudentParentPortalController::class, 'reports'])->middleware('child.portal.gate');
            Route::get('/reports/{id}/download', [StudentParentPortalController::class, 'downloadReport'])->middleware('child.portal.gate');

            // Parent Chat Routes
            Route::get('/chat/contacts', [StudentParentPortalController::class, 'chatContacts']);
            Route::get('/chat/available-teachers', [StudentParentPortalController::class, 'chatContacts']);
            Route::get('/chat/{teacherUserId}', [StudentParentPortalController::class, 'chatMessages']);
            Route::post('/chat/{teacherUserId}', [StudentParentPortalController::class, 'sendChatMessage']);

            Route::get('/lms/exams', [StudentParentPortalController::class, 'examOverview'])->middleware('child.portal.gate');
            Route::get('/exam-grids', [StudentParentPortalController::class, 'examGrids'])->middleware('child.portal.gate');
            Route::get('/bank-soal', [StudentParentPortalController::class, 'bankSoal'])->middleware('child.portal.gate');
            Route::get('/results', [StudentParentPortalController::class, 'results'])->middleware('child.portal.gate');
            Route::post('/lms/exams/{id}/start', [StudentParentPortalController::class, 'startExam'])->middleware(['role:Siswa|siswa|student|Orang Tua|orang_tua|parent|Wali|wali|Super Admin|super_admin|Admin|admin', 'child.portal.gate']);
            Route::post('/lms/exam-sessions/{sesiId}/answers', [StudentParentPortalController::class, 'saveExamAnswers'])->middleware(['role:Siswa|siswa|student|Orang Tua|orang_tua|parent|Wali|wali|Super Admin|super_admin|Admin|admin', 'child.portal.gate']);
            Route::post('/lms/exam-sessions/{sesiId}/finish', [StudentParentPortalController::class, 'finishExam'])->middleware(['role:Siswa|siswa|student|Orang Tua|orang_tua|parent|Wali|wali|Super Admin|super_admin|Admin|admin', 'child.portal.gate']);
        });

        // Alumni Portal Routes (/api/portal/alumni/*)
        Route::prefix('portal/alumni')->middleware('role:Alumni|Super Admin|super_admin')->group(function () {
            Route::get('/dashboard', [AlumniPortalController::class, 'dashboard']);
            Route::put('/profile', [AlumniPortalController::class, 'updateProfile']);
        });

        // Realtime WebSocket & SSE Stream Routes (/api/realtime/* and /api/v1/realtime/*)
        Route::prefix('realtime')->group(function () {
            Route::get('/poll', [RealtimeController::class, 'poll']);
            Route::get('/stream', [RealtimeController::class, 'stream']);
            Route::post('/auth', [RealtimeController::class, 'authenticateChannel']);
        });
        Route::prefix('v1/realtime')->group(function () {
            Route::get('/poll', [RealtimeController::class, 'poll']);
            Route::get('/stream', [RealtimeController::class, 'stream']);
            Route::post('/auth', [RealtimeController::class, 'authenticateChannel']);
        });

        // Unified Chat Alias Routes (/api/chat/*)
        // Role-scoped: portal (Orang Tua/Siswa) + seluruh role staf sekolah.
        $staffChatRoles = 'Guru|Guru Mata Pelajaran|Guru PAI|Pembimbing|Wali Kelas|Guru Tahfizh|Musyrif|Musyrifah|Musyrif / Musyrifah|Guru BK|Kepala Sekolah|Admin Unit|admin_unit|Tata Usaha|TU|Operator|Divisi Pendidikan|Waka Kurikulum|Waka Kesiswaan|Wakil Kepala Sekolah|Wakil Humas dan Program Khusus|Admin|Super Admin|Pengurus Yayasan|Ketua Yayasan|Sekretaris Yayasan|Bendahara Yayasan|Kepala Bidang Pendidikan|Divisi Kurikulum|Divisi Kesiswaan|Divisi Bahasa|Divisi Program Khusus|Wakil Kurikulum|Wakil Kesiswaan|super_admin|Yayasan|ketua_yayasan|sekretaris_yayasan|bendahara_yayasan|pengurus_yayasan|kepala_sekolah|kepsek|divisi_pendidikan|tata_usaha|tu|guru|guru_mata_pelajaran|walas|wali_kelas|guru_tahfizh|guru_bk|operator|musyrif';
        Route::prefix('chat')->middleware('role:Orang Tua|Siswa|Alumni|' . $staffChatRoles)->group(function () use ($staffChatRoles) {
            Route::get('/capabilities', [EmployeeChatController::class, 'getCapabilities']);
            Route::post('/presence', [EmployeeChatController::class, 'updatePresence']);

            Route::get('/contacts', [StudentParentPortalController::class, 'chatContacts']);
            Route::get('/available-teachers', [StudentParentPortalController::class, 'chatContacts']);
            Route::get('/conversations', [TeacherPortalController::class, 'chatConversations']);
            Route::get('/messages/{teacherUserId}', [StudentParentPortalController::class, 'chatMessages']);
            Route::post('/messages/{teacherUserId}', [StudentParentPortalController::class, 'sendChatMessage']);

            // Employee Chat Alias Routes (Restricted strictly to staff roles)
            Route::middleware("role:{$staffChatRoles}")->group(function () {
                Route::get('/employee/contacts', [EmployeeChatController::class, 'employeeContacts']);
                Route::get('/employee/conversations', [EmployeeChatController::class, 'employeeConversations']);
                Route::get('/employee/messages/{recipientUserId}', [EmployeeChatController::class, 'employeeMessages']);
                Route::post('/employee/messages/{recipientUserId}', [EmployeeChatController::class, 'sendEmployeeMessage']);
                Route::post('/conversations/group', [EmployeeChatController::class, 'storeGroupConversation']);
                Route::post('/messages/{message}/reactions', [EmployeeChatController::class, 'addReaction']);
                Route::delete('/messages/{message}/reactions/{reaction}', [EmployeeChatController::class, 'removeReaction']);
            });
        });

        // Direct Employee Chat Routes (/api/v1/employee/* and /api/v1/employee/chat/*)
        Route::middleware("role:{$staffChatRoles}")->group(function () {
            Route::get('/employee/chat/contacts', [EmployeeChatController::class, 'employeeContacts']);
            Route::get('/employee/chat/conversations', [EmployeeChatController::class, 'employeeConversations']);
            Route::get('/employee/chat/messages/{recipientUserId}', [EmployeeChatController::class, 'employeeMessages']);
            Route::post('/employee/chat/messages/{recipientUserId}', [EmployeeChatController::class, 'sendEmployeeMessage']);

            Route::get('/employee/contacts', [EmployeeChatController::class, 'employeeContacts']);
            Route::get('/employee/conversations', [EmployeeChatController::class, 'employeeConversations']);
            Route::get('/employee/messages/{recipientUserId}', [EmployeeChatController::class, 'employeeMessages']);
            Route::post('/employee/messages/{recipientUserId}', [EmployeeChatController::class, 'sendEmployeeMessage']);
        });

        // Dedicated Musyrif, Tata Usaha Pondok & Boarding Module Routes (/api/v1/musyrif/*)
        Route::prefix('musyrif')->middleware('role:Musyrif|musyrif|Musyrifah|Musyrif / Musyrifah|Pengasuh|Wali Asrama|Pembimbing|Super Admin|Admin|Admin Unit|admin_unit|super_admin|Tata Usaha|TU|tu|tata_usaha|Operator')->group(function () {
            // Dashboard Overview & KPI Santri Binaan
            Route::get('/dashboard', [MusyrifModuleController::class, 'dashboard']);

            // Master Santri, Presensi Sholat 5 Waktu & Setoran Hafalan Harian
            Route::get('/students', [MusyrifModuleController::class, 'students']);
            Route::get('/students/{studentId}/worship-breakdown', [MusyrifModuleController::class, 'studentWorshipBreakdown']);
            Route::post('/worship-attendance', [MusyrifModuleController::class, 'storeWorshipAttendance']);
            Route::get('/tahfizh/last-log', [MusyrifModuleController::class, 'lastLog']);
            Route::post('/tahfizh', [MusyrifModuleController::class, 'storeSetoranTahfizh']);

            // Ujian Tasmi' / Tahfizh Sekali Duduk
            Route::get('/exams', [MusyrifModuleController::class, 'indexExams']);
            Route::post('/exams', [MusyrifModuleController::class, 'storeExam']);

            // Bank Poin Kedisiplinan & Ledger
            Route::get('/discipline-categories', [MusyrifModuleController::class, 'indexDisciplineCategories']);
            Route::get('/point-transactions', [MusyrifModuleController::class, 'indexPointTransactions']);
            Route::post('/point-transactions', [MusyrifModuleController::class, 'storePointTransaction']);

            // Klinik & Log Kesehatan Santri
            Route::get('/clinic-logs', [MusyrifModuleController::class, 'indexClinicLogs']);
            Route::post('/clinic-logs', [MusyrifModuleController::class, 'storeClinicLog']);

            // Penitipan Barang Berharga Asrama (HP/Laptop)
            Route::get('/deposits', [MusyrifModuleController::class, 'indexDeposits']);
            Route::post('/deposits', [MusyrifModuleController::class, 'storeDeposit']);
            Route::patch('/deposits/{id}/retrieve', [MusyrifModuleController::class, 'retrieveDeposit']);

            // Perizinan & Absensi Kepulangan Santri Asrama (Boarding Pass)
            Route::get('/permits', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'index']);
            Route::get('/permits/pic-options', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'picOptions']);
            Route::post('/permits', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'store']);
            Route::post('/permits/batch-schedule', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'batchSchedule']);
            Route::post('/permits/emergency-exit', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'emergencyExit']);
            Route::post('/permits/{permit}/review', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'reviewPermit']);
            Route::post('/permits/{permit}/checkout', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'checkout']);
            Route::post('/permits/{permit}/return-checkin', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'returnCheckin']);
            Route::post('/permits/{permit}/review-extension', [\App\Http\Controllers\Api\V1\DormitoryPermitController::class, 'reviewExtension']);
        });
    });

// ==========================================
// MODUL POIN PENILAIAN DOA (62 DOA HARIAN)
// ==========================================
Route::prefix('prayer-assessment')->middleware('auth:sanctum')->group(function () {
    // 1. Ambil daftar 62 item doa (Semua role login)
    Route::get('/items', [PrayerAssessmentController::class, 'items']);

    // 2. Ambil aturan grade (Semua role login)
    Route::get('/grade-rules', [PrayerAssessmentController::class, 'gradeRules']);

    // 3. Pengaturan Master Item & Bobot Poin (Kepsek, Divisi Pendidikan, TU, Super Admin)
    Route::post('/items', [PrayerAssessmentController::class, 'storeItem'])
        ->middleware('role:Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Tata Usaha|TU|tata_usaha|Super Admin|super_admin|Admin');
    Route::put('/items/{id}', [PrayerAssessmentController::class, 'updateItem'])
        ->middleware('role:Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Tata Usaha|TU|tata_usaha|Super Admin|super_admin|Admin');

    // 4. Pengaturan Skala Grade (Kepsek, Divisi Pendidikan, TU, Super Admin)
    Route::put('/grade-rules', [PrayerAssessmentController::class, 'updateGradeRules'])
        ->middleware('role:Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Tata Usaha|TU|tata_usaha|Super Admin|super_admin|Admin');

    // 5. Lembar Penilaian Siswa (Guru, Walas, Kepsek, Super Admin)
    Route::get('/student/{studentId}', [PrayerAssessmentController::class, 'studentSheet']);
    Route::post('/student/{studentId}/save', [PrayerAssessmentController::class, 'saveStudentScores'])
        ->middleware('role:Guru|guru|Guru Tahfizh|guru_tahfizh|Guru PAI|guru_pai|Wali Kelas|wali_kelas|Musyrif|Musyrifah|Kepala Sekolah|kepala_sekolah|Divisi Pendidikan|divisi_pendidikan|Kepala Bidang Pendidikan|Super Admin|super_admin');
});

// Endpoint untuk Orang Tua di Mobile App (Android)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/parent/children/{studentId}/prayer-assessment', [PrayerAssessmentController::class, 'parentStudentSheet']);
});

// ==========================================
// MODUL MANAJEMEN KEUANGAN & TAGIHAN SISWA (CRUD)
// ==========================================
Route::prefix('finance')->middleware([
    'auth:sanctum',
    'role:Super Admin|super_admin|Admin|admin|Kepala Sekolah|kepala_sekolah|kepsek|Divisi Pendidikan|divisi_pendidikan|Operator|operator|Tata Usaha|tu|tata_usaha|Bendahara|bendahara|Bendahara Yayasan|Staf Keuangan|finance|Finance',
])->group(function () {
    Route::get('/stats', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'stats']);
    Route::get('/fee-categories', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'feeCategories']);
    Route::get('/bills', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'index']);
    Route::post('/bills', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'store']);
    Route::get('/bills/{id}', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'show']);
    Route::put('/bills/{id}', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'update']);
    Route::delete('/bills/{id}', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'destroy']);
    Route::post('/bills/{id}/payments', [\App\Http\Controllers\Api\V1\StudentBillManagementController::class, 'recordPayment']);
});

// ==========================================
// MODUL TATA TERTIB & POIN KEDISIPLINAN SANTRI / SISWA
// ==========================================
Route::prefix('discipline')->middleware('auth:sanctum')->group(function () {
    Route::get('/categories', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'indexCategories']);
    Route::post('/categories', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'storeCategory']);
    Route::put('/categories/{id}', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'updateCategory']);
    Route::delete('/categories/{id}', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'destroyCategory']);

    Route::get('/thresholds', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'indexThresholds']);
    Route::put('/thresholds/{id}', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'updateThreshold']);

    Route::get('/violations', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'indexViolations']);
    Route::post('/violations', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'storeViolation']);

    Route::get('/students', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'searchStudents']);
    Route::get('/students/{studentId}/summary', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'studentSummary']);

    Route::post('/warning-letters', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'storeWarningLetter']);
    Route::put('/warning-letters/{id}/attendance', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'updateParentSummon']);

    Route::get('/stats', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'dashboardStats']);
    Route::get('/principal-overview', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'principalOverview']);
    Route::get('/divisi-overview', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'divisiOverview']);
    Route::get('/foundation-overview', [\App\Http\Controllers\Api\V1\DisciplineManagementController::class, 'foundationOverview']);
});

// ==========================================
// ACCELERATED SIMULATION CLOCK (HANYA ENVIRONMENT `simulation`)
// ==========================================
Route::prefix('simulation')->middleware('auth:sanctum')->group(function () {
    Route::get('/clock', [\App\Http\Controllers\Api\V1\SimulationClockController::class, 'status']);
    Route::post('/clock/control', [\App\Http\Controllers\Api\V1\SimulationClockController::class, 'control'])
        ->middleware('role:Super Admin|Admin|Operator|Kepala Sekolah|Tata Usaha');
});

// ==========================================
// CENTRAL ACADEMIC CALENDAR API (FASE 2.2)
// ==========================================
Route::prefix('academic-calendar')->middleware('auth:sanctum')->group(function () {
    // Periods
    Route::get('/periods', [CentralCalendarController::class, 'indexPeriods'])
        ->middleware('permission:academic.calendar.view|academic.calendar.manage|academic.calendar.approve|academic.view|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|foundation.dashboard.view|portal.view');
    Route::get('/periods/{id}', [CentralCalendarController::class, 'showPeriod'])
        ->middleware('permission:academic.calendar.view|academic.calendar.manage|academic.calendar.approve|academic.view|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|foundation.dashboard.view|portal.view');
    Route::post('/periods', [CentralCalendarController::class, 'storePeriod'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data');
    Route::put('/periods/{id}', [CentralCalendarController::class, 'updatePeriod'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data');
    Route::post('/periods/{id}/submit', [CentralCalendarController::class, 'submitPeriod'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data');
    Route::post('/periods/{id}/approve', [CentralCalendarController::class, 'approvePeriod'])
        ->middleware('permission:academic.calendar.approve');
    Route::post('/periods/{id}/reject', [CentralCalendarController::class, 'rejectPeriod'])
        ->middleware('permission:academic.calendar.approve');
    Route::delete('/periods/{id}', [CentralCalendarController::class, 'archivePeriod'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data');

    // Events
    Route::get('/events', [CentralCalendarController::class, 'indexEvents'])
        ->middleware('permission:academic.calendar.view|academic.calendar.manage|academic.calendar.approve|academic.view|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|foundation.dashboard.view|portal.view');
    Route::get('/events/{id}', [CentralCalendarController::class, 'showEvent'])
        ->middleware('permission:academic.calendar.view|academic.calendar.manage|academic.calendar.approve|academic.view|academic.manage|pembelajaran.kalender_pendidikan|sistem.master_data|foundation.dashboard.view|portal.view');
    Route::post('/events', [CentralCalendarController::class, 'storeEvent'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data|pembelajaran.kalender_pendidikan');
    Route::put('/events/{id}', [CentralCalendarController::class, 'updateEvent'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data|pembelajaran.kalender_pendidikan');
    Route::post('/events/{id}/submit', [CentralCalendarController::class, 'submitEvent'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data|pembelajaran.kalender_pendidikan');
    Route::post('/events/{id}/approve', [CentralCalendarController::class, 'approveEvent'])
        ->middleware('permission:academic.calendar.approve');
    Route::post('/events/{id}/reject', [CentralCalendarController::class, 'rejectEvent'])
        ->middleware('permission:academic.calendar.approve');
    Route::delete('/events/{id}', [CentralCalendarController::class, 'archiveEvent'])
        ->middleware('permission:academic.calendar.manage|academic.manage|sistem.master_data|pembelajaran.kalender_pendidikan');

    // Audit Logs (Read-Only)
    Route::get('/audit-logs', [CentralCalendarController::class, 'indexAuditLogs'])
        ->middleware('permission:academic.calendar.view|academic.calendar.manage|academic.calendar.approve|academic.manage|sistem.master_data|audit.view');
});

// SIPDEI Saldo Belanja Webhook (HMAC-SHA256 verified)
Route::post('/webhooks/sipdei/saldo-belanja', [SipdeiWalletWebhookController::class, 'handle']);

// Koperasi Dar el-Iman External POS API (X-Koperasi-Key or Admin/TU Sanctum)
Route::prefix('koperasi')->group(function () {
    Route::post('/lookup-student', [KoperasiWalletApiController::class, 'lookup']);
    Route::post('/charge', [KoperasiWalletApiController::class, 'charge']);
    Route::post('/void', [KoperasiWalletApiController::class, 'void']);
    Route::get('/transactions', [KoperasiWalletApiController::class, 'transactions']);
});

// Wallet Governance (Kepala Sekolah, Tata Usaha, Wali Kelas, Guru, Operator, Yayasan, Admin)
Route::prefix('wallet-governance')
    ->middleware([
        'auth:sanctum',
        'role:Super Admin|super_admin|Admin|admin|Admin Unit|admin_unit|Yayasan|yayasan|Ketua Yayasan|ketua_yayasan|Pengurus Yayasan|pengurus_yayasan|Bendahara Yayasan|bendahara_yayasan|Kepala Sekolah|kepala_sekolah|Tata Usaha|tata_usaha|Operator|operator|Wali Kelas|wali_kelas|Guru|guru',
    ])
    ->group(function () {
    Route::get('/unit-settings', [WalletGovernanceController::class, 'unitSettings']);
    Route::put('/unit-settings/{unitId}', [WalletGovernanceController::class, 'updateUnitSetting']);
    Route::get('/students', [WalletGovernanceController::class, 'students']);
    Route::put('/students/{studentId}/limit', [WalletGovernanceController::class, 'updateStudentLimit']);
    Route::post('/students/{studentId}/reset-pin', [WalletGovernanceController::class, 'resetStudentPin']);
    Route::get('/limit-requests', [WalletGovernanceController::class, 'limitRequests']);
    Route::post('/limit-requests/{requestId}/review', [WalletGovernanceController::class, 'reviewLimitRequest']);
    Route::get('/transactions', [WalletGovernanceController::class, 'transactions']);
});

