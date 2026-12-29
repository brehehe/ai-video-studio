# AI Video Studio V6.1 · Animasi 3D dari Satu Prompt

Modul baru dibangun ulang dari dokumen **V6.1** (VPS CPU, tanpa API berbayar, sakelar opsional Kaggle).
Seluruh tools lama (V5/V7/V8/V9/V10, v6-lab, v8-lab, v8-integration, ai-engine, mobile) telah dihapus
dan diganti satu jalur: **satu prompt → film kartun 3D pendek (15–120 detik) → MP4 + SRT**.

## Alur satu klik
1. `POST /studio/projects` (UI) atau `POST /api/v1/animation-projects` (Sanctum) menerima `prompt` + `options` + `Idempotency-Key`.
2. Worker Redis (`animation`) menjalankan `AnimationPipeline`:
   `queued → planning → validating → voicing → timing → previewing → rendering → mixing → checking → ready`
   (kondisi khusus: `needs_asset`, `needs_review`, `paused_capacity`, `cancelled`, `failed`).
3. **Planning** (`tools/v61/planner.py`): pola deterministik cepat (template `bel`, `penghapus`, `olahraga`, `buku`, `mangkok`, `umum`)
   atau LLM lokal Ollama/Qwen untuk ide bebas; keluaran JSON ketat sesuai Bagian B4 lalu divalidasi `validate.py`.
   Ide yang asetnya belum ada (mis. dinosaurus + laut) → `needs_asset` dengan daftar kebutuhan aset, ide tetap disimpan.
4. **Voicing & timing** (`voice.py`): TTS Indonesia Supertonic 3 (M1–M5, F1–F5) + cadangan otomatis Piper (`omar`/`nina`) & eSpeak NG (`id`).
   Normalisasi teks baca (`Pak RT` → `Pak er te`, `Rp5.000` → `lima ribu rupiah`), durasi WAV diukur, jadwal dialog dihitung ulang,
   envelope RMS per frame untuk buka-tutup mulut, lalu SRT dikunci (`teks.srt`).
5. **Pratinjau**: Blender membangun panggung 3D (`engine/exporter.py` → `studio.bin`), raster C++ merender 1 frame per shot.
6. **Render**: frame final dirender per shot (720×1280 @24fps, cache segmen per-shot di `animation/{project}/cache` untuk revisi ringan).
   Bila `KAGGLE_ENABLED=true` + kredensial lengkap + kuota tersedia → `KaggleService` mengalihkan render ke notebook; jika limit/kuota
   terdeteksi (`403/429/quota`) → `KaggleQuota` menandai cooldown sampai Senin 00:00 UTC, job **otomatis lanjut render lokal**;
   setelah kuota pulih job berikutnya **otomatis memakai Kaggle lagi**.
7. **Mixing & checking** (`mix.py`): SFX sintetis lokal (ketuk, bel, langkah, peluit, tepuk, jatuh), gabung audio, encode
   FFmpeg H.264 yuv420p CRF19 + AAC 48 kHz stereo + `loudnorm`, subtitle bakar (ASS, opsional) + track `mov_text`,
   poster PNG, verifikasi FFprobe (`frames`, resolusi, fps, codec, audio, durasi). Frame mentah sementara dihapus setelah MP4 valid.
8. **Ekspor privat** (`animation_exports`): MP4, poster, SRT, ASS, ZIP paket. Unduhan lewat pemeriksaan pemilik.

## Aset 3D baru (Bagian A4)
- Rig kartun 3D sederhana (`tools/v61/assets_rig.py`): kepala bulat putih gading, mata oval hitam, alis terpisah, mulut sederhana,
  badan pendek berwarna, lengan & kaki ramping hitam, telapak membulat; variasi anak/dewasa + warna, rambut (pendek, jambul, kuncir,
  cepak, sanggul, hijab), peci, kumis, kacamata, celemek.
