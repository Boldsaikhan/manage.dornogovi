<?php

use App\Http\Controllers\Auth\PhonePasswordResetController;
use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\StorageBrowserController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserAccessController;
use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AnnualLeaveController;
use App\Http\Controllers\AnnualLeaveNoticeController;
use App\Http\Controllers\AppLockController;
use App\Http\Controllers\AwardController;
use App\Http\Controllers\AwardTypeController;
use App\Http\Controllers\CredentialController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecreeController;
use App\Http\Controllers\DepartmentDashboardController;
use App\Http\Controllers\DesktopAppController;
use App\Http\Controllers\DocumentStandardController;
use App\Http\Controllers\FileLibraryController;
use App\Http\Controllers\LaunchController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaveSlipController;
use App\Http\Controllers\LegalStructureController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\ModuleResourceController;
use App\Http\Controllers\ReportCatalogController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhoneDirectoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SectorIndicatorController;
use App\Http\Controllers\PwaManifestController;
use App\Http\Controllers\RegulationCategoryController;
use App\Http\Controllers\SystemViewController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\ForeignTripPrintController;
use App\Http\Controllers\TimeRegistryController;
use App\Http\Controllers\TravelAssignmentSheetController;
use App\Http\Controllers\UndoController;
use App\Http\Controllers\VaultController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\WorkGroupController;
use App\Support\HomeRedirect;
use Illuminate\Support\Facades\Route;

Route::get('/manifest.webmanifest', PwaManifestController::class);

// Ширээний програмын хувилбар — суулгац шинэчлэлтээ шалгана.
Route::get('/desktop/version', [DesktopAppController::class, 'version'])->name('desktop.version');

/*
 * Нэвтрэх хуудас удаан нээлттэй байхад сешн дуусаж, CSRF токен хүчингүй
 * болдог. Хуудас нь үүнийг тогтмол дуудаж сешнээ сэргээнэ.
 */
Route::get('/session/keep-alive', fn () => response()->json(['ok' => true]))
    ->middleware('throttle:30,1')
    ->name('session.keep-alive');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(HomeRedirect::routeName());
    }

    // Танилцуулга хуудасгүй — шууд нэвтрэх.
    return redirect()->route('login');
})->name('home');

