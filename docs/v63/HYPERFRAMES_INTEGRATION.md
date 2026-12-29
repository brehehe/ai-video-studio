# Integrasi HyperFrames ke NONU Studio v6.3

## Instalasi yang sudah dijalankan
- `npx skills add heygen-com/hyperframes` → 10 skills terpasang di `backend/.agents/skills/`.
- Node.js 22.24.0 di `/opt/node22` (HyperFrames mensyaratkan Node >=22.19).
- CLI global `hyperframes@0.10.79` di `/opt/node22/bin/hyperframes`.
- Browser headless Chrome untuk user `www-data` di `/var/www/.hyperframes-home/.cache/hyperframes`.

## Alur pipeline
```
Storyboard (nonu.py)
  → Voice Over & timing aktual (ElevenLabs via voice.py)
  → HyperFramesRenderer (HTML + CSS + GSAP → artwork.mp4)
  → mix.py (audio BGM/ambience/SFX + subtitle sinkron + QC gate)
  → bundle/export (termasuk hyperframes.zip editable)
```
Aktifkan pada proyek dengan `options.artwork.hyperframes` (array konfigurasi atau `true`).
Renderer menulis `work/artwork.mp4`, `cuts.json`, `render_report.json` (engine `hyperframes`), dan `hyperframes.zip`.

## Konfigurasi `artwork.hyperframes`
- `enabled` (bool)
- `characters.<Nama>.sheet` (opsional; default memakai `characters.asset_path`)
- `scenes.<index>`
  - `focus_map`: `{ "Nama": [x, y] }` koordinat ternormalisasi 0..1 pada gambar scene.
  - `focus_scale`: zoom kamera (1.04–1.35).
  - `beats`: daftar animasi:
    - `camera` (`line`/`after_line`/`before_line`/`between`, `character` atau `focus`, `scale`)
    - `reaction` (`character`, `expr`: neutral/shock/worry/laugh/main, `x`,`y`,`size`, durasi via `until` / `duration_ms`)
    - `fx` teks komik (`text`, `x`,`y`,`size`,`color`,`rotate`)
    - `shake` (`duration_ms`, `intensity`)
    - `flash` (`color`, `duration_ms`)
  - Waktu beat bisa memakai `line`/`at_line`, `after_line`, `before_line`, `between: [idA, idB]`, `at_ms`, plus `offset_ms`.
- `artwork.sfx_cues`: cue audio tambahan (`sound`, `at_ms` atau `line_id`/`after_line_id`/`before_line_id`, `offset_ms`, `gain`).

## QC
- `hyperframes check --json` dijalankan sebelum render; gagal check = pipeline gagal.
- `mix.py` menyematkan check QA `hyperframes_render` (engine, jumlah frame, durasi).
- Proyek HTML tetap bisa diedit ulang lewat export `hyperframes` (ZIP).
