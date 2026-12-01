<?php

use App\Support\PostLoginRedirect;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CvRiskReportController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\UserFileController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\SettingAppController;
use App\Http\Controllers\MediaFolderController;
use App\Http\Controllers\QualityDocumentController;
use App\Http\Controllers\QualityDocumentSettingsController;
use App\Http\Controllers\RoomBookingController;
use App\Http\Controllers\MeetingRoomController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Vehicle\VehicleBookingController;
use App\Http\Controllers\Vehicle\VehicleController;
use App\Http\Controllers\Vehicle\VehicleSettingController;
use App\Http\Controllers\Ic\IcController;

Route::get('/', function (\Illuminate\Http\Request $request) {
    if (Auth::check()) {
        $path = PostLoginRedirect::defaultPath(Auth::user());
        return redirect()->away(PostLoginRedirect::toCurrent($path, $request));
    }

    return redirect()->away(url('/login'));
})->name('home');

// S-Chat public entry (www.fshh-app.online/s-chat) — ลิงก์เก่ายังใช้ได้
Route::get('/s-chat', [App\Http\Controllers\FshhChatController::class, 'entry'])->name('s-chat');
Route::redirect('/schat', '/s-chat', 301);

// Calendar app direct entry & shortlinks (เหมือน /s-chat และ /schat)
Route::redirect('/cal', '/calendar', 301);
Route::redirect('/app/calendar', '/calendar', 301);

// Public Calendar iCal subscription feed (Secured by HMAC user token)
Route::get('/calendar/feed/{userId}/{token}.ics', [App\Http\Controllers\CalendarController::class, 'feed'])->name('calendar.feed');

// Smart Hospital Infographic & Presentation Showcase
Route::get('/infographic', [App\Http\Controllers\InfographicController::class, 'index'])->name('infographic');

// MRA2 Public / Bedside QR Code Scan View
Route::get('/mra2/chart/{uuid}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'chartScanView'])->name('mra2.chart-scan');

// Public Medical Equipment QR Scan & Mobile Inspection (สแกน QR Code หน้างาน ไม่ต้อง Login)
Route::prefix('quality/medical-equipment/scan')->name('quality.medical-equipment.scan.')->group(function () {
    Route::get('/{token}', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'scan'])->name('show');
    Route::get('/{token}/inspect', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'scanInspectForm'])->name('inspect');
    Route::post('/{token}/inspect', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'storeScanInspection'])->name('inspect.store');
});
// Route name alias for compatibility
Route::get('/quality/medical-equipment/scan/{token}', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'scan'])->name('quality.medical-equipment.scan');


// HOSxP vn_script Real-time API & Deep-link integration (Exempt from CSRF for Pascal Script)
Route::match(['get', 'post'], '/api/hosxp/vn-check', [\App\Http\Controllers\Api\HosxpVnScriptApiController::class, 'check'])
    ->middleware('throttle:120,1')
    ->name('api.hosxp.vn-check');
Route::get('/settings/vn-script/view/{token}', [\App\Http\Controllers\HosxpVnAlertViewController::class, 'view'])->name('settings.vn-script.view');
Route::post('/settings/vn-script/view/{token}/ack', [\App\Http\Controllers\HosxpVnAlertViewController::class, 'acknowledge'])->name('settings.vn-script.ack');
Route::get('/settings/vn-script/download/{filename}', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'download'])->name('settings.vn-script.download');

