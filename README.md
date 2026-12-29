# KRIUKARTA Auto Studio

Generator video stickman 2D otomatis untuk serial **KRIUKARTA** — *"Kotanya kecil, dramanya nggak selesai-selesai."*  
Pengguna cukup mengisi **Judul** dan **Narasi Cerita**, lalu menekan **Buat Video**. Sistem menjalankan validasi naskah, perencanaan shot dengan **Qwen lokal (Ollama)**, casting suara, sintesis TTS, penyusunan waktu/takarir, render animasi cutout 2D, mixing audio, encoding MP4 9:16, hingga QC dan unduhan artefak — di latar belakang lewat antrean Redis + worker Supervisor.

> Implementasi P0–P5 selesai dan telah diuji aktual (lihat [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md)).  
> **Konsep baru serial KRIUKARTA** (Season 1 “Jasa Kilat Jebri”, 30 episode, Short 9:16 & Full 16:9) telah disimpan di [`PRD_NEW_KONSEP.md`](PRD_NEW_KONSEP.md) — status konsep, belum diimplementasikan penuh.  
> Tidak ada kredit ElevenLabs yang dipakai selama pengujian. Mode suara default instalasi adalah **fallback TTS lokal (Piper)** tanpa kredit; jalur ElevenLabs multi-key siap diaktifkan admin setelah key & kebijakan biaya tersedia.

## Fitur utama

- **Dua kolom harian**: Judul (1–100 karakter) + Narasi Cerita (1–6.000 karakter), auto-save draf di peramban, perkiraan durasi & kredit pasif, satu tombol **Buat Video**.
- **Revisi immutable & idempotensi**: kirim ulang dengan `Idempotency-Key` mengembalikan proyek/revisi yang sama; revisi baru tidak mengubah revisi lama; cache TTS dipakai ulang per segmen.
- **PostgreSQL native UUIDv7** untuk seluruh entitas domain, tenancy `teams/users/team_members`, scope kepemilikan proyek/artefak, dan soft delete proyek.
- **Redis** untuk antrean (`kk-heavy`, `kk-control`, `kk-tts`), lock render, heartbeat worker, dan cache.
- **Katalog aset KRIUKARTA v1.0** (6.979 file) diindeks idempoten: 25 warga, 5 satwa, 350 properti, 50 efek, 54 lokasi × 6 suasana, 40 gerak, 12 mulut, 190 WebP, 200 klip audio non-episode.
- **Qwen lokal** via Ollama (`qwen3:4b`) dengan validasi skema ketat, retry sekali dengan kode kesalahan, enrichment kontinuitas (cuaca, properti), dan status `waiting_planner` bila gagal — tidak pernah mengekspor demo diam-diam.
- **ElevenLabs multi API key**: vault AES-256-GCM dengan kunci terpisah dari DB, HMAC fingerprint, UI write-only, verifikasi baca-saja (GET saja), sinkronisasi pool/workspace, limit provider per key, batas internal lokal, ledger reservasi atomik (`reserved → sent → confirmed/rejected/ambiguous`), cache TTS per hash, penanganan 401/403/422/429/5xx/timeout ambigu tanpa retry POST berbayar.
- **Studio Suara**: 26 peran (25 warga + narator), ranking kandidat berbasis metadata (3 teratas), kunci suara berversi casting, sampel preview tanpa header rahasia, audisi berbayar digerbang ketat.
- **Renderer CPU** Node 22 + `@napi-rs/canvas` + rig resmi `10_Studio/rig.js` + FFmpeg: **1080×1920** (default produksi) / 720×1280, 24 fps, H.264 yuv420p, AAC stereo 48 kHz, faststart, lensa transparan diperbaiki, depth order, gerak berlapis, parallax kamera, efek, musik/ambience/SFX, loudnorm 2-pass −16 LUFS / −1,5 dBTP.
- **Perbaikan V2 (sutradara akting & properti):** posisi kaki di bidang lantai per lokasi (`LocationStaging`, halte tidak lagi di atas bangku) + bayangan; properti menempel di tangan via skeleton; generator aset ekstensi otomatis (payung tertutup/membuka/terbuka/berlubang/bocor/menutup + permen) dengan warna asli; properti persisten lintas shot; dua karakter berinteraksi (dialog, menunjuk, mendengar, reaksi `tail 0,8 dtk`); emosi & gerak sesuai konteks (tanpa mengantuk acak); narasi atribusi (“Nala bertanya”, “Bu Taktik tertawa”) dilipat menjadi aksi; fokus kamera otomatis ke lubang payung/reaksi; profil nada suara lokal per peran; QC visual (ground contact, prop attachment, konsistensi, emosi, subtitle) sebelum ekspor.
- **Takarir**: kartu maksimal 2 baris, SRT UTF-8, ASS burned-in DejaVu Sans, margin kiri 7% / kanan 15% / bawah 19%, versi bersih + versi bertakarir.
- **Artefak lengkap**: `video.mp4`, `video-bersih.mp4`, `sampul.jpg`, `takarir.srt/.ass`, `narasi.wav`, `campuran.wav`, `timeline.json`, `storyboard.jpg`, `shot-*.jpg`, `qc.json`, `laporan.md` — dilayani route terautentikasi dengan dukungan HTTP Range.
- **Panel admin**: Kunci ElevenLabs, Kuota/Ledger, Studio Suara, Katalog Aset, Operasi & Kesehatan (Qwen, FFmpeg, Node, Redis, PostgreSQL, katalog, storage, heartbeat worker, proyek tertahan, log tersensor).
- **UI responsif** Inertia + React + TypeScript + Tailwind + komponen gaya shadcn/ui + Lucide + Framer Motion, warna toska `#034E53`, kuning `#FFCB34`, gading `#FFF9EB`, garis `#211C2C`.

