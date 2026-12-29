# Pengujian Studio lokal untuk video pendek

27 Desember 2026, WIB

## Lingkup dan hasil

Dua cerita keluarga masing-masing berdurasi 30 detik. Keduanya dapat diunduh sebagai MP4 vertikal H.264 720 × 1280, 30 fps asli dengan audio AAC stereo 48 kHz. SRT tersedia terpisah. Angka LUFS dan true peak pada tabel berasal dari pemeriksa terpisah `studio62/cek.py` sesudah kompresi.

| Uji | Detik | Frame | Frame identik berurutan | LUFS | dBTP | Waktu uji | Status |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| KOK MASIH BERBUNYI? | 30 | 900 | 0 | -16.51 | -3.72 | 05:20.685 | LOLOS_TEKNIS |
| POHON DUIT AYAH | 30 | 900 | 0 | -16.79 | -3.95 | 04:29.122 | LOLOS_TEKNIS |
| KUAHNYA MANA?! | 15 | 450 | 0 | -16.85 | -3.97 | 02:23.023 | LOLOS_TEKNIS |
| SEPATUNYA MANA?! | 15 | 450 | 0 | -16.12 | -5.66 | 02:27.721 | LOLOS_TEKNIS |
| BAYANGAN BERPINDAH? | 20 | 600 | 0 | -16.95 | -3.81 | 02:44.278 | LOLOS_TEKNIS |
| Raka dan Sari Berebut Buku | 30 | 900 | 0 | -16.15 | -3.69 | 07:20.997 | LOLOS_TEKNIS |

Setiap baris berasal dari POST terautentikasi pada rute aplikasi di salinan uji privat. Aplikasi menggunakan SQLite dalam memori dan antrean sinkron untuk mengisolasi data uji. Model, suara, pembangunan adegan dan pengodean benar-benar dijalankan di VPS. Pengujian mencakup pengambilan ekspor dengan sesi pemilik. Waktu tiap uji mencakup permintaan dan verifikasi. Kinerja antrean dapat berubah mengikuti beban server. Setiap subdirektori memuat rencana, daftar panggilan dan pengulangan Qwen, manifest, laporan render, laporan audio, hasil pemeriksa dan subtitle.

## Perubahan dan pemeriksaan

- Planner lokal memakai Qwen3 1.7B pada CPU dan membatasi URL serta model melalui daftar izin. Proyek menyimpan seed dan keputusan per shot. Studio tidak beralih ke video contoh saat model gagal. Dua ide pendek yang disediakan pengguna memilih variasi dialog dalam koreografi khusus. Tiga regresi memiliki gerak dan waktu yang telah ditentukan. Cerita bebas memakai naskah dari model beserta batasan aset.
- Rig Ibu, Ayah, dapur, kebun, wajan, sutil, beras, pot, uang, dan tanaman ditambahkan. Perender animasi CPU C++ mengolah pose dari Blender. Sampul tambahan memakai Cycles CPU pada jalur baru. Kedua contoh awal dirender sebelum fitur sampul tambahan selesai. Animasi mata dan lintasan uang kemudian diperbaiki untuk pembuatan baru.
- Sebelumnya perenderan ulang dapat memulai naskah baru dan mengabaikan revisi. Rencana terkunci sekarang dimuat ulang. Cache suara dan frame dipisahkan per proyek. Pengujian mencakup hak akses, revisi, batal dan lanjut, idempotensi, WAV hilang, senyap dan terlalu panjang, model tidak tersedia, serta kegagalan JSON.
- Pengujian browser Chromium pada 390 dan 1280 piksel meliputi masuk, menampilkan contoh, unduhan penuh, permintaan byte parsial, isi ide, pembacaan durasi 45 detik dari prompt, perubahan ke 60 detik dan penerimaan proyek oleh antrean uji. Layout riwayat diperbaiki sesudah uji menemukan halaman bergeser ke samping. Uji unit memeriksa alokasi waktu keluarga 30, 45, 60 detik.
- Saat cerita bebas diuji, model mengusulkan properti tambahan yang tidak diminta. Pemeriksa sekarang membandingkan dengan katalog dan prompt. Nama pembicara pada awal dialog dibersihkan, dua alternatif diperiksa, dan kalimat kejutan yang singkat dapat dikunci. Periksa storyboard untuk menghindari alur yang berulang atau melenceng.
- Pengujian Redis terpisah membuktikan hanya satu pekerjaan yang memegang lock, penyegaran oleh pemilik berhasil dan pelepasan oleh pekerjaan lain tidak mengambil alih lock. Batas pengiriman ulang Redis sebelumnya 90 detik. Nilai bawaan baru 7800 detik.
- Versi uji buku lulus teknis, tetapi model menulis beberapa arahan gerak dan kalimat terpotong sebagai dialog. Filter kutipan, pengenalan arahan dan peringatan tinjauan kemudian ditambah. Perubahan ini dicakup tes unit. Video buku versi awal bukan contoh siap unggah.
- Uji langsung ke port lokal yang tidak melayani Ollama menghasilkan planner_unavailable. Tag yang belum diinstal menghasilkan model_missing.
- Paket uji ringan memuat 50 tes Python dan 16 tes PHP dengan 139 asersi. Uji render berat dipanggil terpisah. Vite berhasil dibangun dan halaman utama diperiksa di browser.

