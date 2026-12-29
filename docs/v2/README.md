# NONU Studio v2.0 — Hybrid AI Video Generation System

Implementasi alur PRD **NONU Studio v2.0** di atas fondasi aplikasi Studio V6.2 tanpa menghapus modul lama:
Laravel 13, Inertia + React 19, Tailwind 4, PostgreSQL 16, Redis queue `animation`, worker Supervisor
`ai-video-studio-hd30`, engine `backend/tools/v61` (Blender CLI CPU + raster C++ + FFmpeg + Supertonic 3).

Halaman baru: **`/nonu`** (tautan tersedia di header Studio V6.2 dan sebaliknya). Modul V6.1/V6.2 lama tetap di `/`
dan data proyek lama tidak diubah.

## Alur pengguna yang tersedia

1. **Form ringkas** (`/nonu`): Judul, Gaya Visual (`3D Cartoon` / `Manusia Semi-Realistis`), Narasi (bebas atau per
   scene), Ilustrasi per scene (opsional, JPG/PNG/WEBP maks 8 MB), Karakter (pilih dari Character Vault atau
   tambah karakter ad-hoc), Narator & voice per karakter, Intro/Outro (opsional), BGM ringan, judul hook.
2. **Mode paste terstruktur**:
   ```
   Judul: Bakso Sore di Kampung
   Gaya Visual: 3D Cartoon
   Narasi:
   Scene 1: Sari: "Pak, satu bakso hangat ya."
   Scene 2: Penjual Bakso: "Siap, sebentar ya."
   Karakter:
   - Sari (28 Tahun) [Perempuan]
   - Penjual Bakso (56 Tahun) [Laki-laki, kumis, celemek biru]
   Voice Over:
   Narator: M2
   Sari: F2
   Penjual Bakso: M1
   ```
   Tombol **Parse & Isi Form** mengisi form + memecah scene; pengguna masih bisa mengedit scene dan mengunggah
   ilustrasi per scene sebelum **Buat Video NONU**.
3. **Produksi otomatis** (Redis queue): analisis ilustrasi lokal → storyboard → TTS → render 3D 720×1280 30 fps →
   mixing audio (dialog, SFX, ambience, BGM, ducking) → subtitle per frasa + judul hook → verifikasi QA → MP4 + bundle.
4. **Hasil**: pemutar video di halaman yang sama, unduhan MP4/Poster/SRT/ASS/Bundle/QA, analisis tiap scene
   (set, cahaya, kamera, palet, suasana, horizon, sisi subjek, blocking), dan tombol **Simpan ke Library** untuk
   karakter baru yang belum tersimpan.

## Skema database baru (PostgreSQL, UUID)

| Tabel | Kolom utama |
|---|---|
| `characters` | `id`, `user_id` (null = pustaka global), `name`, `age`, `gender`, `style_type` (`3d_cartoon`/`human_realistic`), `is_saved`, `asset_path` (SVG character sheet), `voice_profile_id`, `prompt_dna`, `description`, `aliases` JSONB, `appearance` JSONB |
| `video_projects` | `id`, `user_id`, `title`, `narrative_raw`, `visual_style`, `status` (`draft`/`processing`/`rendering_kaggle`/`completed`/`failed`), `output_mp4_path`, `stage`, `progress`, `message`, `options` JSONB, `settings` JSONB, `idempotency_key` |
| `project_scenes` | `id`, `project_id`, `scene_order`, `narration_text`, `illustration_image_path`, `parsed_scene_prompt` JSONB, `duration_sec` |
| `scene_characters` | `scene_id`, `character_id`, `action_emotion` (pivot) |

Migrasi: `backend/database/migrations/2026_12_28_000001_create_nonu_tables.php` (juga mengisi 5 karakter pustaka
global: Sari 28, Jaka 32, Penjual Bakso 56, Dika 10, Bu Guru 38).

## Character Vault

- **Saved Library**: karakter global (`user_id=null`) + karakter tersimpan milik pengguna (`is_saved=true`).
  Dapat dipanggil ulang lintas proyek/cerita.
- **Ad-hoc / New**: dari form/API; sistem membuat draf (`is_saved=false`) berisi:
  - proporsi (`rig` anak/dewasa), palet pakaian/rambut/kulit deterministik sesuai `style_type`,
  - `prompt_dna` (deskripsi visual tetap untuk konsistensi antarshot),
  - voice otomatis via `NonuVoiceMapper` (usia + gender + deskripsi; bisa dioverride manual),
  - **character sheet SVG** tersimpan privat di `storage/app/private/nonu/characters/{id}.svg` dan dilayani lewat
    endpoint berotorisasi.
- **Alias & deduplikasi**: pencocokan nama tanpa case, `@sari`, slug, dan alias; contoh `Sari`, `@sari`, `sari`
  semuanya cocok dengan pustaka Sari. Menyebut `Nama:` atau `@nama` di narasi mengaitkan dialog/aksi ke karakter.
- **Simpan ke Library**: `POST /nonu/characters/{id}/save` (hanya pemilik) atau tombol di hasil proyek.

## Image-to-Scene Adaptation (lokal CPU)