## Dokumen utama

- [`PRD_NEW_KONSEP.md`](PRD_NEW_KONSEP.md) — konsep baru serial KRIUKARTA (Season 1 30 episode, Episode 01, dual format, rencana V3, kelayakan).
- [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md) — bukti pengujian aktual.
- [`docs/INSTALL.md`](docs/INSTALL.md), [`docs/PRODUCTION_CHECKLIST.md`](docs/PRODUCTION_CHECKLIST.md), [`docs/ROLLBACK.md`](docs/ROLLBACK.md), [`docs/API.md`](docs/API.md).

## Akses aplikasi

- URL: `http://103.93.162.108:8000`
- Login owner: `owner@studio.local` — kata sandi mengikuti `KRIUKARTA_OWNER_PASSWORD` di `.env` lokal (tidak disimpan di repo; lihat `.env.example`).
- Halaman harian: `/studio/kriukarta`
- Panel admin: `/studio/kriukarta/admin/{keys,usage,voices,assets,health}`

## Struktur repo

```
ai-video-studio/
├── README.md
├── docs/                       # laporan uji, instalasi, checklist produksi, rollback, catatan agen
│   ├── AGENT_NOTES.md
│   ├── API.md
│   ├── INSTALL.md
│   ├── PRODUCTION_CHECKLIST.md
│   ├── ROLLBACK.md
│   ├── TEST_REPORT.md
│   └── browser/                # bukti uji peramban (Playwright) + screenshot
├── assets/README.md            # menunjuk aset master di /var/www/html/KRIUKARTA (tidak diduplikasi)
└── backend/                    # Laravel 13 + Inertia React TS
    ├── app/
    │   ├── Actions/Kriukarta/  # StartEpisode, Resume, Cancel, Revise
    │   ├── Console/Commands/   # kriukarta:doctor/assets/sync-keys/sync-voices/check-casting/test/reconcile/verify
    │   ├── Http/Controllers/   # Studio + Admin
    │   ├── Jobs/               # PlanRevisionJob, SynthesizeRevisionJob, RenderRevisionJob
    │   ├── Models/             # Kk* + Team/User
    │   └── Services/Kriukarta/ # engine inti + ActingDirector, ExtensionDesigner, LocationStaging
    ├── config/kriukarta.php
    ├── database/migrations/    # UUIDv7, kk_* tables, teams/team_members
    ├── deploy/supervisor/      # template worker kriukarta-heavy & kriukarta-control
    ├── resources/js/           # app.tsx, layouts, components/ui, pages (Auth, Kriukarta, Admin)
    ├── resources/kriukarta/    # peran.json, prompt sutradara, contoh, fixture
    ├── routes/web.php
    ├── tests/                  # 45 tes PHPUnit (Unit/Feature) + helper
    ├── worker/                 # render.cjs (Node + @napi-rs/canvas), catalog-info.cjs, package.json
    └── .env.example
```