// HOSxP vn_script Integration Settings & Simulation (รองรับทั้ง Web User และ HOSxP Guest Session)
Route::middleware([\App\Http\Middleware\EnsureHosxpOrAuth::class])->prefix('settings/vn-script')->name('settings.vn-script.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'index'])->name('index');
    Route::post('/simulate', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'simulate'])->name('simulate');
    Route::post('/test-connection', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'testConnection'])->name('test-connection');
    Route::post('/rules/{id}/toggle', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'toggleRule'])->name('rules.toggle');
    Route::post('/departments', [\App\Http\Controllers\Settings\HosxpVnScriptSettingController::class, 'updateDepartments'])->name('departments.update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/fshh-chat/open', [App\Http\Controllers\FshhChatController::class, 'open'])->name('fshh-chat.open');
    Route::get('/fshh-chat/unread-count', [App\Http\Controllers\FshhChatController::class, 'unreadCount'])->name('fshh-chat.unread-count');

    // Calendar JSON events & actions
    Route::get('/calendar/events', [App\Http\Controllers\CalendarController::class, 'events'])->name('calendar.events');
    Route::post('/calendar/events', [App\Http\Controllers\CalendarController::class, 'store'])->name('calendar.store');
    Route::put('/calendar/events/{event}', [App\Http\Controllers\CalendarController::class, 'update'])->name('calendar.update');
    Route::delete('/calendar/events/{event}', [App\Http\Controllers\CalendarController::class, 'destroy'])->name('calendar.destroy');
    Route::get('/calendar/events/{event}/export-ics', [App\Http\Controllers\CalendarController::class, 'exportEventIcs'])->name('calendar.export-ics');
    Route::post('/calendar/events/{event}/attachments', [App\Http\Controllers\CalendarController::class, 'uploadAttachment'])->name('calendar.attachments.upload');
    Route::delete('/calendar/attachments/{attachment}', [App\Http\Controllers\CalendarController::class, 'deleteAttachment'])->name('calendar.attachments.delete');
    Route::post('/calendar/import-ics', [App\Http\Controllers\CalendarController::class, 'importIcs'])->name('calendar.import-ics');

    // Notifications API (ไม่ผูก menu.permission เพื่อไม่ให้ polling พัง)
    Route::get('/notifications/api', [App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.api');
    Route::get('/notifications/urgent', [App\Http\Controllers\NotificationController::class, 'urgent'])->name('notifications.urgent');
    Route::post('/notifications/{id}/read', [App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
});

Route::middleware(['auth', 'menu.permission'])->group(function () {
    Route::get('/calendar', [App\Http\Controllers\CalendarController::class, 'index'])->name('calendar.index');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('help', [HelpController::class, 'index'])->name('help.index');
    Route::get('help/download-pdf', [HelpController::class, 'downloadPdf'])->name('help.download-pdf');
    Route::get('dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats');
    Route::get('dashboard/monthly-visits', [DashboardController::class, 'monthlyVisits'])->name('dashboard.monthly-visits');
    Route::get('dashboard/pdf', [DashboardController::class, 'exportPdf'])->name('dashboard.pdf');
    Route::get('dashboard/department-daily-pdf', [DashboardController::class, 'exportDepartmentDailyPdf'])->name('dashboard.department-daily-pdf');
    Route::get('dashboard/cv-risk-report', [CvRiskReportController::class, 'export'])->name('dashboard.cv-risk-report');

    // Department data dashboards (ข้อมูลรายแผนก)
    Route::prefix('department-data')->name('department-data.')->group(function () {
        Route::get('/', [App\Http\Controllers\DepartmentDataController::class, 'index'])->name('index');
        Route::get('/{code}/export-excel', [App\Http\Controllers\DepartmentDataController::class, 'exportExcel'])->name('export-excel');
        Route::get('/{code}/export-pdf', [App\Http\Controllers\DepartmentDataController::class, 'exportPdf'])->name('export-pdf');
        Route::get('/{code}/export-pdf/{section}', [App\Http\Controllers\DepartmentDataController::class, 'exportSectionPdf'])->name('export-section-pdf');
        Route::get('/{code}', [App\Http\Controllers\DepartmentDataController::class, 'show'])->name('show');
    });

    // Notifications page
    Route::get('/notifications', [App\Http\Controllers\NotificationController::class, 'page'])->name('notifications.index');

    Route::resource('roles', RoleController::class);
    Route::resource('menus', MenuController::class);
    Route::post('menus/reorder', [MenuController::class, 'reorder'])->name('menus.reorder');
    Route::resource('permissions', PermissionController::class);
    Route::get('/menus-hub', [App\Http\Controllers\MenusHubController::class, 'index'])->name('menus.hub');
    Route::put('/menus-hub/layout', [App\Http\Controllers\MenusHubController::class, 'update'])->name('menus.hub.layout.update');
    Route::delete('/menus-hub/layout', [App\Http\Controllers\MenusHubController::class, 'destroy'])->name('menus.hub.layout.reset');
    Route::get('/users/bulk-roles', [UserController::class, 'bulkRolesIndex'])->name('users.bulk-roles');
    Route::post('/users/bulk-roles', [UserController::class, 'bulkRolesUpdate'])->name('users.bulk-roles.update');
    Route::get('/users/directory', [UserController::class, 'directory'])->name('users.directory');
    Route::resource('users', UserController::class);
    Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::put('/users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.update-roles');
    
    // Settings Hub
    Route::get('/settings-hub', function () {
        return Inertia::render('settingapp/Hub');
    })->name('settings.hub');
    
    Route::get('/settingsapp', [SettingAppController::class, 'edit'])->name('setting.edit');
    Route::post('/settingsapp', [SettingAppController::class, 'update'])->name('setting.update');
    Route::post('/settingsapp/check-path', [SettingAppController::class, 'checkPath'])->name('setting.check-path');
    
    // Position Settings (CRUD)
    Route::resource('settings/positions', App\Http\Controllers\PositionController::class)
        ->names('settings.positions');
    
    // TeamHA Settings (CRUD)
    Route::get('settings/teamha/export-pdf', [App\Http\Controllers\TeamhaController::class, 'exportPdf'])
        ->name('settings.teamha.export-pdf');
    Route::resource('settings/teamha', App\Http\Controllers\TeamhaController::class)
        ->names('settings.teamha');
    
    // Department Settings (CRUD)
    Route::resource('settings/departments', App\Http\Controllers\DepartmentController::class)
        ->names('settings.departments');

    Route::post('settings/staff/import', [App\Http\Controllers\StaffRosterController::class, 'import'])
        ->name('settings.staff.import');
    Route::patch('settings/staff/{staffRoster}/toggle', [App\Http\Controllers\StaffRosterController::class, 'toggle'])
        ->name('settings.staff.toggle');
    Route::resource('settings/staff', App\Http\Controllers\StaffRosterController::class)
        ->parameters(['staff' => 'staffRoster'])
        ->except(['show'])
        ->names('settings.staff');

    // รายงานยกเลิกรหัสวินิจฉัย (cancel_icd10)
    Route::prefix('settings/cancel-icd10')->name('settings.cancel-icd10.')->group(function () {
        Route::get('/', [App\Http\Controllers\Settings\CancelIcd10Controller::class, 'index'])->name('index');
        Route::post('/sync', [App\Http\Controllers\Settings\CancelIcd10Controller::class, 'sync'])->name('sync');
        Route::get('/export-excel', [App\Http\Controllers\Settings\CancelIcd10Controller::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Settings\CancelIcd10Controller::class, 'exportPdf'])->name('export-pdf');
    });
    
    // DB Settings
    Route::get('/settingsapp/database', [App\Http\Controllers\DBSettingsController::class, 'edit'])->name('setting.database');
    Route::post('/settingsapp/database', [App\Http\Controllers\DBSettingsController::class, 'update'])->name('setting.database.update');
    Route::post('/settingsapp/database/test', [App\Http\Controllers\DBSettingsController::class, 'testConnection'])->name('setting.database.test');
    Route::get('/settingsapp/ngrok/status', [App\Http\Controllers\DBSettingsController::class, 'ngrokStatus'])->name('setting.ngrok.status');
    Route::post('/settingsapp/ngrok/start', [App\Http\Controllers\DBSettingsController::class, 'ngrokStart'])->name('setting.ngrok.start');
    Route::post('/settingsapp/ngrok/stop', [App\Http\Controllers\DBSettingsController::class, 'ngrokStop'])->name('setting.ngrok.stop');



    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    Route::post('/backup/run', [BackupController::class, 'run'])->name('backup.run');
    Route::post('/backup/upload', [BackupController::class, 'upload'])->name('backup.upload');
    Route::post('/backup/restore/{file}', [BackupController::class, 'restore'])->name('backup.restore');
    Route::get('/backup/download/{file}', [BackupController::class, 'download'])->name('backup.download');
    Route::delete('/backup/delete/{file}', [BackupController::class, 'delete'])->name('backup.delete');
    Route::get('/files', [UserFileController::class, 'index'])->name('files.index');
    Route::post('/files', [UserFileController::class, 'store'])->name('files.store');
    Route::delete('/files/{id}', [UserFileController::class, 'destroy'])->name('files.destroy');
    Route::resource('media', MediaFolderController::class);

    // Quality Hub (ศูนย์พัฒนาคุณภาพ)
    Route::get('/quality', [App\Http\Controllers\QualityHubController::class, 'index'])->name('quality.index');

    // Quality Medical Equipment (เครื่องมือทางการแพทย์ - ศูนย์พัฒนาคุณภาพ)
    Route::prefix('quality/medical-equipment')->name('quality.medical-equipment.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'dashboard'])->name('dashboard');
        Route::get('/registry', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'index'])->name('index');
        Route::get('/print-qr', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'printQr'])->name('print-qr');
        Route::get('/settings', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'settings'])->name('settings');
        Route::post('/settings', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'updateSettings'])->name('settings.update');
        Route::post('/sync-env', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'syncEnvAssets'])->name('sync-env');
        Route::post('/templates', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'storeTemplate'])->name('templates.store');
        Route::delete('/templates/{id}', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'deleteTemplate'])->name('templates.destroy');
        Route::get('/{id}', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'show'])->name('show');
        Route::post('/{id}/parts', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'updateParts'])->name('parts.update');
        Route::get('/{id}/inspect', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'inspectForm'])->name('inspect');
        Route::post('/{id}/inspect', [\App\Http\Controllers\Quality\QualityMedicalEquipmentController::class, 'storeInspection'])->name('inspect.store');
    });

    // HA Hub (งานพัฒนาคุณภาพโรงพยาบาล HA)
    Route::prefix('ha')->name('ha.')->group(function () {
        Route::get('/', [App\Http\Controllers\Ha\HaHubController::class, 'index'])->name('index');

        // SAR (Self Assessment Report)
        Route::prefix('sar')->name('sar.')->group(function () {
            Route::get('/', [App\Http\Controllers\Ha\SarController::class, 'index'])->name('index');
            Route::get('/part/{partNumber}', [App\Http\Controllers\Ha\SarController::class, 'showPart'])->name('part');
            Route::get('/section/{section}', [App\Http\Controllers\Ha\SarController::class, 'editSection'])->name('section.edit');
            Route::put('/section/{section}', [App\Http\Controllers\Ha\SarController::class, 'updateSection'])->name('section.update');
            Route::get('/section/{section}/revisions', [App\Http\Controllers\Ha\SarController::class, 'revisions'])->name('section.revisions');
            Route::post('/section/{section}/revisions/{revision}/restore', [App\Http\Controllers\Ha\SarController::class, 'restoreRevision'])->name('section.revisions.restore');
            Route::get('/section/{section}/print', [App\Http\Controllers\Ha\SarController::class, 'printSection'])->name('section.print');
            Route::get('/part/{partNumber}/print', [App\Http\Controllers\Ha\SarController::class, 'printPart'])->name('part.print');
        });

        // Clinical Tracer (การติดตามทางคลินิก)
        Route::prefix('clinical-tracer')->name('clinical-tracer.')->group(function () {
            Route::get('/', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'index'])->name('index');
            Route::get('/overview/print', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'overviewPrint'])->name('overview.print');
            Route::get('/{tracer}', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'show'])->name('show');
            Route::get('/{tracer}/edit', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'edit'])->name('edit');
            Route::put('/{tracer}', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'update'])->name('update');
            Route::get('/{tracer}/revisions', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'revisions'])->name('revisions');
            Route::post('/{tracer}/revisions/{revision}/restore', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'restoreRevision'])->name('revisions.restore');
            Route::get('/{tracer}/print', [App\Http\Controllers\Ha\ClinicalTracerController::class, 'printView'])->name('print');
        });

        // Service Profile (ข้อมูลการจัดบริการแต่ละแผนกและทีม)
        Route::prefix('service-profile')->name('service-profile.')->group(function () {
            Route::get('/', [App\Http\Controllers\Ha\ServiceProfileController::class, 'index'])->name('index');
            Route::get('/overview/print', [App\Http\Controllers\Ha\ServiceProfileController::class, 'overviewPrint'])->name('overview.print');
            Route::get('/{serviceProfile}', [App\Http\Controllers\Ha\ServiceProfileController::class, 'show'])->name('show');
            Route::get('/{serviceProfile}/edit', [App\Http\Controllers\Ha\ServiceProfileController::class, 'edit'])->name('edit');
            Route::put('/{serviceProfile}', [App\Http\Controllers\Ha\ServiceProfileController::class, 'update'])->name('update');
            Route::post('/{serviceProfile}/revisions/{revision}/restore', [App\Http\Controllers\Ha\ServiceProfileController::class, 'restoreRevision'])->name('revisions.restore');
            Route::get('/{serviceProfile}/print', [App\Http\Controllers\Ha\ServiceProfileController::class, 'print'])->name('print');
        });

        // Hospital Profile (ข้อมูลภาพรวมและบริบทโรงพยาบาล 7 แท็บ)
        Route::prefix('hospital-profile')->name('hospital-profile.')->group(function () {
            Route::get('/', [App\Http\Controllers\Ha\HospitalProfileController::class, 'index'])->name('index');
            Route::get('/edit', [App\Http\Controllers\Ha\HospitalProfileController::class, 'edit'])->name('edit');
            Route::put('/', [App\Http\Controllers\Ha\HospitalProfileController::class, 'update'])->name('update');
            Route::post('/revisions/{revision}/restore', [App\Http\Controllers\Ha\HospitalProfileController::class, 'restoreRevision'])->name('revisions.restore');
            Route::get('/print', [App\Http\Controllers\Ha\HospitalProfileController::class, 'print'])->name('print');
        });
    });

    // Quality Document Repository
    Route::prefix('quality-docs')->name('quality-docs.')->group(function () {
        // Taxonomy Settings (admin, superuser, header, boss)
        Route::get('/settings', [QualityDocumentSettingsController::class, 'index'])->name('settings');
        Route::post('/settings/taxonomies', [QualityDocumentSettingsController::class, 'store'])->name('settings.taxonomies.store');
        Route::put('/settings/taxonomies/{id}', [QualityDocumentSettingsController::class, 'update'])->name('settings.taxonomies.update');
        Route::delete('/settings/taxonomies/{id}', [QualityDocumentSettingsController::class, 'destroy'])->name('settings.taxonomies.destroy');
        Route::patch('/settings/taxonomies/{id}/toggle', [QualityDocumentSettingsController::class, 'toggleActive'])->name('settings.taxonomies.toggle');

        Route::get('/', [QualityDocumentController::class, 'index'])->name('index');
        Route::get('/create', [QualityDocumentController::class, 'create'])->name('create');
        Route::post('/store', [QualityDocumentController::class, 'store'])->name('store');
        Route::get('/{qualityDoc}', [QualityDocumentController::class, 'show'])->name('show');
        Route::get('/{qualityDoc}/edit', [QualityDocumentController::class, 'edit'])->name('edit');
        Route::put('/{qualityDoc}', [QualityDocumentController::class, 'update'])->name('update');
        Route::delete('/{qualityDoc}', [QualityDocumentController::class, 'destroy'])->name('destroy');
        Route::get('/{qualityDoc}/download', [QualityDocumentController::class, 'download'])->name('download');
        Route::get('/{qualityDoc}/download-all', [QualityDocumentController::class, 'downloadAllAttachments'])->name('download-all');
        Route::get('/{qualityDoc}/attachments/{attachment}/download', [QualityDocumentController::class, 'downloadAttachment'])->name('attachments.download');
        Route::post('/{qualityDoc}/attachments', [QualityDocumentController::class, 'uploadAttachments'])->name('attachments.upload');
        Route::delete('/{qualityDoc}/attachments/{attachment}', [QualityDocumentController::class, 'deleteAttachment'])->name('attachments.delete');
        Route::post('/{qualityDoc}/versions', [QualityDocumentController::class, 'uploadVersion'])->name('versions.upload');
        Route::get('/{qualityDoc}/versions/{version}/download', [QualityDocumentController::class, 'downloadVersion'])->name('versions.download');

        // Approval/workflow actions
        Route::post('/{qualityDoc}/submit', [QualityDocumentController::class, 'submitForReview'])->name('submit');
        Route::post('/{qualityDoc}/approve', [QualityDocumentController::class, 'approve'])->name('approve');
        Route::post('/{qualityDoc}/reject', [QualityDocumentController::class, 'reject'])->name('reject');
    });

    // Quality Indicators System (ระบบตัวชี้วัดคุณภาพ)
    Route::prefix('quality-indicators')->name('quality-indicators.')->group(function () {
        Route::get('/', [App\Http\Controllers\QualityIndicatorController::class, 'index'])->name('index');
        Route::post('/', [App\Http\Controllers\QualityIndicatorController::class, 'store'])->name('store');
        Route::get('/dashboard', [App\Http\Controllers\QualityIndicatorController::class, 'dashboard'])->name('dashboard');
        Route::get('/export-pdf', [App\Http\Controllers\QualityIndicatorController::class, 'exportGroupPdf'])->name('export-pdf');

        Route::get('/import', [App\Http\Controllers\QualityIndicatorImportController::class, 'index'])->name('import.index');
        Route::get('/import/template', [App\Http\Controllers\QualityIndicatorImportController::class, 'template'])->name('import.template');
        Route::post('/import/preview', [App\Http\Controllers\QualityIndicatorImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/{log}/confirm', [App\Http\Controllers\QualityIndicatorImportController::class, 'confirm'])->name('import.confirm');
        Route::post('/import/{log}/cancel', [App\Http\Controllers\QualityIndicatorImportController::class, 'cancel'])->name('import.cancel');
        Route::get('/import/{log}', [App\Http\Controllers\QualityIndicatorImportController::class, 'show'])->name('import.show');

        Route::get('/guide', [App\Http\Controllers\QualityIndicatorGuideController::class, 'show'])->name('guide');
        Route::get('/guide/edit', [App\Http\Controllers\QualityIndicatorGuideController::class, 'edit'])->name('guide.edit');
        Route::put('/guide', [App\Http\Controllers\QualityIndicatorGuideController::class, 'update'])->name('guide.update');
        Route::post('/guide/reset', [App\Http\Controllers\QualityIndicatorGuideController::class, 'reset'])->name('guide.reset');

        Route::get('/coverage', [App\Http\Controllers\QualityIndicatorController::class, 'coverage'])->name('coverage');
        Route::get('/coverage/excel', [App\Http\Controllers\QualityIndicatorController::class, 'exportCoverageExcel'])->name('coverage.excel');

        Route::get('/{indicator}/export-pdf', [App\Http\Controllers\QualityIndicatorController::class, 'exportIndicatorPdf'])->name('export-indicator-pdf');
        Route::post('/{indicator}/restore', [App\Http\Controllers\QualityIndicatorController::class, 'restore'])->name('restore')->withTrashed();
        Route::post('/{indicator}/sync-rcm', [App\Http\Controllers\QualityIndicatorController::class, 'syncFromRcm'])->name('sync-rcm');
        Route::get('/{indicator}', [App\Http\Controllers\QualityIndicatorController::class, 'show'])->name('show');
        Route::put('/{indicator}', [App\Http\Controllers\QualityIndicatorController::class, 'update'])->name('update');
        Route::delete('/{indicator}', [App\Http\Controllers\QualityIndicatorController::class, 'destroy'])->name('destroy');
        Route::post('/{indicator}/aliases', [App\Http\Controllers\QualityIndicatorController::class, 'storeAlias'])->name('aliases.store');
        Route::post('/{indicator}/promote', [App\Http\Controllers\QualityIndicatorController::class, 'promote'])->name('promote');
        Route::post('/{indicator}/unlink', [App\Http\Controllers\QualityIndicatorController::class, 'unlink'])->name('unlink');
        Route::post('/{indicator}/entries', [App\Http\Controllers\QualityIndicatorController::class, 'storeEntry'])->name('entries.store');
        Route::put('/{indicator}/entries/{entry}', [App\Http\Controllers\QualityIndicatorController::class, 'updateEntry'])->name('entries.update');
        Route::delete('/{indicator}/entries/{entry}', [App\Http\Controllers\QualityIndicatorController::class, 'destroyEntry'])->name('entries.destroy');
    });

    // Administration -> Meeting rooms / bookings (งานธุรการ -> จองห้องประชุม)
    Route::prefix('administration/rooms')->name('rooms.')->group(function () {
        Route::get('/', [RoomBookingController::class, 'index'])->name('index');
        Route::get('/bookings', [RoomBookingController::class, 'bookings'])->name('bookings');
        Route::get('/calendar', function () {
            return Inertia::render('AdminHub/rooms/Calendar');
        })->name('calendar');
        Route::get('/calendar/events', [RoomBookingController::class, 'calendar'])->name('calendar.events');
        Route::get('/api/meeting-rooms', [RoomBookingController::class, 'meetingRooms'])->name('meeting-rooms');
        Route::get('/my', [RoomBookingController::class, 'myBookings'])->name('my');
        Route::post('/bookings', [RoomBookingController::class, 'store'])->name('bookings.store');
        Route::post('/bookings/{booking}/approve', [RoomBookingController::class, 'approve'])->name('bookings.approve');
        Route::get('/bookings/{booking}', [RoomBookingController::class, 'show'])->name('bookings.show');
        Route::put('/bookings/{booking}', [RoomBookingController::class, 'update'])->name('bookings.update');
        Route::delete('/bookings/{booking}', [RoomBookingController::class, 'destroy'])->name('bookings.destroy');

        Route::get('/settings', [MeetingRoomController::class, 'index'])->name('settings');
        Route::post('/settings', [MeetingRoomController::class, 'store'])->name('settings.store');
        Route::post('/settings/{meetingRoom}', [MeetingRoomController::class, 'update'])->name('settings.update');
        Route::delete('/settings/{meetingRoom}', [MeetingRoomController::class, 'destroy'])->name('settings.destroy');
    });

    // Vehicle Booking System (ระบบจองรถ)
    Route::prefix('vehicles')->name('vehicles.')->group(function () {
        Route::get('/', [VehicleBookingController::class, 'select'])->name('index');
        Route::get('/bookings', [VehicleBookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/my', [VehicleBookingController::class, 'myRequests'])->name('bookings.my');
        Route::get('/bookings/create', [VehicleBookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [VehicleBookingController::class, 'store'])->name('bookings.store');
        Route::get('/bookings/{booking}', [VehicleBookingController::class, 'show'])->name('bookings.show');
        Route::put('/bookings/{booking}', [VehicleBookingController::class, 'update'])->name('bookings.update');
        Route::delete('/bookings/{booking}', [VehicleBookingController::class, 'destroy'])->name('bookings.destroy');
        
        // Driver assignment and confirmation
        Route::post('/bookings/{booking}/assign-driver', [VehicleBookingController::class, 'assignDriver'])->name('bookings.assignDriver');
        Route::post('/bookings/{booking}/confirm-driver', [VehicleBookingController::class, 'confirmDriver'])->name('bookings.confirmDriver');
        Route::get('/drivers', [VehicleBookingController::class, 'getDrivers'])->name('drivers');
        
        Route::get('/calendar', function () {
            return Inertia::render('vehicles/Calendar');
        })->name('calendar');
        Route::get('/calendar/events', [VehicleBookingController::class, 'calendar'])->name('calendar.events');

        // Vehicle Management
        Route::resource('manage', VehicleController::class);

        // Vehicle Settings (ตั้งค่ารถ + ประเภท)
        Route::get('/settings', [VehicleSettingController::class, 'index'])->name('settings.index');
        Route::post('/settings/vehicles', [VehicleSettingController::class, 'storeVehicle'])->name('settings.vehicles.store');
        Route::post('/settings/vehicles/{vehicle}', [VehicleSettingController::class, 'updateVehicle'])->name('settings.vehicles.update');
        Route::delete('/settings/vehicles/{vehicle}', [VehicleSettingController::class, 'destroyVehicle'])->name('settings.vehicles.destroy');
        Route::post('/settings/categories', [VehicleSettingController::class, 'storeCategory'])->name('settings.categories.store');
        Route::put('/settings/categories/{category}', [VehicleSettingController::class, 'updateCategory'])->name('settings.categories.update');
        Route::delete('/settings/categories/{category}', [VehicleSettingController::class, 'destroyCategory'])->name('settings.categories.destroy');
    });



    // Document Management System (ระบบรับส่งหนังสือ)
    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Document\DocumentController::class, 'dashboard'])->name('dashboard');
        
        // API endpoints for notifications/popups
        Route::get('/pending-acknowledgments', [App\Http\Controllers\Document\DocumentController::class, 'getPendingAcknowledgments'])->name('pendingAcknowledgments');
        Route::get('/overdue', [App\Http\Controllers\Document\DocumentController::class, 'getOverdueDocuments'])->name('overdue');
        
        Route::post('/signatures', [App\Http\Controllers\Document\DocumentController::class, 'uploadSignatures'])->name('signatures.upload');

        Route::get('/inbox', [App\Http\Controllers\Document\DocumentController::class, 'inbox'])->name('inbox');
        Route::get('/outbox', [App\Http\Controllers\Document\DocumentController::class, 'outbox'])->name('outbox');

        Route::get('/pending-review', [App\Http\Controllers\Document\DocumentController::class, 'pendingReview'])->name('pendingReview');
        Route::prefix('director')->name('director.')->group(function () {
            Route::get('/', [App\Http\Controllers\Document\DocumentController::class, 'directorInbox'])->name('index');
            Route::get('/{document}', [App\Http\Controllers\Document\DocumentController::class, 'directorShow'])->name('show');
        });
        
        Route::get('/', [App\Http\Controllers\Document\DocumentController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\Document\DocumentController::class, 'create'])->name('create');
        Route::get('/ai-summarizer', [App\Http\Controllers\Document\DocumentController::class, 'aiSummarizer'])->name('ai_summarizer');
        Route::post('/summarize-ai', [App\Http\Controllers\Document\DocumentController::class, 'summarizeAi'])
            ->middleware('throttle:15,1')
            ->name('summarizeAi');
        Route::post('/export-docx', [App\Http\Controllers\Document\DocumentController::class, 'exportDocx'])->name('exportDocx');
        Route::get('/{document}/memo-pdf', [App\Http\Controllers\Document\DocumentController::class, 'exportMemoPdf'])->name('memoPdf');
        Route::post('/', [App\Http\Controllers\Document\DocumentController::class, 'store'])->name('store');
        Route::get('/{document}', [App\Http\Controllers\Document\DocumentController::class, 'show'])->name('show');
        
        // Workflow Actions
        Route::post('/{document}/forward', [App\Http\Controllers\Document\DocumentController::class, 'forward'])->name('forward');
        Route::post('/{document}/submit-boss', [App\Http\Controllers\Document\DocumentController::class, 'submitBoss'])->name('submitBoss');
        Route::post('/{document}/approve/{action}', [App\Http\Controllers\Document\DocumentController::class, 'approve'])->name('approve');
        Route::post('/{document}/archive', [App\Http\Controllers\Document\DocumentController::class, 'archive'])->name('archive');
        Route::post('/{document}/distribute-circular', [App\Http\Controllers\Document\DocumentController::class, 'distributeCircular'])->name('distributeCircular');
        Route::post('/{document}/acknowledge', [App\Http\Controllers\Document\DocumentController::class, 'acknowledge'])->name('acknowledge');
        
        // Acknowledgment for forwarded documents
        Route::post('/action/{action}/acknowledge', [App\Http\Controllers\Document\DocumentController::class, 'acknowledgeDocument'])->name('acknowledgeDocument');
        Route::post('/action/{action}/implementation', [App\Http\Controllers\Document\DocumentController::class, 'updateImplementation'])->name('updateImplementation');
        Route::post('/action/{action}/remind', [App\Http\Controllers\Document\DocumentController::class, 'remindAction'])->name('remindAction');
        Route::post('/{document}/unarchive', [App\Http\Controllers\Document\DocumentController::class, 'unarchive'])->name('unarchive');
    });

    Route::prefix('admin-docs')->name('admin-docs.')->group(function () {
        Route::get('/ai-summarizer', [App\Http\Controllers\Document\DocumentController::class, 'aiSummarizer'])->name('ai_summarizer');

        Route::prefix('pdf-to-word')->name('pdf_to_word.')->group(function () {
            Route::get('/', [App\Http\Controllers\AdminDocs\PdfToWordController::class, 'index'])->name('index');
            Route::post('/ocr', [App\Http\Controllers\AdminDocs\PdfToWordController::class, 'ocr'])
                ->middleware('throttle:15,1')
                ->name('ocr');
            Route::post('/export', [App\Http\Controllers\AdminDocs\PdfToWordController::class, 'export'])->name('export');
        });

        Route::prefix('memos')->name('memos.')->group(function () {
            Route::get('/', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'index'])->name('index');
            Route::get('/create', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'create'])->name('create');
            Route::get('/settings', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'settings'])->name('settings');
            Route::put('/settings', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'updateSettings'])->name('settings.update');
            Route::post('/forms', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'storeForm'])->name('forms.store');
            Route::put('/forms/{form}', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'updateForm'])->name('forms.update');
            Route::delete('/forms/{form}', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'destroyForm'])->name('forms.destroy');
            Route::get('/dict', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'dict'])->name('dict');
            Route::get('/users', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'searchUsers'])->name('users');
            Route::post('/transcribe', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'transcribe'])->name('transcribe');
            Route::post('/', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'store'])->name('store');
            Route::post('/export', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'export'])->name('export');
            Route::get('/font/{weight}', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'font'])->name('font');
            Route::get('/{memo}/edit', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'edit'])->name('edit');
            Route::put('/{memo}', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'update'])->name('update');
            Route::delete('/{memo}', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'destroy'])->name('destroy');
            Route::post('/{memo}/docx', [App\Http\Controllers\AdminDocs\OfficialMemoController::class, 'docx'])->name('docx');
        });

        // รายงาน AmedStat (กรมแพทย์ทหารบก)
        Route::prefix('amedstat')->name('amedstat.')->group(function () {
            Route::get('/', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'index'])->name('index');
            Route::get('/report/{formId}', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'show'])->name('show');
            Route::post('/calculate/{formId}', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'calculate'])->name('calculate');
            Route::post('/save/{formId}', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'save'])->name('save');
            Route::get('/export/{formId}', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'export'])->name('export');
            Route::get('/export-all', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'exportAllZip'])->name('export_all');
            Route::get('/export-all-zip', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'exportAllZip'])->name('export-all');
            Route::get('/units', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'units'])->name('units');
            Route::post('/units', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'saveUnit'])->name('units.save');
            Route::delete('/units/{id}', [App\Http\Controllers\AdminDocs\AmedStatController::class, 'deleteUnit'])->name('units.delete');
        });
    });

    // Maintenance System (ระบบแจ้งซ่อม)
    Route::prefix('maintenance')->name('maintenance.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\MaintenanceDashboardController::class, 'index'])->name('dashboard');
        
        Route::get('/requests/my', [App\Http\Controllers\MaintenanceRequestController::class, 'myRequests'])->name('requests.my');
        Route::post('/requests/{maintenanceRequest}/cancel', [App\Http\Controllers\MaintenanceRequestController::class, 'cancel'])->name('requests.cancel');

        Route::resource('requests', App\Http\Controllers\MaintenanceRequestController::class)
            ->parameters(['requests' => 'maintenanceRequest'])
            ->withoutMiddleware(['menu.permission']);
        Route::post('/requests/{maintenanceRequest}/assign', [App\Http\Controllers\MaintenanceRequestController::class, 'assign'])->name('requests.assign');
        Route::post('/requests/{maintenanceRequest}/close', [App\Http\Controllers\MaintenanceRequestController::class, 'close'])->name('requests.close');
        
        Route::get('/settings', [App\Http\Controllers\MaintenanceSettingController::class, 'index'])->name('settings.index');
        
        // Category Routes
        Route::post('/settings/categories', [App\Http\Controllers\MaintenanceSettingController::class, 'storeCategory'])->name('settings.categories.store');
        Route::put('/settings/categories/{category}', [App\Http\Controllers\MaintenanceSettingController::class, 'updateCategory'])->name('settings.categories.update');
        Route::delete('/settings/categories/{category}', [App\Http\Controllers\MaintenanceSettingController::class, 'destroyCategory'])->name('settings.categories.destroy');
        
        // Priority Routes
        Route::post('/settings/priorities', [App\Http\Controllers\MaintenanceSettingController::class, 'storePriority'])->name('settings.priorities.store');
        Route::put('/settings/priorities/{priority}', [App\Http\Controllers\MaintenanceSettingController::class, 'updatePriority'])->name('settings.priorities.update');
        Route::delete('/settings/priorities/{priority}', [App\Http\Controllers\MaintenanceSettingController::class, 'destroyPriority'])->name('settings.priorities.destroy');
    });

    // Medical Equipment Borrowing (ระบบยืมอุปกรณ์แพทย์)
    Route::prefix('equipment-borrowing')->name('equipment-borrowing.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\MedicalEquipmentDashboardController::class, 'index'])->name('dashboard');

        Route::get('/borrowings/export', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'exportExcel'])->name('borrowings.export');
        Route::get('/borrowings', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'index'])->name('borrowings.index');
        Route::get('/borrowings/my', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'my'])->name('borrowings.my');
        Route::get('/borrowings/create', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'create'])->name('borrowings.create');
        Route::post('/borrowings', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'store'])->name('borrowings.store');
        Route::get('/borrowings/{borrowing}', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'show'])->name('borrowings.show');
        Route::post('/borrowings/{borrowing}/approve', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'approve'])->name('borrowings.approve');
        Route::post('/borrowings/{borrowing}/reject', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'reject'])->name('borrowings.reject');
        Route::post('/borrowings/{borrowing}/issue', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'issue'])->name('borrowings.issue');
        Route::post('/borrowings/{borrowing}/return', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'returnItem'])->name('borrowings.return');
        Route::post('/borrowings/{borrowing}/cancel', [App\Http\Controllers\MedicalEquipmentBorrowingController::class, 'cancel'])->name('borrowings.cancel');

        Route::get('/equipment', [App\Http\Controllers\MedicalEquipmentController::class, 'index'])->name('equipment.index');
        Route::post('/equipment', [App\Http\Controllers\MedicalEquipmentController::class, 'store'])->name('equipment.store');
        Route::put('/equipment/{equipment}', [App\Http\Controllers\MedicalEquipmentController::class, 'update'])->name('equipment.update');
        Route::delete('/equipment/{equipment}', [App\Http\Controllers\MedicalEquipmentController::class, 'destroy'])->name('equipment.destroy');
        Route::get('/equipment/{equipment}/history', [App\Http\Controllers\MedicalEquipmentController::class, 'history'])->name('equipment.history');

        Route::get('/settings', [App\Http\Controllers\MedicalEquipmentSettingController::class, 'index'])->name('settings.index');
        Route::post('/settings/categories', [App\Http\Controllers\MedicalEquipmentSettingController::class, 'storeCategory'])->name('settings.categories.store');
        Route::put('/settings/categories/{category}', [App\Http\Controllers\MedicalEquipmentSettingController::class, 'updateCategory'])->name('settings.categories.update');
        Route::delete('/settings/categories/{category}', [App\Http\Controllers\MedicalEquipmentSettingController::class, 'destroyCategory'])->name('settings.categories.destroy');
    });

    // Technician Work Orders (ระบบใบงานสำหรับช่าง)
    Route::prefix('technician')->name('technician.')->group(function () {
        Route::get('/work-orders', [App\Http\Controllers\TechnicianWorkOrderController::class, 'index'])->name('work-orders.index');
        Route::get('/work-orders/{workOrder}', [App\Http\Controllers\TechnicianWorkOrderController::class, 'show'])->name('work-orders.show');
        Route::post('/work-orders/{workOrder}/accept', [App\Http\Controllers\TechnicianWorkOrderController::class, 'accept'])->name('work-orders.accept');
        Route::post('/work-orders/{workOrder}/assign', [App\Http\Controllers\TechnicianWorkOrderController::class, 'assign'])->name('work-orders.assign');
        Route::post('/work-orders/{workOrder}/update-status', [App\Http\Controllers\TechnicianWorkOrderController::class, 'updateStatus'])->name('work-orders.update-status');
    });

    // Finance Dashboard (BMS / Revenue — อยู่ภายใต้ Finance Reports)
    Route::get('/finance-dashboard', [App\Http\Controllers\FinanceDashboardController::class, 'index'])->name('finance.dashboard');
    Route::get('/finance/revenue', [App\Http\Controllers\FinanceRevenueController::class, 'index'])->name('finance.revenue');
    Route::get('/finance/revenue/export', [App\Http\Controllers\FinanceRevenueController::class, 'exportExcel'])->name('finance.revenue.export');
    Route::get('/finance/revenue/export-pdf', [App\Http\Controllers\FinanceRevenueController::class, 'exportPdf'])->name('finance.revenue.export-pdf');
    Route::get('/finance/revenue/export-pttype-pdf', [App\Http\Controllers\FinanceRevenueController::class, 'exportPttypePdf'])->name('finance.revenue.export-pttype-pdf');
    Route::get('/finance/revenue/export-pttype-excel', [App\Http\Controllers\FinanceRevenueController::class, 'exportPttypeExcel'])->name('finance.revenue.export-pttype-excel');

    // สรุปมูลค่ารักษาพยาบาล (แยกผู้ป่วยนอกและใน ตาม 14 หมวดค่ารักษา)
    Route::get('/finance/treatment-value', [App\Http\Controllers\FinanceTreatmentValueController::class, 'index'])->name('finance.treatment-value');
    Route::get('/finance/treatment-value/export', [App\Http\Controllers\FinanceTreatmentValueController::class, 'exportExcel'])->name('finance.treatment-value.export');
    Route::get('/finance/treatment-value/export-pdf', [App\Http\Controllers\FinanceTreatmentValueController::class, 'exportPdf'])->name('finance.treatment-value.export-pdf');

    Route::get('/finance/budget', [App\Http\Controllers\FinanceBudgetController::class, 'index'])->name('finance.budget');
    Route::get('/finance/budget/export', [App\Http\Controllers\FinanceBudgetController::class, 'exportExcel'])->name('finance.budget.export');
    Route::get('/finance/budget/export-pdf', [App\Http\Controllers\FinanceBudgetController::class, 'exportPdf'])->name('finance.budget.export-pdf');
    Route::get('/finance/budget/expenses/template', [App\Http\Controllers\FinanceBudgetController::class, 'expenseTemplate'])->name('finance.budget.expenses.template');
    Route::post('/finance/budget/expenses/import', [App\Http\Controllers\FinanceBudgetController::class, 'importExpenses'])->name('finance.budget.expenses.import');
    Route::post('/finance/budget/expenses', [App\Http\Controllers\FinanceBudgetController::class, 'updateExpenses'])->name('finance.budget.expenses.update');

    // Financial Data Hub — ศูนย์ข้อมูลการเงิน
    Route::get('/finance/data-hub', [App\Http\Controllers\FinanceDataHubController::class, 'index'])->name('finance.data-hub');
    Route::post('/finance/data-hub/auto-sync-now', [App\Http\Controllers\FinanceDataHubController::class, 'autoSyncNow'])->name('finance.data-hub.auto-sync-now');
    Route::get('/finance/data-hub/auto-sync-status', [App\Http\Controllers\FinanceDataHubController::class, 'autoSyncStatus'])->name('finance.data-hub.auto-sync-status');

    // จ่ายตรง กรมบัญชีกลาง (พร้อมใช้งาน)
    Route::prefix('finance/data-hub/cgd-claim')->name('finance.cgd.')->group(function () {
        Route::get('/', [App\Http\Controllers\FinanceCgdClaimController::class, 'index'])->name('dashboard');
        Route::get('/import', [App\Http\Controllers\FinanceCgdClaimController::class, 'importForm'])->name('import');
        Route::post('/import', [App\Http\Controllers\FinanceCgdClaimController::class, 'import'])->name('import.store');
        Route::post('/appeal-cases/mark-submitted', [App\Http\Controllers\FinanceCgdClaimController::class, 'markAppealSubmitted'])->name('appeal-cases.mark-submitted');
        Route::post('/nhso/start', [App\Http\Controllers\FinanceCgdClaimController::class, 'nhsoStart'])->name('nhso.start');
        Route::post('/nhso/otp', [App\Http\Controllers\FinanceCgdClaimController::class, 'nhsoOtp'])->name('nhso.otp');
        Route::post('/nhso/download', [App\Http\Controllers\FinanceCgdClaimController::class, 'nhsoDownload'])->name('nhso.download');
        Route::post('/nhso/scan', [App\Http\Controllers\FinanceCgdClaimController::class, 'nhsoScan'])->name('nhso.scan');
        Route::post('/nhso/clear', [App\Http\Controllers\FinanceCgdClaimController::class, 'nhsoClearSession'])->name('nhso.clear');
        Route::post('/reconcile-all', [App\Http\Controllers\FinanceCgdClaimController::class, 'reconcileAll'])->name('reconcile-all');
        Route::get('/reconcile-all', fn () => redirect()->route('finance.cgd.dashboard'))->name('reconcile-all.get');
        Route::get('/precheck', [App\Http\Controllers\FinanceCgdCDenyPrecheckController::class, 'index'])->name('precheck');
        Route::get('/compare', [App\Http\Controllers\FinanceCgdClaimController::class, 'compareIndex'])->name('compare');
        Route::post('/compare/reconcile', [App\Http\Controllers\FinanceCgdClaimController::class, 'reconcileCompare'])->name('compare.reconcile');
        Route::get('/compare/export', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportSummaryExcel'])->name('compare.export');
        Route::get('/compare/export-pdf', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportSummaryPdf'])->name('compare.export-pdf');
        Route::get('/compare/export-pair-pdf', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportPairwisePdf'])->name('compare.export-pair-pdf');
        Route::get('/summary', [App\Http\Controllers\FinanceCgdClaimController::class, 'showSummary'])->name('summary');
        Route::get('/summary/export', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportSummaryExcel'])->name('summary.export');
        Route::get('/summary/export-pdf', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportSummaryPdf'])->name('summary.export-pdf');
        Route::get('/stm', [App\Http\Controllers\FinanceStmImportController::class, 'index'])->name('stm.index');
        Route::post('/stm', [App\Http\Controllers\FinanceStmImportController::class, 'store'])->name('stm.store');
        Route::post('/stm/auto-fetch', [App\Http\Controllers\FinanceStmImportController::class, 'autoFetch'])->name('stm.auto-fetch');
        Route::get('/stm/{stm}/compare', [App\Http\Controllers\FinanceCgdClaimController::class, 'showStmCompare'])->name('stm.compare');
        Route::post('/stm/{stm}/reconcile', [App\Http\Controllers\FinanceCgdClaimController::class, 'reconcileStm'])->name('stm.reconcile');
        Route::get('/stm/{stm}/compare/export', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportStmCompareExcel'])->name('stm.compare.export');
        Route::get('/stm/{stm}/compare/export-pdf', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportStmComparePdf'])->name('stm.compare.export-pdf');
        Route::get('/stm/{stm}', [App\Http\Controllers\FinanceStmImportController::class, 'show'])->name('stm.show');
        Route::delete('/stm/{stm}', [App\Http\Controllers\FinanceStmImportController::class, 'destroy'])->name('stm.destroy');
        Route::get('/{batch}', [App\Http\Controllers\FinanceCgdClaimController::class, 'show'])->name('show')->whereNumber('batch');
        Route::post('/{batch}/reconcile', [App\Http\Controllers\FinanceCgdClaimController::class, 'reconcile'])->name('reconcile')->whereNumber('batch');
        Route::delete('/{batch}', [App\Http\Controllers\FinanceCgdClaimController::class, 'destroy'])->name('destroy')->whereNumber('batch');
        Route::get('/{batch}/export', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportExcel'])->name('export')->whereNumber('batch');
        Route::get('/{batch}/export-pdf', [App\Http\Controllers\FinanceCgdClaimController::class, 'exportPdf'])->name('export-pdf')->whereNumber('batch');
    });

    // อปท. (LGO) — REP-first ไม่มี STM
    Route::prefix('finance/data-hub/lgo')->name('finance.lgo.')->group(function () {
        Route::get('/', [App\Http\Controllers\FinanceLgoClaimController::class, 'index'])->name('dashboard');
        Route::get('/import', [App\Http\Controllers\FinanceLgoClaimController::class, 'importForm'])->name('import');
        Route::post('/import', [App\Http\Controllers\FinanceLgoClaimController::class, 'import'])->name('import.store');
        Route::post('/appeal-cases/mark-submitted', [App\Http\Controllers\FinanceLgoClaimController::class, 'markAppealSubmitted'])->name('appeal-cases.mark-submitted');
        Route::post('/nhso/start', [App\Http\Controllers\FinanceLgoClaimController::class, 'nhsoStart'])->name('nhso.start');
        Route::post('/nhso/otp', [App\Http\Controllers\FinanceLgoClaimController::class, 'nhsoOtp'])->name('nhso.otp');
        Route::post('/nhso/download', [App\Http\Controllers\FinanceLgoClaimController::class, 'nhsoDownload'])->name('nhso.download');
        Route::post('/nhso/scan', [App\Http\Controllers\FinanceLgoClaimController::class, 'nhsoScan'])->name('nhso.scan');
        Route::post('/nhso/clear', [App\Http\Controllers\FinanceLgoClaimController::class, 'nhsoClearSession'])->name('nhso.clear');
        Route::post('/reconcile-all', [App\Http\Controllers\FinanceLgoClaimController::class, 'reconcileAll'])->name('reconcile-all');
        Route::get('/reconcile-all', fn () => redirect()->route('finance.lgo.dashboard'))->name('reconcile-all.get');
        Route::get('/summary', [App\Http\Controllers\FinanceLgoClaimController::class, 'showSummary'])->name('summary');
        Route::get('/summary/export', [App\Http\Controllers\FinanceLgoClaimController::class, 'exportSummaryExcel'])->name('summary.export');
        Route::get('/summary/export-pdf', [App\Http\Controllers\FinanceLgoClaimController::class, 'exportSummaryPdf'])->name('summary.export-pdf');
        Route::get('/compare', [App\Http\Controllers\FinanceLgoClaimController::class, 'showCompare'])->name('compare');
        Route::get('/{batch}', [App\Http\Controllers\FinanceLgoClaimController::class, 'show'])->name('show')->whereNumber('batch');
        Route::post('/{batch}/reconcile', [App\Http\Controllers\FinanceLgoClaimController::class, 'reconcile'])->name('reconcile')->whereNumber('batch');
        Route::delete('/{batch}', [App\Http\Controllers\FinanceLgoClaimController::class, 'destroy'])->name('destroy')->whereNumber('batch');
        Route::get('/{batch}/export', [App\Http\Controllers\FinanceLgoClaimController::class, 'exportExcel'])->name('export')->whereNumber('batch');
        Route::get('/{batch}/export-pdf', [App\Http\Controllers\FinanceLgoClaimController::class, 'exportPdf'])->name('export-pdf')->whereNumber('batch');
        Route::get('/smt', fn () => redirect()->route('finance.smt.index', ['budget_source' => 'lgo']))->name('smt');
    });

    // สปสช. SMT (Smart Money Transfer) — ข้อมูลการจ่ายเงินจริง อปท. / บัตรทอง / ไตวายเรื้อรัง
    Route::prefix('finance/data-hub/smt')->name('finance.smt.')->group(function () {
        Route::get('/', [App\Http\Controllers\Finance\FinanceNhsoSmtController::class, 'index'])->name('index');
        Route::post('/sync', [App\Http\Controllers\Finance\FinanceNhsoSmtController::class, 'sync'])->name('sync');
        Route::get('/export', [App\Http\Controllers\Finance\FinanceNhsoSmtController::class, 'exportExcel'])->name('export');
        Route::get('/detail', [App\Http\Controllers\Finance\FinanceNhsoSmtController::class, 'showDetail'])->name('detail');
        Route::get('/rep-cases', [App\Http\Controllers\Finance\FinanceNhsoSmtController::class, 'getRepCases'])->name('rep-cases');
    });

    // โมดูลย่อยเตรียมรองรับ — ประกันสังคม / บัตรทอง (นำเข้าแยกหน้า)
    foreach (['sso', 'uc'] as $scheme) {
        Route::prefix("finance/data-hub/{$scheme}")->name("finance.{$scheme}.")->group(function () use ($scheme) {
            Route::get('/', [App\Http\Controllers\FinanceDataHubSchemeController::class, 'dashboard'])
                ->defaults('scheme', $scheme)
                ->name('dashboard');
            Route::get('/import', [App\Http\Controllers\FinanceDataHubSchemeController::class, 'import'])
                ->defaults('scheme', $scheme)
                ->name('import');
        });
    }

    // redirect เส้นทางเดิม → Data Hub
    Route::redirect('/finance/cgd-claim', '/finance/data-hub/cgd-claim', 301);
    Route::redirect('/finance/cgd-claim/import', '/finance/data-hub/cgd-claim/import', 301);
    Route::post('/finance/cgd-claim/reconcile-all', [App\Http\Controllers\FinanceCgdClaimController::class, 'reconcileAll']);
    Route::match(['get', 'post'], '/finance/cgd-claim/{any}', function (string $any) {
        return redirect('/finance/data-hub/cgd-claim/'.$any, 301);
    })->where('any', '.*');

    // Pharmacy (เภสัชกรรม) — แจ้งเตือนการใช้ยา / คลังยา / RDU / รายงานยา
    Route::get('/pharmacy', [App\Http\Controllers\Pharmacy\PharmacyController::class, 'index'])->name('pharmacy.index');
    Route::get('/pharmacy/drug-alerts', [App\Http\Controllers\Pharmacy\PharmacyController::class, 'drugAlerts'])->name('pharmacy.drug-alerts');
    Route::post('/pharmacy/drug-alerts/send-telegram', [App\Http\Controllers\Pharmacy\PharmacyController::class, 'sendEgfrTelegramAlerts'])->name('pharmacy.drug-alerts.send-telegram');

    // วิเคราะห์ราคายา เกณฑ์ ว.111 และประมาณการรายได้
    Route::get('/pharmacy/pricing', [App\Http\Controllers\Pharmacy\PharmacyDrugPricingController::class, 'index'])->name('pharmacy.pricing.index');
    Route::get('/pharmacy/pricing/drug-detail', [App\Http\Controllers\Pharmacy\PharmacyDrugPricingController::class, 'drugDetail'])->name('pharmacy.pricing.drug-detail');
    Route::post('/pharmacy/pricing/tiers', [App\Http\Controllers\Pharmacy\PharmacyDrugPricingController::class, 'saveTiers'])->name('pharmacy.pricing.tiers.save');
    Route::post('/pharmacy/pricing/tiers/reset', [App\Http\Controllers\Pharmacy\PharmacyDrugPricingController::class, 'resetTiers'])->name('pharmacy.pricing.tiers.reset');
    Route::get('/pharmacy/pricing/export', [App\Http\Controllers\Pharmacy\PharmacyDrugPricingController::class, 'exportExcel'])->name('pharmacy.pricing.export');

    $registerPharmacyWarehouse = function (bool $drugOnly) {
        Route::get('/', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'index'])->name('index');
        Route::get('/stock', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'stock'])->name('stock');
        Route::get('/receive', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'receiveForm'])->name('receive');
        Route::post('/receive', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'receiveStore'])->name('receive.store');
        Route::get('/transfer', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'transferForm'])->name('transfer');
        Route::post('/transfer', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'transferStore'])->name('transfer.store');
        Route::get('/lots', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'lots'])->name('lots');
        Route::get('/lots/{lot}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'lotShow'])->name('lots.show');
        Route::get('/movements', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'movements'])->name('movements');
        Route::get('/drugs/search', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'searchDrugs'])->name('drugs.search');
        Route::post('/sync-dispense', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'syncDispense'])->name('sync-dispense');
        Route::patch('/balances/{balance}/threshold', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'updateThreshold'])->name('balances.threshold');

        Route::get('/settings/template', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'downloadStockTemplate'])->name('settings.stock-template');
        Route::post('/settings/import-preview', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'previewStockImport'])->name('settings.stock-import.preview');
        Route::post('/settings/import-commit', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'commitStockImport'])->name('settings.stock-import.commit');
        Route::post('/settings/packaging', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'storePackagingType'])->name('settings.packaging-types.store');
        Route::match(['put', 'patch'], '/settings/packaging/{type}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'updatePackagingType'])->name('settings.packaging-types.update');
        Route::delete('/settings/packaging/{type}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'destroyPackagingType'])->name('settings.packaging-types.destroy');
        Route::post('/settings/locations', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'storeLocation'])->name('settings.locations.store');
        Route::match(['put', 'patch'], '/settings/locations/{location}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'updateLocation'])->name('settings.locations.update');
        Route::delete('/settings/locations/{location}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'destroyLocation'])->name('settings.locations.destroy');
        Route::post('/settings/upsert', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'upsertSetting'])->name('settings.upsert');

        Route::match(['put', 'patch'], '/lots/{lot}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'lotUpdate'])->name('lots.update');
        Route::delete('/lots/{lot}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'lotDestroy'])->name('lots.destroy');
        Route::post('/lots/{lot}/qr', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'lotRegenerateQr'])->name('lots.qr');
        Route::get('/drugs/{icode}/units', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'itemUnits'])->name('drugs.units');
        Route::post('/manual-dispense', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'manualDispense'])->name('manual-dispense');
        Route::match(['put', 'patch'], '/balances/{balance}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'updateBalance'])->name('balances.update');
        Route::delete('/balances/{balance}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'destroyBalance'])->name('balances.destroy');
        Route::post('/reconcile-stock', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'reconcileStock'])->name('reconcile-stock');

        Route::get('/scan', [App\Http\Controllers\Pharmacy\PharmacyBarcodeController::class, 'index'])->name('scan');
        Route::post('/scan/resolve', [App\Http\Controllers\Pharmacy\PharmacyBarcodeController::class, 'resolve'])->name('scan.resolve');

        Route::get('/stock-card', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'stockCard'])->name('stock-card');
        Route::patch('/stock-card/movements/{movement}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'updateStockCardMovement'])->name('stock-card.movements.update');
        Route::delete('/stock-card/movements/{movement}', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'destroyStockCardMovement'])->name('stock-card.movements.destroy');
        Route::post('/stock-card/logs/{log}/restore', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'restoreStockCardMovementLog'])->name('stock-card.logs.restore');
        Route::get('/labels', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'batchLabels'])->name('labels');

        Route::get('/sync-dispense/history', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'dispenseSyncHistory'])->name('sync-dispense.history');
        Route::post('/sync-dispense/retry', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'retryDispenseSync'])->name('sync-dispense.retry');
        Route::post('/sync-dispense/preview', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'previewDispense'])->name('sync-dispense.preview');
        Route::post('/sync-dispense/commit', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'commitDispense'])->name('sync-dispense.commit');
        Route::post('/pending-dispense/fulfill-ready', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'fulfillReadyPendingDispense'])->name('pending-dispense.fulfill-ready');
        Route::post('/pending-dispense/{id}/fulfill', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'fulfillPendingDispense'])->name('pending-dispense.fulfill');
        Route::post('/pending-dispense/{id}/cancel', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'cancelPendingDispense'])->name('pending-dispense.cancel');
        Route::post('/sync-dispense/{id}/rollback', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'rollbackDispense'])->name('sync-dispense.rollback');
        Route::post('/sync-dispense/rollback-all', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'rollbackAllDispense'])->name('sync-dispense.rollback-all');
        Route::get('/reports/stock-summary', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'stockSummaryReport'])->name('reports.stock-summary');
        Route::get('/reports/stock-summary/export', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'exportStockSummaryReport'])->name('reports.stock-summary.export');

        Route::get('/settings', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'settings'])->name('settings');
        Route::post('/settings/batch', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'saveBatchSettings'])->name('settings.values.batch');
        Route::post('/settings/batch-save', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'saveBatchSettings'])->name('settings.batch');
        Route::post('/settings/test-telegram', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'testTelegramAlert'])->name('settings.test-telegram');
        Route::get('/items', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'items'])->name('items');
        Route::post('/items/import', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'importItems'])->name('items.import');
        Route::match(['put', 'patch'], '/items/{item}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'updateItem'])->name('items.update');
        Route::post('/items/{item}/units', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'storeUnit'])->name('items.units.store');
        Route::match(['put', 'patch'], '/items/units/{unit}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'updateUnit'])->name('items.units.update');
        Route::delete('/items/units/{unit}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'destroyUnit'])->name('items.units.destroy');
        Route::post('/items/{item}/barcodes', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'storeBarcode'])->name('items.barcodes.store');
        Route::delete('/items/barcodes/{barcode}', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'destroyBarcode'])->name('items.barcodes.destroy');

        Route::get('/counts', [App\Http\Controllers\Pharmacy\PharmacyInventoryAdminController::class, 'counts'])->name('counts');
        Route::post('/counts', [App\Http\Controllers\Pharmacy\PharmacyStockCountController::class, 'store'])->name('counts.store');
        Route::get('/counts/{count}', [App\Http\Controllers\Pharmacy\PharmacyStockCountController::class, 'show'])->name('counts.show');
        Route::post('/counts/{count}/complete', [App\Http\Controllers\Pharmacy\PharmacyStockCountController::class, 'complete'])->name('counts.complete');

        Route::get('/drug-out/stock-info', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'drugOutStockInfo'])->name('drug-out.stock-info');
        Route::get('/drug-out', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'drugOut'])->name('drug-out');
        Route::get('/supply-out', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'drugOut'])->name('supply-out');
        Route::post('/drug-out/issue', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'drugOutIssue'])->name('drug-out.issue');
        Route::post('/drug-out/return', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'drugOutReturn'])->name('drug-out.return');

        if ($drugOnly) {
            Route::get('/analytics', [App\Http\Controllers\Pharmacy\PharmacyInventoryController::class, 'analytics'])->name('analytics');
        }
    };

    Route::prefix('pharmacy/inventory')->name('pharmacy.inventory.')->group(function () use ($registerPharmacyWarehouse) {
        $registerPharmacyWarehouse(true);
    });

    Route::prefix('pharmacy/supplies')->name('pharmacy.supplies.')->group(function () use ($registerPharmacyWarehouse) {
        $registerPharmacyWarehouse(false);
    });

    // RDU Reports (Rational Drug Use) — under Pharmacy channel
    Route::get('/rdu', [App\Http\Controllers\RduReportController::class, 'index'])->name('rdu.index');
    Route::get('/rdu/cases', [App\Http\Controllers\RduReportController::class, 'cases'])->name('rdu.cases');
    Route::get('/rdu/export', [App\Http\Controllers\RduReportController::class, 'export'])->name('rdu.export');
    Route::post('/rdu/audits', [App\Http\Controllers\RduReportController::class, 'storeAudit'])->name('rdu.audits.store');
    Route::get('/rdu/drugs', [App\Http\Controllers\RduReportController::class, 'drugs'])->name('rdu.drugs');
    Route::get('/rdu/drugs/antibiotics', [App\Http\Controllers\RduReportController::class, 'antibiotics'])->name('rdu.drugs.antibiotics');
    Route::get('/rdu/drugs/by-department', [App\Http\Controllers\RduReportController::class, 'drugsByDepartment'])->name('rdu.drugs.by-department');
    Route::get('/rdu/drugs/export', [App\Http\Controllers\RduReportController::class, 'exportDrugs'])->name('rdu.drugs.export');

    // Drug Usage Reports (รายงานยาและการใช้ยา) — under Pharmacy channel
    Route::get('/drug-usage', [App\Http\Controllers\DrugUsageController::class, 'index'])->name('drug-usage.index');
    Route::get('/drug-usage/report', [App\Http\Controllers\DrugUsageController::class, 'report'])->name('drug-usage.report');
    Route::get('/drug-usage/export', [App\Http\Controllers\DrugUsageController::class, 'export'])->name('drug-usage.export');
    Route::get('/drug-usage/export-pdf', [App\Http\Controllers\DrugUsageController::class, 'exportPdf'])->name('drug-usage.export-pdf');

    // IM - IT Management (งานสารสนเทศ HAIT) ภายใต้ศูนย์พัฒนาคุณภาพ
    Route::prefix('im')->name('im.')->group(function () {
        Route::get('/', [App\Http\Controllers\Im\ImHubController::class, 'index'])->name('index');
        Route::get('/manual', [App\Http\Controllers\Im\ImHubController::class, 'manual'])->name('manual');

        // หมวด 1: Master Plan & Strategy
        Route::get('/master-plan', [App\Http\Controllers\Im\MasterPlanController::class, 'index'])->name('master-plan');
        Route::post('/master-plan/plans', [App\Http\Controllers\Im\MasterPlanController::class, 'storePlan'])->name('master-plan.plans.store');
        Route::put('/master-plan/plans/{plan}', [App\Http\Controllers\Im\MasterPlanController::class, 'updatePlan'])->name('master-plan.plans.update');
        Route::delete('/master-plan/plans/{plan}', [App\Http\Controllers\Im\MasterPlanController::class, 'destroyPlan'])->name('master-plan.plans.destroy');
        Route::post('/master-plan/plans/{plan}/attachments', [App\Http\Controllers\Im\MasterPlanController::class, 'storePlanAttachments'])->name('master-plan.plans.attachments.store');
        Route::post('/master-plan/mappings', [App\Http\Controllers\Im\MasterPlanController::class, 'storeMapping'])->name('master-plan.mappings.store');
        Route::put('/master-plan/mappings/{mapping}', [App\Http\Controllers\Im\MasterPlanController::class, 'updateMapping'])->name('master-plan.mappings.update');
        Route::delete('/master-plan/mappings/{mapping}', [App\Http\Controllers\Im\MasterPlanController::class, 'destroyMapping'])->name('master-plan.mappings.destroy');
        Route::post('/master-plan/actions', [App\Http\Controllers\Im\MasterPlanController::class, 'storeAction'])->name('master-plan.actions.store');
        Route::put('/master-plan/actions/{action}', [App\Http\Controllers\Im\MasterPlanController::class, 'updateAction'])->name('master-plan.actions.update');
        Route::delete('/master-plan/actions/{action}', [App\Http\Controllers\Im\MasterPlanController::class, 'destroyAction'])->name('master-plan.actions.destroy');
        Route::post('/master-plan/actions/{action}/attachments', [App\Http\Controllers\Im\MasterPlanController::class, 'storeActionAttachments'])->name('master-plan.actions.attachments.store');
        Route::delete('/master-plan/attachments/{attachment}', [App\Http\Controllers\Im\MasterPlanController::class, 'destroyAttachment'])->name('master-plan.attachments.destroy');

        // หมวด 2: Risk Management
        Route::get('/risk', [App\Http\Controllers\Im\RiskController::class, 'index'])->name('risk');
        Route::post('/risk', [App\Http\Controllers\Im\RiskController::class, 'store'])->name('risk.store');
        Route::put('/risk/{risk}', [App\Http\Controllers\Im\RiskController::class, 'update'])->name('risk.update');
        Route::delete('/risk/{risk}', [App\Http\Controllers\Im\RiskController::class, 'destroy'])->name('risk.destroy');

        // หมวด 3: Security, PDPA & BCP
        Route::get('/security', [App\Http\Controllers\Im\SecurityController::class, 'index'])->name('security');
        Route::post('/security/policies', [App\Http\Controllers\Im\SecurityController::class, 'storePolicy'])->name('security.policies.store');
        Route::post('/security/policies/{policy}', [App\Http\Controllers\Im\SecurityController::class, 'updatePolicy'])->name('security.policies.update');
        Route::delete('/security/policies/{policy}', [App\Http\Controllers\Im\SecurityController::class, 'destroyPolicy'])->name('security.policies.destroy');
        Route::post('/security/awareness', [App\Http\Controllers\Im\SecurityController::class, 'storeAwareness'])->name('security.awareness.store');
        Route::delete('/security/awareness/{record}', [App\Http\Controllers\Im\SecurityController::class, 'destroyAwareness'])->name('security.awareness.destroy');
        Route::post('/security/drills', [App\Http\Controllers\Im\SecurityController::class, 'storeDrill'])->name('security.drills.store');
        Route::delete('/security/drills/{drill}', [App\Http\Controllers\Im\SecurityController::class, 'destroyDrill'])->name('security.drills.destroy');
        Route::post('/security/backups', [App\Http\Controllers\Im\SecurityController::class, 'storeBackup'])->name('security.backups.store');
        Route::delete('/security/backups/{backup}', [App\Http\Controllers\Im\SecurityController::class, 'destroyBackup'])->name('security.backups.destroy');

        // หมวด 4: Service Desk & Incident
        Route::get('/service-desk', [App\Http\Controllers\Im\ServiceDeskController::class, 'index'])->name('service-desk');
        Route::post('/service-desk/tickets', [App\Http\Controllers\Im\ServiceDeskController::class, 'storeTicket'])->name('service-desk.tickets.store');
        Route::put('/service-desk/tickets/{ticket}', [App\Http\Controllers\Im\ServiceDeskController::class, 'updateTicket'])->name('service-desk.tickets.update');
        Route::delete('/service-desk/tickets/{ticket}', [App\Http\Controllers\Im\ServiceDeskController::class, 'destroyTicket'])->name('service-desk.tickets.destroy');
        Route::post('/service-desk/incidents', [App\Http\Controllers\Im\ServiceDeskController::class, 'storeIncident'])->name('service-desk.incidents.store');
        Route::put('/service-desk/incidents/{incident}', [App\Http\Controllers\Im\ServiceDeskController::class, 'updateIncident'])->name('service-desk.incidents.update');
        Route::delete('/service-desk/incidents/{incident}', [App\Http\Controllers\Im\ServiceDeskController::class, 'destroyIncident'])->name('service-desk.incidents.destroy');
        Route::post('/service-desk/timesheets', [App\Http\Controllers\Im\ServiceDeskController::class, 'storeTimesheet'])->name('service-desk.timesheets.store');
        Route::post('/service-desk/timesheets/sync-google', [App\Http\Controllers\Im\ServiceDeskController::class, 'syncTimesheets'])->name('service-desk.timesheets.sync-google');
        Route::delete('/service-desk/timesheets/{timesheet}', [App\Http\Controllers\Im\ServiceDeskController::class, 'destroyTimesheet'])->name('service-desk.timesheets.destroy');

        // หมวด 4: ประเมินเจ้าหน้าที่ IT (ภายใต้ Service Desk)
        Route::get('/service-desk/evaluation', [App\Http\Controllers\Im\StaffEvaluationController::class, 'index'])->name('service-desk.evaluation');
        Route::get('/service-desk/evaluation/cycles/export-pdf', [App\Http\Controllers\Im\StaffEvaluationController::class, 'exportCyclePdf'])->name('service-desk.evaluation.cycles.export-pdf');
        Route::get('/service-desk/evaluation/{evaluation}/export-pdf', [App\Http\Controllers\Im\StaffEvaluationController::class, 'exportEvaluationPdf'])->name('service-desk.evaluation.export-pdf');
        Route::post('/service-desk/evaluation/topics', [App\Http\Controllers\Im\StaffEvaluationController::class, 'storeTopic'])->name('service-desk.evaluation.topics.store');
        Route::put('/service-desk/evaluation/topics/{topic}', [App\Http\Controllers\Im\StaffEvaluationController::class, 'updateTopic'])->name('service-desk.evaluation.topics.update');
        Route::delete('/service-desk/evaluation/topics/{topic}', [App\Http\Controllers\Im\StaffEvaluationController::class, 'destroyTopic'])->name('service-desk.evaluation.topics.destroy');
        Route::post('/service-desk/evaluation', [App\Http\Controllers\Im\StaffEvaluationController::class, 'storeEvaluation'])->name('service-desk.evaluation.store');
        Route::delete('/service-desk/evaluation/{evaluation}', [App\Http\Controllers\Im\StaffEvaluationController::class, 'destroyEvaluation'])->name('service-desk.evaluation.destroy');

        // หมวด 5: Medical Record Quality Control
        Route::get('/medical-record', [App\Http\Controllers\Im\MedicalRecordController::class, 'index'])->name('medical-record');
        Route::post('/medical-record', [App\Http\Controllers\Im\MedicalRecordController::class, 'store'])->name('medical-record.store');
        Route::put('/medical-record/{audit}', [App\Http\Controllers\Im\MedicalRecordController::class, 'update'])->name('medical-record.update');
        Route::delete('/medical-record/{audit}', [App\Http\Controllers\Im\MedicalRecordController::class, 'destroy'])->name('medical-record.destroy');

        // หมวด 6: Software Development QA
        Route::get('/software-qa', [App\Http\Controllers\Im\SoftwareQaController::class, 'index'])->name('software-qa');
        Route::post('/software-qa/documents', [App\Http\Controllers\Im\SoftwareQaController::class, 'storeDocument'])->name('software-qa.documents.store');
        Route::delete('/software-qa/documents/{document}', [App\Http\Controllers\Im\SoftwareQaController::class, 'destroyDocument'])->name('software-qa.documents.destroy');
        Route::post('/software-qa/reviews', [App\Http\Controllers\Im\SoftwareQaController::class, 'storeReview'])->name('software-qa.reviews.store');
        Route::delete('/software-qa/reviews/{review}', [App\Http\Controllers\Im\SoftwareQaController::class, 'destroyReview'])->name('software-qa.reviews.destroy');

        // หมวด 7: IT Resource, Competency & Change
        Route::get('/resource', [App\Http\Controllers\Im\ResourceController::class, 'index'])->name('resource');
        Route::get('/resource/computers-pdf', [App\Http\Controllers\Im\ResourceController::class, 'exportComputersPdf'])->name('resource.computers-pdf');
        Route::post('/resource/assets', [App\Http\Controllers\Im\ResourceController::class, 'storeAsset'])->name('resource.assets.store');
        Route::put('/resource/assets/{asset}', [App\Http\Controllers\Im\ResourceController::class, 'updateAsset'])->name('resource.assets.update');
        Route::delete('/resource/assets/{asset}', [App\Http\Controllers\Im\ResourceController::class, 'destroyAsset'])->name('resource.assets.destroy');
        Route::post('/resource/assets/{asset}/repairs', [App\Http\Controllers\Im\ResourceController::class, 'storeRepair'])->name('resource.assets.repairs.store');
        Route::put('/resource/assets/{asset}/repairs/{repair}/complete', [App\Http\Controllers\Im\ResourceController::class, 'completeRepair'])->name('resource.assets.repairs.complete');
        Route::post('/resource/assets/{asset}/disposals', [App\Http\Controllers\Im\ResourceController::class, 'storeDisposal'])->name('resource.assets.disposals.store');
        Route::post('/resource/competencies', [App\Http\Controllers\Im\ResourceController::class, 'storeCompetency'])->name('resource.competencies.store');
        Route::put('/resource/competencies/{competency}', [App\Http\Controllers\Im\ResourceController::class, 'updateCompetency'])->name('resource.competencies.update');
        Route::delete('/resource/competencies/{competency}', [App\Http\Controllers\Im\ResourceController::class, 'destroyCompetency'])->name('resource.competencies.destroy');
        Route::post('/resource/changes', [App\Http\Controllers\Im\ResourceController::class, 'storeChange'])->name('resource.changes.store');
        Route::put('/resource/changes/{change}/status', [App\Http\Controllers\Im\ResourceController::class, 'updateChangeStatus'])->name('resource.changes.status');
        Route::delete('/resource/changes/{change}', [App\Http\Controllers\Im\ResourceController::class, 'destroyChange'])->name('resource.changes.destroy');
        Route::get('/resource/assets/{asset}/live', [App\Http\Controllers\Im\ResourceController::class, 'liveStatus'])->name('resource.assets.live');
        Route::post('/resource/assets/{asset}/report-threat-ticket', [App\Http\Controllers\Im\ResourceController::class, 'reportThreatTicket'])->name('resource.assets.report-threat-ticket');
    });

    // Quality Assurance System (ระบบติดตามการทบทวน)
    Route::prefix('quality-assurance')->name('quality-assurance.')->group(function () {
        Route::get('/', [App\Http\Controllers\QualityAssuranceController::class, 'index'])->name('index');
        
        // Reviews
        Route::post('/reviews', [App\Http\Controllers\QualityAssuranceController::class, 'storeReview'])->name('reviews.store');
        Route::put('/reviews/{review}', [App\Http\Controllers\QualityAssuranceController::class, 'updateReview'])->name('reviews.update');
        Route::delete('/reviews/{review}', [App\Http\Controllers\QualityAssuranceController::class, 'destroyReview'])->name('reviews.destroy');

        // Audits
        Route::post('/audits', [App\Http\Controllers\QualityAssuranceController::class, 'storeAudit'])->name('audits.store');
        Route::put('/audits/{audit}', [App\Http\Controllers\QualityAssuranceController::class, 'updateAudit'])->name('audits.update');
        Route::delete('/audits/{audit}', [App\Http\Controllers\QualityAssuranceController::class, 'destroyAudit'])->name('audits.destroy');

        // Improvements
        Route::post('/improvements', [App\Http\Controllers\QualityAssuranceController::class, 'storeImprovement'])->name('improvements.store');
        Route::put('/improvements/{improvement}', [App\Http\Controllers\QualityAssuranceController::class, 'updateImprovement'])->name('improvements.update');
        Route::delete('/improvements/{improvement}', [App\Http\Controllers\QualityAssuranceController::class, 'destroyImprovement'])->name('improvements.destroy');
    });

    // ENV System
    Route::prefix('env')->name('env.')->group(function () {
        Route::get('/', [App\Http\Controllers\EnvController::class, 'index'])->name('index');
        
        // Assets
        Route::get('/assets', [App\Http\Controllers\EnvAssetController::class, 'index'])->name('assets.index');
        Route::get('/assets/risk', [App\Http\Controllers\EnvAssetController::class, 'risk'])->name('assets.risk');
        Route::get('/assets/risk/pdf', [App\Http\Controllers\EnvAssetController::class, 'riskPdf'])->name('assets.risk-pdf');
        Route::get('/assets/inspection', [App\Http\Controllers\EnvAssetController::class, 'inspection'])->name('assets.inspection');
        Route::get('/assets/inspection/cycles', [App\Http\Controllers\EnvAssetInspectionController::class, 'cyclesIndex'])->name('assets.inspection.cycles');
        Route::post('/assets/inspection/cycles', [App\Http\Controllers\EnvAssetInspectionController::class, 'storeCycle'])->name('assets.inspection.cycles.store');
        Route::get('/assets/inspection/cycles/{cycle}', [App\Http\Controllers\EnvAssetInspectionController::class, 'showCycle'])->name('assets.inspection.cycles.show');
        Route::put('/assets/inspection/cycles/{cycle}', [App\Http\Controllers\EnvAssetInspectionController::class, 'updateCycle'])->name('assets.inspection.cycles.update');
        Route::post('/assets/inspection/cycles/{cycle}/cancel', [App\Http\Controllers\EnvAssetInspectionController::class, 'cancelCycle'])->name('assets.inspection.cycles.cancel');
        Route::post('/assets/inspection/cycles/{cycle}/items', [App\Http\Controllers\EnvAssetInspectionController::class, 'storeItems'])->name('assets.inspection.cycles.items.store');
        Route::put('/assets/inspection/cycles/{cycle}/dates', [App\Http\Controllers\EnvAssetInspectionController::class, 'updateDates'])->name('assets.inspection.cycles.dates');
        Route::post('/assets/inspection/cycles/{cycle}/cancel-date', [App\Http\Controllers\EnvAssetInspectionController::class, 'cancelByDate'])->name('assets.inspection.cycles.cancel-date');
        Route::put('/assets/inspection/cycles/{cycle}/items/{item}', [App\Http\Controllers\EnvAssetInspectionController::class, 'updateItem'])->name('assets.inspection.cycles.items.update');
        Route::delete('/assets/inspection/cycles/{cycle}/items/{item}', [App\Http\Controllers\EnvAssetInspectionController::class, 'destroyItem'])->name('assets.inspection.cycles.items.destroy');
        Route::post('/assets/inspection/cycles/{cycle}/complete', [App\Http\Controllers\EnvAssetInspectionController::class, 'completeCycle'])->name('assets.inspection.cycles.complete');
        Route::get('/assets/inspection/cycles/{cycle}/prepare-pdf', [App\Http\Controllers\EnvAssetInspectionController::class, 'preparePdf'])->name('assets.inspection.cycles.prepare-pdf');
        Route::get('/assets/inspection/cycles/{cycle}/result-pdf', [App\Http\Controllers\EnvAssetInspectionController::class, 'resultPdf'])->name('assets.inspection.cycles.result-pdf');
        Route::get('/assets/report', [App\Http\Controllers\EnvAssetController::class, 'report'])->name('assets.report');
        Route::get('/assets/report/pdf', [App\Http\Controllers\EnvAssetController::class, 'reportPdf'])->name('assets.report-pdf');
        Route::post('/assets', [App\Http\Controllers\EnvAssetController::class, 'store'])->name('assets.store');
        Route::put('/assets/{asset}', [App\Http\Controllers\EnvAssetController::class, 'update'])->name('assets.update');
        Route::post('/assets/{asset}/change-status', [App\Http\Controllers\EnvAssetController::class, 'changeStatus'])->name('assets.change-status');
        Route::delete('/assets/{asset}', [App\Http\Controllers\EnvAssetController::class, 'destroy'])->name('assets.destroy');

        // PM Tracking
        Route::get('/pm', [App\Http\Controllers\EnvPmController::class, 'index'])->name('pm.index');
        Route::post('/pm', [App\Http\Controllers\EnvPmController::class, 'store'])->name('pm.store');
        Route::post('/pm/settings', [App\Http\Controllers\EnvPmController::class, 'updateSettings'])->name('pm.settings');
        Route::post('/pm/generate', [App\Http\Controllers\EnvPmController::class, 'generate'])->name('pm.generate');
        Route::get('/pm/calendar', [App\Http\Controllers\EnvPmController::class, 'calendar'])->name('pm.calendar');
        Route::get('/pm/standards', [App\Http\Controllers\EnvPmStandardController::class, 'index'])->name('pm.standards.index');
        Route::post('/pm/standards', [App\Http\Controllers\EnvPmStandardController::class, 'store'])->name('pm.standards.store');
        Route::put('/pm/standards/{standard}', [App\Http\Controllers\EnvPmStandardController::class, 'update'])->name('pm.standards.update');
        Route::delete('/pm/standards/{standard}', [App\Http\Controllers\EnvPmStandardController::class, 'destroy'])->name('pm.standards.destroy');
        Route::get('/pm/parts', [App\Http\Controllers\EnvPmSparePartController::class, 'index'])->name('pm.parts.index');
        Route::post('/pm/parts', [App\Http\Controllers\EnvPmSparePartController::class, 'store'])->name('pm.parts.store');
        Route::put('/pm/parts/{part}', [App\Http\Controllers\EnvPmSparePartController::class, 'update'])->name('pm.parts.update');
        Route::post('/pm/parts/{part}/receive', [App\Http\Controllers\EnvPmSparePartController::class, 'receive'])->name('pm.parts.receive');
        Route::post('/pm/parts/{part}/adjust', [App\Http\Controllers\EnvPmSparePartController::class, 'adjust'])->name('pm.parts.adjust');
        Route::delete('/pm/parts/{part}', [App\Http\Controllers\EnvPmSparePartController::class, 'destroy'])->name('pm.parts.destroy');
        Route::get('/pm/asset-options', [App\Http\Controllers\EnvPmWorkOrderController::class, 'assetOptions'])->name('pm.asset-options');
        Route::get('/pm/work-orders', [App\Http\Controllers\EnvPmWorkOrderController::class, 'index'])->name('pm.work-orders.index');
        Route::post('/pm/work-orders', [App\Http\Controllers\EnvPmWorkOrderController::class, 'store'])->name('pm.work-orders.store');
        Route::get('/pm/work-orders/{workOrder}', [App\Http\Controllers\EnvPmWorkOrderController::class, 'show'])->name('pm.work-orders.show');
        Route::post('/pm/work-orders/{workOrder}/assign', [App\Http\Controllers\EnvPmWorkOrderController::class, 'assign'])->name('pm.work-orders.assign');
        Route::post('/pm/work-orders/{workOrder}/start', [App\Http\Controllers\EnvPmWorkOrderController::class, 'start'])->name('pm.work-orders.start');
        Route::post('/pm/work-orders/{workOrder}/complete', [App\Http\Controllers\EnvPmWorkOrderController::class, 'complete'])->name('pm.work-orders.complete');
        Route::post('/pm/work-orders/{workOrder}/photos', [App\Http\Controllers\EnvPmWorkOrderController::class, 'photos'])->name('pm.work-orders.photos');
        Route::delete('/pm/work-orders/{workOrder}/photos/{photo}', [App\Http\Controllers\EnvPmWorkOrderController::class, 'destroyPhoto'])->name('pm.work-orders.photos.destroy');
        Route::post('/pm/work-orders/{workOrder}/cancel', [App\Http\Controllers\EnvPmWorkOrderController::class, 'cancel'])->name('pm.work-orders.cancel');
        Route::get('/pm/assets/{asset}', [App\Http\Controllers\EnvPmAssetPlanController::class, 'show'])->name('pm.assets.show');
        Route::put('/pm/assets/{asset}', [App\Http\Controllers\EnvPmAssetPlanController::class, 'update'])->name('pm.assets.update');
        Route::post('/pm/assets/{asset}/schedules', [App\Http\Controllers\EnvPmAssetPlanController::class, 'storeSchedule'])->name('pm.assets.schedules.store');
        Route::delete('/pm/assets/{asset}/schedules/{schedule}', [App\Http\Controllers\EnvPmAssetPlanController::class, 'destroySchedule'])->name('pm.assets.schedules.destroy');
        Route::post('/pm/assets/{asset}/meter', [App\Http\Controllers\EnvPmAssetPlanController::class, 'meter'])->name('pm.assets.meter');

        // Incidents
        Route::get('/incidents', [App\Http\Controllers\EnvIncidentController::class, 'index'])->name('incidents.index');
        Route::post('/incidents', [App\Http\Controllers\EnvIncidentController::class, 'store'])->name('incidents.store');
        Route::put('/incidents/{incident}', [App\Http\Controllers\EnvIncidentController::class, 'update'])->name('incidents.update');
        Route::delete('/incidents/{incident}', [App\Http\Controllers\EnvIncidentController::class, 'destroy'])->name('incidents.destroy');

        // Utilities / สาธารณูปโภค
        Route::get('/utilities', [App\Http\Controllers\EnvUtilityExpenseController::class, 'index'])->name('utilities.index');
        Route::get('/utilities/pdf', [App\Http\Controllers\EnvUtilityExpenseController::class, 'pdf'])->name('utilities.pdf');
        Route::get('/utilities/ac-pdf', [App\Http\Controllers\EnvUtilityExpenseController::class, 'acPdf'])->name('utilities.ac-pdf');
        Route::get('/utilities/category/{code}', [App\Http\Controllers\EnvUtilityExpenseController::class, 'category'])->name('utilities.category');
        Route::post('/utilities/entries', [App\Http\Controllers\EnvUtilityExpenseController::class, 'storeEntry'])->name('utilities.entries.store');
        Route::post('/utilities/ac-meters/batch', [App\Http\Controllers\EnvUtilityExpenseController::class, 'storeAcMeterBatch'])->name('utilities.ac-meters.batch');
        Route::delete('/utilities/entries/{entry}', [App\Http\Controllers\EnvUtilityExpenseController::class, 'destroyEntry'])->name('utilities.entries.destroy');
        Route::get('/utilities/sp3', [App\Http\Controllers\EnvUtilityExpenseController::class, 'sp3'])->name('utilities.sp3');
        Route::post('/utilities/sp3/unlock', [App\Http\Controllers\EnvUtilityExpenseController::class, 'unlockSp3'])->name('utilities.sp3.unlock');
        Route::post('/utilities/sp3/lock', [App\Http\Controllers\EnvUtilityExpenseController::class, 'lockSp3'])->name('utilities.sp3.lock');
        Route::get('/utilities/sp3/pdf', [App\Http\Controllers\EnvUtilityExpenseController::class, 'sp3Pdf'])->name('utilities.sp3.pdf');

        Route::get('/guide', [App\Http\Controllers\EnvController::class, 'guide'])->name('guide');

        Route::get('/electricity/pdf', [App\Http\Controllers\EnvElectricityController::class, 'pdf'])->name('electricity.pdf');
        Route::post('/electricity/batch', [App\Http\Controllers\EnvElectricityController::class, 'storeBatch'])->name('electricity.store-batch');
        Route::get('/electricity', [App\Http\Controllers\EnvElectricityController::class, 'index'])->name('electricity.index');

        Route::post('/utility/systems', [App\Http\Controllers\EnvUtilityController::class, 'storeSystem'])->name('utility.store-system');
        Route::post('/utility/checklists', [App\Http\Controllers\EnvUtilityController::class, 'storeChecklist'])->name('utility.store-checklist');
        Route::post('/utility/checks', [App\Http\Controllers\EnvUtilityController::class, 'storeCheck'])->name('utility.store-check');
        Route::get('/utility', [App\Http\Controllers\EnvUtilityController::class, 'index'])->name('utility.index');
    });

    // Knowledge Management (KM)
    Route::redirect('/km', '/km/dashboard');
    Route::prefix('km')->name('km.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Km\KmDashboardController::class, 'index'])->name('dashboard');
        
        // Knowledge Assets (Document Repository)
        Route::resource('assets', App\Http\Controllers\Km\KmAssetController::class);
        
        // E-Learning (Aliased to HRD System)
        Route::prefix('learn')->name('learn.')->group(function () {
            Route::get('/', [App\Http\Controllers\HrdController::class, 'index'])->name('index');
            Route::get('/dashboard', [App\Http\Controllers\HrdController::class, 'dashboard'])->name('dashboard');
            Route::get('/my-training', [App\Http\Controllers\HrdController::class, 'myTraining'])->name('my-training');
            Route::post('/external-records', [App\Http\Controllers\HrdController::class, 'storeExternalRecord'])->name('external-records.store');
            Route::get('/my-skills', [App\Http\Controllers\HrdController::class, 'mySkills'])->name('my-skills');
            Route::get('/hub', [App\Http\Controllers\HrdController::class, 'hub'])->name('hub');
            Route::get('/enrollments/{enrollment}/certificate', [App\Http\Controllers\HrdController::class, 'certificate'])->name('enrollments.certificate');

            Route::put('/external-records/{record}/review', [App\Http\Controllers\Hrd\HrdProgramController::class, 'reviewExternal'])->name('external-records.review');
            Route::get('/external-approvals', [App\Http\Controllers\Hrd\HrdProgramController::class, 'externalApprovals'])->name('external-approvals');
            Route::get('/compliance', [App\Http\Controllers\Hrd\HrdProgramController::class, 'compliance'])->name('compliance');
            Route::get('/reports', [App\Http\Controllers\Hrd\HrdProgramController::class, 'reports'])->name('reports');
            Route::get('/satisfaction-template', [App\Http\Controllers\Hrd\HrdProgramController::class, 'satisfactionTemplate'])->name('satisfaction-template');
            Route::put('/satisfaction-template', [App\Http\Controllers\Hrd\HrdProgramController::class, 'updateSatisfactionTemplate'])->name('satisfaction-template.update');

            Route::get('/assignments', [App\Http\Controllers\Hrd\HrdProgramController::class, 'assignments'])->name('assignments');
            Route::post('/assignments', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeAssignment'])->name('assignments.store');
            Route::delete('/assignments/{assignment}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'destroyAssignment'])->name('assignments.destroy');

            Route::get('/competencies', [App\Http\Controllers\Hrd\HrdProgramController::class, 'competencies'])->name('competencies');
            Route::post('/competencies', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeCompetency'])->name('competencies.store');
            Route::put('/competencies/{competency}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'updateCompetency'])->name('competencies.update');
            Route::delete('/competencies/{competency}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'destroyCompetency'])->name('competencies.destroy');
            Route::post('/position-competencies', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storePositionCompetency'])->name('position-competencies.store');
            Route::delete('/position-competencies/{link}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'destroyPositionCompetency'])->name('position-competencies.destroy');

            Route::get('/idp', [App\Http\Controllers\Hrd\HrdProgramController::class, 'idp'])->name('idp');
            Route::post('/idp', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeIdp'])->name('idp.store');
            Route::post('/idp/generate', [App\Http\Controllers\Hrd\HrdProgramController::class, 'generateIdp'])->name('idp.generate');
            Route::put('/idp/{idp}/complete', [App\Http\Controllers\Hrd\HrdProgramController::class, 'completeIdp'])->name('idp.complete');

            Route::get('/orientation', [App\Http\Controllers\Hrd\HrdProgramController::class, 'orientation'])->name('orientation');
            Route::post('/orientation/items', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeOrientationItem'])->name('orientation.items.store');
            Route::delete('/orientation/items/{item}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'destroyOrientationItem'])->name('orientation.items.destroy');
            Route::post('/orientation/checks', [App\Http\Controllers\Hrd\HrdProgramController::class, 'toggleOrientationCheck'])->name('orientation.checks');
            Route::post('/orientation/clearance', [App\Http\Controllers\Hrd\HrdProgramController::class, 'clearOrientation'])->name('orientation.clearance');

            Route::get('/plans', [App\Http\Controllers\Hrd\HrdProgramController::class, 'plans'])->name('plans');
            Route::post('/plans', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storePlan'])->name('plans.store');
            Route::delete('/plans/{plan}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'destroyPlan'])->name('plans.destroy');

            Route::get('/passport', [App\Http\Controllers\Hrd\HrdProgramController::class, 'passport'])->name('passport');
            Route::get('/tna', [App\Http\Controllers\Hrd\HrdProgramController::class, 'tna'])->name('tna');
            Route::post('/tna', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeTna'])->name('tna.store');
            Route::get('/behavior', [App\Http\Controllers\Hrd\HrdProgramController::class, 'behavior'])->name('behavior');
            Route::put('/behavior/{review}', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeBehavior'])->name('behavior.store');

            Route::get('/work-evaluations', [App\Http\Controllers\Hrd\HrdWorkEvaluationController::class, 'index'])->name('work-evaluations.index');
            Route::post('/work-evaluations', [App\Http\Controllers\Hrd\HrdWorkEvaluationController::class, 'store'])->name('work-evaluations.store');
            Route::delete('/work-evaluations/{evaluation}', [App\Http\Controllers\Hrd\HrdWorkEvaluationController::class, 'destroy'])->name('work-evaluations.destroy');
            Route::post('/work-evaluations/topics', [App\Http\Controllers\Hrd\HrdWorkEvaluationController::class, 'storeTopic'])->name('work-evaluations.topics.store');

            Route::get('/assessments', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'index'])->name('assessments.index');
            Route::get('/assessments/results', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'results'])->name('assessments.results');
            Route::get('/assessments/summary', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'summary'])->name('assessments.summary');
            Route::get('/assessments/builder', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'builder'])->name('assessments.builder');
            Route::get('/assessments/competency', [App\Http\Controllers\Hrd\HrdProgramController::class, 'assessments'])->name('assessments.competency');
            Route::post('/assessments', [App\Http\Controllers\Hrd\HrdProgramController::class, 'saveAssessment'])->name('assessments.store');
            Route::post('/assessments/forms', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'storeForm'])->name('assessments.forms.store');
            Route::put('/assessments/forms/{form}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'updateForm'])->name('assessments.forms.update');
            Route::delete('/assessments/forms/{form}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'destroyForm'])->name('assessments.forms.destroy');
            Route::post('/assessments/forms/{form}/sections', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'storeSection'])->name('assessments.sections.store');
            Route::put('/assessments/sections/{section}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'updateSection'])->name('assessments.sections.update');
            Route::delete('/assessments/sections/{section}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'destroySection'])->name('assessments.sections.destroy');
            Route::post('/assessments/sections/{section}/items', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'storeItem'])->name('assessments.items.store');
            Route::put('/assessments/items/{item}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'updateItem'])->name('assessments.items.update');
            Route::delete('/assessments/items/{item}', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'destroyItem'])->name('assessments.items.destroy');
            Route::get('/assessments/{form}/fill', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'fill'])->name('assessments.fill');
            Route::post('/assessments/{form}/submit', [App\Http\Controllers\Hrd\HrdAssessmentController::class, 'submit'])->name('assessments.submit');
            Route::put('/competency-suggestions/{suggestion}/review', [App\Http\Controllers\Hrd\HrdProgramController::class, 'reviewSuggestion'])->name('competency-suggestions.review');

            // Course Routes
            Route::get('/courses', [App\Http\Controllers\HrdController::class, 'index'])->name('courses.index');
            Route::get('/courses/create', [App\Http\Controllers\HrdController::class, 'create'])->name('courses.create');
            Route::post('/courses', [App\Http\Controllers\HrdController::class, 'store'])->name('courses.store');
            Route::get('/courses/builder/quiz-template', [App\Http\Controllers\HrdCourseBuilderController::class, 'downloadQuizTemplate'])->name('courses.builder.quiz-template');
            Route::get('/courses/{course}', [App\Http\Controllers\HrdController::class, 'show'])->name('courses.show');
            Route::put('/courses/{course}', [App\Http\Controllers\HrdController::class, 'update'])->name('courses.update');
            Route::delete('/courses/{course}', [App\Http\Controllers\HrdController::class, 'destroy'])->name('courses.destroy');
            Route::post('/courses/{course}/enroll', [App\Http\Controllers\HrdController::class, 'enroll'])->name('courses.enroll');
            Route::get('/courses/{course}/learn/{lesson}', [App\Http\Controllers\HrdController::class, 'learn'])->name('courses.learn');
            Route::post('/courses/{course}/learn/{lesson}/complete', [App\Http\Controllers\HrdController::class, 'completeLesson'])->name('courses.complete-lesson');
            Route::get('/courses/{course}/quiz/{quiz}', [App\Http\Controllers\HrdController::class, 'showQuiz'])->name('courses.quiz');
            Route::post('/courses/{course}/quiz/{quiz}/submit', [App\Http\Controllers\HrdController::class, 'submitQuiz'])->name('courses.quiz.submit');
            
            // Builder
            Route::get('/courses/{course}/builder', [App\Http\Controllers\HrdCourseBuilderController::class, 'edit'])->name('courses.builder');
            Route::put('/courses/{course}/builder', [App\Http\Controllers\HrdCourseBuilderController::class, 'update'])->name('courses.builder.update');
            Route::post('/courses/{course}/builder/upload', [App\Http\Controllers\HrdCourseBuilderController::class, 'upload'])->name('courses.builder.upload');
            Route::post('/courses/{course}/builder/quiz-import', [App\Http\Controllers\HrdCourseBuilderController::class, 'importQuiz'])->name('courses.builder.quiz-import');
            Route::get('/courses/{course}/satisfaction', [App\Http\Controllers\Hrd\HrdProgramController::class, 'satisfaction'])->name('courses.satisfaction');
            Route::post('/courses/{course}/satisfaction', [App\Http\Controllers\Hrd\HrdProgramController::class, 'storeSatisfaction'])->name('courses.satisfaction.store');
            Route::get('/courses/{course}/evaluation', [App\Http\Controllers\Hrd\HrdProgramController::class, 'courseEvaluation'])->name('courses.evaluation');
        });

        // การเรียนรู้เชิงโต้ตอบ (Interactive Learning: SQL & Excel)
        Route::prefix('interactive')->name('interactive.')->group(function () {
            Route::get('/', [App\Http\Controllers\Km\KmInteractiveController::class, 'index'])->name('index');
            Route::get('/sql', [App\Http\Controllers\Km\KmInteractiveController::class, 'sql'])->name('sql');
            Route::get('/excel', [App\Http\Controllers\Km\KmInteractiveController::class, 'excel'])->name('excel');
            Route::get('/mmert', [App\Http\Controllers\Km\KmInteractiveController::class, 'mmert'])->name('mmert');
            Route::post('/progress', [App\Http\Controllers\Km\KmInteractiveController::class, 'saveProgress'])->name('progress');
        });
    });

    // Medical Record Accuracy (MRA)
    Route::prefix('mra')->name('mra.')->group(function () {
        // API endpoints
        Route::get('/search-patient', [App\Http\Controllers\Mra\MraController::class, 'searchPatient'])->name('search-patient');
        Route::get('/visit-data', [App\Http\Controllers\Mra\MraController::class, 'getVisitData'])->name('visit-data');
        Route::get('/criteria', [App\Http\Controllers\Mra\MraController::class, 'getCriteria'])->name('criteria');
        Route::get('/criteria-error-report', [App\Http\Controllers\Mra\MraController::class, 'criteriaErrorReport'])->name('criteria-error-report');
        Route::get('/auto-check', [App\Http\Controllers\Mra\MraController::class, 'autoCheck'])->name('auto-check');
        Route::get('/statistics', [App\Http\Controllers\Mra\MraController::class, 'statistics'])->name('statistics');
        
        // Pages
        Route::get('/', [App\Http\Controllers\Mra\MraController::class, 'index'])->name('index');
        Route::get('/dashboard', [App\Http\Controllers\Mra\MraController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/export-pdf', [App\Http\Controllers\Mra\MraController::class, 'exportDashboardPdf'])->name('dashboard.export-pdf');
        Route::get('/reports', [App\Http\Controllers\Mra\MraController::class, 'reports'])->name('reports');
        Route::get('/reports/export-pdf', [App\Http\Controllers\Mra\MraController::class, 'exportReportsPdf'])->name('reports.export-pdf');
        Route::get('/reports/export-excel', [App\Http\Controllers\Mra\MraController::class, 'exportReportsExcel'])->name('reports.export-excel');
        Route::get('/settings', [App\Http\Controllers\Mra\MraController::class, 'settings'])->name('settings');
        Route::get('/guide', [App\Http\Controllers\Mra\MraController::class, 'guide'])->name('guide');
        Route::get('/create', [App\Http\Controllers\Mra\MraController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\Mra\MraController::class, 'store'])->name('store');
        Route::get('/{audit}', [App\Http\Controllers\Mra\MraController::class, 'show'])->name('show');
        Route::get('/{audit}/export-pdf', [App\Http\Controllers\Mra\MraController::class, 'exportPdf'])->name('export-pdf');
        Route::get('/{audit}/audit', [App\Http\Controllers\Mra\MraController::class, 'audit'])->name('audit');
        Route::post('/{audit}/audit', [App\Http\Controllers\Mra\MraController::class, 'saveAuditResults'])->name('audit.save');
        Route::put('/{audit}', [App\Http\Controllers\Mra\MraController::class, 'update'])->name('update');
        Route::delete('/{audit}', [App\Http\Controllers\Mra\MraController::class, 'destroy'])->name('destroy');
    });

    // Medical Record Audit 2 (MRA 2 - Guideline 2563)
    Route::prefix('mra2')->name('mra2.')->group(function () {
        // API endpoints
        Route::get('/search-patient', [App\Http\Controllers\Mra2\Mra2Controller::class, 'searchPatient'])->name('search-patient');
        Route::get('/auto-check/{audit}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'autoCheck'])->name('auto-check');
        
        // Pages
        Route::get('/', [App\Http\Controllers\Mra2\Mra2Controller::class, 'index'])->name('index');
        Route::get('/dashboard', [App\Http\Controllers\Mra2\Mra2Controller::class, 'dashboard'])->name('dashboard');
        Route::get('/queue', [App\Http\Controllers\Mra2\Mra2Controller::class, 'queue'])->name('queue');
        Route::get('/reports', [App\Http\Controllers\Mra2\Mra2Controller::class, 'reports'])->name('reports');
        Route::get('/guide', [App\Http\Controllers\Mra2\Mra2Controller::class, 'guide'])->name('guide');
        Route::get('/create', [App\Http\Controllers\Mra2\Mra2Controller::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\Mra2\Mra2Controller::class, 'store'])->name('store');
        Route::get('/{audit}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'show'])->name('show');
        Route::put('/{audit}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'update'])->name('update');
        Route::delete('/{audit}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'destroy'])->name('destroy');
        Route::post('/{audit}/restore', [App\Http\Controllers\Mra2\Mra2Controller::class, 'restore'])->name('restore');
        Route::delete('/{audit}/force', [App\Http\Controllers\Mra2\Mra2Controller::class, 'forceDelete'])->name('force-delete');
        Route::get('/{audit}/audit', [App\Http\Controllers\Mra2\Mra2Controller::class, 'audit'])->name('audit');
        Route::post('/{audit}/audit', [App\Http\Controllers\Mra2\Mra2Controller::class, 'saveAuditResults'])->name('audit.save');
        // Settings & Criteria Management
        Route::put('/criteria/{criteria}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'updateCriteria'])->name('criteria.update');
        Route::post('/categories/{category}/criteria', [App\Http\Controllers\Mra2\Mra2Controller::class, 'storeCriteria'])->name('criteria.store');
        Route::delete('/criteria/{criteria}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'destroyCriteria'])->name('criteria.destroy');
        Route::put('/categories/{category}', [App\Http\Controllers\Mra2\Mra2Controller::class, 'updateCategory'])->name('categories.update');
        Route::post('/reset-criteria', [App\Http\Controllers\Mra2\Mra2Controller::class, 'resetCriteria'])->name('criteria.reset');
    });

    // Infection Control (IC)
    Route::prefix('ic')->name('ic.')->group(function () {
        // Dashboard
        Route::get('/', [IcController::class, 'index'])->name('index');
        
        // Surveillance
        Route::get('/surveillance', [IcController::class, 'surveillance'])->name('surveillance');
        Route::get('/surveillance/search', [IcController::class, 'searchAdmissions'])->name('surveillance.search');
        Route::post('/surveillance', [IcController::class, 'storeSurveillance'])->name('surveillance.store');
        Route::put('/surveillance/{log}', [IcController::class, 'updateSurveillance'])->name('surveillance.update');
        
        // Incidents
        Route::get('/incidents', [IcController::class, 'incidents'])->name('incidents');
        Route::post('/incidents', [IcController::class, 'storeIncident'])->name('incidents.store');
        Route::put('/incidents/{incident}', [IcController::class, 'updateIncident'])->name('incidents.update');
        
        // Hand Hygiene
        Route::get('/hand-hygiene', [IcController::class, 'handHygiene'])->name('hand-hygiene');
        Route::post('/hand-hygiene', [IcController::class, 'storeHandHygiene'])->name('hand-hygiene.store');
        Route::put('/hand-hygiene/{observation}', [IcController::class, 'updateHandHygiene'])->name('hand-hygiene.update');
        
        // Environment Check
        Route::get('/environment', [IcController::class, 'environment'])->name('environment');
        Route::post('/environment', [IcController::class, 'storeEnvironment'])->name('environment.store');
        Route::put('/environment/{check}', [IcController::class, 'updateEnvironment'])->name('environment.update');
        
        // Device Days
        Route::get('/device-days', [IcController::class, 'deviceDays'])->name('device-days');
        Route::post('/device-days', [IcController::class, 'storeDeviceDays'])->name('device-days.store');
        Route::put('/device-days/{deviceDay}', [IcController::class, 'updateDeviceDays'])->name('device-days.update');
        
        // Antibiotic Stewardship
        Route::get('/antibiotic', [IcController::class, 'antibiotic'])->name('antibiotic');
        Route::post('/antibiotic', [IcController::class, 'storeAntibiotic'])->name('antibiotic.store');
        Route::put('/antibiotic/{antibioticUse}', [IcController::class, 'updateAntibiotic'])->name('antibiotic.update');
        Route::post('/antibiotic/{antibioticUse}/review', [IcController::class, 'reviewAntibiotic'])->name('antibiotic.review');
        Route::get('/antibiotic/search-drugs', [IcController::class, 'searchDrugs'])->name('antibiotic.search-drugs');
        
        // Outbreak Management
        Route::get('/outbreak', [IcController::class, 'outbreak'])->name('outbreak');
        Route::post('/outbreak', [IcController::class, 'storeOutbreak'])->name('outbreak.store');
        Route::put('/outbreak/{outbreak}', [IcController::class, 'updateOutbreak'])->name('outbreak.update');
        Route::post('/outbreak/{outbreak}/case', [IcController::class, 'storeOutbreakCase'])->name('outbreak.case.store');
        Route::put('/outbreak/{outbreak}/case/{case}', [IcController::class, 'updateOutbreakCase'])->name('outbreak.case.update');
        
        // Education & Training
        Route::get('/education', [IcController::class, 'education'])->name('education');
        Route::post('/education', [IcController::class, 'storeEducation'])->name('education.store');
        Route::put('/education/{education}', [IcController::class, 'updateEducation'])->name('education.update');
        Route::post('/education/{education}/attendee', [IcController::class, 'storeEducationAttendee'])->name('education.attendee.store');
        Route::put('/education/{education}/attendee/{attendee}', [IcController::class, 'updateEducationAttendee'])->name('education.attendee.update');
        
        // Reports
        Route::get('/reports', [IcController::class, 'reports'])->name('reports');
        Route::get('/reports/pdf', [IcController::class, 'exportPdf'])->name('reports.pdf');
        Route::get('/reports/export', [IcController::class, 'exportReports'])->name('reports.export');
        
        // Settings
        Route::get('/settings', [IcController::class, 'settings'])->name('settings');
        Route::post('/settings', [IcController::class, 'updateSettings'])->name('settings.update');
    });

    // ระบบผู้ป่วยใน (Doctor IPD)
    Route::prefix('ipd')->name('ipd.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Ipd\IpdDashboardController::class, 'index'])->name('index');

        // แฟ้มประวัติผู้ป่วยใน (IPD Chart Flipbook & Revisions)
        Route::get('/charts', [\App\Http\Controllers\Ipd\IpdChartController::class, 'index'])->name('charts.index');
        Route::get('/charts/{identifier}', [\App\Http\Controllers\Ipd\IpdChartController::class, 'show'])->name('charts.show');
        Route::put('/charts/{identifier}/annotations', [\App\Http\Controllers\Ipd\IpdChartController::class, 'saveAnnotation'])->name('charts.annotations.save');
        Route::post('/charts/{identifier}/ocr-handwriting', [\App\Http\Controllers\Ipd\IpdChartController::class, 'ocrHandwriting'])->name('charts.ocr-handwriting');
        Route::post('/charts/{identifier}/ocr-handwriting-batch', [\App\Http\Controllers\Ipd\IpdChartController::class, 'ocrHandwritingBatch'])->name('charts.ocr-handwriting-batch');
        Route::post('/revisions/{revision}/restore', [\App\Http\Controllers\Ipd\IpdChartController::class, 'restoreRevision'])->name('revisions.restore');
        
        // Admission Notes
        Route::get('/admission-notes', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'index'])->name('admission-notes.index');
        Route::get('/admission-notes/create', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'create'])->name('admission-notes.create');
        Route::post('/admission-notes', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'store'])->name('admission-notes.store');
        Route::get('/admission-notes/{admission_note}/edit', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'edit'])->name('admission-notes.edit');
        Route::put('/admission-notes/{admission_note}', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'update'])->name('admission-notes.update');
        Route::delete('/admission-notes/{admission_note}', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'destroy'])->name('admission-notes.destroy');
        Route::get('/admission-notes/{admission_note}/print', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'print'])->name('admission-notes.print');

        // Discharge Summaries
        Route::get('/discharge-summaries', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'index'])->name('discharge-summaries.index');
        Route::get('/discharge-summaries/create', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'create'])->name('discharge-summaries.create');
        Route::post('/discharge-summaries', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'store'])->name('discharge-summaries.store');
        Route::get('/discharge-summaries/{discharge_summary}/edit', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'edit'])->name('discharge-summaries.edit');
        Route::put('/discharge-summaries/{discharge_summary}', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'update'])->name('discharge-summaries.update');
        Route::delete('/discharge-summaries/{discharge_summary}', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'destroy'])->name('discharge-summaries.destroy');
        Route::get('/discharge-summaries/{discharge_summary}/print', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'print'])->name('discharge-summaries.print');

        // Admit Summaries (แบบ รง. 501 / In-Patient Summary)
        Route::get('/inpatient-summaries', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'index'])->name('inpatient-summaries.index');
        Route::get('/inpatient-summaries/create', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'create'])->name('inpatient-summaries.create');
        Route::post('/inpatient-summaries', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'store'])->name('inpatient-summaries.store');
        Route::get('/inpatient-summaries/{inpatient_summary}/edit', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'edit'])->name('inpatient-summaries.edit');
        Route::put('/inpatient-summaries/{inpatient_summary}', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'update'])->name('inpatient-summaries.update');
        Route::delete('/inpatient-summaries/{inpatient_summary}', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'destroy'])->name('inpatient-summaries.destroy');
        Route::get('/inpatient-summaries/{inpatient_summary}/print', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'print'])->name('inpatient-summaries.print');

        // HOSxP APIs
        Route::get('/api/admissions/search', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'apiSearchPatients'])->name('api.admissions.search');
        Route::get('/api/admissions/{identifier}/prefill', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'apiGetPrefill'])->name('api.admissions.prefill');
        Route::get('/api/discharge-summaries/{identifier}/prefill', [\App\Http\Controllers\Ipd\DischargeSummaryController::class, 'apiGetPrefill'])->name('api.discharge-summaries.prefill');
        Route::get('/api/inpatient-summaries/{identifier}/prefill', [\App\Http\Controllers\Ipd\InpatientSummaryController::class, 'apiGetPrefill'])->name('api.inpatient-summaries.prefill');
        Route::get('/api/patients/{hn}/visits', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'apiGetPatientVisits'])->name('api.patients.visits');
        Route::get('/api/doctors', [\App\Http\Controllers\Ipd\AdmissionNoteController::class, 'apiGetDoctors'])->name('api.doctors');
    });

    // Administrative Hub
    Route::get('/admin-hub', [App\Http\Controllers\AdminHubController::class, 'index'])->name('admin.hub');

    // Leave Management (ระบบบันทึกการลา)
    Route::prefix('administration/leave')->name('leave.')->group(function () {
        Route::get('/', [App\Http\Controllers\LeaveRequestController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\LeaveRequestController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\LeaveRequestController::class, 'store'])->name('store');
        Route::get('/{leave}', [App\Http\Controllers\LeaveRequestController::class, 'show'])->name('show');
        Route::post('/{leave}/approve', [App\Http\Controllers\LeaveRequestController::class, 'approve'])->name('approve');
        Route::post('/{leave}/forward-director', [App\Http\Controllers\LeaveRequestController::class, 'forwardToDirector'])->name('forward-director');
        Route::post('/{leave}/cancel', [App\Http\Controllers\LeaveRequestController::class, 'cancel'])->name('cancel');
        Route::get('/{leave}/pdf', [App\Http\Controllers\LeaveRequestController::class, 'exportPdf'])->name('pdf');
    });

    // HOSxP Reports
    Route::get('/hosxp-reports', [App\Http\Controllers\HosxpReportController::class, 'index'])->name('hosxp-reports.index');
    Route::get('/hosxp-reports/preview', [App\Http\Controllers\HosxpReportController::class, 'preview'])->name('hosxp-reports.preview');
    Route::get('/hosxp-reports/generate', [App\Http\Controllers\HosxpReportController::class, 'generate'])->name('hosxp-reports.generate');
    Route::get('/hosxp-reports/generate-pdf', [App\Http\Controllers\HosxpReportController::class, 'generatePdf'])->name('hosxp-reports.generate-pdf');
    Route::get('/hosxp-reports/check-connection', [App\Http\Controllers\HosxpReportController::class, 'checkConnection'])->name('hosxp-reports.check-connection');
    Route::post('/hosxp-reports/presets', [App\Http\Controllers\HosxpReportController::class, 'storePreset'])->name('hosxp-reports.presets.store');
    Route::delete('/hosxp-reports/presets/{preset}', [App\Http\Controllers\HosxpReportController::class, 'destroyPreset'])->name('hosxp-reports.presets.destroy');
    Route::post('/hosxp-reports/scheduled', [App\Http\Controllers\HosxpReportController::class, 'storeScheduled'])->name('hosxp-reports.scheduled.store');
    Route::delete('/hosxp-reports/scheduled/{scheduled}', [App\Http\Controllers\HosxpReportController::class, 'destroyScheduled'])->name('hosxp-reports.scheduled.destroy');
    Route::get('/hosxp-reports/scheduled/{scheduled}/download', [App\Http\Controllers\HosxpReportController::class, 'downloadScheduled'])->name('hosxp-reports.download-scheduled');

    // Server Monitor (HOSxP / 192.168.1.191)
    Route::get('/server-monitor', [App\Http\Controllers\ServerMonitorController::class, 'index'])->name('server-monitor.index');
    Route::get('/server-monitor/metrics', [App\Http\Controllers\ServerMonitorController::class, 'metrics'])->name('server-monitor.metrics');
    Route::post('/server-monitor/check-now', [App\Http\Controllers\ServerMonitorController::class, 'checkNow'])->name('server-monitor.check-now');

    // FortiGate Firewall (F100)
    Route::get('/firewall', [App\Http\Controllers\Firewall\FirewallController::class, 'index'])->name('firewall.index');
    Route::get('/firewall/metrics', [App\Http\Controllers\Firewall\FirewallController::class, 'metrics'])->name('firewall.metrics');
    Route::post('/firewall/poll-now', [App\Http\Controllers\Firewall\FirewallController::class, 'pollNow'])->name('firewall.poll-now');
    Route::get('/firewall/syslog/status', [App\Http\Controllers\Firewall\FirewallController::class, 'syslogStatus'])->name('firewall.syslog.status');
    Route::post('/firewall/syslog/start', [App\Http\Controllers\Firewall\FirewallController::class, 'syslogStart'])->name('firewall.syslog.start');
    Route::post('/firewall/syslog/stop', [App\Http\Controllers\Firewall\FirewallController::class, 'syslogStop'])->name('firewall.syslog.stop');
    Route::get('/firewall/web-watch', [App\Http\Controllers\Firewall\FirewallController::class, 'webWatch'])->name('firewall.web-watch');
    Route::get('/firewall/threats', [App\Http\Controllers\Firewall\FirewallController::class, 'threats'])->name('firewall.threats');
    Route::get('/firewall/logs', [App\Http\Controllers\Firewall\FirewallController::class, 'logs'])->name('firewall.logs');
    Route::get('/firewall/threat-intel', [App\Http\Controllers\Firewall\FirewallController::class, 'threatIntel'])->name('firewall.threat-intel');
    Route::post('/firewall/threat-intel/sync', [App\Http\Controllers\Firewall\FirewallController::class, 'syncThreatIntel'])->name('firewall.threat-intel.sync');
    Route::post('/firewall/threat-intel/custom', [App\Http\Controllers\Firewall\FirewallController::class, 'storeCustomIndicator'])->name('firewall.threat-intel.custom.store');
    Route::delete('/firewall/threat-intel/custom/{id}', [App\Http\Controllers\Firewall\FirewallController::class, 'destroyCustomIndicator'])->name('firewall.threat-intel.custom.destroy');
    Route::get('/firewall/security-audit', [App\Http\Controllers\Firewall\FirewallController::class, 'securityAudit'])->name('firewall.security-audit');
    Route::post('/firewall/security-audit/run', [App\Http\Controllers\Firewall\FirewallController::class, 'runSecurityAudit'])->name('firewall.security-audit.run');
    Route::post('/firewall/security-audit/import', [App\Http\Controllers\Firewall\FirewallController::class, 'importSecurityAudit'])->name('firewall.security-audit.import');
    Route::patch('/firewall/security-audit/findings/{id}/status', [App\Http\Controllers\Firewall\FirewallController::class, 'updateAuditFindingStatus'])->name('firewall.security-audit.findings.status');
    Route::post('/firewall/security-audit/findings/{id}/block-ioc', [App\Http\Controllers\Firewall\FirewallController::class, 'blockIndicatorFromAudit'])->name('firewall.security-audit.findings.block-ioc');
    Route::post('/firewall/security-audit/notify', [App\Http\Controllers\Firewall\FirewallController::class, 'notifyAuditSummary'])->name('firewall.security-audit.notify');
    Route::get('/firewall/security-audit/export', [App\Http\Controllers\Firewall\FirewallController::class, 'exportAuditRules'])->name('firewall.security-audit.export');
    Route::post('/firewall/security-audit/clear-ip', [App\Http\Controllers\Firewall\FirewallController::class, 'clearBehavioralIp'])->name('firewall.security-audit.clear-ip');
    Route::post('/firewall/security-audit/block-ip', [App\Http\Controllers\Firewall\FirewallController::class, 'blockBehavioralIp'])->name('firewall.security-audit.block-ip');
});