- 7 aktor: `ketua` (Pak RT), `bu_warung`, `bu_guru`, `raka`, `sari`, `murid_1`, `murid_2` + narator.
- 3 lokasi (`assets_world.py`): `gang` (gang + teras + sudut warung), `kelas`, `lapangan`; cahaya `pagi/siang/mendung/sore`.
- 8 properti: `bel`, `mangkok`, `baskom`, `gerobak`, `buku`, `penghapus`, `bola`, `peluit`.
- Gerakan: `diam, bicara, tatap, angkat_brow, tunjuk, jalan, lari, angkat, tekan, sodorkan, mundur, mengangguk, tertawa, lambai, pegang, taruh`
  (+ alias Inggris `press`, `raise_brow`, `hand_over`, `step_back`, …). Kamera: `lebar, dua_tokoh, dekat, detail_benda (insert), reaksi, gerak_mendekat`.

## Basis data (PostgreSQL 16) — tabel `animation_*`
`animation_projects` (UUIDv7, soft delete), `animation_revisions` (versi rencana, parent), `animation_shots` (per shot + `dirty`),
`animation_jobs`, `animation_segments` (cache per-shot), `animation_assets` (manifest v001), `animation_voices`,
`animation_exports`, `animation_events`, `animation_kaggle_runs`, `animation_settings`.
Migrasi: `database/migrations/2026_12_27_000001_create_animation_tables.php`.

## Rute
Web (sesi + CSRF): `GET /` (Inertia `Studio`), `POST /login`, `POST /logout`, `GET /studio/bootstrap`,
`POST /studio/projects`, `GET /studio/projects/{id}`, `PATCH /studio/projects/{id}/shots/{shot}`, `POST /studio/projects/{id}/render`,
`POST /studio/projects/{id}/cancel`, `POST /studio/projects/{id}/resume`, `GET /studio/projects/{id}/exports/{export}`,
`GET /studio/projects/{id}/jobs/{job}/previews/{name}`, `GET|POST /studio/settings/kaggle`, `DELETE /studio/projects/{id}`.
API v1 (Sanctum): `POST /api/v1/login`, `GET /api/v1/capabilities`, `POST|GET /api/v1/animation-projects`,
`GET|DELETE /api/v1/animation-projects/{id}`, `PATCH /api/v1/animation-projects/{id}/shots/{shot}`,
`POST /api/v1/animation-projects/{id}/render|cancel|resume`, `GET /api/v1/animation-projects/{id}/exports/{export}`.

## Konfigurasi `.env`
`DB_CONNECTION=pgsql` (DB `studio_v61`, user `studio`), `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`,
`ANIMATION_ENABLED=true`, `ANIMATION_QUEUE=animation`, `ANIMATION_PYTHON=/opt/studio-v6/voice-env/bin/python`,
`ANIMATION_BLENDER=/opt/studio-hd30/blender/blender`, `ANIMATION_LLM_PROVIDER=ollama`, `ANIMATION_LLM_MODEL=qwen3:1.7b`,
`ANIMATION_LLM_URL=http://127.0.0.1:11434`, `ANIMATION_DEFAULT_DURATION=30`, `KAGGLE_ENABLED=false`,
`KAGGLE_USERNAME`, `KAGGLE_KEY`, `KAGGLE_NOTEBOOK`, `KAGGLE_DATASET`, `KAGGLE_POLL_SECONDS=15`.
Durasi ditawarkan: **15, 30, 45, 60, 90, 120 detik (maks 2 menit)**; rasio 9:16 (bawaan), 16:9, 1:1.

### Kaggle (opsional, bawaan OFF)
- Sakelar di UI (Pilihan/panel Kaggle) & `config('animation.kaggle.enabled')`.
- Status `available` hanya jika: sakelar ON **dan** username/key/notebook/dataset terisi **dan** tidak cooldown **dan**
  sisa kuota mingguan > cadangan. Jika tidak → semua berjalan lokal, alasan ditampilkan.
