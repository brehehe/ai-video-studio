# Studio V6.2 untuk video vertikal

## Menghasilkan konten

Setelah masuk ke Studio, tulis ide atau pilih **Pakai ide ini** pada salah satu contoh keluarga. Tentukan 30, 45, atau 60 detik. Nilai awal 30 detik, 9:16, 720 × 1280, 30 fps asli, judul singkat, narasi dan percakapan, subtitle tertanam dan berkas SRT. Pilih **Buat video**. Halaman boleh ditutup dan proyek dapat dibuka lagi lewat riwayat.

Untuk memeriksa naskah sebelum merender, buka **Pilihan lanjutan** dan pilih **Tinjau pratinjau dulu**. Periksa gambar awal, aksi dan akhir tiap adegan. Pilih **Lanjutkan Render** setelah meninjau. Perubahan dialog, cahaya atau kamera menghasilkan revisi. Tombol **Buat variasi** memulai proyek terpisah dengan seed baru. Periksa hasil di ponsel, termasuk bunyi efek, kejelasan dialog, jeda, bibir, dan kontak tangan. Unggah MP4 secara manual setelah ditinjau. SRT dapat dipakai bila ingin menambah subtitle sendiri. Pilih subtitle terpisah untuk mencegah teks ganda.

Contoh prompt bebas yang dapat dicoba adalah “Raka dan Sari berebut buku di kelas. Ternyata buku itu kosong. Tanpa narator.” Cantumkan nama tokoh dan lokasi dari katalog agar lebih konsisten. Gaya yang tersedia berupa kartun 3D. Katalog saat rilis berisi 11 tokoh, 6 lokasi dan 22 properti. Studio tidak membuat model 3D baru dari teks. Pemeriksaan aset dapat melewatkan kata yang tidak dikenal. Saat status meminta aset, sesuaikan ide dengan katalog atau tambahkan geometri dan rig terlebih dahulu.

## Jalur aplikasi

- Laravel mengelola sesi, hak akses, proyek, revisi, antrean dan ekspor privat. Kartu contoh mengambil berkas dari `storage/app/private/samples` setelah login. Hasil proyek hanya untuk pemiliknya.
- Worker memanggil Ollama lokal melalui `tools/v61/local_director.py`. Tahap pertama menentukan alur, kemudian setiap shot divalidasi dengan dua kesempatan perbaikan. Gangguan model dilaporkan. Tiga kasus regresi memiliki koreografi khusus. Dua ide keluarga singkat memakai pilihan dialog dan gerak yang telah ditulis, dipilih oleh Qwen. Brief rinci dan ide bebas meminta ucapan baru. Keluaran model berupa data.
- Supertonic 3 menghasilkan suara Indonesia. Periksa peringatan bila Piper atau eSpeak dipakai sebagai cadangan. Berkas suara disimpan per proyek. Gerakan bibir mengikuti amplitudo. Lolos teknis masih memerlukan tinjauan manusia.
- Blender CLI membangun rig dan pose. Cycles CPU merender satu sampul PNG pada proyek lokal baru. Frame animasi dirender dengan rasterizer C++ CPU dari adegan Blender. FFmpeg membuat MP4 H.264 yuv420p, AAC 48 kHz stereo, dan subtitle. Paket ZIP memuat rencana, laporan, cue, suara dan gambar uji.
- OpenCode, Boost dan sesi IDE tidak dibutuhkan oleh worker. Opsi Kaggle lama tidak dipakai pada mode lokal. Profil lama dan durasi 15 serta 20 detik dipertahankan untuk kompatibilitas dan regresi.

## Operasi VPS

Jalankan dari `/var/www/html/ai-video-studio/backend`. Perintah pertama membaca status tanpa membuat proyek. Jalankan pemeriksaan sebagai pengguna worker agar izin penyimpanan ikut diperiksa.

```sh
sudo -u www-data php artisan studio:check
sudo supervisorctl status ai-video-studio-hd30
tail -n 40 storage/logs/hd30-worker.log
tail -n 40 storage/logs/laravel.log
```

Worker tunggal memproses Redis `animation`. Tunggu antrean kosong dan pastikan tidak ada pekerjaan aktif sebelum menghentikan atau memulai ulang worker.

```sh
sudo supervisorctl stop ai-video-studio-hd30
sudo supervisorctl start ai-video-studio-hd30
```