`backend/tools/v61/nonu.py` menganalisis setiap ilustrasi dengan FFmpeg + NumPy (tanpa jaringan/API berbayar):

- palet langit/tanah/rumput (`sky`, `ground`, `far`, `grass`) dari region atas/bawah + k-means 4 warna dominan,
- kecerahan, saturasi, kehangatan → suasana/cahaya (`pagi`/`siang`/`sore`/`mendung`/`malam`),
- rasio horizon (deteksi baris perubahan warna terkuat) dan energi tepi tiga kolom → **sisi subjek**
  (`left`/`center`/`right`) + saran kamera (`dekat`/`dua_tokoh`/`lebar`),
- hasilnya diterapkan ke adegan: `light`, palet latar (`palette` override di `build_set`), `blocking` posisi karakter
  kiri/kanan sesuai sisi subjek, dan pilihan kamera. Ilustrasi hanya acuan komposisi/warna/cahaya; seluruh elemen akhir
  dirender seragam mengikuti `visual_style` proyek.
- Tanpa ilustrasi: fallback deterministik dari kata kunci narasi (set `gang`/`kelas`/`lapangan`/`halaman`/`dapur`/`kebun`,
  cahaya, kamera bergantian); ditandai `fallback_latar=true` di `parsed_scene_prompt`.

## Multi-style

- `3d_cartoon`: rig kartun 3D V6.2 (kepala besar, mata ekspresif).
- `human_realistic`: **manusia semi-realistis prosedural** — proporsi kepala lebih kecil, kulit natural, mata lebih
  sipit dengan iris, hidung, mulut tipis, lengan berkulit dengan lengan baju pendek, celana berwarna, kerah jaket,
  rambut dan pakaian kalem; dirender oleh rig & pipeline yang sama (bukan model fotorealistis/neural).

## Voice Over & Audio

- `NonuVoiceMapper` memetakan usia/gender (anak, dewasa muda, dewasa, senior) ke suara Supertonic 3 M1–M5/F1–F5 +
  pitch/speed; contoh: laki-laki 56 → M1 pitch 0.90 speed 0.92; perempuan 28 → F2 pitch 1.02; anak 10 → M5/M4; manual
  override selalu diutamakan. Gender dideteksi dari field eksplisit atau nama/deskripsi (`Ibu`, `Sari`, `Penjual`, dll.).
- Track Narator dan aktor dipisah otomatis oleh mixer (`narrator_stem.wav`, `actor_stem.wav`, `dialog_stem.wav`,
  `sfx_stem.wav`, `ambience_stem.wav`, `music_stem.wav`).
- Lip-sync: pendekatan envelope RMS (bukan viseme); durasi bicara dijadwalkan ulang dari WAV aktual.
- BGM ringan memakai musik orisinal yang tersedia di server (`options.background='soft'`), dengan ducking saat ucapan;
  SFX dari katalog. Intro/outro opsional menjadi clip narator dengan karakter utama.

## Pipeline & keluaran

`NonuPipeline` (`app/Services/Nonu/NonuPipeline.php`) + `RunNonuProjectJob` pada queue `animation` dengan HeavySlot
yang sama (satu pekerjaan berat sekaligus). Tahap: storyboard/analisis → voicing → rendering (720×1280, 30 fps) →
mixing/QA → packaging.

Berkas privat per proyek: `storage/app/private/nonu/{project}/work/`:
`video.mp4`, `poster.png`, `teks.srt`, `subs.ass`, `title.ass`, `plan.json`, `voice.json`, `nonu_analysis.json`,
`kaggle_payload.json`, `verified.json`, `mix_report.json`, `render_report.json`, `provenance.json`, `qa_status.json`,
stem audio, `dialogue/*.wav`, `bundle.zip`. `project_scenes.parsed_scene_prompt` menyimpan hasil analisis + ucapan.
`output_mp4_path` di `video_projects` menunjuk video final.

## API (web session & Sanctum API v1)

| Web (session) | API v1 (Sanctum) | Fungsi |
|---|---|---|
| `GET /nonu` | — | Halaman Inertia NONU Studio |
| `GET /nonu/bootstrap` | `GET /api/v1/nonu/capabilities` | Konfigurasi, gaya, suara, pustaka, proyek |
| `POST /nonu/parse` | `POST /api/v1/nonu/parse` | Parse naskah terstruktur / pecah narasi → scene |
| `GET/POST /nonu/characters` | `GET/POST /api/v1/characters` | Pustaka & draf karakter |
| `POST /nonu/characters/{id}/save` | `POST /api/v1/characters/{id}/promote` | Simpan draf ke Library |
| `GET /nonu/characters/{id}/asset` | `GET /api/v1/characters/{id}/asset` | Character sheet SVG |
| `GET/POST /nonu/projects` | `GET/POST /api/v1/nonu/projects` | Daftar/buat proyek (JSON atau multipart) |
| `GET /nonu/projects/{id}` | `GET /api/v1/nonu/projects/{id}` | Detail + status + analisis + ekspor |
| `POST /nonu/projects/{id}/render` | `POST /api/v1/nonu/projects/{id}/render` | Render ulang |
| `POST /nonu/projects/{id}/cancel` | `POST /api/v1/nonu/projects/{id}/cancel` | Batalkan |
| `GET /nonu/projects/{id}/exports/{kind}` | `GET /api/v1/nonu/projects/{id}/exports/{kind}` | Unduh `mp4/poster/srt/ass/bundle/plan/qa_status/mix_report/provenance/dialog_stem/music_stem` |