- Limit terdeteksi → `KaggleQuota::markLimited()` (cooldown s.d. Senin 00:00 UTC), job lanjut lokal, percobaan berikutnya
  melewati Kaggle otomatis; setelah reset kuota, `available` kembali true otomatis.
- Integrasi nyata memerlukan notebook Kaggle yang sudah disiapkan operator (image berisi Blender/Python engine V6.1);
  tanpa kredensial/notebook, `reason` menjelaskan “belum dikonfigurasi”. Protokol HTTP diuji dengan `Http::fake`
  (dataset upload → kernels push → status polling → output zip → ekstrak frame).

## Pengujian
```bash
cd /var/www/html/ai-video-studio/backend
/opt/studio-v6/voice-env/bin/python -B tools/v61/tests/test_v61.py   # 22 tes
php artisan test --filter=AnimationV61Test                            # 9 tes / 75 asersi (SQLite :memory:)
npm run build
```
Bukti render nyata: 15 dtk 360×640 (±40 dtk) & 30 dtk 720×1280 (±5,5 menit) dari proyek `Studio` — MP4 H.264/AAC + SRT + subtitle bakar,
`verified.json` ok; lihat `backend/public/demo/v61-*`.

## Batasan jujur
- Gaya visual = kartun 3D prosedural sederhana (bukan Pixar/fotorealistis), tanpa mesh AI/capture; gerak tanpa physics/collision.
- Pola deterministik melayani 6 topik; ide bebas memakai Ollama `qwen3:1.7b` (lambat di CPU ±40–60 dtk/panggilan) dan bila gagal
  otomatis jatuh ke pola `umum`. `needs_asset` dilaporkan jujur untuk aset yang belum ada.
- TTS Supertonic 3 (arsip) + cadangan Piper (lisensi CC BY-NC-SA 4.0 → cek hak sebelum monetisasi) + eSpeak NG.
- Satu pekerjaan berat pada satu waktu (slot Redis `animation:heavy-slot`); 30 dtk @720p ±5–6 menit di 8 vCPU.
- Integrasi Kaggle membutuhkan akun & notebook operator; kode berjalan lokal tanpa itu.

## Pembaruan Gaya Hidup (revisi v6.1.2 / engine `v61.2`)
Menjawab 6 poin evaluasi hasil render:
1. **Pose & gestur bervariasi** (`assets_rig.py`, `catalog.json`): verb baru `kaget`, `tepuk_dahi`, `garuk_kepala`, `menggeleng`,
   `angkat_bahu`, `menunduk`, `tepuk_tangan`, `terdiam` (+ alias Inggris). Lengan istirahat turun alami (tidak lagi bertolak pinggang),
   ayunan tangan saat jalan/lari, follow-through kepala→tangan, dan arah `tunjuk/tekan/angkat/sodorkan` mengarah ke properti nyata (aim vektor).
2. **Ekspresi tegas**: tabel emosi (`netral, kaget, heran, bingung, kesal, malu, senang, curiga, sedih, datar, takut`) mengatur skala mata,
   posisi/kemiringan alis, bentuk mulut (O/kecil/lebar), pipi merona, plus simbol 3D: garis kaget kuning & keringat bingung. Transisi halus antar-frame.
3. **Kamera & batas aman** (`build_scene.py`): fungsi `fit()` menjaga semua peserta + margin di dalam bingkai untuk `lebar/dua_tokoh/gerak_mendekat`,
   `dekat/reaksi` fokus ke aktor, `detail_benda` = insert properti murni (aktor disembunyikan; bel tertekan bergetar saat aksi `tekan`),
   settle push-in halus, guncangan kamera kecil saat `kaget`, dan tirai tanah agar tepi bawah bingkai selalu tanah.
