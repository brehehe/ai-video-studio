# Laporan Pengujian Aktual — 29 Desember 2026

Host: VPS Linux 8 vCPU / RAM 8 GiB / disk 96 GiB (CPU-only, tanpa GPU).  
Layanan: Nginx + PHP-FPM 8.4, PostgreSQL 16, Redis, Ollama 0.40.26 (`qwen3:4b`), Node 22.24.0 + `@napi-rs/canvas 0.1.100`, FFmpeg 6.1.1, Piper lokal (`omar`/`nina`), Supervisor (`kriukarta-heavy`, `kriukarta-control`).

## Ringkasan status berdasarkan jenis pengujian

| Kategori | Status | Bukti / penghambat |
|---|---|---|
| **Dengan file aset lokal asli** | **LULUS** | Katalog 6.979 file lolos audit (hash, ukuran, 25 warga, 5 satwa, 350 properti, 50 efek, 54×6 latar, 40 gerak, 12 mulut, 190 WebP, 200 klip); fixture Jasa Antre 40 dtk; render lokal 2 segmen; E2E UI/worker dengan TTS lokal Piper |
| **Dengan respons ElevenLabs simulasi** | **LULUS** | `Http::fake`: GET inspect, service-account key meter, paginasi suara, casting, TTS `with-timestamps`, cache, reservasi, ambiguous/500, rejected 422, 401, 429, rotasi/disable, audit tanpa rahasia |
| **Dengan Qwen lokal nyata dimuat** | **LULUS** | Probe langsung `qwen3:4b`: 6 segmen → 6 shot valid dalam ~115 dtk (prompt 1.025 token, output 639 token); E2E lewat worker Redis selesai `ready` |
| **Dengan akun ElevenLabs nyata + biaya** | **BELUM DIUJI** | Tidak ada API key/kredit yang diberikan; `KRIUKARTA_TTS_LIVE=false`; tidak ada kredit yang dipakai. Prosedur uji live ada di `PRODUCTION_CHECKLIST.md` |
| **Laravel + PostgreSQL + Redis + worker + browser di target** | **LULUS** | PHPUnit pada `kriukarta_test`; produksi `kriukarta_studio`; Redis DB 2/3; Supervisor heartbeat aktif; Playwright Chromium desktop & 390 px |

## 1. PHPUnit

```bash
cd /var/www/html/ai-video-studio/backend
php artisan test
```

**Hasil:** `40 passed, 480 assertions, 34.5 s` (PostgreSQL `kriukarta_test`, queue sync).

Cakupan utama:

- `AssetCatalogTest` — audit + impor idempoten 6.979 aset / 30 karakter.
- `ScriptProcessingTest` — validasi dua kolom, segmentasi offset-preserving, atribusi kutipan, ejaan Rp/Pak RT/angka, pemisahan Kasbon kucing vs utang.
- `PlannerTest` — schema/prompt ringkas, enrichment cuaca+properti, retry sekali dengan kode error, kegagalan setelah dua percobaan, outage HTTP, fixture tanpa jaringan.
- `AdminKeysAndBudgetTest` — vault AES-256-GCM, key tersensor, duplikat/invalid, rotasi, disable, 401 menonaktifkan, sinkron suara + casting 3 kandidat + penguncian berversi, ledger saldo pool tunggal, batas nol/null, stale snapshot, ambiguous hold.
- `TtsSynthesisTest` — TTS lokal Piper nyata, live-off tidak memanggil API, sukses reservasi+konfirmasi, cache hit tanpa POST kedua, ambiguous tidak diulang, rejected melepas hold, 401, 429 + cooldown.
- `TimelineSubtitleTest` — kartu 2 baris, SRT monoton, timeline 24 fps, interval shot kontigu, posisi aktor, properti, musik/sfx, mood.
- `ApiFlowTest` — 202 + idempotensi, 422 input, cancel/resume/revise immutable, progress sebelum casting (voice kosong), privasi lintas tim/artefak, Range 206, blokir tanpa login, batas panjang/kontrol.
- `LocalPipelineTest` — dari POST cerita → Plan → Synth (Piper lokal) → Render Node/FFmpeg → `ready`, 0 reservasi kredit, MP4 H.264/AAC 720×1280 48 kHz, QC lolos, artefak lengkap, `kriukarta:verify` exit 0.
- `HealthAndRecoveryTest` — command assets/doctor, halaman admin & otorisasi, toggle live terkunci env, toggle fallback lokal, capacity gate `CAPACITY_LOW`, lock render `RENDER_SLOT_BUSY`, timeline hilang, reconcile dry-run mempertahankan ambiguous, daftar proyek tertahan.

