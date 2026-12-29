# Catatan Pengembangan — P0 s.d. P5

Tanggal: 29 Desember 2026  
Lokasi kerja: `/var/www/html/ai-video-studio` (Laravel 13 + Inertia React TS + PostgreSQL + Redis + Ollama + FFmpeg; aset master tetap di `/var/www/html/KRIUKARTA`, salinan identik di `/var/www/html/KRIUKARTA 2`).

## Peta tahap

| Tahap | Status | Bukti utama |
|---|---|---|
| **P0** audit, import, doctor, fixture | SELESAI | `kriukarta:assets --check` LOLOS; `kriukarta:doctor` LOLOS; `kriukarta:test --fixture` 40 dtk/960 frame/38,5 dtk QC lolos; prototipe `auto` 14 tes lulus |
| **P1** migrasi, policy, vault, multi-key, ledger | SELESAI | 29 tabel; 10 tes admin/vault/ledger lulus; tidak ada rahasia di respons/audit; reservasi atomik & state machine |
| **P2** form dua kolom, revisi, segmen, alias, Qwen | SELESAI | 5 tes pemrosesan naskah, 5 tes planner (mock + retry + outage), live Qwen `qwen3:4b` menghasilkan 6 shot valid untuk cerita B |
| **P3** TTS cache/mock, lokal, alignment, audio | SELESAI (live ElevenLabs TIDAK dijalankan) | 7 tes TTS; sukses/reservasi/cache/ambiguous/rejected/401/429; TTS lokal Piper nyata; jalur live berbayar digerbang |
| **P4** compositor, props/efek/kamera, audio, takarir, MP4, QC, UI | SELESAI | Pipeline lokal 2 segmen → MP4 siap (tes PHPUnit); E2E nyata via Redis worker: 6 shot, 293 frame, 12,208 dtk, artefak lengkap; browser Playwright 24 cek lulus |
| **P5** recover, timeout, lock, browser, benchmark, docs | SELESAI | Tes `waiting_capacity`, lock render, resume/cancel/revise idempoten, privacy/Range, log tersensor, Playwright 390px & desktop, dokumentasi ini |

## Berkas perubahan utama

- `backend/config/kriukarta.php`, `backend/config/queue.php`, `backend/config/database.php` (timezone UTC), `backend/.env.example`
- `backend/database/migrations/0001_01_01_000000_create_users_table.php` (UUID), `2026_12_29_000001_create_kriukarta_tables.php` (29 tabel)
- Model `backend/app/Models/Kk*.php`, `Team`, `TeamMember`, `User`, trait `HasUuid7`
- Layanan `backend/app/Services/Kriukarta/*` (29 file)
- Action & job: `backend/app/Actions/Kriukarta/*`; `backend/app/Jobs/{Plan,Synthesize,Render}RevisionJob.php`
- Controller: `backend/app/Http/Controllers/{Auth,Studio,Admin}/*`; middleware `HandleInertiaRequests`
- Command: `backend/app/Console/Commands/Kriukarta*Command.php`
- Renderer: `backend/worker/render.cjs`, `catalog-info.cjs`, `package.json`
- Frontend: `backend/resources/js/**` (9 halaman, layout, komponen UI, util), `resources/css/app.css`
- Tes: `backend/tests/Feature/*` + `tests/Concerns/KriukartaTestHelpers.php`
- Deploy: `backend/deploy/supervisor/*`; `/etc/supervisor/conf.d/kriukarta-{heavy,control}.conf`; `/etc/cron.d/kriukarta`
- Bukti: `docs/browser/*.png`, `docs/browser/browser-test-report.json`
- Dokumen: `README.md`, `docs/{INSTALL,API,PRODUCTION_CHECKLIST,ROLLBACK,TEST_REPORT}.md`, `assets/README.md`

## Keputusan implementasi penting