Aset dan referensi asli tetap di tempatnya:

- `/var/www/html/KRIUKARTA/` — aset master v1.0 (6.979 file)
- `/var/www/html/KRIUKARTA 2/` — salinan identik (hash manifest & rig sama), tidak dimodifikasi
- `/var/www/html/auto/` — prototipe referensi Node (dipertahankan; 14 tes komponen lulus)
- `/var/www/html/MASTER_PROMPT_KRIUKARTA_OPENCODE_DEEPSEEK_ELEVENLABS.md` dan `MULAI.md`

## Konfigurasi lingkungan (`backend/.env`)

Variabel penting (lihat `.env.example` lengkap):

| Variabel | Nilai saat ini | Keterangan |
|---|---|---|
| `DB_*` | PostgreSQL `kriukarta_studio` user `studio` | waktu UTC (`DB_TIMEZONE=UTC`), sesi tampil Asia/Jakarta |
| `REDIS_DB` / `REDIS_CACHE_DB` | `2` / `3` | terpisah dari aplikasi lain di server |
| `QUEUE_CONNECTION` | `kk-heavy` | koneksi `kk-heavy`, `kk-control`, `kk-tts` di `config/queue.php` |
| `KRIUKARTA_ASSET_ROOT` | `/var/www/html/KRIUKARTA` | root katalog aset |
| `KRIUKARTA_PRIVATE_ROOT` | `storage/app/private/kriukarta` | artefak & cache privat |
| `KRIUKARTA_PLANNER` | `ollama` | `fixture` hanya untuk tes lokal |
| `KRIUKARTA_OLLAMA_MODEL` | `qwen3:4b` | `NUM_THREAD=8`, `NUM_CTX=4096`, `NUM_PREDICT=900`, `TIMEOUT=300` |
| `KRIUKARTA_TTS_DRIVER` | `elevenlabs` | jalur produksi |
| `KRIUKARTA_TTS_LIVE` | `false` | **kunci pengaman biaya**; harus `true` + aktivasi admin untuk live |
| `KRIUKARTA_LOCAL_TTS_FALLBACK` | `true` | TTS lokal Piper (Omar/Nina) tanpa kredit, berlabel mode uji |
| `KRIUKARTA_VAULT_KEY` | 32 byte base64 acak | kunci enkripsi vault, **jangan** di-commit |
| `KRIUKARTA_EPISODE_CREDIT_CEILING` | `0` | harus > 0 untuk mengizinkan live |
| `KRIUKARTA_RATE_CEILING` | `1` | batas atas laju kredit/karakter |
| `KRIUKARTA_COST_MARGIN` | `0.10` | cadangan estimasi 10% |
| `KRIUKARTA_OWNER_EMAIL` / `PASSWORD` | owner | dipakai seeder |

## Menjalankan di server ini

Service yang berjalan:

- Nginx (`/etc/nginx/sites-enabled`) → root `/var/www/html/ai-video-studio/backend/public`, PHP-FPM 8.4.
- Supervisor:
  - `kriukarta-heavy`: `php artisan queue:work kk-heavy --queue=kk-heavy --timeout=1800`
  - `kriukarta-control`: `php artisan queue:work kk-control --queue=kk-control,kk-tts --timeout=600`
- Cron `/etc/cron.d/kriukarta`: `php artisan schedule:run` tiap menit (reconcile harian + sync-voices read-only tiap 15 menit).
- Ollama (`qwen3:4b`), PostgreSQL 16, Redis.

Perintah operasional:

