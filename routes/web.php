<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginHistoryController;
use App\Http\Controllers\ManualGuideController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TestCaseBulkController;
use App\Http\Controllers\TestCaseController;
use App\Http\Controllers\TestCaseEvidenceController;
use App\Http\Controllers\TestCaseExportController;
use App\Http\Controllers\TestCaseImportController;
use App\Http\Controllers\TestProjectController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.verify');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::redirect('/', '/dashboard');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

    Route::get('/test-cases/import', [TestCaseImportController::class, 'create'])->name('test-cases.import');
    Route::post('/test-cases/import', [TestCaseImportController::class, 'store'])->name('test-cases.import.store');
    Route::post('/test-cases/import/preview', [TestCaseImportController::class, 'preview'])->name('test-cases.import.preview');
    Route::post('/test-cases/import/confirm', [TestCaseImportController::class, 'confirm'])->name('test-cases.import.confirm');
    Route::get('/test-cases/template', [TestCaseImportController::class, 'template'])->name('test-cases.template');
    Route::post('/test-cases/bulk-update', [TestCaseBulkController::class, 'update'])->name('test-cases.bulk-update');
    Route::post('/test-cases/bulk-delete', [TestCaseBulkController::class, 'destroy'])->name('test-cases.bulk-delete');
    Route::post('/test-cases/bulk-copy', [TestCaseBulkController::class, 'copy'])->name('test-cases.bulk-copy');
    Route::get('/test-cases/{test_case}/copy', [TestCaseController::class, 'copy'])->name('test-cases.copy');
    Route::patch('/test-cases/{test_case}/quick-update', [TestCaseController::class, 'quickUpdate'])->name('test-cases.quick-update');
    Route::post('/test-cases/{test_case}/evidence', [TestCaseEvidenceController::class, 'store'])->name('test-cases.evidence.store');
    Route::get('/test-cases/{test_case}/evidence/zip', [TestCaseEvidenceController::class, 'downloadAll'])->name('test-cases.evidence.zip');
    Route::get('/test-cases/{test_case}/guide-steps', [TestCaseEvidenceController::class, 'steps'])->name('test-cases.guide-steps.edit');
    Route::put('/test-cases/{test_case}/guide-steps', [TestCaseEvidenceController::class, 'updateSteps'])->name('test-cases.guide-steps.update');
    Route::get('/test-cases/{test_case}/evidence/{evidence}/download', [TestCaseEvidenceController::class, 'download'])->name('test-cases.evidence.download');
    Route::get('/test-cases/{test_case}/evidence/{evidence}/preview', [TestCaseEvidenceController::class, 'preview'])->name('test-cases.evidence.preview');
    Route::delete('/test-cases/{test_case}/evidence/{evidence}', [TestCaseEvidenceController::class, 'destroy'])->name('test-cases.evidence.destroy');

    Route::get('/export', [TestCaseExportController::class, 'index'])->name('export.index');
    Route::get('/export/download', [TestCaseExportController::class, 'download'])->name('export.download');
    Route::get('/export/pdf', [TestCaseExportController::class, 'downloadPdf'])->name('export.pdf');

    Route::get('/manual-guide', [ManualGuideController::class, 'index'])->name('manual-guide.index');
    Route::get('/manual-guide/download', [ManualGuideController::class, 'download'])->name('manual-guide.download');

    Route::resource('projects', TestProjectController::class)->except(['show']);

    Route::get('/users/create', [RegisterUserController::class, 'create'])->name('users.create');
    Route::post('/users', [RegisterUserController::class, 'store'])->name('users.store');

    Route::middleware('admin')->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::put('/users/{user}/password', [UserManagementController::class, 'password'])->name('users.password');
        Route::post('/users/{user}/toggle', [UserManagementController::class, 'toggle'])->name('users.toggle');
        Route::get('/login-history', [LoginHistoryController::class, 'index'])->name('login-history.index');
    });

    Route::resource('test-cases', TestCaseController::class);
});