## Aktivasi dan lampiran

Aplikasi aktif di port 8000 sejak 27 Desember 2026 pukul 09.53 WIB. Worker Supervisor ai-video-studio-hd30 kembali berjalan. Pemeriksaan kesiapan oleh www-data berhasil. Enam proyek lama tetap siap. Pengujian HTTP melalui alamat lokal dan IP publik memeriksa konten JS dan CSS, pengalihan tamu ke halaman masuk dan penolakan akses JSON tanpa sesi. Pengujian render penuh memakai salinan aplikasi privat. Tidak ada proyek baru yang ditambahkan ke riwayat produksi oleh pengujian.

Lampiran Ayah-Menanam-Uang.mp4 yang terpisah milik pengguna berdurasi 15 detik dan lulus pemeriksaan 450 frame. Alurnya memakai bunga matahari dan semut. Versi Studio 30 detik menceritakan Ayah dan Sari dengan tunas cabai. Berkas rujukan dipertahankan.

Konfigurasi Kaggle yang berubah di server selama pengujian tetap dipertahankan. Jalur pembuatan baru V6.2 mengabaikan offload Kaggle. Audit Composer atas lock produksi melaporkan dua peringatan pada nesbot/carbon. Dependensi produksi tidak diubah.

## Batas pengujian

Hasil teknis menunjukkan berkas dapat diproses, dengan audio dan video yang sesuai. Belum ada penilaian dengar oleh manusia. Wajah, kontak objek, irama komedi, kejelasan setiap kata dan pemenggalan subtitle perlu ditinjau sebelum unggah. Sinkronisasi mulut menggunakan amplitudo. Rancangan visual dibatasi katalog karakter dan set. Antarmuka menyediakan unduhan untuk unggahan manual. Tidak ada unggahan ke media sosial atau pengubahan DNS dan TLS. Tidak dilakukan simulasi seluruh gangguan jaringan, pemutusan paksa di setiap frame atau pengujian unggahan platform.

---

## Riwayat rilis sebelumnya

# Studio V6.2 — Catatan Kemajuan

Tanggal: 2026-12-27 · Lingkup: video pendek 15–30 dtk, CPU-only, 9:16, 30 fps asli · Tanpa mengubah data proyek/video lama.

## 1. Baseline (V6.1 / v61.3)
- Engine: `backend/tools/v61/` (Python + Blender 4.3 + raster C++ + FFmpeg; Supertonic 3 / Piper / eSpeak).
- Temuan: fps 24 hard-code di `common.py`/`build_scene.py`/`mix.py`/`voice.py`/`validate.py`; `mix.py` belum mengukur
  LUFS/true-peak pasca-encode; callout default aktif di template; tak ada QA jeda digital; `mangkok` berkuah;
  lapangan/halaman belum berumput; close-up tokoh terlalu jauh (33% tinggi); properti yang dipegang menutupi mulut;
  draf V6.2 (judul hook, subtitle per frasa, loudnorm 2 tahap, QA) belum ada.
- Status V6.1 dipertahankan: 3 proyek lama di DB, demo `public/demo/v61-*` tidak disentuh.

## 2. Perubahan yang dikerjakan
- Katalog & pementasan V6.2 (set `halaman`, aktor `dika`/`bang_udin`, properti baru, kamera `halaman`, gerak & SFX baru).
- `planner.py`: skema `6.2`/`studio62`, field kontrak, `template_kuah`, `template_sepatu`, `template_bayangan`,
  opsi fps 24/30, title_mode hook/none, callouts default false, durasi 20 dtk, callout terlarang dihapus.
- `common.py`: `frame_at()` (pembulatan setengah ke atas agar sama dengan PHP/JS), `adapt_plan()` adapter V6.1→V6.2.
- `build_scene.py`/`assets_world.py`: fps dari plan, close-up 49–66% tinggi, properti dipegang diturunkan,
  `halaman` + matahari/bayangan/tanah rumput, sepatu/tas/peluit, mangkok 3 bakso tanpa kuah.
- `voice.py`: metadata ucapan lengkap (text_display/spoken, emotion, wav_ref, hash, measured_ms), frasa 2–5 kata,
  highlight, envelope fps-aware.
- `mix.py`: stem terpisah + ducking −8,4 dB, subtitle auto-fit terukur (`font_metrics.py`), judul hook 2 baris,
  pra-limiter + loudnorm dua tahap, verifikasi FFprobe/ebur128/silencedetect, laporan `mix_report`, `render_report`,
  `provenance`, `qa_status`; subtitle & ass selalu tersedia.
