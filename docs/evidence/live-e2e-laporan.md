# Laporan Teknis — Payung Hemat Bu Taktik

- Proyek: `01a2c03f-691d-7ca3-a927-0cea403d6e99`
- Revisi: `01a2c03f-6938-7bef-810a-60f3728e0730` (versi 1)
- Dibuat: 2026-12-29T05:24:26+00:00
- Durasi: 12.208 detik • 293 frame @ 24 fps
- Resolusi: 720×1280 (9:16)
- Arsitektur: Laravel + PostgreSQL + Redis + Node @napi-rs/canvas + FFmpeg
- Mode suara: local
- Perencana: ollama
- Waktu render: 16143 ms

## QC

| Pemeriksaan | Status | Detail |
| --- | --- | --- |
| video_h264 | LOLOS | h264 |
| audio_aac | LOLOS | aac |
| resolution | LOLOS | 720x1280 |
| fps_constant | LOLOS | 24/1/24/1 |
| frame_count | LOLOS | 293 vs 293 |
| av_duration_sync | LOLOS | 12.208333 vs 12.208 |
| duration_matches_timeline | LOLOS | 12.208333 vs 12.208 |
| audio_stereo_48k | LOLOS | 48000/2 |
| full_decode | LOLOS | ok |
| files_exist | LOLOS | core artifacts |
| audio_loudness | LOLOS | -14.25 -> -15.93 LUFS |

## Audio

- Loudness: -14.25 LUFS → -15.93 LUFS (target -16 LUFS)
- True peak: -3.04 → -4.80 dBTP

## Catatan

Laporan ini dihasilkan otomatis. Pemeriksaan pendengaran manusia tetap diperlukan sebelum publikasi.
