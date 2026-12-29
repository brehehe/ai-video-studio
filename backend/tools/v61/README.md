# Engine V6.1 — Animasi 3D dari Satu Prompt (tools/v61)

Semua perintah dipanggil worker Laravel (`AnimationPipeline`) sebagai proses argumen tetap:
`/opt/studio-v6/voice-env/bin/python -B tools/v61/run.py <perintah> <work_dir> [opsi]`.

| Berkas | Fungsi |
|---|---|
| `catalog.json` | Aset visual, 15 efek suara dan 10 profil Supertonic 3 |
| `common.py`, `validate.py` | Pemuatan katalog, normalisasi alias, validasi shot & proyek (Bagian B4) |
| `planner.py` | Perencana cerita: pola deterministik (bel/penghapus/olahraga/buku/mangkok/umum) + LLM Ollama (B1/B2/B3), fallback otomatis |
| `assets_rig.py`, `assets_world.py` | Rig karakter 3D baru (gaya A4) + set/properti prosedural |
| `build_scene.py` | Skrip Blender (`-b --factory-startup`) : plan → panggung, animasi aktor/properti/kamera, `studio.bin`, `scene.blend` |
| `engine/` | `raster` (C++ ortho, OpenMP), `raster.cpp`, `exporter.py`, `geometry.py`, `cast.py`, `supertonic_helper.py` |
| `voice.py` | TTS khusus Supertonic 3 + normalisasi teks baca + jadwal ulang + envelope + `teks.srt` |
| `mix.py` | Efek rekaman dan sintesis lokal, mixing audio, ASS subtitle, encode FFmpeg, verifikasi FFprobe (`verified.json`) |
| `render.py`, `run.py` | Orkestrasi build + render preview/final (per shot, chunk 36, cache reuse) & CLI JSON-lines |
| `tests/test_v61.py` | 22 tes unit |

Perintah `run.py`: `plan <out> <payload.json>`, `voice <out>`, `preview <out>`, `final <out> --height=1280 [--reuse=file.json]`,
`mix <out> --height=1280 --burn=1`, `validate-shot <tmp> <json>`, `validate-plan <tmp> <json>`.
Setiap baris stdout berupa JSON (progres); baris terakhir memuat `status: done|failed`.

Versi engine ada di cache key segmen (`v61.1`); ubah bila mengubah rig/kamera agar cache lama tidak terpakai.

## Revisi v6.1.2 (gaya hidup)
- `assets_rig.py`: pose istirahat alami, gestur `kaget/tepuk_dahi/garuk_kepala/menggeleng/angkat_bahu/menunduk/tepuk_tangan/terdiam`,
  emosi multi-parameter + simbol 3D (garis kaget, keringat, pipi merona), aim tangan/kepala ke properti, pola batik pada Pak RT.
- `build_scene.py`: staging konsisten menurut manifest cast, kesinambungan properti (bawa/serahkan), `detail_benda` = insert murni,
  kamera `fit()` dengan batas aman tepi, settle & guncangan kaget.
- `planner.py`: template ekspresif + callout cerita + jeda reaksi setelah punchline; `speech_slots` mendukung waktu eksplisit.
- `mix.py`: `build_callouts_ass()` → `callouts.ass` dibakar bersama subtitle; `verified.json` mencatat `callouts`.

## Revisi v6.1.3
- `engine/raster.cpp`: outline tinta pasca-render (env `OUTLINE`) + `render.py` grade lebih kontras (`ANIMATION_GRADE`).
- `mix.py`: `build_title_ass()` → `title.ass` (judul pembuka di pita atas); `verified.json` mencatat `title_overlay`.
- `planner.py`: `template_bakso` (beli bakso lima ribu → 5 → 8 butir → sebaskom, makan, callout), judul otomatis.
- `assets_rig.py`: gestur `makan` (mengunyah, tangan kiri menyendok, tangan kanan memegang baskom).
- `voice_test.py`: uji 10 kalimat dengan Supertonic 3 + simulasi penjadwalan SRT (laporan & sampel di `public/demo/v61-voice-tests/`).
- `tests/test_v61.py`: 31 tes.

## Revisi v6.2.0 (Sutradara animasi pendek)
- Katalog: 4 set (+`halaman`), 9 aktor (+`dika`, `bang_udin`), 16 properti (+`sendok`, `tetes`, `tas`, `tali`,
  `pohon`, `matahari`, `bayangan`, `sepatu`), 7 kamera (+`halaman`), 10 SFX (+`tetes`, `sendok`, `gesek`, `ritsleting`),
  gerak `sedikit`, `teteskan`, `sembunyi`, `buka_tas`.
- `planner.py`: `template_kuah` (Uji A 7 shot, tetes 8,10 dtk), `template_sepatu` (Uji B 5 shot), `template_bayangan`
  (Uji C 20 dtk, satu narator, kamera tetap); skema `6.2`/`studio62` + field kontrak (frame setengah terbuka,
  ucapan, `title_mode`, `narration`, `captions`, dll.); opsi `fps` 24/30, `title_mode` hook/none, `callouts` default false;
  durasi 20 dtk; callout terlarang dihapus dari template.
- `common.py`: `frame_at()` (round setengah ke atas, sama dengan PHP/JS) dan `adapt_plan()` adapter V6.1→V6.2.
- `assets_world.py`/`build_scene.py`: properti & set baru, halaman/lapangan berumput, close-up lebih besar (49–66% tinggi),
  properti yang dipegang diturunkan agar bibir tidak tertutup, matahari/bayangan bergerak di `halaman`,
  `mangkok` 3 bakso tanpa kuah, sepatu/tas/peluit terbaca, fps dari plan.
- `voice.py`: metadata ucapan lengkap (`text_display`, `text_spoken`, `emotion`, `wav_ref`, `hash`, `measured_ms`, dll.),
  pemenggalan frasa 2–5 kata seimbang, caption + highlight, envelope fps-aware.
- `mix.py`: bus terpisah + stem WAV, ducking −8,4 dB, subtitle per frasa auto-fit, judul hook 2 baris berbasis
  pengukuran font (`font_metrics.py`), pra-limiter + loudnorm dua tahap, verifikasi FFprobe/ebur128/silencedetect,
  `mix_report.json`, `render_report.json`, `provenance.json`, `qa_status.json`; keluaran wajib audio/subtitle.
- `render.py`: `render_report.json` (frame per shot, fps, ukuran, hash biner raster).
- `voice_test_v62.py`: uji 5 kalimat / 3 peran → `public/demo/v62-voice-audition/`.
- `tests/test_v61.py`: 39 tes (termasuk V6.2 A/B/C, frame 30 fps, caption, adapter, QA mixer).

## Pengaturan audio Studio

Semua dialog dan narasi baru memakai Supertonic 3. Jika sintesis gagal,
ulangi pekerjaan setelah memeriksa model dan profil suara.
Pilih narator melalui `options.narrator_voice` dan tetapkan suara tokoh
melalui `options.actor_voices`, misalnya `{"ibu":"F2","raka":"M5"}`.
Profil tersedia dari F1 sampai F5 dan M1 sampai M5.
`sound_design.py` memisahkan suara yang sama pada tokoh aktif dan memilih
musik untuk mode `auto`. Mode lain meliputi `misteri`, `komedi`, `soft`
(komedi dengan volume rendah), dan `off`. Efek suara tetap aktif saat
musik dimatikan. Editor menggunakan waktu mulai relatif terhadap awal adegan
dalam milidetik. Contoh Canvas 2D “Bel Pintu Misterius” memadukan motor
di luar layar, bunyi bel, pintu dibuka, dan pintu ditutup.