- Laravel/UI: `config/animation.php`, `AnimationManager`, `StudioController`, `AnimationPipeline` (engine `v62.0`,
  ekspor laporan + stem, bundle lengkap), `Studio.jsx` (pilihan fps & judul).
- Paket: `studio62/` (master prompt, cek.py, tes_negatif.py, render_demo.py, film/*, video contoh),
  `.opencode/commands/{studio62,demo62,bakso62,cek62}.md`.
- Dokumentasi: `docs/v62/README.md`, `docs/README.md`, `backend/tools/v61/README.md`.

## 3. Hasil perintah
- Python: `/opt/studio-v6/voice-env/bin/python -m unittest discover -s backend/tools/v61/tests` → **39 tes OK**.
- PHP: `php artisan test --filter="AnimationV61Test|AnimationV62Test"` → **13 tes / 107 asersi lulus**.
- Frontend: `npm run build` → sukses (Vite 8).
- Paket: `(cd studio62 && python3 tes_negatif.py)` → 3 contoh negatif DITOLAK sesuai harapan.
- Paket: `python3 studio62/render_demo.py /tmp/opencode/pakrt_cepat.mp4 --cepat` → 450 frame, `cek.py` LOLOS_TEKNIS
  (LUFS -16.65, dBTP -1.78, 450 frame, 0 duplikat).
- Uji suara 5 kalimat / 3 peran: `backend/public/demo/v62-voice-audition/report.json` (Supertonic 3 M2/M3/M5,
  8,678 dtk, 5 WAV + `voice_audition.wav`); status dengar: **menunggu tinjauan dengar**.
- Worker Supervisor `ai-video-studio-hd30` di-restart setelah perubahan PHP; Redis queue `animation`.

## 4. Uji A/B/C lewat aplikasi (antrean asli, Redis `animation`, worker `ai-video-studio-hd30`)
- **Uji A — KUAHNYA MANA?!** project `01a2b511-3438-7e10-9a4e-4c5c16f5b304`, 15 dtk, 720×1280, **30 fps / 450 frame**,
  `qa_status` **LOLOS_TEKNIS**, LUFS -17.0 / dBTP -4.7 (cek.py: -17.14 / -4.70), 0 duplikat, 5 caption, 4 ucapan
  (Supertonic M2/M3/M5), tetes (`tetes` SFX) di **8101 ms = frame 243**, render total 209,4 dtk.
  Berkas: `backend/public/demo/v62/v62-uji-a-kuahnya-mana.mp4` (+ poster/srt/bundle/jpg) & `docs/v62/qa/uji-a-*`.
- **Uji B — SEPATUNYA MANA?!** project `01a2b511-3461-7702-ae37-7464df52748b`, 15 dtk, 720×1280, **30 fps / 450 frame**,
  `qa_status` **LOLOS_TEKNIS**, LUFS -16.2 / dBTP -4.0 (cek.py: -16.06 / -4.01), 0 duplikat, 4 caption, 3 ucapan
  (F1/M2/M5), ritsleting di **6921 ms = frame 208**, peluit 11752 ms, render total 205,8 dtk.
  Berkas: `backend/public/demo/v62/v62-uji-b-sepatunya-mana.mp4` (+ poster/srt/bundle/jpg) & `docs/v62/qa/uji-b-*`.
- **Uji C — BAYANGAN BERPINDAH?** project `01a2b511-3471-774f-a0b4-6691582cf81c`, 20 dtk, 720×1280, **30 fps / 600 frame**,
  `qa_status` **LOLOS_TEKNIS**, LUFS -17.0 / dBTP -4.1 (cek.py: -17.11 / -4.15), 0 duplikat, 13 caption, 5 ucapan
  satu narator (Supertonic M2), tanpa SFX/bel/gerobak/aksesori sekolah, render total 211,4 dtk.
  Berkas: `backend/public/demo/v62/v62-uji-c-bayangan-pohon.mp4` (+ poster/srt/bundle/jpg) & `docs/v62/qa/uji-c-*`.
- **Regresi 24 fps asli** (CLI, 540p, Uji A): 360 frame, `avg_frame_rate 24/1`, QA LOLOS_TEKNIS (LUFS -16.4, TP -4.5),
  tanpa duplikasi frame. Berkas uji di `/tmp/opencode/v62_24/` (bukan data proyek).

## 5. Sisa / langkah berikut
- Tinjauan dengar manusia atas `voice_audition.wav` dan ketiga MP4 (status jujur: belum didengarkan manusia).
- Tinjauan visual kontak tetes 8,10 dtk, ritsleting, dan kontak properti lain.
- Catatan batasan: lip-sync pendekatan amplitudo RMS; kaus kaki belang di Uji B belum tekstur terpisah;
  Uji C memakai kamera tetap demonstrasi sederhana (bukan fisika bayangan).
