<?php

use App\Http\Controllers\Api\FindingApiController;
use App\Http\Controllers\Api\TestCaseApiController;
use App\Http\Controllers\Api\TestCaseAutomationApiController;
use Illuminate\Support\Facades\Route;

Route::get('/openapi.json', [\App\Http\Controllers\Api\OpenApiController::class, 'json'])->name('api.openapi');
Route::get('/docs', [\App\Http\Controllers\Api\OpenApiController::class, 'docs'])->name('api.docs');

Route::middleware(['uat.api', 'throttle:uat-api'])->group(function () {
    Route::get('/findings', [FindingApiController::class, 'index'])->name('api.findings.index');
    Route::post('/findings', [FindingApiController::class, 'store'])->name('api.findings.store');
    Route::get('/findings/{finding}', [FindingApiController::class, 'show'])->name('api.findings.show');
    Route::patch('/findings/{finding}', [FindingApiController::class, 'update'])->name('api.findings.update');
    Route::get('/developers', [FindingApiController::class, 'developers'])->name('api.developers.index');
    Route::get('/developers/{email}/findings', [FindingApiController::class, 'developerFindings'])->name('api.developers.findings');

    Route::get('/test-cases', [TestCaseApiController::class, 'index'])->name('api.test-cases.index');
    Route::post('/test-cases', [TestCaseApiController::class, 'store'])->name('api.test-cases.store');
    Route::get('/test-cases/{test_case}', [TestCaseApiController::class, 'show'])->name('api.test-cases.show');
    Route::patch('/test-cases/{test_case}', [TestCaseApiController::class, 'update'])->name('api.test-cases.update');

    // Pemicu uji otomatis massal dari CI (butuh header X-Api-Token).
    Route::post('/automation/ci-run', [TestCaseAutomationApiController::class, 'ciRun'])->name('api.automation.ci-run');

    // Webhook dua arah dari issue tracker eksternal.
    Route::post('/integrations/tracker/webhook', [\App\Http\Controllers\Api\TrackerWebhookController::class, 'handle'])
        ->name('api.integrations.tracker.webhook');
});

// Endpoint internal untuk skrip perekam/penjalan Playwright (token per rekaman).
Route::prefix('automation/recordings/{token}')->group(function () {
    Route::post('/steps', [TestCaseAutomationApiController::class, 'appendStep'])->name('api.automation.steps');
    Route::post('/finish', [TestCaseAutomationApiController::class, 'finish'])->name('api.automation.finish');
    Route::post('/assertion', [TestCaseAutomationApiController::class, 'assertion'])->name('api.automation.assertion');
    Route::get('/config', [TestCaseAutomationApiController::class, 'config'])->name('api.automation.config');
    Route::post('/result', [TestCaseAutomationApiController::class, 'result'])->name('api.automation.result');
});

Route::get('/automation/batches/{token}', [TestCaseAutomationApiController::class, 'batchConfig'])->name('api.automation.batches.config');
