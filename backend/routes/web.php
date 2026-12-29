<?php

use App\Http\Controllers\Admin\AssetController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\KeyController;
use App\Http\Controllers\Admin\UsageController;
use App\Http\Controllers\Admin\VoiceController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Studio\EpisodeController;
use App\Http\Controllers\Studio\KriukartaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect('/studio/kriukarta') : redirect('/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('studio/kriukarta')->group(function () {
    Route::get('/', [KriukartaController::class, 'index'])->name('kk.create');
    Route::get('/projects', [KriukartaController::class, 'projects'])->name('kk.projects');
    Route::post('/episodes', [EpisodeController::class, 'store'])->name('kk.episodes.store');
    Route::get('/episodes/{project}', [EpisodeController::class, 'show'])->name('kk.episodes.show');
    Route::get('/revisions/{revision}/progress', [EpisodeController::class, 'progress'])->name('kk.revisions.progress');
    Route::post('/revisions/{revision}/resume', [EpisodeController::class, 'resume'])->name('kk.revisions.resume');
    Route::post('/revisions/{revision}/cancel', [EpisodeController::class, 'cancel'])->name('kk.revisions.cancel');
    Route::post('/revisions/{revision}/revise', [EpisodeController::class, 'revise'])->name('kk.revisions.revise');
    Route::get('/segments/{segment}/audio', [EpisodeController::class, 'segmentAudio'])->name('kk.segment.audio');
    Route::get('/artifacts/{artifact}', [EpisodeController::class, 'artifact'])->name('kk.artifact');
    Route::get('/asset-file', [EpisodeController::class, 'assetFile'])->name('kk.asset.file');
    Route::get('/extension-file', [EpisodeController::class, 'extensionFile'])->name('kk.extension.file');

    Route::prefix('admin')->group(function () {
        Route::get('/keys', [KeyController::class, 'index'])->name('kk.admin.keys');
        Route::post('/keys', [KeyController::class, 'store'])->name('kk.admin.keys.store');
        Route::patch('/keys/{key}', [KeyController::class, 'update'])->name('kk.admin.keys.update');
        Route::post('/keys/{key}/verify', [KeyController::class, 'verify'])->name('kk.admin.keys.verify');
        Route::post('/keys/{key}/sync', [KeyController::class, 'sync'])->name('kk.admin.keys.sync');
        Route::post('/keys/{key}/disable', [KeyController::class, 'disable'])->name('kk.admin.keys.disable');
        Route::post('/keys/{key}/rotate', [KeyController::class, 'rotate'])->name('kk.admin.keys.rotate');

        Route::get('/usage', [UsageController::class, 'index'])->name('kk.admin.usage');

        Route::get('/voices', [VoiceController::class, 'index'])->name('kk.admin.voices');
        Route::post('/voices/sync', [VoiceController::class, 'sync'])->name('kk.admin.voices.sync');
        Route::post('/voices/{voice}/auditions', [VoiceController::class, 'auditions'])->name('kk.admin.voices.auditions');
        Route::put('/cast/{role}', [VoiceController::class, 'cast'])->name('kk.admin.cast');

        Route::get('/assets', [AssetController::class, 'index'])->name('kk.admin.assets');
        Route::post('/assets/reindex', [AssetController::class, 'reindex'])->name('kk.admin.assets.reindex');

        Route::get('/health', [HealthController::class, 'index'])->name('kk.admin.health');
        Route::get('/health/json', [HealthController::class, 'json'])->name('kk.admin.health.json');
        Route::post('/health/settings', [HealthController::class, 'updateSettings'])->name('kk.admin.health.settings');
    });
});