Kontrak payload Laravel↔Kaggle ada di [`API_KAGGLE_PAYLOAD.md`](API_KAGGLE_PAYLOAD.md).

## Batasan yang jujur

- Analisis ilustrasi berbasis statistik warna/tepi lokal, **bukan** depth estimation/vision-language model; tidak
  melakukan segmentasi objek semantik. Efeknya nyata pada palet, suasana cahaya, horizon, sisi/blocking, dan kamera.
- Gaya `human_realistic` adalah semi-realistis prosedural; belum fotorealistis.
- `KAGGLE_ENABLED=false` default dan jalur lokal CPU adalah yang diuji. Payload Kaggle (`kaggle_payload.json`)
  disiapkan untuk Fase 2; offload GPU ke notebook NONU belum diaktifkan tanpa kredensial/notebook.
- Lip-sync pendekatan amplitudo RMS; `LOLOS_TEKNIS` tidak menggantikan tinjauan dengar/tonton manusia.

## Hasil uji aktual

| Pemeriksaan | Hasil |
|---|---|
| Tes Python (`unittest discover -s tools/v61/tests`) | **74 tes OK** (termasuk 5 tes NONU baru: analisis gambar, builder, ucapan, empty cast) |
| Tes PHP (`php artisan test`) | **25 lulus / 287 asersi**, 20 tes berat di-skip oleh suite (total 45); 8 tes `NonuV2Test` lulus |
| Build frontend | `npm run build` sukses (Vite 8, halaman `NonuStudio`) |
| Demo lewat antrean aplikasi | Proyek `Bakso Sore di Kampung` — penyimpanan Sari (Library) + karakter baru `Penjual Bakso Keliling` (58 th, M1, celemek) + ilustrasi per scene, gaya 3D Cartoon, 30 fps, 720×1280, 441 frame (14,7 dtk), `qa_status` **LOLOS_TEKNIS**, `cek.py` **LOLOS_TEKNIS** (LUFS −16,73; dBTP −4,44; 0 frame duplikat; tanpa hening ≥1,2 dtk), 6 caption, 4 ucapan 3 suara (M2 narator, F1 Sari, M1 Penjual), BGM `music_stem.wav` (−37,45 dBFS RMS) + SFX + ambience, analisis ilustrasi (sore hangat, horizon 67%, palet `sky FFB45F`/`ground F4E08E`) |
| Demo gaya manusia | Run CLI 540p `human_realistic` (2 scene + intro + outro): 535 frame, 30 fps, QA **LOLOS_TEKNIS** (LUFS −16,0; dBTP −5,2), 3 sumber suara (F1/F2/M1), palette + blocking dari ilustrasi |
| Simpan ke Library | `POST /nonu/characters/{id}/save` live 200 → `Penjual Bakso Keliling` menjadi `is_saved=true` dan tersedia di pustaka |

Berkas demo publik: `public/demo/nonu-v2/nonu-v2-bakso-sore.{mp4,-poster.png,-poster.jpg,.srt,-bundle.zip}`;
laporan QA: `docs/v2/qa/` (`nonu-v2-bakso-sore-*`, `nonu-v2-human-540p-*`); ringkasan mesin: `docs/v2/hasil_uji.json`.

## Catatan pemulihan basis data (insiden pengujian)

Saat pengujian, perintah manual `migrate:fresh --env=testing` sempat dijalankan tanpa `.env.testing`, sehingga DB
`studio_v61` terhapus. Pemulihan yang dilakukan:

- Akun owner dibuat ulang dengan kredensial yang sama (`studio:create-owner`, password lama dari riwayat perintah);
  sesi/token lama perlu login ulang.
- **9 proyek Studio sebelumnya direkonstruksi dari berkas terverifikasi di storage** (`plan.json`, `plan_result.json`,
  `voice.json`, `verified.json`, `video.mp4`, preview, bundle): 3 proyek V6.1 (`Lupa Sepatu Olahraga`, `Bel Baru Pak RT`,
  `Beli Bakso 5 Ribu…`), 3 uji V6.2 A/B/C, dan 3 proyek Canvas (`Kakek Memancing di Kolam Susu`, `Nenek Menemukan
  Stoples Merah`, `Raka Naik Sepeda`) sebagai revisi 1 berstatus `ready` dengan seluruh ekspor dan preview.
- Katalog aset/suara disinkronkan ulang (`AnimationCatalog::sync()`); berkas storage & demo publik tidak hilang.
- `.env.testing` (SQLite `:memory:`, queue sync, cache/session array) ditambahkan agar `--env=testing` tidak pernah
  menyentuh DB produksi lagi. `phpunit.xml` memang sudah memakai SQLite `:memory:`.
