# ai-video-studio — NONU Studio × KRIUKARTA

Studio produksi video pendek berbasis web untuk serial **KRIUKARTA** (“Kotanya kecil, dramanya nggak selesai-selesai.”).
Input berupa **JSON episode terstruktur** atau **Form Input**: karakter & suara terkunci di Master Bible, sedangkan lokasi/denah/SVG, backsound, SFX, ekspresi, dialog, dan gerak dibuat dinamis per scene.

> **Status repo:** baseline pra-rebuild. Data produksi (database & storage) **belum dihapus**; pembersihan total dilakukan setelah source, dokumen, dan aset master tersimpan di GitHub. Rencana lengkap ada di [`PRD.md`](PRD.md).

## Dokumentasi utama

- [`PRD.md`](PRD.md) — PRD rebuild v2: visi, arsitektur, kontrak JSON, alur UI/UX, API, rencana clean slate, acceptance criteria.
- [`docs/README.md`](docs/README.md) — dokumentasi engine V6.1/V6.2, NONU v2, dan rancangan V6.3.
- [`assets/kriukarta/`](assets/kriukarta/) — aset master 15 tokoh KRIUKARTA, data karakter, panduan, referensi.

## Struktur repo

```
ai-video-studio/
├── PRD.md                     # PRD rebuild v2
├── README.md
├── .gitignore
├── assets/kriukarta/          # master 15 tokoh (PNG), JSON data, panduan, referensi
├── docs/                      # docs engine v61/v62/v63/v2 + docs/legacy (master prompt & PDF lama)
├── legacy/                    # source/prompt/dokumen iterasi lama V7, V8, Ibu Menanam Sayur (media besar tidak disertakan)
├── studio62/                  # legacy V6.2 (source)
├── studio62-progress.md
├── nonu-v2-progress.md
├── .opencode/                 # command/agent internal
└── backend/                   # aplikasi Laravel 13 + Inertia React 19
    ├── app/                   # controller, model, services (Kriukarta*, Nonu*)
    ├── config/kriukarta.php   # konfigurasi KRIUKARTA, voice mapping KR01-KR15
    ├── database/              # migrasi & seed
    ├── resources/             # React pages (KriukartaEpisodeStudio.jsx), CSS, SVG latar
    ├── routes/web.php         # route /nonu & /nonu/kriukarta/*
    ├── remotion/              # komposisi Remotion (render utama)
    ├── tools/v61/             # engine Python: storyboard, ilustrasi, voice, mix, QA
    ├── tools/canvas/          # render ilustrasi 2D (Node)
    ├── tests/                 # PHPUnit feature tests
    └── public/                # document root Laravel
```

## Fitur utama

- **Saga → Episode → Scene** tree dengan info tiap item; dukungan >6 scene (maks 20).
- **Form Input + JSON** untuk data yang sama; auto-save ±0,9 dtk dan aksi struktural langsung tersimpan.
- **Import JSON scene tunggal** (`episode_meta` + `scene`) digabung berdasarkan `scene_id` tanpa menghapus scene lain.
- **Master Bible**: 15 tokoh KRIUKARTA dengan identitas & profil suara terkunci, kamus 9 ekspresi + facial cues, lokasi dasar, aturan teks.
- **Lokasi dinamis**: SVG blueprint berlapis + PNG 1920×1080 (gang, warung, halaman, dalam rumah/warung, pos ronda, custom) dengan `character_fit` & `fresh_design_twist`.
- **Audio dinamis**: backsound/ambience/SFX per scene, cache by hash, ducking, sfx → pustaka lokal; TTS ElevenLabs dengan fallback lokal.
- **Render bertahap**: **Render Preview Scene** per scene (tanpa menunggu scene lain) lalu **Render Episode Utuh** setelah semua scene `locked`.
- **Renderer**: **Remotion** (utama) → **HyperFrames** (fallback), CPU-only, QA otomatis (codec, loudness −16 LUFS, sinkron audio, caption).
- **Generator Qwen/Ollama lokal** opsional untuk menyusun JSON episode.

## Kebutuhan lokal

- PHP 8.4 + Composer, Node 22 + npm, PostgreSQL 16, Redis, FFmpeg 6.x
- Python 3.12 env `studio-v6/voice-env` untuk `backend/tools/v61`
- Supervisor worker `ai-video-studio-hd30` (`php artisan queue:work redis --queue=animation`)
- Opsional: Ollama + `qwen3:4b`, ElevenLabs API key (disimpan di `backend/.env`, **tidak** di-commit)

## Menjalankan (setelah clone/rebuild)

```bash
cd backend
cp .env.example .env
composer install
npm install
php artisan key:generate
php artisan migrate
# isi kredensial DB/Redis/ElevenLabs di .env
npm run build
cd remotion && npm install && cd ..
php artisan serve
```

Aset master Kriukarta ada di `assets/kriukarta/` (disalin dari repo ini); installer `KriukartaStudio::install()` membutuhkan path sumber karakter (sesuaikan `KRIUKARTA_SOURCE` atau salin ke `../../Kriukarta`).

## Pengujian

```bash
cd backend
php artisan test --compact                # PHPUnit feature/unit
(cd remotion && npx tsc --noEmit)        # TypeScript Remotion
npm run build                            # Vite build
(cd tools/v61 && python -m unittest discover -s tests -q)
```

## Remote

- GitHub: `https://github.com/brehehe/ai-video-studio`
- Branch utama: `main`
- Tag backup pra-rebuild: `pre-rebuild-2026-12-29`