1. **Fresh project** di `/var/www/html/ai-video-studio` agar Nginx yang ada (root `backend/public`) langsung melayani port 8000 tanpa mengubah konfigurasi server.
2. **Aset tidak disalin/diduplikasi ke repo**; `KRIUKARTA_ASSET_ROOT=/var/www/html/KRIUKARTA`; `KRIUKARTA 2` dan `auto` dipertahankan apa adanya.
3. **DB timezone UTC** ditambahkan di `config/database.php` (`'timezone' => 'UTC'`) karena sesi PostgreSQL host memakai `Asia/Jakarta`; tanpa ini timestamp tersimpan bergeser 7 jam dan snapshot dianggap basi.
4. **Qwen prompt dipadatkan**: schema dikirim sekali lewat `format`, daftar aktor dipadatkan, tanpa duplikasi format di pesan user, `/no_think`, 8 thread, ctx 4096, predict 900. Waktu turun dari timeout (>240 dtk) menjadi ~115 dtk untuk 6 segmen.
5. **Enrichment deterministik** setelah validasi Qwen: cuaca dari kata pertama naskah (hujan/malam/pagi/...), properti kunci (payung kecil, permen → `ext/permen`, kerupuk, beras, kopi, gula, tas, uang).
6. **Mode suara ganda**: `.env` produksi `KRIUKARTA_LOCAL_TTS_FALLBACK=true`, `KRIUKARTA_TTS_LIVE=false`; suara lokal Piper Omar/Nina berlabel "mode uji" tanpa kredit. Jalur ElevenLabs hanya aktif bila env live true + toggle admin + plafon > 0 + casting lengkap.
7. **Audisi berbayar** tidak dieksekusi; endpoint mengembalikan 422 dengan alasan jelas sampai mekanisme pengawasan biaya diaktifkan.
8. **Idempotensi TTS**: operation id `hash(team, revision, segment, cacheKey)`; reservasi berstatus ambigu/sent/confirmed tanpa cache tidak pernah memicu POST ulang.

## Hasil pengujian aktual

- PHPUnit: **40 tes / 480 assertions / ±34 detik** di PostgreSQL `kriukarta_test` (lihat `docs/TEST_REPORT.md` setelah run final).
- Fixture Jasa Antre: 40 dtk, 960 frame, 720×1280, QC lolos, loudness -15,97 LUFS, 37,2 dtk total (renderer 36,8 dtk).
- Live Qwen + worker Redis E2E: proyek `01a2c03f-691d-7ca3-a927-0cea403d6e99`, revisi `01a2c03f-6938-7bef-810a-60f3728e0730`, 6 shot, 293 frame, 12,208 dtk, status `ready`, 0 kredit, 12 artefak + 6 still shot.
- Playwright Chromium: 24/24 cek lulus, 0 error JS, viewport 1280×900 & 390×844 tanpa overflow horizontal.
- ElevenLabs nyata: **belum diuji** — tidak ada key/kredit; seluruh jalur diuji dengan `Http::fake`.

## Hambatan / langkah berikut

- Uji live ElevenLabs dengan key dan izin kredit nyata: ikuti `docs/PRODUCTION_CHECKLIST.md`; jangan pakai kredit tanpa izin.
- Bila perlu kualitas arahan lebih tinggi: naikkan `num_thread`/model atau tambah editor shot per-field; saat ini revisi dilakukan lewat teks cerita.
- Node 24 belum terpasang di host (tersedia 22.24.0); semua render lulus di Node 22.
- Audit prostproduksi: rotasi `KRIUKARTA_VAULT_KEY` harus melalui prosedur re-enkripsi (belum ada command khusus); jangan mengganti nilainya langsung.


## Pembaruan V2 (lanjutan)

- Menambahkan `ExtensionDesigner` + `worker/extensions.cjs`: aset ekstensi prosedural otomatis (payung 6 kondisi termasuk berlubang/bocor; permen) dengan palet asli; tercatat di `kk_extensions` dan UI Aset.
- Menambahkan `ActingDirector`, `LocationStaging`, `action_hint` pada segmentasi: narasi atribusi dilipat menjadi aksi; dua tokoh berinteraksi; properti persisten & menempel di tangan via skeleton; kamera fokus otomatis; emosi/gerak berbasis konteks; tail reaction 0,8 dtk; QC visual di renderer; dukungan 1080×1920; pitch/speed voice lokal per peran.
- Bukti render 1080×1920: proyek `01a2c07c-a7e8-7c7a-a781-a73f6a1859bb` (236 frame, 9,833 dtk, QC lolos); 45 tes PHPUnit lulus.
- Konsep serial baru (Season 1 30 episode, dual format, episode 01) disimpan di `PRD_NEW_KONSEP.md`; belum ada implementasi fitur serial baru.