Route::get('/api/firewall/threat-intel/external-feed.txt', [App\Http\Controllers\Firewall\FirewallController::class, 'externalThreatFeed'])
    ->name('firewall.threat-intel.external-feed');

Route::post('/api/firewall/security-audit/ingest', [App\Http\Controllers\Firewall\FirewallController::class, 'ingestAuditWebhook'])
    ->name('firewall.security-audit.ingest');

// Organization Chat API (LIFF / Cloudflare Worker — ไม่ใช้ auth session ของเว็บ)
Route::match(
    ['get', 'post', 'options'],
    '/organization-chat/api',
    [App\Http\Controllers\OrganizationChatApiController::class, 'handle']
)->name('organization-chat.api');

// Locale switcher (outside auth)
Route::get('/locale/{locale}', [LanguageController::class, 'switch'])->name('locale.switch');
Route::post('/locale', [LanguageController::class, 'update'])->name('locale.update');

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';










// ==========================================
// --- Public queue portal (สแกน QR ใบนำทาง ไม่ต้อง login) ---
// ==========================================
Route::get('/queue', [App\Http\Controllers\QueuePortalController::class, 'index'])->name('queue-portal.index');
Route::get('/queue/push-key', [App\Http\Controllers\QueuePortalController::class, 'pushKey'])->name('queue-portal.push-key');
Route::get('/queue/{oqueue}', [App\Http\Controllers\QueuePortalController::class, 'show'])
    ->where('oqueue', '[A-Za-z0-9]{1,12}')
    ->name('queue-portal.show');