## 2. Command nyata

| Command | Hasil |
|---|---|
| `php artisan kriukarta:assets --check` | LOLOS 18 pemeriksaan; 6.979 file, 0 hilang, ukuran 0 selisih |
| `php artisan kriukarta:assets --import` | 6.979 aset + 30 karakter; impor kedua tidak menduplikasi |
| `php artisan kriukarta:doctor` | Semua 9 komponen OK termasuk heartbeat worker (`kk-control`/`kk-heavy`), antrean 0, failed jobs 0 |
| `php artisan kriukarta:test --fixture` | 40 dtk / 960 frame / 720×1280 / 24 fps; QC lolos; loudness **-15,97 LUFS**; total **37,2 dtk** (renderer 36,8 dtk) |
| `php artisan kriukarta:verify 01a2c03f-6938-7bef-810a-60f3728e0730` | Semua checksum artefak OK; QC LOLOS |
| `php artisan kriukarta:check-casting` | Cast v1, 0 suara; narator belum terkunci (sesuai mode lokal) |
| `php artisan schedule:list` | reconcile harian 02:30; sync-voices baca-saja tiap 15 menit |

Fixture QC: [`docs/evidence/fixture-jasa-antre-qc.json`](evidence/fixture-jasa-antre-qc.json).

## 3. E2E nyata lewat Redis + Supervisor + Qwen live + Piper lokal

Cerita: **Payung Hemat Bu Taktik** (6 segmen).

- Proyek: `01a2c03f-691d-7ca3-a927-0cea403d6e99`
- Revisi: `01a2c03f-6938-7bef-810a-60f3728e0730`
- Submit `POST /studio/kriukarta/episodes` (header `Idempotency-Key`, sesi login owner) → **202** → `queued`
- Worker `kriukarta-heavy` menjalankan Qwen live ~100–115 dtk → `planning` → `casting` → `synthesizing` (6 segmen TTS lokal Piper via `kk-tts`) → `animating` → `encoding` → `verifying` → **`ready`**.
- Waktu total dari submit hingga `ready`: **±134 dtk**.
- Output: **6 shot, 293 frame, 12,208 detik, 7 kartu takarir**.
- Kredit terpakai: **0** (mode `local`, tidak ada reservasi/POST ElevenLabs).
- Adegan: hujan di halte (cuaca dipaksa `hujan` dari naskah), Bu Taktik dengan payung kecil, Nala bertanya, Bu Taktik menjawab — semua aktor/dialog sesuai segmen.
- Artefak terdaftar & checksum OK: `video.mp4` (2.586.598 B), `video-bersih.mp4` (2.269.153 B), `sampul.jpg`, `storyboard.jpg`, `takarir.srt`, `takarir.ass`, `narasi.wav`, `campuran.wav`, `timeline.json`, `qc.json`, `laporan.md`, 6 `shot-*.jpg`.

Bukti: [`docs/evidence/live-e2e-qc.json`](evidence/live-e2e-qc.json), [`live-e2e-laporan.md`](evidence/live-e2e-laporan.md), [`live-e2e-takarir.srt`](evidence/live-e2e-takarir.srt), [`live-e2e-timeline.json`](evidence/live-e2e-timeline.json), [`live-e2e-sampul.jpg`](evidence/live-e2e-sampul.jpg), [`live-e2e-storyboard.jpg`](evidence/live-e2e-storyboard.jpg).

### Benchmark CPU

| Proses | Beban | Waktu | Catatan |
|---|---|---|---|
| Qwen `qwen3:4b` rencana 6 segmen | 8 thread, ctx 4096, prompt 1.025 tok, output 639 tok | ~115 dtk | tanpa GPU, `keep_alive=0` |
| TTS lokal Piper 6 segmen | 2 model ONNX (omar/nina) | ~15 dtk | ±2,5 dtk/segmen |
| Render + encode + QC 12,2 dtk (293 frame) | 2 thread encoder, CRF 19 | ~15 dtk | 720×1280 24 fps |
| Fixture 40 dtk (960 frame) | 2 thread encoder | 36,8 dtk renderer | ±0,038 dtk/frame |
| RAM tersedia saat uji | host 8 GiB | ±5,7 GiB | ambang minimal 1024 MB |
| Disk tersedia | 96 GiB | ±46 GiB | ambang minimal 2048 MB |

