<?php

use App\Http\Controllers\Api\TestCaseApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('uat.api')->group(function () {
    Route::get('/test-cases', [TestCaseApiController::class, 'index'])->name('api.test-cases.index');
    Route::post('/test-cases', [TestCaseApiController::class, 'store'])->name('api.test-cases.store');
    Route::get('/test-cases/{test_case}', [TestCaseApiController::class, 'show'])->name('api.test-cases.show');
    Route::patch('/test-cases/{test_case}', [TestCaseApiController::class, 'update'])->name('api.test-cases.update');
});