Route::get('/queue/{oqueue}/status', [App\Http\Controllers\QueuePortalController::class, 'status'])
    ->where('oqueue', '[A-Za-z0-9]{1,12}')
    ->name('queue-portal.status');
Route::post('/queue/{oqueue}/push', [App\Http\Controllers\QueuePortalController::class, 'subscribe'])
    ->where('oqueue', '[A-Za-z0-9]{1,12}')
    ->name('queue-portal.push');

// ==========================================
// --- TV Display & Admin Queue Management ---
// ==========================================

// --- Public TV Display (ไม่ต้อง auth เปิดบนจอทีวีได้ทันที) ---
Route::get('/tv', [App\Http\Controllers\TvBoardController::class, 'show'])->name('tv.board')->defaults('boardKey', 'default');
Route::get('/er', [App\Http\Controllers\TvBoardController::class, 'show'])->name('tv.er.board')->defaults('boardKey', '003');
Route::get('/tv-er', [App\Http\Controllers\TvBoardController::class, 'show'])->defaults('boardKey', '003');
Route::get('/drug', [App\Http\Controllers\TvBoardController::class, 'show'])->name('tv.drug.board')->defaults('boardKey', '013');
Route::get('/tv-drug', [App\Http\Controllers\TvBoardController::class, 'show'])->defaults('boardKey', '013');

