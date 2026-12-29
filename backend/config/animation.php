<?php

return [
    'local_director' => filter_var(env('VIDEO_STUDIO_V62', true), FILTER_VALIDATE_BOOLEAN),
    'enabled' => filter_var(env('ANIMATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    // Durasi yang ditawarkan (detik). Batas atas 120 detik sesuai keputusan produk.
    'durations' => [15, 20, 30, 45, 60, 90, 120],
    'default_duration' => (int) env('ANIMATION_DEFAULT_DURATION', 30),
    'max_duration' => 120,
    'min_duration' => 15,

    'ratios' => ['9:16', '16:9', '1:1'],
    'default_ratio' => '9:16',
    'fps' => 24,
    'fps_options' => [24, 30],
    'default_fps' => (int) env('ANIMATION_DEFAULT_FPS', 30),
    'title_mode' => 'hook',
    'callouts' => false,
    'loudness' => ['target_lufs' => -16.0, 'tolerance_lu' => 2.0, 'true_peak_max' => -1.0],

    // Resolusi vertikal (piksel). Pratinjau cepat memakai tinggi kecil.
    'preview_height' => (int) env('ANIMATION_PREVIEW_HEIGHT', 640),
    'final_height' => (int) env('ANIMATION_FINAL_HEIGHT', 1280),
    'sizes' => ['pratinjau' => 640, 'final' => 1280],

    'python' => env('ANIMATION_PYTHON', '/opt/studio-v6/voice-env/bin/python'),
    'blender' => env('ANIMATION_BLENDER', '/opt/studio-hd30/blender/blender'),
    'tools_dir' => base_path('tools/v61'),
    'ffmpeg' => env('ANIMATION_FFMPEG', '/usr/bin/ffmpeg'),
    'ffprobe' => env('ANIMATION_FFPROBE', '/usr/bin/ffprobe'),

    'queue' => env('ANIMATION_QUEUE', 'animation'),
    'disk' => env('ANIMATION_DISK', 'local'),
    'min_free_mib' => (int) env('ANIMATION_MIN_FREE_MIB', 1536),
    'min_memory_mib' => (int) env('ANIMATION_MIN_MEMORY_MIB', 1024),
    'heavy_slot_ttl' => (int) env('ANIMATION_HEAVY_SLOT_TTL', 240),
    'job_timeout' => (int) env('ANIMATION_JOB_TIMEOUT', 7200),

    'llm' => [
        'provider' => env('ANIMATION_LLM_PROVIDER', 'ollama'),
        'url' => env('ANIMATION_LLM_URL', 'http://127.0.0.1:11434'),
        'model' => env('ANIMATION_LLM_MODEL', 'qwen3:1.7b'),
        'timeout' => (int) env('ANIMATION_LLM_TIMEOUT', 180),
    ],

    'voice' => [
        'default' => env('ANIMATION_DEFAULT_VOICE', 'M2'),
        'narrator' => env('ANIMATION_NARRATOR_VOICE', 'M2'),
        'supertonic_model' => '/opt/studio-v8/supertonic3',
        'supertonic_styles' => ['M1', 'M2', 'M3', 'M4', 'M5', 'F1', 'F2', 'F3', 'F4', 'F5'],
        'piper' => ['omar', 'nina'],
        'fallback' => ['espeak-ng', 'piper', 'supertonic'],
    ],

    'kaggle' => [
        'enabled' => filter_var(env('KAGGLE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'cli' => env('KAGGLE_CLI', '/opt/nonu63/kaggle/bin/kaggle'),
        'username' => env('KAGGLE_USERNAME'),
        'key' => env('KAGGLE_KEY'),
        'notebook' => env('KAGGLE_NOTEBOOK'),
        'dataset' => env('KAGGLE_DATASET'),
        'cache_dataset' => env('KAGGLE_CACHE_DATASET', ''),
        'api_base' => env('KAGGLE_API_BASE', 'https://www.kaggle.com/api/v1'),
        // Kuota GPU/CPU Kaggle ±30 jam/minggu; dipakai untuk menghindari limit otomatis.
        'weekly_limit_seconds' => (int) env('KAGGLE_WEEKLY_LIMIT_SECONDS', 30 * 3600),
        'reserve_seconds' => (int) env('KAGGLE_RESERVE_SECONDS', 15 * 60),
        'max_seconds_per_run' => (int) env('KAGGLE_MAX_SECONDS_PER_RUN', 9 * 3600),
        'poll_seconds' => (int) env('KAGGLE_POLL_SECONDS', 15),
        'max_wait_seconds' => (int) env('KAGGLE_MAX_WAIT_SECONDS', 10800),
    ],
    'hyperframes' => [
        'enabled' => filter_var(env('HYPERFRAMES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'node' => env('HYPERFRAMES_NODE', '/opt/node22/bin/node'),
        'cli' => env('HYPERFRAMES_CLI', '/opt/node22/bin/hyperframes'),
        'home' => env('HYPERFRAMES_HOME', '/var/www/.hyperframes-home'),
        'gsap' => env('HYPERFRAMES_GSAP', '/opt/node22/lib/node_modules/hyperframes/dist/vendor/npm/gsap@3.15.0/dist/gsap.min.js'),
        'timeout' => (int) env('HYPERFRAMES_TIMEOUT', 1800),
    ],
    'remotion' => [
        'enabled' => filter_var(env('REMOTION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'node' => env('REMOTION_NODE', '/opt/node22/bin/node'),
        'dir' => base_path('remotion'),
        'cli' => base_path('remotion/node_modules/@remotion/cli/remotion-cli.js'),
        'home' => env('REMOTION_HOME', '/var/www/.hyperframes-home'),
        'concurrency' => (int) env('REMOTION_CONCURRENCY', 2),
        'timeout' => (int) env('REMOTION_TIMEOUT', 1800),
    ],
];