Gunakan `VIDEO_STUDIO_V62=true`, `ANIMATION_LLM_PROVIDER=ollama`, `ANIMATION_LLM_MODEL=qwen3:1.7b`, `ANIMATION_LLM_URL=http://127.0.0.1:11434`, `KAGGLE_ENABLED=false`. Model CPU menggunakan konteks 4096, dua utas dan keep-alive 90 detik. Redis memakai `REDIS_QUEUE_RETRY_AFTER=7800` detik. Pekerjaan memiliki batas 7200 detik dan worker 7400 detik. Lock atomik berlaku 240 detik dengan perpanjangan berkala. Batas awal memori tersedia 1024 MiB dan disk 1536 MiB ditambah 36 MiB per detik video. Cadangan disk adalah estimasi. Pantau kapasitas untuk cache frame di `storage/app/private/animation/<proyek>/cache`.

Gunakan HTTPS di balik proksi tepercaya atau akses port HTTP lewat terowongan SSH. Tidak ada perubahan DNS atau TLS dalam rilis ini. Contoh akses privat dari komputer admin dengan akun SSH yang berwenang adalah `ssh -L 18000:127.0.0.1:8000 pengguna@alamat-vps`, lalu buka `http://127.0.0.1:18000` di komputer tersebut.

## Uji dan pemulihan

Jalankan pengujian aktif hanya pada salinan uji dengan penyimpanan terpisah. Pemeriksaan video di bawah memakai SQLite dalam memori dan menjalankan rute aplikasi dengan autentikasi uji, model lokal, TTS, Blender dan FFmpeg. Proses ini membutuhkan waktu dan ruang penyimpanan.

```sh
/opt/studio-v6/voice-env/bin/python -B -m unittest discover -s tools/v61/tests
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array php vendor/bin/phpunit --do-not-cache-result
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array STUDIO_RENDER_TEST=1 php vendor/bin/phpunit --filter ibu tests/Feature/StudioLocalRenderTest.php
```

Laporan terbaru disimpan di `docs/v62/qa/local/hasil.json`. Untuk kembali ke versi sebelumnya, hentikan worker saat idle dan gunakan salinan privat rilis di direktori admin. Daftar berkas aplikasi ada di `source-files.txt`. Salin kembali berkas lama yang sesuai daftar. Pindahkan berkas baru yang tidak memiliki pendahulu ke direktori privat. Pulihkan aset dari `build/assets`, kemudian `build/manifest.json` ke `public/build`. Pulihkan dokumentasi sebelumnya, jalankan worker, dan periksa halaman masuk serta riwayat. Pertahankan berkas proyek, media, basis data dan konfigurasi rahasia yang sedang digunakan. Rilis tidak mengubah skema basis data.

---

## Catatan pengembangan sebelum integrasi lokal

V6.2 menambahkan lapisan "sutradara otomatis" di atas engine V6.1 (`backend/tools/v61/`) tanpa menghapus modul,
data proyek, atau video lama. Fokus: video pendek **15–30 detik**, **9:16**, **720×1280**, **30 fps asli**, CPU-only,
tanpa API berbayar dan tanpa jaringan saat render.

## Profil bawaan V6.2

| Bidang | Nilai awal | Catatan |
|---|---|---|
| `title_mode` | `hook` | Judul 0–2,2 dtk, maks 2 baris, putih + aksen kuning, garis gelap; bisa `none` (tanpa judul di gambar) |
| `narration` | `hybrid` (A/B), `single_narrator` (C) | Narator membuka cerita lalu tokoh mengambil alih; C satu narator |
| `captions` | `burned_and_srt` | Subtitle per frasa dibakar + track `mov_text` + `teks.srt` |
| `speaker_consistency` | `true` | Wajah/pakaian/suara aktor dikunci dari manifest cast proyek |
| `audio_required` | `true` | Ekspor gagal bila audio hilang, senyap, atau tidak sinkron >100 ms |
| `camera` | `story_driven` | Kamera dipilih per tujuan shot; C memakai kamera tetap `halaman` untuk demo |
| `fps` | `30` (pilihan `24`/`30`) | Render native sesuai fps; tanpa duplikasi frame |
| `width×height` | `720×1280` | Uji 15 dtk = 450 frame; 20 dtk = 600 frame |

Callout bergaya label ("SUARA BEL", "GURU TERDIAM", "SALAH KIRA", "Scene 01", dll.) **dinonaktifkan default**
dan disaring dari gambar. Tidak ada watermark, kredit alat, atau teks penjelas yang digambar otomatis.

## Kontrak data V6.2 + adapter V6.1