// Generic TV Display & Sub-routes
Route::get('/tv/{boardKey}', [App\Http\Controllers\TvBoardController::class, 'show'])->where('boardKey', '[a-zA-Z0-9_-]+');

// Queue data polling endpoints
Route::get('/tv/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->defaults('boardKey', 'default');
Route::get('/er/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->defaults('boardKey', '003');
Route::get('/tv-er/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->defaults('boardKey', '003');
Route::get('/drug/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->defaults('boardKey', '013');
Route::get('/tv-drug/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->defaults('boardKey', '013');
Route::get('/tv/{boardKey}/queue-data', [App\Http\Controllers\TvBoardController::class, 'queueData'])->name('tv.board.data');

// ER 3-section display data (คัดกรอง/รอตรวจ/กำลังตรวจ)
Route::get('/er/sections-data', [App\Http\Controllers\TvBoardController::class, 'erQueueData']);
Route::get('/tv-er/sections-data', [App\Http\Controllers\TvBoardController::class, 'erQueueData']);

// --- Admin Queue Management (ต้อง auth) ---
Route::middleware(['web', 'auth'])->group(function () {
    // 1. Root Shortcuts & Redirects
    Route::get('/admin/tv', fn () => redirect('/admin/tv/rooms'));
    Route::get('/admin/tv-er', fn () => redirect('/admin/tv-er/rooms'));
    Route::get('/admin/er', fn () => redirect('/admin/tv-er/rooms'));
    Route::get('/admin/tv-drug', fn () => redirect('/admin/tv-drug/rooms'));
    Route::get('/admin/drug', fn () => redirect('/admin/tv-drug/rooms'));

    // 2. ER Aliases (/admin/tv-er/* and /admin/er/*)
    Route::get('/admin/tv-er/rooms', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'index'])->defaults('boardKey', '003');
    Route::get('/admin/tv-er/settings', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'edit'])->defaults('boardKey', '003');
    Route::get('/admin/tv-er/playlist', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'index'])->defaults('boardKey', '003');

    Route::get('/admin/er/rooms', fn () => redirect('/admin/tv-er/rooms'));
    Route::get('/admin/er/settings', fn () => redirect('/admin/tv-er/settings'));
    Route::get('/admin/er/playlist', fn () => redirect('/admin/tv-er/playlist'));

    // 3. Pharmacy Aliases (/admin/tv-drug/* and /admin/drug/*)
    Route::get('/admin/tv-drug/rooms', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'index'])->defaults('boardKey', '013');
    Route::get('/admin/tv-drug/settings', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'edit'])->defaults('boardKey', '013');
    Route::get('/admin/tv-drug/playlist', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'index'])->defaults('boardKey', '013');

    Route::get('/admin/drug/rooms', fn () => redirect('/admin/tv-drug/rooms'));
    Route::get('/admin/drug/settings', fn () => redirect('/admin/tv-drug/settings'));
    Route::get('/admin/drug/playlist', fn () => redirect('/admin/tv-drug/playlist'));

    // 4. Primary Admin TV Routes (Supports all boardKeys via URL or parameter)
    Route::prefix('admin/tv')->name('admin.tv.')->group(function () {
        Route::get('settings/{boardKey?}', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings/{boardKey?}', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'update'])->name('settings.update');

        Route::get('lab-xray/{boardKey?}', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'labXray'])->name('lab_xray.index');
        Route::get('screening/{boardKey?}', [App\Http\Controllers\Admin\TvDisplaySettingController::class, 'screening'])->name('screening.index');

        Route::get('playlist/{boardKey?}', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'index'])->name('playlist.index');
        Route::post('playlist/{boardKey?}', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'store'])->name('playlist.store');
        Route::patch('playlist/{item}/toggle', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'toggle'])->name('playlist.toggle');
        Route::post('playlist/reorder', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'reorder'])->name('playlist.reorder');
        Route::delete('playlist/{item}', [App\Http\Controllers\Admin\TvMediaPlaylistController::class, 'destroy'])->name('playlist.destroy');

        Route::get('rooms/{boardKey?}', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'index'])->name('rooms.index');
        Route::post('rooms/{boardKey?}', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'store'])->name('rooms.store');
        Route::patch('rooms/{room}/toggle', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'toggle'])->name('rooms.toggle');
        Route::delete('rooms/{room}', [App\Http\Controllers\Admin\TvClinicRoomController::class, 'destroy'])->name('rooms.destroy');
    });
});