4. **Kesinambungan & blocking**: posisi kiri/kanan mengikuti urutan manifest `cast` di semua shot; properti dibawa antar-shot
   (`angkat/pegang/sodorkan` → diterima aktor lain saat `sodorkan` selesai, `taruh` melepas); jalan masuk dari sisi terdekat (kiri/kanan).
5. **Pacing komedi** (`planner.py`): template 5 shot (bel, olahraga) / 4 shot (penghapus, buku) / 3 shot (mangkok) / 4 shot (umum);
   punchline ditempatkan di awal shot reaksi (5–6% durasi) sehingga tersisa 50–60% jeda reaksi; olahraga berakhir dengan shot reaksi
   hening Bu Guru (`kaget → terdiam`, callout GURU TERDIAM); duplikasi durasi panjang hanya pada shot eskalasi (bukan penutup).
6. **Call-out visual** (`mix.py`, `planner.py`): `callouts.ass` (libass) — teks kuning tebal ber-outline gelap + animasi pop di posisi aman
   (top/left/right/bottom-atas-subtitle) dibakar ke video; tidak menabrak subtitle; turut dihitung di `verified.json` (`callouts`, `callout_burn`)
   dan disertakan di bundle ZIP. Cache segmen per-shot dinaikkan ke `v61.2`.

## Pembaruan v6.1.3 (outline, judul pembuka, tes suara, skenario bakso)
- **Outline & kontras** (`tools/v61/engine/raster.cpp` + `render.py`): pass pasca-render mendeteksi tepi luminans (ambang 16–64) lalu
  menggambar garis tinta gelap `#18121E` di sekitar objek/karakter; grading dinaikkan (`V10_GRADE=1.16,1.06,0.010,0.085`) dan palet
  langit/tanah/atap di `assets_world.py` dibuat lebih kaya. Dapat dimatikan via env `ANIMATION_OUTLINE=0`.
- **Judul pembuka** (`mix.py` `build_title_ass`): judul proyek tampil otomatis sebagai kartu teks krem tebal ber-outline gelap
  + bayangan emas di pita atas (≈17,5% tinggi, di atas kepala karakter, di atas callout `top` & subtitle), animasi pop & fade,
  durasi ≤2,9 dtk; tercatat di `verified.json` (`title_overlay`) & ikut di bundle ZIP (`title.ass`).
- **Skenario bakso** (`planner.py` `template_bakso`): 5 shot (lebar gerobak → dekat Bu Warung “5 BUTIR” → dua tokoh kaget “8 BUTIR?” →
  dekat Raka “Delapan butir? Rezeki!” → gerak mendekat 3 tokoh, Raka **makan** dari baskom, Sari & Bu Warung tertawa, callout “SEBASKOM!”).
  Verb baru `makan` (wajib target properti) + animasi mengunyah & tangan kiri menyendok; baskom kini berisi bakso.
  Judul: **“Beli Bakso 5 Ribu, Dapatnya Seabrek”**.
- **Gerak tetap di dalam bingkai**: jalan masuk 1,18× skala & `lari` sprint ke arah tengah (0,62× skala) sehingga aktor tidak terpotong tepi.
- **Tes suara wajib** (`tools/v61/voice_test.py`): 10 kalimat × 3 mesin (Supertonic 3, Piper, eSpeak NG) = 30 sampel WAV disimpan di
  `public/demo/v61-voice-tests/` (+ `report.json`, `index.html` bisa diputar). Hasil: 30/30 lulus, tanpa clipping; rata-rata durasi
  Supertonic 1,67 dtk (1,69 dtk/sintesis), Piper 2,27 dtk (0,52 dtk), eSpeak NG 2,61 dtk (0,12 dtk). Simulasi penjadwalan pipeline
  pada rencana bakso 15 dtk (6 baris dialog) → tanpa tumpang tindih / keluar shot / hilang, SRT mengikuti durasi WAV aktual.
- Tes Python kini **31 tes**; engine cache key `v61.3`.