- `plan.json` memakai `version: "6.2"`, `schema: "studio62"`, `idea`, `genre`, `style_id`, `title`, `title_mode`,
  `narrator_id`, `fps`, `width`, `height`, `target_ms`, `audio_required`, `missing_assets`, `narration`,
  `captions`, `speaker_consistency`, `camera`.
- Tiap shot: `scene_id`, `shot_id`, `intent`, `subject_ids`, `framing`, `camera`, `look_at`,
  `start_frame`, `end_exclusive` (interval setengah terbuka, `round(ms×fps/1000)` kumulatif setengah ke atas),
  `pose_in`, `pose_out`, `actions`, `handoff`, `caption_safe_area`.
- Tiap ucapan: `id`, `speaker`, `text_display`, `text_spoken`, `emotion`, `locked`, `wav_ref`, `measured_ms`,
  `start_ms`, `end_ms`, `voice_id`, `model`, `hash`, `sample_rate`.
- Adapter `common.adapt_plan()` mengubah rencana V6.1 lama (`version 6.1`, fps 24) agar tetap terbaca, tanpa
  menghapus field lama; idempoten. Proyek lama tidak diubah otomatis dan video terbitnya tidak disentuh.

## Perubahan engine (`backend/tools/v61/`)

- **Katalog**: 4 set (`gang`, `kelas`, `lapangan`, `halaman`), 9 aktor (+`dika`, `bang_udin`), 16 properti
  (+`sendok`, `tetes`, `tas`, `tali`, `pohon`, `matahari`, `bayangan`, `sepatu`), 7 kamera (+`halaman`),
  10 SFX (+`tetes`, `sendok`, `gesek`, `ritsleting`), gerak baru `sedikit`, `teteskan`, `sembunyi`, `buka_tas`.
- **Pementasan**: kata kerja & nama peran baru di `planner.py`:
  `template_kuah` (Uji A, 7 shot, kontak tetes 8,10 dtk), `template_sepatu` (Uji B, 5 shot),
  `template_bayangan` (Uji C, 5 shot, 1 narator, kamera tetap, matahari & bayangan bergerak dari pagi ke sore).
- **Visual**: close-up 49–66% tinggi frame, properti yang dipegang diturunkan agar tidak menutupi mulut,
  halaman & lapangan berumput (sebelumnya tertutup bidang tanah), `mangkok` putih berpinggir merah dengan 3 bakso
  tanpa genangan kuah, tetes kuah elipsoid biru, sepatu & tas terbaca, peluit di tangan Bu Guru.
- **Subtitle**: pemenggalan frasa 2–5 kata (memperhatikan `. , ; : ! ?`, seimbang 3+3/4+3/4+4),
  highlight satu kata penting (kuning `#FFF95B`), lebar diukur dengan `font_metrics.py` (TTF parser tanpa dependensi),
  ukuran 44–60 px @720, maks 2 baris, titik tengah 77,2% tinggi, otomatis mengecil agar tidak terpotong.
- **Judul hook**: `DejaVu Sans Condensed Bold` ~78–102 px @720, 2 baris seimbang, putih + baris kedua kuning,
  outline gelap 6–9 px, tampil dari frame 0 sampai ≤2,2 dtk, animasi skala ringan.
- **Audio**: bus terpisah `narrator_stem.wav`, `actor_stem.wav`, `dialog_stem.wav`, `sfx_stem.wav`,
  `ambience_stem.wav`; ducking ambience −8,4 dB saat ucapan; SFX kontak dijadwalkan sejajar aksi
  (tetes 8,10 dtk, ritsleting saat tas dibuka).
- **Normalisasi & QA**: pra-limiter transien (`alimiter`), `loudnorm` dua tahap (pass1 linear dengan hasil ukur,
  pass2 dinamis bila perlu), target −16 LUFS ±2, cek ulang `ebur128=peak=true` dari MP4 AAC terdekode (≤ −1 dBTP),
  `silencedetect` < −45 dB ≥1,2 dtk ditandai untuk ditinjau. Verifikasi FFprobe: h264/yuv420p, resolusi, jumlah frame,
  fps, audio AAC 48 kHz stereo, durasi audio/video ≤100 ms, semua ucapan punya WAV & tidak senyap.
- **Keluaran**: `video.mp4`, `poster.png`, `teks.srt`, `subs.ass`, `title.ass`, `plan.json`, `voice.json`,
  `mix_report.json`, `render_report.json`, `provenance.json`, `qa_status.json`, `verified.json`, dan bundle ZIP.

## Perubahan aplikasi Laravel

- `config/animation.php`: `durations` +20 dtk, `fps_options`, `default_fps` 30, `title_mode` hook, `callouts` false,
  target loudness.
