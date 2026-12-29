<?php

use App\Http\Controllers\Web\ElevenAccountController;
use App\Http\Controllers\Web\IllustratedScriptController;
use App\Http\Controllers\Web\KriukartaConceptController;
use App\Http\Controllers\Web\KriukartaDraftController;
use App\Http\Controllers\Web\KriukartaEpisodeController;
use App\Http\Controllers\Web\NonuController;
use App\Http\Controllers\Web\StudioController;
use App\Http\Controllers\Web\StudioTaskController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [StudioController::class, 'showLogin'])->name('login');
    Route::post('/login', [StudioController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', [StudioController::class, 'index'])->name('studio');
    Route::post('/logout', [StudioController::class, 'logout'])->name('logout');

    Route::get('/nonu', [NonuController::class, 'index'])->name('nonu');
    Route::prefix('nonu')->group(function (): void {
        Route::prefix('eleven')->middleware('throttle:30,1')->controller(ElevenAccountController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::post('/preview', 'preview')->middleware('throttle:8,1');
            Route::patch('/{account}', 'update')->whereNumber('account');
            Route::post('/{account}/refresh', 'refresh')->whereNumber('account');
            Route::delete('/{account}', 'destroy')->whereNumber('account');
        });
        Route::post('/scripts/preview', [IllustratedScriptController::class, 'preview']);
        Route::post('/scripts/image', [IllustratedScriptController::class, 'upload'])->middleware('throttle:60,1');
        Route::post('/scripts/run', [IllustratedScriptController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/kriukarta/preview', [KriukartaConceptController::class, 'preview'])->middleware('throttle:20,1');
        Route::get('/kriukarta/preview/{token}', [KriukartaConceptController::class, 'previewStatus'])->middleware('throttle:120,1');
        Route::post('/kriukarta/run', [KriukartaConceptController::class, 'run'])->middleware('throttle:12,1');
        Route::prefix('kriukarta/episodes')->controller(KriukartaEpisodeController::class)->group(function (): void {
            Route::get('/template', 'template');
            Route::post('/validate', 'validateJson')->middleware('throttle:60,1');
            Route::post('/generate', 'generate')->middleware('throttle:12,1');
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware('throttle:30,1');
            Route::get('/{episode}', 'show');
            Route::patch('/{episode}', 'update')->middleware('throttle:30,1');
            Route::delete('/{episode}', 'destroy')->middleware('throttle:30,1');
            Route::post('/{episode}/preview-scene', 'previewScene')->middleware('throttle:30,1');
            Route::post('/{episode}/render', 'render')->middleware('throttle:12,1');
        });
        Route::prefix('kriukarta/drafts')->controller(KriukartaDraftController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware('throttle:12,1');
            Route::get('/{draft}', 'show');
            Route::get('/{draft}/json', 'json');
            Route::patch('/{draft}/scenes/{index}', 'updateScene')->whereNumber('index')->middleware('throttle:60,1');
            Route::post('/{draft}/assemble', 'assemble')->middleware('throttle:12,1');
        });
        Route::get('/tasks', [StudioTaskController::class, 'index']);
        Route::post('/tasks', [StudioTaskController::class, 'store'])->middleware('throttle:12,1');
        Route::get('/tasks/{task}/image', [StudioTaskController::class, 'image']);
        Route::get('/audio/warung.zip', [NonuController::class, 'warungLibrary'])->name('nonu.warung.library');
        Route::get('/bootstrap', [NonuController::class, 'bootstrap']);
        Route::post('/parse', [NonuController::class, 'parseScript']);
        Route::get('/characters', [NonuController::class, 'characters']);
        Route::post('/characters', [NonuController::class, 'storeCharacter'])->middleware('throttle:60,1');
        Route::post('/characters/{character}/save', [NonuController::class, 'saveCharacter']);
        Route::get('/characters/{character}/asset', [NonuController::class, 'characterAsset']);
        Route::get('/projects', [NonuController::class, 'listProjects']);
        Route::post('/projects', [NonuController::class, 'storeProject'])->middleware('throttle:30,1');
        Route::get('/projects/{project}', [NonuController::class, 'showProject']);
        Route::post('/projects/{project}/render', [NonuController::class, 'renderProject'])->middleware('throttle:20,1');
        Route::post('/projects/{project}/cancel', [NonuController::class, 'cancelProject']);
        Route::get('/projects/{project}/exports/{kind}', [NonuController::class, 'exportFile'])->name('nonu.export');
        Route::get('/projects/{project}/scenes/{scene}/illustration', [NonuController::class, 'sceneIllustration']);
    });

    Route::prefix('studio')->group(function (): void {
        Route::get('/samples/{file}', [StudioController::class, 'sample']);
        Route::get('/bootstrap', [StudioController::class, 'bootstrap']);
        Route::get('/projects', [StudioController::class, 'listProjects']);
        Route::post('/projects', [StudioController::class, 'storeProject'])->middleware('throttle:30,1');
        Route::get('/projects/{project}', [StudioController::class, 'showProject']);
        Route::patch('/projects/{project}', [StudioController::class, 'updateProject']);
        Route::delete('/projects/{project}', [StudioController::class, 'destroyProject']);
        Route::patch('/projects/{project}/shots/{shot}', [StudioController::class, 'patchShot']);
        Route::post('/projects/{project}/render', [StudioController::class, 'renderProject'])->middleware('throttle:20,1');
        Route::post('/projects/{project}/cancel', [StudioController::class, 'cancelProject']);
        Route::post('/projects/{project}/resume', [StudioController::class, 'resumeProject']);
        Route::get('/projects/{project}/exports/{export}', [StudioController::class, 'exportFile'])->name('animation.export');
        Route::get('/projects/{project}/jobs/{job}/previews/{name}', [StudioController::class, 'previewFile'])->name('animation.preview');
        Route::get('/settings/kaggle', [StudioController::class, 'kaggleStatus']);
        Route::post('/settings/kaggle', [StudioController::class, 'kaggleToggle']);
    });
});
