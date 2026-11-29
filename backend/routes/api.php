<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetLoanController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'check']);

Route::post('/login', [AuthController::class, 'login'])->name('login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::apiResource('assets', AssetController::class);
    Route::get('/asset-loans', [AssetLoanController::class, 'index']);
    Route::post('/asset-loans', [AssetLoanController::class, 'store']);
    Route::get('/asset-loans/{assetLoan}', [AssetLoanController::class, 'show']);
    Route::post('/asset-loans/{assetLoan}/return', [AssetLoanController::class, 'returnLoan']);
});