## 4. Uji peramban (Playwright Chromium headless)

Skrip: `/tmp/opencode/pw/test_ui.mjs` (alat uji; bukan bagian runtime).  
Laporan: [`docs/browser/browser-test-report.json`](browser/browser-test-report.json) — **24/24 cek lulus, 0 error JavaScript**.

- Login → halaman Buat Video; dua kolom wajib; tombol contoh mengisi Judul+Narasi; auto-save localStorage; perkiraan durasi tampil.
- Halaman Episode proyek live: judul, pemutar `<video>` dimuat dengan metadata 720×1280, ≥8 tautan unduhan, tab Suara memutar audio segmen, tab Biaya, papan shot.
- Halaman Proyek memuat judul episode.
- 5 halaman admin termuat (Kunci, Kuota, Suara, Aset, Operasi); laporan kesehatan menampilkan komponen.
- Viewport ponsel 390×844: halaman Buat Video, Episode, Kunci, Studio Suara **tanpa overflow horizontal**.
- Screenshot: [`01-create-desktop.png`](browser/01-create-desktop.png), [`02-episode-desktop.png`](browser/02-episode-desktop.png), [`03-health-desktop.png`](browser/03-health-desktop.png), [`04-create-mobile.png`](browser/04-create-mobile.png).

## 5. Prototipe referensi `auto/`

- `npm ci --ignore-scripts` dengan Node 22.24.0 → 2 paket.
- `npm test` → **14/14 lulus** (komponen ElevenLabs mock, vault, kuota, antrean, dll.).
- Prototipe tidak dijalankan sebagai server produksi; hanya referensi terisolasi.

## 6. Yang belum diuji / batasan

- **Sintesis ElevenLabs nyata** (termasuk audisi berbayar, rekonsiliasi analytics workspace, rate limit asli): tidak dijalankan karena tidak ada key/kredit dan tidak ada izin biaya. Semua jalur diuji dengan respons HTTP tiruan.
- **Node 24**: host menyediakan Node 22.24.0; seluruh build/render diuji pada Node 22.
- **Kualitas kreatif Qwen**: masih ada ekspresi kurang tepat (mis. `mengantuk` pada kalimat tanya) meskipun skema, cuaca, dan properti kunci benar. Perlu penyempurnaan prompt atau editor shot lanjutan.
- **Pengujian perangkat fisik/ponsel nyata**: dilakukan via emulasi viewport Playwright, bukan perangkat fisik.
- **Publikasi media sosial**: di luar lingkup.
- **Rotasi `KRIUKARTA_VAULT_KEY`**: belum ada command re-enkripsi massal; key harus dipertahankan dari cadangan.

## 7. Pembaruan V2 — Akting, Properti Menempel & 1080×1920

- **PHPUnit:** 45 tes / 596 assertions lulus (termasuk `V2ActingAndAssetsTest`, `LocalPipelineTest` pada 1080×1920 dengan QC visual, `ScriptProcessingTest` untuk pelipatan narasi atribusi).
- **Probe render 1080×1920 (4 shot, 9,833 dtk, 236 frame):** proyek `01a2c07c-a7e8-7c7a-a781-a73f6a1859bb`, revisi `01a2c07c-a7ee-7a76-9570-78e2bc59fb2f`, status `ready`, QC LOLOS termasuk `visual_ground_contact`, `visual_prop_attachment` (0 px), `visual_prop_consistency`, `visual_emotion_context`, `subtitle_qc`.
- **Perbaikan visual:** kaki di trotoar halte (tidak di atas bangku), payung menempel di tangan dan tampil di atas tokoh, keluarga payung otomatis (closed/opening/open/open_hole/leaking/closing) dengan lubang terlihat & tetesan air, dua tokoh berinteraksi (Nala menunjuk, Bu Taktik mendengar/tertawa), narasi “Nala bertanya/Bu Taktik tertawa” menjadi aksi, tail reaction 0,8 dtk, nada suara lokal per peran.
- **Bukti:** [`v2-1080-qc.json`](evidence/v2-1080-qc.json), [`v2-1080-storyboard.jpg`](evidence/v2-1080-storyboard.jpg), [`v2-1080-sampul.jpg`](evidence/v2-1080-sampul.jpg), [`v2-1080-takarir.srt`](evidence/v2-1080-takarir.srt).
- **Konsep baru:** disimpan terpisah di [`PRD_NEW_KONSEP.md`](../PRD_NEW_KONSEP.md) — belum diimplementasikan penuh (menunggu persetujuan).