```bash
cd /var/www/html/ai-video-studio/backend
php artisan kriukarta:doctor
php artisan kriukarta:assets --check
php artisan kriukarta:assets --import
php artisan kriukarta:sync-keys --read-only
php artisan kriukarta:sync-voices --read-only
php artisan kriukarta:check-casting
php artisan kriukarta:test --fixture
php artisan kriukarta:reconcile --dry-run
php artisan kriukarta:verify <revision-uuid>
sudo supervisorctl status
```

## Pengujian

```bash
cd /var/www/html/ai-video-studio/backend
php artisan test                     # 45 tes, 596 assertions (PostgreSQL kriukarta_test)
npx tsc --noEmit                     # TypeScript frontend
npm run build                        # Vite build
php artisan kriukarta:test --fixture # fixture Jasa Antre 40 dtk (tanpa kredit)
php artisan kriukarta:verify <uuid>  # verifikasi checksum + QC
```

Hasil aktual lengkap ada di [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md).

## Alur produksi & aktivasi ElevenLabs

Instalasi saat ini memakai **suara lokal (mode uji)** dan Qwen lokal. Untuk mengaktifkan suara ElevenLabs produksi (memakai kredit):

1. Tambahkan API key di **Kunci ElevenLabs** (satu per satu, write-only). Sistem hanya melakukan GET baca-saja (`/v1/user`, `/v1/user/subscription`, `/v1/models`, opsional `/v1/service-accounts/{sid}/api-keys`) — tanpa sintesis.
2. Atur plafon lokal per key (wajib bila limit provider tidak terbaca), prioritas, dan Safety floor pool.
3. Buka **Studio Suara** → **Sinkron Suara (baca-saja)** → tinjau 3 kandidat → **Kunci Suara** (minimal narator; peran lain fallback ke narator yang disetujui).
4. Isi `KRIUKARTA_TTS_LIVE=true` dan `KRIUKARTA_EPISODE_CREDIT_CEILING=<plafon>` di `.env` hanya setelah kebijakan biaya & izin kredit jelas.
5. Di **Operasi** aktifkan toggle **Produksi ElevenLabs (live)**. Episode berikutnya akan memakai ElevenLabs; setiap segmen membuat reservasi atomik sebelum POST dan menandai `ambiguous` bila respons tidak pasti.

Lihat [`docs/PRODUCTION_CHECKLIST.md`](docs/PRODUCTION_CHECKLIST.md) untuk daftar periksa lengkap.

## Keamanan & batasan yang diketahui

- Rahasia hanya disimpan terenkripsi di DB (`kk_keys.ciphertext`, AES-256-GCM, AAD = key id); UI/API hanya menampilkan 4 karakter terakhir. Log dan audit disaring.
- ElevenLabs asli **belum diuji** dalam sesi ini (tidak ada key/kredit yang diberikan). Semua jalur ElevenLabs diuji dengan respons HTTP simulasi (`Http::fake`).
- Audisi berbayar sengaja masih ditahan di balik izin live + konfirmasi biaya; eksekusi audisi live tidak dijalankan tanpa pengawasan admin.
- Node yang tersedia di host adalah **v22.24.0** (bukan Node 24 seperti rekomendasi kit); `@napi-rs/canvas 0.1.100` berjalan normal dan seluruh render diuji dengan Node 22.
- Qwen `qwen3:4b` pada CPU host ini memerlukan sekitar 100–120 detik untuk 6 segmen (prompt ~1.025 token, output ~639 token). Ini tercatat sebagai beban wajar, bukan kegagalan.
- Kualitas arahan kreatif Qwen bervariasi (mis. ekspresi "mengantuk" untuk adegan tanya); aturan server menormalkan cuaca & properti kunci (hujan, payung kecil, permen). Admin/pengguna dapat membuat revisi teks; editor shot per-field belum disediakan.
- Publikasi media sosial otomatis berada di luar lingkup.

## Repositori Git

- Remote: `https://github.com/brehehe/ai-video-studio.git`
- `main` = arsip baseline lama (tag `pre-rebuild-2026-12-29`).
- Branch `kriukarta-auto-studio` = implementasi baru Kriukarta Auto Studio (commit `fa82154`).
