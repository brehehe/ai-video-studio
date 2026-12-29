<?php

return [
    // Sumber aset Kriukarta (PNG tokoh transparan, data JSON, buku panduan).
    'source' => env('KRIUKARTA_SOURCE', base_path('../../Kriukarta')),

    // Lokasi salinan aset di storage aplikasi (relatif terhadap root disk NONU).
    'storage' => 'nonu/kriukarta',

    'owner_email' => env('KRIUKARTA_OWNER_EMAIL', 'owner@studio.local'),

    'style' => 'Kartun 2D garis cokelat tua tegas, warna cerah, bayangan sederhana, latar kampung Indonesia masa kini',
    'slogan' => 'Kotanya kecil, dramanya nggak selesai-selesai.',
    'setting' => 'Gang Celetuk, Kriukarta',

    // Pemetaan suara ElevenLabs per tokoh (kode KR01..KR15).
    // similarity_boost 0.75, style 0, use_speaker_boost true sesuai panduan audisi Edisi 1.1.
    'voices' => [
        'KR01' => ['eleven' => 'TX3LPaxmHKxFdv7VOQHJ', 'name' => 'Liam – Energetic, Social Media Creator', 'stability' => 0.46, 'speed' => 1.05, 'local' => 'M4'],
        'KR02' => ['eleven' => 'EXAVITQu4vr4xnSDxMaL', 'name' => 'Sarah – Mature, Reassuring, Confident', 'stability' => 0.55, 'speed' => 0.98, 'local' => 'F2'],
        'KR03' => ['eleven' => 'hpp4J3VqNfWAUOO0d1Us', 'name' => 'Bella – Professional, Bright, Warm', 'stability' => 0.54, 'speed' => 0.97, 'local' => 'F1'],
        'KR04' => ['eleven' => 'bIHbv24MWmeRgasZH58o', 'name' => 'Will – Relaxed Optimist', 'stability' => 0.50, 'speed' => 0.97, 'local' => 'M3'],
        'KR05' => ['type' => 'sfx', 'sounds' => ['kring', 'meong'], 'local' => null],
        'KR06' => ['eleven' => 'nPczCjzI2devNBz1zQrb', 'name' => 'Brian – Deep, Resonant and Comforting', 'stability' => 0.60, 'speed' => 0.94, 'local' => 'M1'],
        'KR07' => ['eleven' => 'Xb7hH8MSUJpSbSDYk0k2', 'name' => 'Alice – Clear, Engaging Educator', 'stability' => 0.49, 'speed' => 1.03, 'local' => 'F3'],
        'KR08' => ['eleven' => 'cjVigY5qzO86Huf0OWal', 'name' => 'Eric – Smooth, Trustworthy', 'stability' => 0.51, 'speed' => 1.01, 'local' => 'M2'],
        'KR09' => ['eleven' => 'XrExE9yKIg1WjnnlVkGX', 'name' => 'Matilda – Knowledgable, Professional', 'stability' => 0.56, 'speed' => 0.94, 'local' => 'F5'],
        'KR10' => ['eleven' => 'IKne3meq5aSn9XLyUdCD', 'name' => 'Charlie – Deep, Confident, Energetic', 'stability' => 0.48, 'speed' => 1.03, 'local' => 'M5'],
        'KR11' => ['eleven' => 'FGY2WhTYpPnrIDTdsKH5', 'name' => 'Laura – Enthusiast, Quirky Attitude', 'stability' => 0.45, 'speed' => 1.06, 'local' => 'F3'],
        'KR12' => ['eleven' => 'pqHfZKP75CvOlQylNhV4', 'name' => 'Bill – Wise, Mature, Balanced', 'stability' => 0.59, 'speed' => 0.94, 'local' => 'M1'],
        'KR13' => ['eleven' => 'cgSgspJ2msm6clMCkdW9', 'name' => 'Jessica – Playful, Bright, Warm', 'stability' => 0.55, 'speed' => 1.00, 'local' => 'F4'],
        'KR14' => ['eleven' => 'JBFqnCBsd6RMkjVDRZzb', 'name' => 'George – Warm, Captivating Storyteller', 'stability' => 0.47, 'speed' => 1.01, 'local' => 'M3'],
        'KR15' => ['eleven' => 'pFZP5JQG7iQjIQuC4Bku', 'name' => 'Lily – Velvety Actress', 'stability' => 0.49, 'speed' => 1.02, 'local' => 'F2'],
    ],

    // Latar 2D vektor yang dirasterisasi ke PNG 1920×1080 (tanpa GPU / API gambar).
    'backgrounds' => [
        'warung' => ['label' => 'Warung Bu Taktik', 'svg' => resource_path('kriukarta/backgrounds/warung.svg')],
        'gang' => ['label' => 'Gang Celetuk', 'svg' => resource_path('kriukarta/backgrounds/gang.svg')],
        'halaman' => ['label' => 'Halaman rumah warga', 'svg' => resource_path('kriukarta/backgrounds/halaman.svg')],
    ],

    'default_cast' => ['KR01', 'KR02', 'KR03', 'KR05'],
];
