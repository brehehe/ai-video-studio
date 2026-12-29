# NONU Studio v2.0 — Catatan Implementasi (selesai)

Tanggal: 2026-12-28 · Basis: aplikasi V6.2 (Laravel 13 + Inertia React 19 + PostgreSQL 16 + Redis + engine `backend/tools/v61`).

## Tahap yang dikerjakan
1. **Skema DB & model**: migrasi `2026_12_28_000001_create_nonu_tables.php` membuat `characters`, `video_projects`,
   `project_scenes`, `scene_characters` (UUID, enum, jsonb) + seed 5 karakter global; model `Character`, `VideoProject`,
   `ProjectScene`.
2. **Layanan NONU** (`app/Services/Nonu/`):
   - `NonuVoiceMapper` — auto voice mapping usia/gender + override manual.
   - `NonuScriptParser` — parse naskah terstruktur (Judul/Gaya Visual/Narasi/Karakter/Voice Over), pemecahan scene,
     estimasi durasi.
   - `CharacterVault` — pustaka global/pengguna, alias & dedup (`@sari`, `Sari`, slug), draf ad-hoc, prompt DNA,
     character sheet SVG, promote ke Library, spesifikasi cast engine.
   - `NonuProjectManager` — orkestrasi proyek, scene, pivot karakter, unggah ilustrasi per scene, antrean, payload.
   - `NonuPipeline` + `RunNonuProjectJob` — analisis & storyboard → TTS → render 720×1280 30 fps → mix/subtitle/
     BGM/SFX → QA → bundle + laporan; HeavySlot yang sama; status/prihal PRD; `kaggle_payload.json` per proyek.
3. **Engine** (`tools/v61/`): `nonu.py` (analisis ilustrasi lokal palet/cahaya/horizon/sisi subjek + builder rencana),
   `run.py nonu-build`, cast kustom + `allow_empty_cast` di `validate.py`, gaya `human_realistic` di `assets_rig.py`,
   palet/blocking ilustrasi di `assets_world.py`/`build_scene.py`, BGM memakai `music_bed` yang sudah ada
   (`options.background='soft'`).
4. **Aplikasi/UI**: `NonuController` web + `Api\V1\NonuController`, route `/nonu` & `/api/v1/nonu/*`, halaman React
   `NonuStudio.jsx` (form ringkas, mode paste terstruktur, Character Vault, unggah ilustrasi per scene, intro/outro,
   BGM, pemutar hasil, analisis per scene, simpan karakter ke Library, polling status), tautan dari Studio V6.2.
5. **Dokumentasi**: `docs/v2/README.md`, `docs/v2/API_KAGGLE_PAYLOAD.md`, `docs/v2/hasil_uji.json`, `docs/v2/qa/`.

## Hasil uji
- Python: 74 tes OK (5 tes NONU baru).
- PHP: 45 tes total — 25 lulus / 287 asersi, 20 test berat di-skip suite; 8 `NonuV2Test` lulus.
- `npm run build` sukses.
- Demo antrean nyata: proyek `Bakso Sore di Kampung` (Sari dari Library + Penjual Bakso Keliling ad-hoc + ilustrasi
  poster Uji A) → 441 frame, 30 fps, 720×1280, `qa_status` & `cek.py` **LOLOS_TEKNIS** (LUFS −16,73; dBTP −4,44;
  0 duplikat; 4 ucapan 3 suara M2/F1/M1; BGM + SFX + ambience; analisis gambar & palet terpasang) — lihat
  `docs/v2/hasil_uji.json` dan `backend/public/demo/nonu-v2/`.
- Gaya `human_realistic` diuji lewat CLI 540p + intro/outro: 535 frame, QA LOLOS_TEKNIS.
- Simpan karakter ke Library diuji live (200) dan otomatis (PHPUnit).

## Catatan penting
- Insiden pengujian: `migrate:fresh --env=testing` tanpa `.env.testing` menghapus DB dev; akun owner dibuat ulang
  dengan kredensial sama, 9 proyek Studio direkonstruksi dari storage terverifikasi, katalog disinkronkan ulang,
  `.env.testing` SQLite ditambahkan. Sesi/token lama perlu login ulang.
- Batasan: analisis ilustrasi statistik lokal (bukan model visi semantik), gaya manusia semi-realistis prosedural,
  lip-sync amplitudo RMS, offload Kaggle NONU belum diaktifkan (payload kontrak tersedia; default lokal CPU).
- Status dengar manusia: **menunggu tinjauan dengar**; LOLOS_TEKNIS bukan jaminan kualitas kreatif.