Route::middleware([\App\Http\Middleware\RestrictDevRouteAccess::class])->group(function () {
Route::get('/dev/setup-vn-script', function () {
    try {
        // 1. Run migration
        \Illuminate\Support\Facades\Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_11_22_160000_create_hosxp_vn_script_tables.php',
            '--force' => true,
        ]);

        // 2. Seed default rules (Screening Quality Checklist & Clinical Safety)
        $rules = [
            [
                'rule_code' => 'SCREEN_VITAL_SIGNS',
                'name' => 'ตรวจสอบสัญญาณชีพ (ความดันและชีพจร)',
                'category' => 'quality',
                'severity' => 'warning',
                'description' => 'ตรวจสอบว่ามีการบันทึกค่าความดันโลหิต (BPS/BPD) และชีพจร (Pulse) ใน opdscreen หรือไม่',
                'is_active' => true,
                'order_num' => 1,
            ],
            [
                'rule_code' => 'SCREEN_PHYSICAL_BMI',
                'name' => 'ตรวจสอบน้ำหนัก ส่วนสูง และ BMI',
                'category' => 'quality',
                'severity' => 'warning',
                'description' => 'ตรวจสอบว่ามีการบันทึกน้ำหนัก (BW) และส่วนสูง (Height) เพื่อคำนวณค่า BMI ตามเกณฑ์มาตรฐาน',
                'is_active' => true,
                'order_num' => 2,
            ],
            [
                'rule_code' => 'SCREEN_BEHAVIOR_SMOKE_DRINK',
                'name' => 'ตรวจสอบการคัดกรองบุหรี่และสุรา',
                'category' => 'quality',
                'severity' => 'info',
                'description' => 'ตรวจสอบการลงบันทึกการสูบบุหรี่ (smoking_type_id) และการดื่มสุรา (drinking_type_id)',
                'is_active' => true,
                'order_num' => 3,
            ],
            [
                'rule_code' => 'SCREEN_CHIEF_COMPLAINT',
                'name' => 'ตรวจสอบการบันทึกอาการสำคัญ (Chief Complaint)',
                'category' => 'quality',
                'severity' => 'warning',
                'description' => 'ตรวจสอบการลงบันทึกอาการสำคัญ (CC) ของผู้ป่วยในหน้าจอคัดกรอง',
                'is_active' => true,
                'order_num' => 4,
            ],
            [
                'rule_code' => 'AUTHEN_CODE_CHECK',
                'name' => 'ตรวจสอบการขอเลข Authen Code (สปสช.)',
                'category' => 'right',
                'severity' => 'warning',
                'description' => 'ตรวจสอบการขอเลข Authen Code ในตาราง visit_pttype สำหรับผู้ป่วยสิทธิ สปสช./บัตรทอง',
                'is_active' => true,
                'order_num' => 5,
            ],
            [
                'rule_code' => 'DRUG_ALLERGY_ALERT',
                'name' => 'ตรวจสอบประวัติแพ้ยา (Drug Allergy Alert)',
                'category' => 'medication',
                'severity' => 'danger',
                'description' => 'ตรวจสอบประวัติการแพ้ยาจากตาราง opd_allergy ของผู้ป่วย ป้องกันการสั่งยาซ้ำซ้อนหรือยาที่แพ้',
                'is_active' => true,
                'order_num' => 6,
            ],
            [
                'rule_code' => 'HIGH_BP_ALERT',
                'name' => 'เฝ้าระวังความดันโลหิตสูงวิกฤต (SBP ≥ 160 mmHg)',
                'category' => 'clinical',
                'severity' => 'danger',
                'description' => 'แจ้งเตือนเมื่อพบค่าความดันโลหิตสูงวิกฤต (SBP ≥ 160 หรือ ≥ 180 mmHg) เพื่อส่งพบแพทย์ด่วน',
                'is_active' => true,
                'order_num' => 7,
            ],
        ];

        foreach ($rules as $r) {
            \App\Models\HosxpVnScriptRule::updateOrCreate(
                ['rule_code' => $r['rule_code']],
                $r
            );
        }

        // 3. Add to menus table under 'ตั้งค่าระบบ' (parent_id = 100)
        $parent = \Illuminate\Support\Facades\DB::table('menus')->where('id', 100)->first()
            ?? \Illuminate\Support\Facades\DB::table('menus')->where('route', 'settings.hub')->first();

        $existing = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'settings.vn-script.index')->first();
        if (! $existing) {
            \Illuminate\Support\Facades\DB::table('menus')->insert([
                'title' => 'vn_script',
                'icon' => 'Code',
                'route' => 'settings.vn-script.index',
                'permission_name' => null,
                'parent_id' => $parent?->id ?? 100,
                'order' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            \Illuminate\Support\Facades\DB::table('menus')->where('id', $existing->id)->update([
                'title' => 'vn_script',
                'parent_id' => $parent?->id ?? 100,
                'permission_name' => null,
            ]);
        }

        // 4. Save default allowed department '002' and generate updated scripts
        app(\App\Services\Hosxp\HosxpVnScriptService::class)->saveAllowedDepartments(['002']);

        $hosxpDeps = \Illuminate\Support\Facades\DB::connection('hosxp')
            ->table('depcode_vn_script_allow')
            ->get();

        $hosxpScripts = \Illuminate\Support\Facades\DB::connection('hosxp')
            ->table('sys_app_script')
            ->select('script_name', 'allow_user_run', 'update_date_time')
            ->get();

        return response()->json([
            'status' => 'success',
            'hosxp_allowed_deps' => $hosxpDeps,
            'hosxp_scripts' => $hosxpScripts,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

Route::get('/dev/config-cache', function () {
    \Illuminate\Support\Facades\Artisan::call('config:clear');
    \Illuminate\Support\Facades\Artisan::call('config:cache');
    return response('Config cache cleared & cached successfully.');
});

Route::get('/dev/sync-rcm-im11', function (\App\Services\Rcm\RcmQualityIndicatorSyncService $syncService) {
    $result = $syncService->syncIm11();
    return response()->json($result);
});

Route::get('/dev/run-rcm-file-patch-migration', function () {
    \Illuminate\Support\Facades\Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_11_09_100000_create_rcm_file_patch_tables.php',
        '--force' => true,
    ]);

    // Add to menus table if not exists
    $mainMenu = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.dashboard')->first();
    $existing = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.file-patch.index')->first();
    if (!$existing) {
        \Illuminate\Support\Facades\DB::table('menus')->insert([
            'title' => 'ปรับปรุงแฟ้ม (New E-Claim)',
            'icon' => 'FileEdit',
            'route' => 'rcm.file-patch.index',
            'permission_name' => null,
            'parent_id' => $mainMenu?->id,
            'order' => 6,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return response('RCM File Patch migration & menu setup completed successfully.');
});

Route::get('/dev/setup-rcm-dialysis-menu', function () {
    $mainMenu = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.dashboard')->first();
    $existing = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.dialysis.index')->first();
    if (!$existing) {
        \Illuminate\Support\Facades\DB::table('menus')->insert([
            'title' => 'ไตเทียม (HD / SMT)',
            'icon' => 'Activity',
            'route' => 'rcm.dialysis.index',
            'permission_name' => null,
            'parent_id' => $mainMenu?->id,
            'order' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return response('RCM Dialysis menu setup completed successfully.');
});

Route::get('/dev/setup-rcm-uc-menu', function () {
    $mainMenu = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.dashboard')->first();
    $existing = \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.uc.index')->first();
    if (!$existing) {
        \Illuminate\Support\Facades\DB::table('menus')->insert([
            'title' => 'บัตรทอง (UC / สปสช.)',
            'icon' => 'Heart',
            'route' => 'rcm.uc.index',
            'permission_name' => null,
            'parent_id' => $mainMenu?->id,
            'order' => 8,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    return response('RCM UC menu setup completed successfully.');
});

Route::get('/dev/update-rcm-scrubber-menu', function () {
    \Illuminate\Support\Facades\DB::table('menus')->where('route', 'rcm.scrubber')->update(['title' => 'ตรวจก่อนเบิก']);
    return response('Updated menu title to ตรวจก่อนเบิก successfully.');
});

Route::get('/dev/run-mra2-migration', function () {
    \Illuminate\Support\Facades\Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_11_20_150000_create_mra2_tables.php',
        '--force' => true,
    ]);

    $seeder = new \Database\Seeders\Mra2CriteriaSeeder();
    $seeder->run();

    return response('MRA2 migration & menu setup completed successfully.');
});

Route::get('/dev/run-calendar-migrations', function () {
    \Illuminate\Support\Facades\Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_10_27_083000_create_app_calendar_events_table.php',
        '--force' => true,
    ]);
    \Illuminate\Support\Facades\Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_10_27_083100_create_app_calendar_reminders_table.php',
        '--force' => true,
    ]);
    \Illuminate\Support\Facades\Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_10_27_100000_create_app_calendar_event_attachments_table.php',
        '--force' => true,
    ]);

    // Ensure storage folder for calendar attachments exists
    if (!\Illuminate\Support\Facades\Storage::disk('public')->exists('calendar_attachments')) {
        \Illuminate\Support\Facades\Storage::disk('public')->makeDirectory('calendar_attachments');
    }

    // Seed tomorrow's events
    $user = \App\Models\User::first() ?? \Illuminate\Support\Facades\Auth::user();
    $seededCount = 0;
    if ($user) {
        $calendarService = app(\App\Services\Calendar\CalendarService::class);
        $seededCount = $calendarService->seedTomorrowEvents($user);
    }

    // Ensure Menu item exists
    $menu = \App\Models\Menu::firstOrCreate(
        ['route' => '/calendar'],
        [
            'title' => 'ปฏิทินงานและกิจกรรม',
            'icon' => 'Calendar',
            'order' => 2,
            'permission_name' => null, // Visible to all logged-in staff
        ]
    );

    return response()->json([
        'success' => true,
        'migrate_events' => \Illuminate\Support\Facades\Schema::connection('mysql')->hasTable('app_calendar_events'),
        'migrate_reminders' => \Illuminate\Support\Facades\Schema::connection('mysql')->hasTable('app_calendar_reminders'),
        'migrate_attachments' => \Illuminate\Support\Facades\Schema::connection('mysql')->hasTable('app_calendar_event_attachments'),
        'seeded_tomorrow_events' => $seededCount,
        'menu' => $menu,
    ]);
});
});


// Windows Agent Endpoints (Public/Agent access, CSRF exempt)
Route::get('/im/agent/install.ps1', [App\Http\Controllers\Im\AgentController::class, 'installScript'])->name('im.agent.install');
Route::get('/im/agent/download-bat', [App\Http\Controllers\Im\AgentController::class, 'downloadBat'])->name('im.agent.download-bat');
Route::get('/im/agent/fortinet-ca.cer', [App\Http\Controllers\Im\AgentController::class, 'fortinetCaCertificate'])->name('im.agent.fortinet-ca');
Route::get('/im/agent/rustdesk.exe', [App\Http\Controllers\Im\AgentController::class, 'rustDeskBinary'])->name('im.agent.rustdesk');
Route::get('/im/agent/meshagent.exe', [App\Http\Controllers\Im\AgentController::class, 'meshAgentBinary'])->name('im.agent.meshagent');
Route::get('/im/agent/meshagent.msh', [App\Http\Controllers\Im\AgentController::class, 'meshAgentSettings'])->name('im.agent.meshsettings');
Route::get('/im/remote/{asset}/connect', [App\Http\Controllers\Im\AgentController::class, 'remoteConnect'])->name('im.remote.connect');
Route::post('/api/im/agent/report', [App\Http\Controllers\Im\AgentController::class, 'report'])
    ->middleware('throttle:30,1')
    ->name('im.agent.report');

// ==========================================
// RCM (Revenue Cycle Management) - CSOP & CIPN
// ==========================================

Route::middleware(['auth'])->group(function () {
    Route::get('/reconcile/c-deny/{code}/cases', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'cDenyCases']);
});

Route::prefix('rcm')->name('rcm.')->middleware(['auth'])->group(function () {
    Route::get('/', [App\Http\Controllers\Rcm\RcmDashboardController::class, 'index'])->name('dashboard');

    // ตรวจก่อนเบิก (Pre-Claim Scrubber & NED Audit)
    Route::get('/scrubber', [App\Http\Controllers\Rcm\RcmScrubberController::class, 'index'])->name('scrubber');
    Route::get('/scrubber/export-excel', [App\Http\Controllers\Rcm\RcmScrubberController::class, 'exportExcel'])->name('scrubber.export-excel');
    Route::get('/scrubber/export-pdf', [App\Http\Controllers\Rcm\RcmScrubberController::class, 'exportPdf'])->name('scrubber.export-pdf');
    Route::get('/scrubber/ned/export-excel', [App\Http\Controllers\Rcm\RcmScrubberController::class, 'exportNedExcel'])->name('scrubber.ned.export-excel');
    Route::get('/scrubber/ned/export-pdf', [App\Http\Controllers\Rcm\RcmScrubberController::class, 'exportNedPdf'])->name('scrubber.ned.export-pdf');

    // CSOP (OPD Claim)
    Route::get('/csop', [App\Http\Controllers\Rcm\RcmCsopController::class, 'index'])->name('csop.index');
    Route::get('/csop/{vn}', [App\Http\Controllers\Rcm\RcmCsopController::class, 'show'])->name('csop.show');
    Route::post('/csop/export-data', [App\Http\Controllers\Rcm\RcmCsopController::class, 'exportBatch'])->name('csop.export-data');
    Route::get('/csop-report/summary-excel', [App\Http\Controllers\Rcm\RcmCsopController::class, 'exportSummaryExcel'])->name('csop.summary-excel');
    Route::get('/csop-report/summary-pdf', [App\Http\Controllers\Rcm\RcmCsopController::class, 'exportSummaryPdf'])->name('csop.summary-pdf');

    // CIPN (IPD Claim)
    Route::get('/cipn', [App\Http\Controllers\Rcm\RcmCipnController::class, 'index'])->name('cipn.index');
    Route::post('/cipn/export-data', [App\Http\Controllers\Rcm\RcmCipnController::class, 'exportBatch'])->name('cipn.export-data');
    Route::get('/cipn-report/summary-excel', [App\Http\Controllers\Rcm\RcmCipnController::class, 'exportSummaryExcel'])->name('cipn.summary-excel');
    Route::get('/cipn-report/summary-pdf', [App\Http\Controllers\Rcm\RcmCipnController::class, 'exportSummaryPdf'])->name('cipn.summary-pdf');

    // Auto Sync (REP & STM)
    Route::post('/auto-sync/one-click-sync', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'oneClickSync'])->name('auto-sync.one-click-sync');
    Route::post('/auto-sync/save-totp', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'saveTotp'])->name('auto-sync.save-totp');
    Route::post('/auto-sync/decode-migration', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'decodeMigration'])->name('auto-sync.decode-migration');
    Route::post('/auto-sync/download', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'triggerDownload'])->name('auto-sync.download');
    Route::post('/auto-sync/scan-folder', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'scanFolder'])->name('auto-sync.scan-folder');
    Route::post('/auto-sync/historical/verify', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'verifyHistorical'])->name('auto-sync.historical-verify');
    Route::post('/auto-sync/historical/start', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'startHistoricalSync'])->name('auto-sync.historical-start');
    Route::post('/auto-sync/historical/step', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'stepHistoricalSync'])->name('auto-sync.historical-step');
    Route::get('/auto-sync/historical/status', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'getHistoricalStatus'])->name('auto-sync.historical-status');
    Route::post('/auto-sync/historical/pause', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'pauseHistoricalSync'])->name('auto-sync.historical-pause');
    Route::post('/auto-sync/historical/reset', [App\Http\Controllers\Rcm\RcmAutoSyncController::class, 'resetHistoricalSync'])->name('auto-sync.historical-reset');

    // Reconciliation & Appeals
    Route::get('/reconcile', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'index'])->name('reconcile.index');
    Route::post('/reconcile/upload-stm', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'uploadStm'])->name('reconcile.upload');
    Route::post('/reconcile/auto-settle', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'autoSettle'])->name('reconcile.auto-settle');
    Route::get('/reconcile/c-deny/{code}/cases', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'cDenyCases'])->name('reconcile.c-deny-cases');
    Route::get('/reconcile/c-deny-search', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'searchCDeny'])->name('reconcile.c-deny-search');
    Route::post('/reconcile/appeal/{id}', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'createAppeal'])->name('reconcile.appeal');
    Route::get('/reconcile-report/excel', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'exportExcel'])->name('reconcile.export-excel');
    Route::get('/reconcile-report/pdf', [App\Http\Controllers\Rcm\RcmReconcileController::class, 'exportPdf'])->name('reconcile.export-pdf');

    // SMT (Smart Money Transfer) — การจ่ายเงิน สปสช. (อปท. / บัตรทอง UC / กองทุนไตวายเรื้อรัง CKD)
    Route::prefix('smt')->name('smt.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmSmtController::class, 'index'])->name('index');
        Route::post('/sync', [App\Http\Controllers\Rcm\RcmSmtController::class, 'sync'])->name('sync');
        Route::post('/sync-pdfs', [App\Http\Controllers\Rcm\RcmSmtController::class, 'syncPdfs'])->name('sync-pdfs');
        Route::get('/export', [App\Http\Controllers\Rcm\RcmSmtController::class, 'exportExcel'])->name('export');
        Route::get('/detail', [App\Http\Controllers\Rcm\RcmSmtController::class, 'showDetail'])->name('detail');
        Route::get('/rep-cases', [App\Http\Controllers\Rcm\RcmSmtController::class, 'getRepCases'])->name('rep-cases');
        Route::get('/{id}/pdf/view', [App\Http\Controllers\Rcm\RcmSmtController::class, 'viewPdf'])->name('pdf.view');
        Route::get('/{id}/pdf/download', [App\Http\Controllers\Rcm\RcmSmtController::class, 'downloadPdf'])->name('pdf.download');
    });

    // เปรียบเทียบข้อมูลรายเดือน 3 ฝ่าย (HOSxP vs REP vs STM)
    Route::prefix('monthly-reconcile')->name('monthly.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmMonthlyComparisonController::class, 'index'])->name('index');
        Route::get('/drill-down', [App\Http\Controllers\Rcm\RcmMonthlyComparisonController::class, 'drillDown'])->name('drill-down');
        Route::get('/export-excel', [App\Http\Controllers\Rcm\RcmMonthlyComparisonController::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Rcm\RcmMonthlyComparisonController::class, 'exportPdf'])->name('export-pdf');
    });

    // เปรียบเทียบข้อมูลไตเทียม 3 ฝ่าย (HOSxP 021 vs e-Claim REP vs NHSO SMT เงินโอนจริง)
    Route::prefix('dialysis')->name('dialysis.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmDialysisController::class, 'index'])->name('index');
        Route::get('/drill-down', [App\Http\Controllers\Rcm\RcmDialysisController::class, 'drillDown'])->name('drill-down');
        Route::get('/export-excel', [App\Http\Controllers\Rcm\RcmDialysisController::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Rcm\RcmDialysisController::class, 'exportPdf'])->name('export-pdf');
    });

    // เปรียบเทียบข้อมูลสิทธิบัตรทอง (UC) 3 ฝ่าย (HOSxP vs e-Claim REP vs e-Claim STM อนุมัติจ่าย)
    Route::prefix('uc')->name('uc.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmUcController::class, 'index'])->name('index');
        Route::get('/drill-down', [App\Http\Controllers\Rcm\RcmUcController::class, 'drillDown'])->name('drill-down');
        Route::post('/sync-stm', [App\Http\Controllers\Rcm\RcmUcController::class, 'syncStm'])->name('sync-stm');
        Route::post('/sync-smt', [App\Http\Controllers\Rcm\RcmUcController::class, 'syncSmt'])->name('sync-smt');
        Route::post('/sync-portal', [App\Http\Controllers\Rcm\RcmUcController::class, 'syncPortal'])->name('sync-portal');
        Route::post('/import-rep', [App\Http\Controllers\Rcm\RcmUcController::class, 'importRep'])->name('import-rep');
        Route::get('/export-excel', [App\Http\Controllers\Rcm\RcmUcController::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Rcm\RcmUcController::class, 'exportPdf'])->name('export-pdf');
    });

    // เปรียบเทียบข้อมูลสิทธิบัตรทอง รพ.ค่าย (03) 3 ฝ่าย (HOSxP vs e-Claim REP vs e-Claim STM)
    Route::prefix('uc-hospital')->name('uc-hospital.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'index'])->name('index');
        Route::get('/drill-down', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'drillDown'])->name('drill-down');
        Route::post('/sync-stm', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'syncStm'])->name('sync-stm');
        Route::post('/sync-portal', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'syncPortal'])->name('sync-portal');
        Route::get('/export-excel', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Rcm\RcmUcHospitalController::class, 'exportPdf'])->name('export-pdf');
    });

    // File Patch (ปรับปรุงแฟ้ม New E-Claim)
    Route::prefix('file-patch')->name('file-patch.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'index'])->name('index');
        Route::post('/scan', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'scan'])->name('scan');
        Route::post('/execute', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'execute'])->name('execute');
        Route::post('/log-client-batch', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'logClientBatch'])->name('log-client-batch');
        Route::get('/batch/{batchId}', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'getBatchItems'])->name('batch-items');
        Route::get('/export/{batchId}', [App\Http\Controllers\Rcm\RcmFilePatchController::class, 'exportCsv'])->name('export');
    });

    // ศูนย์รวมนำเข้าข้อมูลและดึงข้อมูลอัตโนมัติ (Centralized Import & Auto-Sync Center)
    Route::prefix('import')->name('import.')->group(function () {
        Route::get('/', [App\Http\Controllers\Rcm\RcmImportController::class, 'index'])->name('index');
        Route::post('/sync-all', [App\Http\Controllers\Rcm\RcmImportController::class, 'oneClickSyncAll'])->name('sync-all');
        Route::post('/sync-scheme', [App\Http\Controllers\Rcm\RcmImportController::class, 'syncScheme'])->name('sync-scheme');
        Route::post('/upload', [App\Http\Controllers\Rcm\RcmImportController::class, 'uploadFiles'])->name('upload');
        Route::get('/batch/{id}/items', [App\Http\Controllers\Rcm\RcmImportController::class, 'batchItems'])->name('batch-items');
        Route::get('/export-excel', [App\Http\Controllers\Rcm\RcmImportController::class, 'exportExcel'])->name('export-excel');
        Route::get('/export-pdf', [App\Http\Controllers\Rcm\RcmImportController::class, 'exportPdf'])->name('export-pdf');
    });
});

// Deception / Canary Trap routes (detect automated scanners & AI pentesting agents with zero false positives)
foreach ([
    '/backup.sql',
    '/db_backup.sql',
    '/swagger.json',
    '/v2/api-docs',
    '/api/v1/debug/users',
    '/actuator/env',
    '/phpinfo.php',
    '/admin-backup.zip',
] as $canaryPath) {
    Route::any($canaryPath, [App\Http\Controllers\Firewall\CanaryTrapController::class, 'trap']);
}