- `AnimationManager`: menyimpan `fps` (24/30) dan `title_mode` (hook/none) eksplisit; default 30 fps & hook.
- `StudioController`: validasi `options.fps`, `options.title_mode`; bootstrap mengirim daftar fps & default.
- `Studio.jsx`: pilihan **Frame rate (asli)** 30/24 dan **Judul pembuka** hook/tanpa judul; default 30 fps.
- `AnimationPipeline`: engine `v62.0`; mengekspor `plan`, `mix_report`, `render_report`, `provenance`, `qa_status`,
  `dialog_stem` + `ass` selalu; bundle menyertakan laporan, stem, WAV dialog.
- Antrean & worker tetap: Redis queue `animation`, Supervisor `ai-video-studio-hd30`, satu pekerjaan berat sekaligus.

## Perintah OpenCode

Tersedia di `.opencode/commands/`: `/studio62`, `/demo62`, `/bakso62`, `/cek62` (lihat `studio62/README.md`).
Paket pendamping disalin ke `studio62/` (master prompt, `cek.py`, `tes_negatif.py`, `render_demo.py`, `hasil_qa.json`,
video contoh, dan berkas `film/`).

## Uji yang dijalankan

Hasil terukur tiga uji melalui antrean aplikasi (angka lengkap: `docs/v62/hasil_uji.json`):

| Uji | Berkas | Ukuran / fps / frame | cek.py | LUFS-I / dBTP | Catatan |
|---|---|---|---|---|---|
| A KUAHNYA MANA?! | `v62-uji-a-kuahnya-mana.mp4` | 720×1280 / 30 / 450 | LOLOS_TEKNIS | −17,14 / −4,70 | 5 caption, 4 ucapan (M2/M3/M5), tetes 8,101 dtk (frame 243) |
| B SEPATUNYA MANA?! | `v62-uji-b-sepatunya-mana.mp4` | 720×1280 / 30 / 450 | LOLOS_TEKNIS | −16,06 / −4,01 | 4 caption, 3 ucapan (F1/M2/M5), ritsleting 6,921 dtk (frame 208) |
| C BAYANGAN BERPINDAH? | `v62-uji-c-bayangan-pohon.mp4` | 720×1280 / 30 / 600 | LOLOS_TEKNIS | −17,11 / −4,15 | 13 caption, 5 ucapan narator M2, tanpa SFX/bel/gerobak/sekolah |

Semua: 0 frame identik berurutan tambahan, audio AAC 48 kHz stereo, tanpa jeda < −45 dB ≥1,2 dtk, `qa_status` LOLOS_TEKNIS.
Regresi 24 fps asli (540p, Uji A): 360 frame, `avg_frame_rate 24/1`, QA LOLOS_TEKNIS.

Lihat `studio62-progress.md` untuk catatan per tahap. Ringkas:

- Python unit test: 39 tes lulus (`/opt/studio-v6/voice-env/bin/python -m unittest discover -s backend/tools/v61/tests`).
- PHP Feature test: 13 tes / 107 asersi lulus (`AnimationV61Test` + `AnimationV62Test`).
- Frontend: `npm run build` sukses.
- Paket `studio62`: `tes_negatif.py` menolak 3 contoh negatif sesuai harapan; `render_demo.py --cepat` menghasilkan
  450 frame 15 dtk dan lolos `cek.py` (`LOLOS_TEKNIS`).
- Uji suara 5 kalimat / 3 peran: `backend/public/demo/v62-voice-audition/` (`voice_audition.wav`, 5 WAV baris,
  `report.json`); status penilaian dengar: **menunggu tinjauan dengar manusia**.

## Batasan yang jujur

- Sinkronisasi mulut memakai **pendekatan amplitudo RMS** (envelope), bukan viseme/fonem.
- Kontak properti (tetes, tas, peluit, serah terima) dihitung dari jadwal aksi; tetap perlu tinjauan visual.
- `LOLOS_TEKNIS` hanya berarti profil angka terpenuhi; tidak membuktikan jumlah penutur, kelengkapan kata,
  kualitas akting, atau kelayakan tayang.
- Uji C memakai kamera tetap dan latar halaman sederhana (edukasi visual), bukan simulasi fisika bayangan.
- Uji B: kaus kaki belang Raka belum dimodelkan sebagai tekstur terpisah; pembuka memakai properti sepasang sepatu.
- LLM lokal (`qwen3:1.7b`) tetap hanya untuk ide bebas; pola deterministik dipakai untuk cerita yang didukung.
