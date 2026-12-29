---
title: NONU Worker Toti
emoji: 🎬
colorFrom: yellow
colorTo: red
sdk: gradio
sdk_version: 5.0.0
app_file: app.py
pinned: false
---

Worker GPU HuggingFace Space untuk NONU Studio v6.3.

Set **Space secrets**:
- `WORKER_API_BASE` = `http://103.93.162.108:8000/api/worker`
- `WORKER_API_TOKEN` = token `WORKER_API_TOKEN` dari `.env` server NONU

Upload folder ini (`app.py`, `requirements.txt`, `ltx_scene_renderer.py`) ke repo Space `Totiyono832/Toti`,
restart Space, lalu klik **Ambil & Render 1 Job** untuk mengambil satu antrean Full Motion (satu per satu sesuai kuota).
