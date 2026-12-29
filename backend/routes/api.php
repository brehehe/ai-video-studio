<?php

use App\Http\Controllers\Api\V1\AnimationProjectController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\NonuController;
use App\Http\Controllers\Api\WorkerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/capabilities', [AnimationProjectController::class, 'capabilities']);

        Route::get('/animation-projects', [AnimationProjectController::class, 'index']);
        Route::post('/animation-projects', [AnimationProjectController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/animation-projects/{id}', [AnimationProjectController::class, 'show']);
        Route::delete('/animation-projects/{id}', [AnimationProjectController::class, 'destroy']);
        Route::patch('/animation-projects/{id}/shots/{shot}', [AnimationProjectController::class, 'patchShot']);
        Route::post('/animation-projects/{id}/render', [AnimationProjectController::class, 'render'])->middleware('throttle:20,1');
        Route::post('/animation-projects/{id}/cancel', [AnimationProjectController::class, 'cancel']);
        Route::post('/animation-projects/{id}/resume', [AnimationProjectController::class, 'resume']);
        Route::get('/animation-projects/{id}/exports/{export}', [AnimationProjectController::class, 'export']);

        // NONU Studio v2.0
        Route::get('/nonu/capabilities', [NonuController::class, 'capabilities']);
        Route::post('/nonu/parse', [NonuController::class, 'parseScript']);
        Route::get('/characters', [NonuController::class, 'characters']);
        Route::post('/characters', [NonuController::class, 'storeCharacter'])->middleware('throttle:60,1');
        Route::post('/characters/{character}/promote', [NonuController::class, 'promoteCharacter']);
        Route::get('/characters/{character}/asset', [NonuController::class, 'characterAsset']);
        Route::get('/nonu/projects', [NonuController::class, 'index']);
        Route::post('/nonu/projects', [NonuController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/nonu/projects/{id}', [NonuController::class, 'show']);
        Route::post('/nonu/projects/{id}/render', [NonuController::class, 'render'])->middleware('throttle:20,1');
        Route::post('/nonu/projects/{id}/cancel', [NonuController::class, 'cancel']);
        Route::get('/nonu/projects/{id}/exports/{kind}', [NonuController::class, 'export']);
    });
});

// External GPU workers (Kaggle / HuggingFace Space / Google Colab)
Route::prefix('worker')->middleware(['worker.auth', 'throttle:240,1'])->controller(WorkerController::class)->group(function (): void {
    Route::get('/providers', 'providers');
    Route::get('/next-job', 'nextJob');
    Route::post('/heartbeat', 'heartbeat');
    Route::post('/upload-scene', 'uploadScene');
    Route::post('/jobs/{job}/fail', 'failJob');
    Route::get('/scenes/{scene}/image', 'sceneImage');
});