// CSP зөрчлийн мэдэгдэл — хөтөч өөрөө илгээнэ (нэвтрэх шаардлагагүй).
Route::post('/csp-report', [\App\Http\Controllers\CspReportController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('csp.report');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dept-dashboard', [DepartmentDashboardController::class, 'index'])->name('dept.dashboard');

    Route::post('/vault/unlock', [VaultController::class, 'unlock'])->name('vault.unlock');
    Route::post('/vault/unlock/qr', [VaultController::class, 'createUnlockQr'])
        ->middleware('throttle:30,1')
        ->name('vault.unlock.qr.create');
    Route::get('/vault/unlock/qr/{token}/status', [VaultController::class, 'unlockQrStatus'])
        ->middleware('throttle:240,1')
        ->name('vault.unlock.qr.status');
    Route::post('/vault/lock', [VaultController::class, 'lock'])->name('vault.lock');

    Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'publicKey'])->name('push.vapid');
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/clear', [NotificationController::class, 'clear'])->name('notifications.clear');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::post('/app-lock', [AppLockController::class, 'lock'])->name('app.lock');
    Route::post('/app-lock/dismiss-reload', [AppLockController::class, 'dismissReload'])->name('app.lock.dismiss-reload');
    Route::post('/app-unlock', [AppLockController::class, 'unlock'])->name('app.unlock');
    Route::post('/app-unlock-password', [AppLockController::class, 'unlockWithPassword'])->name('app.unlock.password');

    Route::post('/credentials', [CredentialController::class, 'store'])->name('credentials.store');
    Route::delete('/credentials/{system}', [CredentialController::class, 'destroy'])->name('credentials.destroy');
    Route::post('/credentials/{system}/reveal', [CredentialController::class, 'reveal'])->name('credentials.reveal');

    Route::get('/uureg', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/uureg/logs', [TaskController::class, 'logs'])->name('tasks.logs');
    Route::get('/uureg/export', [TaskController::class, 'export'])->name('tasks.export');
    Route::post('/uureg/sources', [TaskController::class, 'storeSource'])->name('tasks.sources.store');
    Route::delete('/uureg/sources/{source}', [TaskController::class, 'destroySource'])->name('tasks.sources.destroy');
    Route::post('/uureg', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/uureg/bulk', [TaskController::class, 'bulkUpdate'])->name('tasks.bulk');
    Route::patch('/uureg/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/uureg/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('/uureg/documents', [TaskController::class, 'storeDocument'])->name('tasks.documents.store');
    Route::post('/uureg/documents/preview', [TaskController::class, 'previewDocument'])->name('tasks.documents.preview');
    Route::get('/uureg/documents/{document}/download', [TaskController::class, 'downloadDocument'])->name('tasks.documents.download');
    Route::post('/uureg/documents/{document}/import', [TaskController::class, 'importDocument'])->name('tasks.documents.import');
    Route::delete('/uureg/documents/{document}', [TaskController::class, 'destroyDocument'])->name('tasks.documents.destroy');

    Route::get('/phone-directory', [PhoneDirectoryController::class, 'index'])->name('phone-directory.index');
    Route::post('/phone-directory', [PhoneDirectoryController::class, 'store'])->name('phone-directory.store');
    Route::get('/phone-directory/export', [PhoneDirectoryController::class, 'export'])->name('phone-directory.export');
    Route::post('/phone-directory/import', [PhoneDirectoryController::class, 'import'])->name('phone-directory.import');
    Route::patch('/phone-directory/category', [PhoneDirectoryController::class, 'updateCategory'])->name('phone-directory.category');
    Route::patch('/phone-directory/group', [PhoneDirectoryController::class, 'renameGroup'])->name('phone-directory.group');
    Route::patch('/phone-directory/reorder', [PhoneDirectoryController::class, 'reorder'])->name('phone-directory.reorder');
    Route::patch('/phone-directory/reorder-row', [PhoneDirectoryController::class, 'reorderRow'])->name('phone-directory.reorder-row');
    // Parameterized routes last — otherwise "category"/"export" match as {entry}.
    Route::patch('/phone-directory/{entry}/field', [PhoneDirectoryController::class, 'updateField'])
        ->name('phone-directory.field');
    Route::patch('/phone-directory/{entry}', [PhoneDirectoryController::class, 'update'])->name('phone-directory.update');
    Route::delete('/phone-directory/{entry}', [PhoneDirectoryController::class, 'destroy'])->name('phone-directory.destroy');

    Route::get('/modules/leaves', [LeaveController::class, 'index'])->name('leaves.index');
    Route::get('/modules/leaves/export', [LeaveController::class, 'export'])->name('leaves.export');
    Route::get('/modules/leaves/logs', [LeaveController::class, 'logs'])->name('leaves.logs');
    Route::get('/modules/leaves/person', [LeaveController::class, 'person'])->name('leaves.person');
    Route::patch('/modules/leaves/limits', [LeaveController::class, 'updateLimits'])->name('leaves.limits.update');
    Route::post('/modules/leaves', [LeaveController::class, 'store'])->name('leaves.store');
    Route::patch('/modules/leaves/{leave}', [LeaveController::class, 'update'])->name('leaves.update');
    Route::delete('/modules/leaves/{leave}', [LeaveController::class, 'destroy'])->name('leaves.destroy');
    Route::get('/modules/leaves/{leave}/slip', [LeaveSlipController::class, 'show'])->name('leaves.slip');

    Route::get('/modules/annual-leaves', [AnnualLeaveController::class, 'index'])->name('annual-leaves.index');
    Route::get('/modules/annual-leaves/export', [AnnualLeaveController::class, 'export'])->name('annual-leaves.export');
    Route::get('/modules/annual-leaves/logs', [AnnualLeaveController::class, 'logs'])->name('annual-leaves.logs');
    Route::post('/modules/annual-leaves', [AnnualLeaveController::class, 'store'])->name('annual-leaves.store');
    Route::patch('/modules/annual-leaves/{annualLeave}', [AnnualLeaveController::class, 'update'])->name('annual-leaves.update');
    Route::delete('/modules/annual-leaves/{annualLeave}', [AnnualLeaveController::class, 'destroy'])->name('annual-leaves.destroy');
    Route::get('/modules/annual-leaves/{annualLeave}/notice', [AnnualLeaveNoticeController::class, 'show'])->name('annual-leaves.notice');
    Route::patch('/modules/annual-leaves/{annualLeave}/notice-text', [AnnualLeaveNoticeController::class, 'updateText'])->name('annual-leaves.notice.text');

    Route::get('/modules/awards', [AwardController::class, 'index'])->name('awards.index');
    Route::get('/modules/awards/logs', [AwardController::class, 'logs'])->name('awards.logs');
    Route::get('/modules/awards/export', [AwardController::class, 'export'])->name('awards.export');
    Route::post('/modules/awards/import/preview', [AwardController::class, 'importPreview'])->name('awards.import.preview');
    Route::post('/modules/awards/import', [AwardController::class, 'importStore'])->name('awards.import.store');
    Route::post('/modules/awards', [AwardController::class, 'store'])->name('awards.store');
    Route::post('/modules/awards/types', [AwardTypeController::class, 'store'])->name('awards.types.store');
    Route::patch('/modules/awards/types/{awardType}', [AwardTypeController::class, 'update'])->name('awards.types.update');
    Route::delete('/modules/awards/types/{awardType}', [AwardTypeController::class, 'destroy'])->name('awards.types.destroy');
    Route::patch('/modules/awards/{award}', [AwardController::class, 'update'])->name('awards.update');
    Route::delete('/modules/awards/{award}', [AwardController::class, 'destroy'])->name('awards.destroy');

    // Цаг бүртгэл — ээлжийн амралт, томилолт, чөлөөг нэг хүснэгтэд уншина.
    Route::get('/modules/time-registry', [TimeRegistryController::class, 'index'])->name('time-registry.index');
    Route::get('/modules/time-registry/export', [TimeRegistryController::class, 'export'])->name('time-registry.export');

    Route::get('/modules/assignments', [ModuleResourceController::class, 'index'])->name('assignments.index');
    Route::get('/modules/assignments/{assignment}/sheet', [TravelAssignmentSheetController::class, 'show'])->name('assignments.sheet');
    Route::patch('/modules/assignments/{assignment}/sheet', [TravelAssignmentSheetController::class, 'updateText'])->name('assignments.sheet.text');
    Route::get('/modules/regulations', [ModuleResourceController::class, 'index'])->name('regulations.index');
    Route::post('/modules/regulations/categories', [RegulationCategoryController::class, 'store'])->name('regulations.categories.store');
    Route::patch('/modules/regulations/categories/{category}', [RegulationCategoryController::class, 'update'])->name('regulations.categories.update');
    Route::delete('/modules/regulations/categories/{category}', [RegulationCategoryController::class, 'destroy'])->name('regulations.categories.destroy');
    Route::post('/undo', [UndoController::class, 'store'])->name('undo.store');
    Route::post('/redo', [UndoController::class, 'redo'])->name('redo.store');

    Route::get('/modules/decrees', [DecreeController::class, 'index'])->name('decrees.index');
    Route::get('/modules/decrees/logs', [DecreeController::class, 'logs'])->name('decrees.logs');
    Route::post('/modules/decrees/import/preview', [DecreeController::class, 'importPreview'])->name('decrees.import.preview');
    Route::post('/modules/decrees/import', [DecreeController::class, 'importStore'])->name('decrees.import.store');
    Route::get('/modules/decrees/print', [DecreeController::class, 'print'])->name('decrees.print');
    Route::get('/modules/decrees/export', [DecreeController::class, 'export'])->name('decrees.export');
    Route::post('/modules/decrees', [DecreeController::class, 'store'])->name('decrees.store');
    Route::patch('/modules/decrees/{decree}', [DecreeController::class, 'update'])->name('decrees.update');
    Route::post('/modules/decrees/{decree}/image', [DecreeController::class, 'uploadImage'])->name('decrees.image.upload');
    Route::get('/modules/decrees/{decree}/image', [DecreeController::class, 'showImage'])->name('decrees.image.show');
    Route::delete('/modules/decrees/{decree}/image', [DecreeController::class, 'destroyImage'])->name('decrees.image.destroy');
    Route::delete('/modules/decrees/{decree}', [DecreeController::class, 'destroy'])->name('decrees.destroy');
    Route::get('/modules/contracts', [ModuleResourceController::class, 'index'])->name('contracts.index');
    Route::get('/modules/legal_acts', [ModuleResourceController::class, 'index'])->name('legal-acts.index');
    Route::get('/legal-structure', [LegalStructureController::class, 'index'])->name('legal-structure.index');
    Route::patch('/legal-structure/{user}', [LegalStructureController::class, 'update'])->name('legal-structure.update');

    // Салбарын үзүүлэлт — нэгж бүрийн суурь тоон мэдээлэл.
    Route::get('/modules/legal_acts/indicators', [SectorIndicatorController::class, 'index'])
        ->name('indicators.index');
    Route::post('/modules/legal_acts/indicators', [SectorIndicatorController::class, 'store'])
        ->name('indicators.store');
    Route::patch('/modules/legal_acts/indicators/{indicator}', [SectorIndicatorController::class, 'update'])
        ->name('indicators.update');
    Route::patch('/modules/legal_acts/indicators/{indicator}/value', [SectorIndicatorController::class, 'updateValue'])
        ->name('indicators.value');
    Route::get('/modules/legal_acts/indicators/{indicator}/breakdown', [SectorIndicatorController::class, 'breakdown'])
        ->name('indicators.breakdown');
    Route::match(['put', 'post'], '/modules/legal_acts/indicators/{indicator}/breakdown', [SectorIndicatorController::class, 'syncBreakdown'])
        ->name('indicators.breakdown.sync');
    Route::delete('/modules/legal_acts/indicators/{indicator}', [SectorIndicatorController::class, 'destroy'])
        ->name('indicators.destroy');
    Route::post('/modules/legal_acts/indicator-categories', [SectorIndicatorController::class, 'storeCategory'])
        ->name('indicators.categories.store');
    Route::patch('/modules/legal_acts/indicator-categories/{category}', [SectorIndicatorController::class, 'updateCategory'])
        ->name('indicators.categories.update');
    Route::delete('/modules/legal_acts/indicator-categories/{category}', [SectorIndicatorController::class, 'destroyCategory'])
        ->name('indicators.categories.destroy');
    Route::post('/modules/legal_acts/indicator-periods', [SectorIndicatorController::class, 'storePeriod'])
        ->name('indicators.periods.store');
    Route::patch('/modules/legal_acts/indicator-periods/{period}', [SectorIndicatorController::class, 'updatePeriod'])
        ->name('indicators.periods.update');
    Route::delete('/modules/legal_acts/indicator-periods/{period}', [SectorIndicatorController::class, 'destroyPeriod'])
        ->name('indicators.periods.destroy');
    Route::get('/modules/archives', [ModuleResourceController::class, 'index'])->name('archives.index');
    Route::get('/modules/doc_standards', [DocumentStandardController::class, 'index'])->name('doc-standards.index');
    Route::post('/modules/doc_standards/check', [DocumentStandardController::class, 'check'])->name('doc-standards.check');
    Route::get('/modules/doc_standards/{standard:slug}', [DocumentStandardController::class, 'show'])->name('doc-standards.show');
    Route::patch('/document-formats/{format}', [DocumentStandardController::class, 'updateFormat'])->name('document-formats.update');
    Route::post('/document-formats/{format}/default', [DocumentStandardController::class, 'setDefaultFormat'])->name('document-formats.default');
    Route::post('/document-standards', [DocumentStandardController::class, 'storeStandard'])->name('document-standards.store');
    Route::patch('/document-standards/{standard}', [DocumentStandardController::class, 'updateStandard'])->name('document-standards.update');
    Route::post('/document-standards/{standard}/archive', [DocumentStandardController::class, 'archiveStandard'])->name('document-standards.archive');
    Route::delete('/document-standards/{standard}', [DocumentStandardController::class, 'destroyStandard'])->name('document-standards.destroy');
    Route::get('/modules/plans', [ModuleResourceController::class, 'index'])->name('plans.index');
    Route::get('/modules/foreign-trips', [ModuleResourceController::class, 'index'])->name('foreign-trips.index');
    Route::get('/modules/foreign-trips/{foreignTrip}/print', [ForeignTripPrintController::class, 'show'])->name('foreign-trips.print');
    Route::get('/modules/meetings', [MeetingController::class, 'index'])->name('meetings.index');
    Route::post('/modules/meetings', [MeetingController::class, 'store'])->name('meetings.store');
    Route::patch('/modules/meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
    Route::delete('/modules/meetings/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');
    Route::post('/modules/meetings/{meeting}/retry', [MeetingController::class, 'retry'])->name('meetings.retry');
    Route::post('/modules/meetings/{meeting}/audio', [MeetingController::class, 'uploadAudio'])->name('meetings.audio');
    Route::get('/modules/meetings/{meeting}/audio', [MeetingController::class, 'downloadAudio'])->name('meetings.audio.download');
    Route::get('/modules/meetings/{meeting}/audio/stream', [MeetingController::class, 'streamAudio'])->name('meetings.audio.stream');
    Route::get('/modules/meetings/{meeting}/status', [MeetingController::class, 'status'])->name('meetings.status');
    Route::get('/modules/reports', [ReportCatalogController::class, 'index'])->name('reports.index');
    Route::get('/modules/reports/{report}/export', [ReportCatalogController::class, 'export'])->name('reports.export');
    Route::get('/modules/reports/{report}/file', [ReportCatalogController::class, 'file'])->name('reports.file');
    Route::post('/modules/reports/{report}/import/preview', [ReportCatalogController::class, 'importPreview'])->name('reports.import.preview');
    Route::post('/modules/reports/{report}/import', [ReportCatalogController::class, 'importStore'])->name('reports.import.store');
    Route::get('/modules/reports/{report}', [ReportCatalogController::class, 'show'])->name('reports.show');
    Route::patch('/modules/reports/{report}/rows/{index}', [ReportCatalogController::class, 'updateRow'])->name('reports.rows.update');
    Route::patch('/modules/reports/{report}/rows/{index}/approve', [ReportCatalogController::class, 'approveRow'])
        ->name('reports.rows.approve');
    Route::patch('/modules/reports/{report}/schedule', [ReportCatalogController::class, 'updateSchedule'])
        ->name('reports.schedule');
    Route::get('/modules/onboarding', [ModuleResourceController::class, 'index'])->name('onboarding.index');

    // Хуучин хаяг — Системийн тохиргоо → Файлууд руу шилжинэ.
    Route::get('/modules/file-library', [FileLibraryController::class, 'index'])->name('file-library.index');
    Route::post('/modules/file-library', [FileLibraryController::class, 'store'])->name('file-library.store');
    Route::patch('/modules/file-library/{libraryFile}', [FileLibraryController::class, 'update'])->name('file-library.update');
    Route::delete('/modules/file-library/{libraryFile}', [FileLibraryController::class, 'destroy'])->name('file-library.destroy');
    Route::get('/modules/file-library/{libraryFile}/download', [FileLibraryController::class, 'download'])->name('file-library.download');

    Route::get('/modules/{module}/logs', [ModuleResourceController::class, 'logs'])
        ->name('modules.logs');
    // ХХНЖ-ийн гарчгийг ҮЖ-ээс сонгох — бичих үед нь хайна.
    Route::get('/modules/{module}/case-catalog', [ModuleResourceController::class, 'caseCatalog'])
        ->name('modules.case-catalog');
    // Хадгаламжийн нэгжийн гарчгийг ХХНЖ-ийн хэргээс сонгох.
    Route::get('/modules/{module}/case-list', [ModuleResourceController::class, 'caseList'])
        ->name('modules.case-list');
    // Хийсэн үйлдлээ буцаах, дахин хийх.
    Route::post('/modules/{module}/undo', [ModuleResourceController::class, 'undo'])
        ->name('modules.undo');
    Route::post('/modules/{module}/redo', [ModuleResourceController::class, 'redo'])
        ->name('modules.redo');
    Route::get('/modules/{module}/export', [ModuleResourceController::class, 'export'])
        ->name('modules.export');
    Route::post('/modules/{module}/import/preview', [ModuleResourceController::class, 'importPreview'])
        ->name('modules.import.preview');
    Route::post('/modules/{module}/import', [ModuleResourceController::class, 'importStore'])
        ->name('modules.import.store');
    Route::post('/modules/{module}', [ModuleResourceController::class, 'store'])->name('modules.store');
    Route::get('/modules/{module}/{id}/file', [ModuleResourceController::class, 'download'])->name('modules.file');
    Route::post('/modules/{module}/{id}/file', [ModuleResourceController::class, 'uploadFile'])->name('modules.file.upload');
    Route::get('/modules/{module}/{id}/edit', [ModuleResourceController::class, 'editValues'])->name('modules.edit');
    Route::post('/modules/{module}/{id}/field', [ModuleResourceController::class, 'updateField'])->name('modules.field');
    Route::post('/modules/{module}/{id}', [ModuleResourceController::class, 'update'])->name('modules.update');
    Route::delete('/modules/{module}/{id}', [ModuleResourceController::class, 'destroy'])->name('modules.destroy');

    Route::get('/work-groups', [WorkGroupController::class, 'index'])->name('work-groups.index');
    Route::post('/work-groups', [WorkGroupController::class, 'store'])->name('work-groups.store');
    Route::post('/work-groups/{workGroup}/tasks', [WorkGroupController::class, 'storeTask'])->name('work-groups.tasks.store');
    Route::patch('/work-group-tasks/{task}', [WorkGroupController::class, 'updateTask'])->name('work-groups.tasks.update');

    Route::get('/ai', [AiAssistantController::class, 'index'])->name('ai.index');
    Route::post('/ai/ask', [AiAssistantController::class, 'ask'])->name('ai.ask');
    Route::get('/ai/jump', [AiAssistantController::class, 'jump'])->middleware('throttle:120,1')->name('ai.jump');
    Route::get('/ai/panel', [AiAssistantController::class, 'panel'])->name('ai.panel');
    Route::post('/ai/panel/ask', [AiAssistantController::class, 'panelAsk'])->name('ai.panel.ask');
    Route::post('/ai/confirm', [AiAssistantController::class, 'confirm'])->name('ai.confirm');
    Route::post('/ai/conversations', [AiAssistantController::class, 'newConversation'])->name('ai.conversations.store');

    // Windows ширээний програмын суулгац.
    Route::get('/desktop/download', [DesktopAppController::class, 'download'])->name('desktop.download');
    Route::post('/desktop/upload', [DesktopAppController::class, 'upload'])->name('desktop.upload');
    Route::get('/systems/{system}/launch', LaunchController::class)->name('systems.launch');
    Route::get('/systems/{system}/credential', [SystemViewController::class, 'credential'])->name('systems.credential');
    Route::get('/systems/{system}', [SystemViewController::class, 'show'])->name('systems.show');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/systems', [SystemSettingsController::class, 'index'])->name('systems.index');
        Route::post('/systems', [SystemSettingsController::class, 'store'])->name('systems.store');
        Route::patch('/systems/reorder', [SystemSettingsController::class, 'reorder'])->name('systems.reorder');
        Route::patch('/systems/{system}', [SystemSettingsController::class, 'update'])->name('systems.update');
        Route::patch('/systems/{system}/viewers', [SystemSettingsController::class, 'updateViewers'])->name('systems.viewers');
        Route::delete('/systems/{system}', [SystemSettingsController::class, 'destroy'])->name('systems.destroy');
        Route::post('/systems/{system}/check-embed', [SystemSettingsController::class, 'checkEmbed'])->name('systems.check-embed');
        Route::post('/systems/{system}/detect-login', [SystemSettingsController::class, 'detectLoginForm'])->name('systems.detect-login');
        Route::patch('/phone-directory/{entry}/account', [UserAccessController::class, 'updateDirectoryAccount'])->name('phone-directory.account');
        Route::patch('/ai-settings', [SystemSettingsController::class, 'updateAi'])->name('ai-settings.update');
        Route::patch('/verify-settings', [SystemSettingsController::class, 'updateVerify'])->name('verify-settings.update');
        Route::post('/verify-settings/test', [SystemSettingsController::class, 'testVerify'])->middleware('throttle:20,1')->name('verify-settings.test');
        Route::patch('/genitive', [SystemSettingsController::class, 'updateGenitive'])->name('genitive.update');
        Route::post('/genitive/test', [SystemSettingsController::class, 'testGenitive'])->name('genitive.test');
        Route::patch('/menu-settings', [SystemSettingsController::class, 'updateMenus'])->name('menu-settings.update');
        Route::patch('/desktop-settings', [SystemSettingsController::class, 'updateDesktop'])->name('desktop-settings.update');
        Route::patch('/seasonal-theme', [SystemSettingsController::class, 'updateSeasonal'])->name('seasonal-theme.update');

        // Албан хаагч бүрийн нэвтрэх мэдээллийн сан.
        Route::post('/vault/users/{user}/open', [SystemSettingsController::class, 'openUserVault'])->name('vault.users.open');
        Route::post('/vault/users/{user}/close', [SystemSettingsController::class, 'closeUserVault'])->name('vault.users.close');

        Route::get('/users', [UserAccessController::class, 'index'])->name('users.index');
        Route::post('/users/provision-heltes', [UserAccessController::class, 'provisionHeltes'])->name('users.provision-heltes');
        Route::patch('/users/{user}', [UserAccessController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/password', [UserAccessController::class, 'updatePassword'])->name('users.password');
        Route::patch('/users/{user}/login', [UserAccessController::class, 'syncLogin'])->name('users.login');
        Route::post('/users/sync-logins', [UserAccessController::class, 'syncAllLogins'])->name('users.sync-logins');
        Route::post('/roles', [UserAccessController::class, 'storeRole'])->name('roles.store');
        Route::patch('/roles/{role}', [UserAccessController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [UserAccessController::class, 'destroyRole'])->name('roles.destroy');

        // Өгөгдлийн сангийн үзүүлэлт / нөөц.
        Route::get('/database', [DatabaseBackupController::class, 'index'])->name('database.index');
        Route::get('/database/download', [DatabaseBackupController::class, 'download'])
            ->middleware('throttle:6,1')
            ->name('database.download');

        // Файлын сан — хавтас/зураг үзэх.
        Route::get('/storage/browse', [StorageBrowserController::class, 'browse'])->name('storage.browse');
        Route::get('/storage/preview', [StorageBrowserController::class, 'preview'])->name('storage.preview');
        Route::get('/storage/download', [StorageBrowserController::class, 'download'])->name('storage.download');
    });

    // Системийн алдааны бүртгэл — зөвхөн админ.
    Route::get('/admin/logs', [\App\Http\Controllers\Admin\SystemLogController::class, 'index'])
        ->name('admin.logs');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::delete('/profile/sessions', [ProfileController::class, 'destroyOtherSessions'])
        ->name('profile.sessions.destroy-others');
    Route::delete('/profile/sessions/{session}', [ProfileController::class, 'destroySession'])
        ->name('profile.sessions.destroy');
});

require __DIR__.'/auth.php';

// verify.mn-ээс ирэх баталгаажуулалтын мэдэгдэл (нууц түлхүүр хаягтаа шингэсэн).
// verify.mn нь GET-ээр дуудна (бие, гарын үсэггүй). POST-ыг ч хүлээж авна.
Route::match(['get', 'post'], '/webhooks/verify-mn/{secret}', [PhonePasswordResetController::class, 'callback'])
    ->middleware('throttle:300,1')
    ->name('verify.callback');
