<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Auth\UserInvitationController;
use App\Http\Controllers\Auth\RegisterUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\IntegrationSettingsController;
use App\Http\Controllers\LoginHistoryController;
use App\Http\Controllers\ManualGuideController;
use App\Http\Controllers\ModuleApprovalController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectGanttController;
use App\Http\Controllers\ProjectPhaseController;
use App\Http\Controllers\RequirementController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\SavedFindingViewController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TestCaseAssignmentController;
use App\Http\Controllers\TestCaseAutomationController;
use App\Http\Controllers\TestCaseBulkController;
use App\Http\Controllers\TestCaseCommentController;
use App\Http\Controllers\TestCaseController;
use App\Http\Controllers\TestCaseEvidenceController;
use App\Http\Controllers\TestCaseExportController;
use App\Http\Controllers\TestCaseImportController;
use App\Http\Controllers\TestCaseRequirementController;
use App\Http\Controllers\TestCaseRunController;
use App\Http\Controllers\TestCaseStepController;
use App\Http\Controllers\TestCaseTagController;
use App\Http\Controllers\TestCaseVersionController;
use App\Http\Controllers\StepTemplateController;
use App\Http\Controllers\TestProjectController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UatCycleController;
use App\Http\Controllers\UatFindingAnalyticsController;
use App\Http\Controllers\UatFindingAttachmentController;
use App\Http\Controllers\UatFindingBulkController;
use App\Http\Controllers\UatFindingCommentController;
use App\Http\Controllers\UatFindingController;
use App\Http\Controllers\UatFindingImportController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.verify');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');


    Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])->name('auth.sso.redirect');
    Route::get('/auth/sso/callback', [SsoController::class, 'callback'])->name('auth.sso.callback');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/guide/{token}', [ManualGuideController::class, 'shared'])->name('manual-guide.shared');

Route::get('/invitation/{token}', [UserInvitationController::class, 'show'])->name('invitation.accept');
Route::post('/invitation/{token}', [UserInvitationController::class, 'accept'])->name('invitation.accept.store');

