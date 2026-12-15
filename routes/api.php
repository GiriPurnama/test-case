<?php

use App\Http\Controllers\Api\FindingApiController;
use App\Http\Controllers\Api\TestCaseApiController;
use Illuminate\Support\Facades\Route;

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
});
