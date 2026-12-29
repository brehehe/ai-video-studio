# AI Video Studio V6.2 — Sutradara Animasi Pendek

Dokumentasi V6.2 ada di [`docs/v62/README.md`](v62/README.md); arsip V6.1 di [`docs/v61/README.md`](v61/README.md).
Dokumentasi **NONU Studio v2.0** ada di [`docs/v2/README.md`](v2/README.md) dan [`docs/v2/API_KAGGLE_PAYLOAD.md`](v2/API_KAGGLE_PAYLOAD.md).
Rancangan **AI Video Studio V6.3** (konsep/PRD, belum diimplementasikan) ada di [`docs/v63/PRD_NONU_V6_3.md`](v63/PRD_NONU_V6_3.md) dan demo awal [`docs/v63/DEMO_3_HUMAN_1_ILUSTRASI.md`](v63/DEMO_3_HUMAN_1_ILUSTRASI.md).

Ringkas:
- **Backend**: Laravel 13 (PHP 8.4) + Inertia + React 19 + Tailwind 4, **PostgreSQL 16**, **Redis** (antrean & cache), Sanctum.
- **Engine**: `backend/tools/v61/` (Python 3.12 + Blender 4.3.2 + raster C++ + FFmpeg 6.1.1 + Supertonic 3 / Piper / eSpeak NG).
- **Antrean**: worker Supervisor `ai-video-studio-hd30` → `queue:work redis --queue=animation` (satu pekerjaan berat sekaligus).
- **UI**: satu halaman `Studio` — kolom ide + tombol **Buat video**, panel pekerjaan, pemutar, unduh MP4/Poster/SRT/ZIP, edit adegan, kunci tokoh, variasi.