Route::middleware(['auth', 'password.changed', 'not.stakeholder'])->group(function () {
    Route::redirect('/', '/dashboard');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/reports/quality', [\App\Http\Controllers\QualityReportController::class, 'index'])->name('reports.quality');
    Route::get('/portal', [\App\Http\Controllers\PortalController::class, 'index'])->name('portal');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
    Route::get('/search', GlobalSearchController::class)->name('search');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/delete-read', [NotificationController::class, 'destroyRead'])->name('notifications.delete-read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

    Route::middleware('not.developer')->group(function () {
        Route::get('/test-cases/quick-run', [TestCaseController::class, 'quickRun'])->name('test-cases.quick-run');
        Route::get('/test-cases/risk', [TestCaseController::class, 'risk'])->name('test-cases.risk');
        Route::get('/test-cases/duplicates', [\App\Http\Controllers\TestCaseDuplicateController::class, 'index'])->name('test-cases.duplicates');
        Route::post('/test-cases/duplicates/merge', [\App\Http\Controllers\TestCaseDuplicateController::class, 'merge'])->name('test-cases.duplicates.merge');
        Route::post('/test-cases/duplicates/ignore', [\App\Http\Controllers\TestCaseDuplicateController::class, 'ignore'])->name('test-cases.duplicates.ignore');
        Route::get('/test-cases/import', [TestCaseImportController::class, 'create'])->name('test-cases.import');
        Route::post('/test-cases/import', [TestCaseImportController::class, 'store'])->name('test-cases.import.store');
        Route::post('/test-cases/import/preview', [TestCaseImportController::class, 'preview'])->name('test-cases.import.preview');
        Route::post('/test-cases/import/confirm', [TestCaseImportController::class, 'confirm'])->name('test-cases.import.confirm');
        Route::get('/test-cases/template', [TestCaseImportController::class, 'template'])->name('test-cases.template');
        Route::post('/test-cases/bulk-update', [TestCaseBulkController::class, 'update'])->name('test-cases.bulk-update');
        Route::post('/test-cases/bulk-delete', [TestCaseBulkController::class, 'destroy'])->name('test-cases.bulk-delete');
        Route::post('/test-cases/bulk-copy', [TestCaseBulkController::class, 'copy'])->name('test-cases.bulk-copy');
        Route::post('/test-cases/bulk-regression', [TestCaseBulkController::class, 'regression'])->name('test-cases.bulk-regression');
        Route::get('/test-cases/deleted', [TestCaseController::class, 'deleted'])->name('test-cases.deleted');
        Route::post('/test-cases/deleted/{id}/restore', [TestCaseController::class, 'restore'])->name('test-cases.restore');
        Route::post('/test-cases/bulk-assign-cycle', [TestCaseBulkController::class, 'assignCycle'])->name('test-cases.bulk-assign-cycle');
        Route::post('/test-cases/bulk-assign-requirement', [TestCaseBulkController::class, 'assignRequirement'])->name('test-cases.bulk-assign-requirement');
        Route::post('/test-cases/bulk-assign-tag', [TestCaseBulkController::class, 'assignTag'])->name('test-cases.bulk-assign-tag');
        Route::get('/test-cases/{test_case}/versions', [TestCaseVersionController::class, 'index'])->name('test-cases.versions.index');
        Route::post('/test-cases/{test_case}/versions', [TestCaseVersionController::class, 'store'])->name('test-cases.versions.store');
        Route::post('/step-templates', [StepTemplateController::class, 'store'])->name('step-templates.store');
        Route::delete('/step-templates/{stepTemplate}', [StepTemplateController::class, 'destroy'])->name('step-templates.destroy');
        Route::get('/test-cases/{test_case}/copy', [TestCaseController::class, 'copy'])->name('test-cases.copy');
        Route::patch('/test-cases/{test_case}/quick-update', [TestCaseController::class, 'quickUpdate'])->name('test-cases.quick-update');
        Route::post('/test-cases/{test_case}/runs', [TestCaseRunController::class, 'store'])->name('test-cases.runs.store');
        Route::get('/test-cases/{test_case}/automation', [TestCaseAutomationController::class, 'show'])->name('test-cases.automation.show');
        Route::post('/test-cases/{test_case}/automation/record', [TestCaseAutomationController::class, 'record'])->name('test-cases.automation.record');
        Route::post('/test-cases/{test_case}/automation/stop', [TestCaseAutomationController::class, 'stop'])->name('test-cases.automation.stop');
        Route::post('/test-cases/{test_case}/automation/cancel', [TestCaseAutomationController::class, 'cancel'])->name('test-cases.automation.cancel');
        Route::post('/test-cases/{test_case}/automation/selector-check', [TestCaseAutomationController::class, 'checkSelector'])->name('test-cases.automation.selector-check');
        Route::post('/test-cases/{test_case}/automation/run', [TestCaseAutomationController::class, 'run'])->name('test-cases.automation.run');
        Route::post('/test-cases/{test_case}/automation/run/cancel', [TestCaseAutomationController::class, 'cancelRun'])->name('test-cases.automation.run.cancel');
        Route::post('/test-cases/{test_case}/automation/runs/{run}/retry', [TestCaseAutomationController::class, 'retryRun'])->name('test-cases.automation.run.retry');
        Route::get('/test-cases/{test_case}/automation/status', [TestCaseAutomationController::class, 'status'])->name('test-cases.automation.status');
        Route::delete('/test-cases/{test_case}/automation/recording', [TestCaseAutomationController::class, 'reset'])->name('test-cases.automation.reset');
        Route::put('/test-cases/{test_case}/automation/assertions', [TestCaseAutomationController::class, 'updateAssertions'])->name('test-cases.automation.assertions.update');
        Route::put('/test-cases/{test_case}/automation/checks', [TestCaseAutomationController::class, 'updateChecks'])->name('test-cases.automation.checks.update');
        Route::put('/test-cases/{test_case}/automation/data', [TestCaseAutomationController::class, 'updateTestData'])->name('test-cases.automation.data.update');
        Route::post('/test-cases/{test_case}/automation/versions/{version}/restore', [TestCaseAutomationController::class, 'restoreVersion'])->name('test-cases.automation.versions.restore');
        Route::post('/test-cases/{test_case}/automation/templates', [TestCaseAutomationController::class, 'storeTemplate'])->name('test-cases.automation.templates.store');
        Route::post('/test-cases/{test_case}/automation/templates/apply', [TestCaseAutomationController::class, 'applyTemplate'])->name('test-cases.automation.templates.apply');
        Route::delete('/automation/templates/{template}', [TestCaseAutomationController::class, 'destroyTemplate'])->name('automation.templates.destroy');
        Route::post('/test-cases/{test_case}/automation/steps', [TestCaseAutomationController::class, 'storeStep'])->name('test-cases.automation.steps.store');
        Route::put('/test-cases/{test_case}/automation/steps/{index}', [TestCaseAutomationController::class, 'updateStep'])->name('test-cases.automation.steps.update');
        Route::post('/test-cases/{test_case}/automation/steps/{index}/move', [TestCaseAutomationController::class, 'moveStep'])->name('test-cases.automation.steps.move');
        Route::delete('/test-cases/{test_case}/automation/steps/{index}', [TestCaseAutomationController::class, 'destroyStep'])->name('test-cases.automation.steps.destroy');
        Route::get('/automation', [TestCaseAutomationController::class, 'batchIndex'])->name('automation.batch.index');
        Route::post('/automation/run', [TestCaseAutomationController::class, 'batchRun'])->name('automation.batch.run');
        Route::post('/automation/cancel', [TestCaseAutomationController::class, 'cancelBatch'])->name('automation.batch.cancel');
        Route::get('/automation/status', [TestCaseAutomationController::class, 'batchStatus'])->name('automation.batch.status');
        Route::post('/automation/schedules', [TestCaseAutomationController::class, 'storeSchedule'])->name('automation.schedules.store');
        Route::post('/automation/schedules/{schedule}/toggle', [TestCaseAutomationController::class, 'toggleSchedule'])->name('automation.schedules.toggle');
        Route::delete('/automation/schedules/{schedule}', [TestCaseAutomationController::class, 'destroySchedule'])->name('automation.schedules.destroy');
        Route::put('/test-cases/{test_case}/automation/datasets', [TestCaseAutomationController::class, 'updateDatasets'])->name('test-cases.automation.datasets.update');
        Route::put('/test-cases/{test_case}/automation/settings', [TestCaseAutomationController::class, 'updateSettings'])->name('test-cases.automation.settings.update');
        Route::post('/test-cases/{test_case}/automation/suites', [TestCaseAutomationController::class, 'updateSuites'])->name('test-cases.automation.suites.update');
        Route::get('/test-cases/{test_case}/automation/baseline', [TestCaseAutomationController::class, 'baseline'])->name('test-cases.automation.baseline');
        Route::get('/test-cases/{test_case}/automation/runs/{run}/diff', [TestCaseAutomationController::class, 'runDiff'])->name('test-cases.automation.run.diff');
        Route::post('/automation/suites', [TestCaseAutomationController::class, 'storeSuite'])->name('automation.suites.store');
        Route::delete('/automation/suites/{suite}', [TestCaseAutomationController::class, 'destroySuite'])->name('automation.suites.destroy');
        Route::post('/automation/suites/{suite}/run', [TestCaseAutomationController::class, 'runSuite'])->name('automation.suites.run');
        Route::post('/automation/quarantine/{test_case}', [TestCaseAutomationController::class, 'toggleQuarantine'])->name('automation.quarantine.toggle');
        Route::put('/test-cases/{test_case}/automation/mocks', [TestCaseAutomationController::class, 'updateNetworkMocks'])->name('test-cases.automation.mocks.update');
        Route::post('/test-cases/{test_case}/automation/runs/{run}/approve-baseline', [TestCaseAutomationController::class, 'approveBaseline'])->name('test-cases.automation.run.approve-baseline');
        Route::post('/test-cases/{test_case}/automation/runs/{run}/apply-healing', [TestCaseAutomationController::class, 'applyHealing'])->name('test-cases.automation.run.apply-healing');
        Route::get('/test-cases/{test_case}/api-tests', [\App\Http\Controllers\ApiTestController::class, 'index'])->name('test-cases.api-tests.index');
        Route::post('/test-cases/{test_case}/api-tests', [\App\Http\Controllers\ApiTestController::class, 'store'])->name('test-cases.api-tests.store');
        Route::post('/test-cases/{test_case}/api-tests/{apiTest}/run', [\App\Http\Controllers\ApiTestController::class, 'run'])->name('test-cases.api-tests.run');
        Route::delete('/test-cases/{test_case}/api-tests/{apiTest}', [\App\Http\Controllers\ApiTestController::class, 'destroy'])->name('test-cases.api-tests.destroy');
        Route::get('/test-cases/{test_case}/steps', [TestCaseStepController::class, 'index'])->name('test-case-steps.index');
        Route::post('/test-cases/{test_case}/steps', [TestCaseStepController::class, 'store'])->name('test-case-steps.store');
        Route::post('/test-cases/{test_case}/steps/from-template', [TestCaseStepController::class, 'applyTemplate'])->name('test-case-steps.from-template');
        Route::put('/test-case-steps/{step}', [TestCaseStepController::class, 'update'])->name('test-case-steps.update');
        Route::delete('/test-case-steps/{step}', [TestCaseStepController::class, 'destroy'])->name('test-case-steps.destroy');
        Route::patch('/test-cases/{test_case}/assign', [TestCaseAssignmentController::class, 'update'])->name('test-cases.assign');
        Route::post('/test-cases/{test_case}/tags', [TestCaseTagController::class, 'store'])->name('test-cases.tags.store');
        Route::delete('/test-cases/{test_case}/tags/{tag}', [TestCaseTagController::class, 'destroy'])->name('test-cases.tags.destroy');
        Route::post('/test-cases/{test_case}/requirements', [TestCaseRequirementController::class, 'store'])->name('test-cases.requirements.store');
        Route::post('/test-cases/{test_case}/requirements/sync', [TestCaseRequirementController::class, 'sync'])->name('test-cases.requirements.sync');
        Route::delete('/test-cases/{test_case}/requirements/{requirement}', [TestCaseRequirementController::class, 'destroy'])->name('test-cases.requirements.destroy');
        Route::post('/test-cases/{test_case}/evidence', [TestCaseEvidenceController::class, 'store'])->name('test-cases.evidence.store');
        Route::get('/test-cases/{test_case}/evidence/zip', [TestCaseEvidenceController::class, 'downloadAll'])->name('test-cases.evidence.zip');
        Route::get('/test-cases/{test_case}/guide-steps', [TestCaseEvidenceController::class, 'steps'])->name('test-cases.guide-steps.edit');
        Route::put('/test-cases/{test_case}/guide-steps', [TestCaseEvidenceController::class, 'updateSteps'])->name('test-cases.guide-steps.update');
        Route::put('/test-cases/{test_case}/evidence/{evidence}', [TestCaseEvidenceController::class, 'update'])->name('test-cases.evidence.update');
        Route::delete('/test-cases/{test_case}/evidence/{evidence}', [TestCaseEvidenceController::class, 'destroy'])->name('test-cases.evidence.destroy');

        Route::get('/export', [TestCaseExportController::class, 'index'])->name('export.index');
        Route::get('/export/download', [TestCaseExportController::class, 'download'])->name('export.download');
        Route::get('/export/pdf', [TestCaseExportController::class, 'downloadPdf'])->name('export.pdf');
    });

    // Tampilan baca tetap terbuka untuk developer (dibutuhkan saat mengerjakan temuan).
    Route::get('/test-cases/{test_case}/print', [TestCaseController::class, 'printable'])->name('test-cases.print');
    Route::get('/test-cases/{test_case}/evidence/{evidence}/download', [TestCaseEvidenceController::class, 'download'])->name('test-cases.evidence.download');
    Route::get('/test-cases/{test_case}/evidence/{evidence}/preview', [TestCaseEvidenceController::class, 'preview'])->name('test-cases.evidence.preview');
    Route::post('/test-cases/{test_case}/comments', [TestCaseCommentController::class, 'store'])->name('test-cases.comments.store');
    Route::delete('/test-cases/{test_case}/comments/{comment}', [TestCaseCommentController::class, 'destroy'])->name('test-cases.comments.destroy');

    Route::get('/findings', [UatFindingController::class, 'index'])->name('findings.index');
    Route::get('/findings/retest-tasks', [UatFindingController::class, 'retestTasks'])->name('findings.retest-tasks');
    Route::get('/findings/board', [UatFindingController::class, 'board'])->name('findings.board');
    Route::get('/findings/board/state', [UatFindingController::class, 'boardState'])->name('findings.board.state');
    Route::get('/findings/analytics', UatFindingAnalyticsController::class)->name('findings.analytics');
    Route::get('/findings/export/excel', [UatFindingController::class, 'exportExcel'])->name('findings.export.excel');
    Route::get('/findings/export/pdf', [UatFindingController::class, 'exportPdf'])->name('findings.export.pdf');
    Route::post('/findings/bulk-update', [UatFindingBulkController::class, 'update'])->name('findings.bulk-update');
    Route::post('/findings/bulk-delete', [UatFindingBulkController::class, 'destroy'])->name('findings.bulk-delete');
    Route::get('/findings/deleted', [UatFindingController::class, 'deleted'])->name('findings.deleted');
    Route::post('/findings/deleted/{id}/restore', [UatFindingController::class, 'restore'])->name('findings.restore');
    Route::get('/findings/create', [UatFindingController::class, 'create'])->name('findings.create');
    Route::post('/findings', [UatFindingController::class, 'store'])->name('findings.store');
    Route::patch('/findings/{finding}/status', [UatFindingController::class, 'updateStatus'])->name('findings.status');
    Route::post('/findings/{finding}/triage', [UatFindingController::class, 'triage'])->name('findings.triage');
    Route::post('/findings/{finding}/tags', [UatFindingController::class, 'syncTags'])->name('findings.tags.sync');
    Route::post('/findings/{finding}/watchers', [UatFindingController::class, 'syncWatchers'])->name('findings.watchers.sync');
    Route::post('/findings/{finding}/comments', [UatFindingCommentController::class, 'store'])->name('findings.comments.store');
    Route::delete('/findings/{finding}/comments/{comment}', [UatFindingCommentController::class, 'destroy'])->name('findings.comments.destroy');
    Route::post('/findings/{finding}/attachments', [UatFindingAttachmentController::class, 'store'])->name('findings.attachments.store');
    Route::get('/findings/{finding}/attachments/{attachment}/download', [UatFindingAttachmentController::class, 'download'])->name('findings.attachments.download');
    Route::get('/findings/{finding}/attachments/{attachment}/preview', [UatFindingAttachmentController::class, 'preview'])->name('findings.attachments.preview');
    Route::put('/findings/{finding}/attachments/{attachment}', [UatFindingAttachmentController::class, 'update'])->name('findings.attachments.update');
    Route::delete('/findings/{finding}/attachments/{attachment}', [UatFindingAttachmentController::class, 'destroy'])->name('findings.attachments.destroy');
    Route::middleware('not.developer')->group(function () {
        Route::get('/findings/import', [UatFindingImportController::class, 'create'])->name('findings.import');
        Route::post('/findings/import/preview', [UatFindingImportController::class, 'preview'])->name('findings.import.preview');
        Route::post('/findings/import/confirm', [UatFindingImportController::class, 'confirm'])->name('findings.import.confirm');
        Route::post('/findings/{finding}/retest', [UatFindingController::class, 'retest'])->name('findings.retest');
        Route::post('/findings/{finding}/auto-assign', [UatFindingController::class, 'autoAssign'])->name('findings.auto-assign');
        Route::post('/findings/{finding}/merge/{duplicate}', [UatFindingController::class, 'merge'])->name('findings.merge');
        Route::post('/findings/{finding}/tracker', [UatFindingController::class, 'pushTracker'])->name('findings.tracker');
    });

    Route::get('/findings/{finding}', [UatFindingController::class, 'show'])->name('findings.show');
    Route::get('/findings/{finding}/edit', [UatFindingController::class, 'edit'])->name('findings.edit');
    Route::put('/findings/{finding}', [UatFindingController::class, 'update'])->name('findings.update');
    Route::delete('/findings/{finding}', [UatFindingController::class, 'destroy'])->name('findings.destroy');

    Route::middleware('not.developer')->group(function () {
        Route::get('/requirements', [RequirementController::class, 'index'])->name('requirements.index');
        Route::get('/requirements/rtm', [RequirementController::class, 'traceability'])->name('requirements.rtm');
        Route::get('/requirements/rtm/pdf', [RequirementController::class, 'traceabilityPdf'])->name('requirements.rtm.pdf');
        Route::get('/requirements/gaps', [RequirementController::class, 'gaps'])->name('requirements.gaps');
        Route::post('/requirements/{requirement}/draft-test-case', [RequirementController::class, 'createDraftTestCase'])->name('requirements.draft-test-case');
        Route::get('/requirements/{requirement}/edit', [RequirementController::class, 'edit'])->name('requirements.edit');
        Route::get('/requirements/import', [RequirementController::class, 'importForm'])->name('requirements.import');
        Route::post('/requirements/import', [RequirementController::class, 'importStore'])->name('requirements.import.store');
        Route::get('/requirements/coverage/export', [RequirementController::class, 'exportCoverage'])->name('requirements.coverage.export');
        Route::post('/requirements', [RequirementController::class, 'store'])->name('requirements.store');
        Route::put('/requirements/{requirement}', [RequirementController::class, 'update'])->name('requirements.update');
        Route::delete('/requirements/{requirement}', [RequirementController::class, 'destroy'])->name('requirements.destroy');

        Route::get('/cycles', [UatCycleController::class, 'index'])->name('cycles.index');
        Route::get('/cycles/create', [UatCycleController::class, 'create'])->name('cycles.create');
        Route::post('/cycles', [UatCycleController::class, 'store'])->name('cycles.store');
        Route::get('/cycles/{cycle}/edit', [UatCycleController::class, 'edit'])->name('cycles.edit');
        Route::put('/cycles/{cycle}', [UatCycleController::class, 'update'])->name('cycles.update');
        Route::delete('/cycles/{cycle}', [UatCycleController::class, 'destroy'])->name('cycles.destroy');
        Route::post('/cycles/{cycle}/assign', [UatCycleController::class, 'assign'])->name('cycles.assign');
        Route::post('/cycles/{cycle}/close', [UatCycleController::class, 'close'])->name('cycles.close');
        Route::post('/cycles/{cycle}/signoff', [UatCycleController::class, 'signoff'])->name('cycles.signoff');
        Route::post('/cycles/{cycle}/unlock', [UatCycleController::class, 'unlock'])->middleware('admin')->name('cycles.unlock');
        Route::delete('/cycles/{cycle}/test-cases/{test_case}', [UatCycleController::class, 'remove'])->name('cycles.test-cases.remove');

        Route::get('/approvals', [ModuleApprovalController::class, 'index'])->name('approvals.index');
        Route::post('/approvals', [ModuleApprovalController::class, 'store'])->name('approvals.store');
        Route::delete('/approvals/{approval}', [ModuleApprovalController::class, 'destroy'])->name('approvals.destroy');

        Route::get('/manual-guide', [ManualGuideController::class, 'index'])->name('manual-guide.index');
        Route::get('/manual-guide/history', [ManualGuideController::class, 'history'])->name('manual-guide.history');
        Route::get('/manual-guide/history/compare', [ManualGuideController::class, 'compare'])->name('manual-guide.history.compare');
        Route::post('/manual-guide/history/{export}/reexport', [ManualGuideController::class, 'reexport'])->name('manual-guide.history.reexport');
        Route::post('/manual-guide/history/{export}/approve', [ManualGuideController::class, 'approveHistory'])->name('manual-guide.history.approve');
        Route::put('/manual-guide/history/{export}', [ManualGuideController::class, 'updateHistory'])->name('manual-guide.history.update');
        Route::post('/manual-guide/history/{export}/share', [ManualGuideController::class, 'shareHistory'])->name('manual-guide.history.share');
        Route::delete('/manual-guide/history/{export}/share', [ManualGuideController::class, 'unshareHistory'])->name('manual-guide.history.unshare');
        Route::get('/manual-guide/history/{export}/download', [ManualGuideController::class, 'downloadHistory'])->name('manual-guide.history.download');
        Route::delete('/manual-guide/history/{export}', [ManualGuideController::class, 'destroyHistory'])->name('manual-guide.history.destroy');
        Route::get('/manual-guide/preview', [ManualGuideController::class, 'preview'])->name('manual-guide.preview');
        Route::get('/manual-guide/download', [ManualGuideController::class, 'download'])->name('manual-guide.download');

        Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('/tags', [TagController::class, 'store'])->name('tags.store');
        Route::put('/tags/{tag}', [TagController::class, 'update'])->name('tags.update');
        Route::post('/tags/{tag}/merge', [TagController::class, 'merge'])->name('tags.merge');
        Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

        Route::get('/users/create', [RegisterUserController::class, 'create'])->name('users.create');
        Route::post('/users', [RegisterUserController::class, 'store'])->name('users.store');
    });

    Route::post('/saved-filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('/saved-filters/{saved_filter}', [SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');
    Route::post('/saved-finding-views', [SavedFindingViewController::class, 'store'])->name('saved-finding-views.store');
    Route::delete('/saved-finding-views/{view}', [SavedFindingViewController::class, 'destroy'])->name('saved-finding-views.destroy');

    Route::get('/projects/{project}/activity', [\App\Http\Controllers\ProjectActivityController::class, 'index'])->name('projects.activity');
    Route::get('/releases', [\App\Http\Controllers\ReleaseController::class, 'index'])->name('releases.index');
    Route::get('/releases/compare', [\App\Http\Controllers\ReleaseController::class, 'compare'])->name('releases.compare');
    Route::get('/releases/{release}/test-plan', [\App\Http\Controllers\ReleaseTestPlanController::class, 'show'])->name('releases.test-plan.show');
    Route::get('/releases/{release}/readiness', [\App\Http\Controllers\ReleaseController::class, 'readiness'])->name('releases.readiness.show');

    Route::middleware('not.developer')->group(function () {
        Route::post('/releases', [\App\Http\Controllers\ReleaseController::class, 'store'])->name('releases.store');
        Route::post('/releases/{release}/test-plan', [\App\Http\Controllers\ReleaseTestPlanController::class, 'store'])->name('releases.test-plan.store');
        Route::put('/releases/{release}/test-plan/status', [\App\Http\Controllers\ReleaseTestPlanController::class, 'updateStatus'])->name('releases.test-plan.status');
        Route::delete('/releases/{release}/test-plan/{test_case}', [\App\Http\Controllers\ReleaseTestPlanController::class, 'remove'])->name('releases.test-plan.remove');
        Route::post('/releases/{release}/regression', [\App\Http\Controllers\ReleaseController::class, 'storeRegressionFinding'])->name('releases.regression.store');
        Route::post('/releases/{release}/baseline', [\App\Http\Controllers\ReleaseController::class, 'freezeBaseline'])->name('releases.baseline.freeze');
        Route::get('/releases/{release}/berita-acara', [\App\Http\Controllers\ReleaseController::class, 'beritaAcaraForm'])->name('releases.berita-acara');
        Route::post('/releases/{release}/berita-acara', [\App\Http\Controllers\ReleaseController::class, 'beritaAcaraStore'])->name('releases.berita-acara.store');
        Route::get('/releases/{release}/berita-acara/pdf', [\App\Http\Controllers\ReleaseController::class, 'beritaAcaraPdf'])->name('releases.berita-acara.pdf');
        Route::put('/releases/{release}', [\App\Http\Controllers\ReleaseController::class, 'update'])->name('releases.update');
        Route::post('/releases/{release}/release', [\App\Http\Controllers\ReleaseController::class, 'release'])->name('releases.release');
        Route::post('/releases/{release}/close', [\App\Http\Controllers\ReleaseController::class, 'close'])->name('releases.close');
        Route::delete('/releases/{release}', [\App\Http\Controllers\ReleaseController::class, 'destroy'])->name('releases.destroy');
    });

    Route::get('/projects', [TestProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/{project}/gantt', ProjectGanttController::class)->name('projects.gantt');
    Route::get('/projects/{project}/gantt/export/pdf', [ProjectGanttController::class, 'exportPdf'])->name('projects.gantt.export.pdf');

    Route::middleware('not.developer')->group(function () {
        Route::get('/projects/create', [TestProjectController::class, 'create'])->name('projects.create');
        Route::post('/projects', [TestProjectController::class, 'store'])->name('projects.store');
        Route::get('/projects/{project}', [TestProjectController::class, 'show'])->name('projects.show');
        Route::get('/projects/{project}/edit', [TestProjectController::class, 'edit'])->name('projects.edit');
        Route::put('/projects/{project}', [TestProjectController::class, 'update'])->name('projects.update');
        Route::delete('/projects/{project}', [TestProjectController::class, 'destroy'])->name('projects.destroy');
        Route::post('/projects/{project}/suites', [\App\Http\Controllers\TestSuiteController::class, 'store'])->name('projects.suites.store');
        Route::delete('/projects/{project}/suites/{suite}', [\App\Http\Controllers\TestSuiteController::class, 'destroy'])->name('projects.suites.destroy');
        Route::post('/projects/{project}/phases', [ProjectPhaseController::class, 'store'])->name('projects.phases.store');
        Route::put('/projects/{project}/phases/{phase}', [ProjectPhaseController::class, 'update'])->name('projects.phases.update');
        Route::delete('/projects/{project}/phases/{phase}', [ProjectPhaseController::class, 'destroy'])->name('projects.phases.destroy');
    });

    Route::middleware('admin')->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::post('/users/invite', [UserManagementController::class, 'invite'])->name('users.invite');
        Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::put('/users/{user}/password', [UserManagementController::class, 'password'])->name('users.password');
        Route::post('/users/{user}/toggle', [UserManagementController::class, 'toggle'])->name('users.toggle');
        Route::get('/login-history', [LoginHistoryController::class, 'index'])->name('login-history.index');
        Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit-trail.index');
        Route::get('/settings/integrations', [IntegrationSettingsController::class, 'index'])->name('settings.integrations');
        Route::get('/settings/environments', [\App\Http\Controllers\EnvironmentController::class, 'index'])->name('settings.environments');
        Route::post('/settings/environments', [\App\Http\Controllers\EnvironmentController::class, 'store'])->name('settings.environments.store');
        Route::delete('/settings/environments/{environment}', [\App\Http\Controllers\EnvironmentController::class, 'destroy'])->name('settings.environments.destroy');
        Route::get('/settings/file-access', [\App\Http\Controllers\FileAccessLogController::class, 'index'])->name('settings.file-access');
        Route::get('/settings/webhooks', [\App\Http\Controllers\WebhookLogController::class, 'index'])->name('settings.webhooks');
        Route::post('/settings/webhooks/{log}/retry', [\App\Http\Controllers\WebhookLogController::class, 'retry'])->name('settings.webhooks.retry');
        Route::put('/settings/integrations', [IntegrationSettingsController::class, 'update'])->name('settings.integrations.update');
        Route::post('/settings/integrations/test', [IntegrationSettingsController::class, 'test'])->name('settings.integrations.test');
    });

    Route::middleware('not.developer')->group(function () {
        Route::get('/test-cases/create', [TestCaseController::class, 'create'])->name('test-cases.create');
        Route::post('/test-cases', [TestCaseController::class, 'store'])->name('test-cases.store');
        Route::get('/test-cases/review', [TestCaseController::class, 'reviewQueue'])->name('test-cases.review');
        Route::post('/test-cases/{test_case}/approval/submit', [TestCaseController::class, 'submitReview'])->name('test-cases.approval.submit');
        Route::post('/test-cases/{test_case}/approval/approve', [TestCaseController::class, 'approve'])->name('test-cases.approval.approve');
        Route::post('/test-cases/{test_case}/approval/reject', [TestCaseController::class, 'reject'])->name('test-cases.approval.reject');
        Route::post('/test-cases/ai-generate', [\App\Http\Controllers\AiAssistantController::class, 'generateTestCase'])->name('ai.test-case');
    });

    Route::post('/ai/similar-findings', [\App\Http\Controllers\AiAssistantController::class, 'similarFindings'])->name('ai.similar-findings');

    Route::get('/test-cases', [TestCaseController::class, 'index'])->name('test-cases.index');
    Route::get('/test-cases/{test_case}', [TestCaseController::class, 'show'])->name('test-cases.show');

    Route::middleware('not.developer')->group(function () {
        Route::get('/test-cases/{test_case}/edit', [TestCaseController::class, 'edit'])->name('test-cases.edit');
        Route::put('/test-cases/{test_case}', [TestCaseController::class, 'update'])->name('test-cases.update');
        Route::delete('/test-cases/{test_case}', [TestCaseController::class, 'destroy'])->name('test-cases.destroy');
    });
});
