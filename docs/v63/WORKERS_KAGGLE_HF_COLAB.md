# GPU Workers NONU Studio v6.3 — Kaggle, HuggingFace Space, Google Colab

Urutan default: **Kaggle → HF Space → Google Colab** (`WORKER_PROVIDER_ORDER`).
Pilih salah satu lewat `options.artwork.gpu_provider = auto|kaggle|hf_space|colab` pada proyek Full Motion.
- `auto`: pakai Kaggle selama tersedia; jika tidak tersedia pakai worker eksternal berikutnya.
- `hf_space` / `colab`: khusus worker tersebut (pull queue `render_jobs`).

## Token server
`.env` berisi `WORKER_API_TOKEN` (sudah diisi). Semua endpoint worker wajib header:
`Authorization: Bearer <WORKER_API_TOKEN>`.
Test:
```bash
curl -i http://103.93.162.108:8000/api/worker/providers -H "Authorization: Bearer $WORKER_API_TOKEN"
```

## Endpoint worker (`routes/api.php`)
- `GET /api/worker/providers` — status Kaggle / HF Space / Colab.
- `GET /api/worker/next-job?provider=colab|hf_space` — ambil 1 job (204 jika kosong).
- `GET /api/worker/scenes/{scene}/image` — unduh gambar scene (auth token).
- `POST /api/worker/heartbeat` — `{provider, worker, gpu, note, quota_remaining_sec}`.
- `POST /api/worker/upload-scene` — multipart `job_id, project_id, scene_id, video` (H.264, jumlah frame harus sesuai).
- `POST /api/worker/jobs/{job}/fail` — lapor gagal `{error}` (retry otomatis sampai `max_attempts`).

Setiap job memuat `prompt`, `prompt_continue`, `seed`, `steps`, `resolution`, `aspect_ratio`, `expected_frames`, `image_url`, `upload_url`, model `Lightricks/LTX-Video` revision `8984fa25…`.

## 2. HuggingFace Space `Totiyono832/Toti`
Status saat ini: **NO_APP_FILE** (belum ada `app.py` di Space), jadi belum bisa RUNNING.
Source worker siap unggah ada di `backend/tools/worker/hf_space_toti/`:
- `app.py`, `ltx_scene_renderer.py`, `requirements.txt`, `README.md`.
Cara aktifkan:
1. Buka Space → Files → upload 4 file tersebut (atau `git push` dengan HF token).
2. Space Settings → Variables/Secrets:
   - `WORKER_API_BASE=http://103.93.162.108:8000/api/worker`
   - `WORKER_API_TOKEN=<isi WORKER_API_TOKEN dari .env server>`
3. Restart Space. Bila status `RUNNING`, `GET /api/worker/providers` akan menandai `hf_space.available=true`.
4. Di UI Space klik **Ambil & Render 1 Job** (satu job per klik sesuai kuota ZeroGPU).

## 3. Google Colab
File siap pakai:
- `backend/tools/worker/colab/colab_worker_single.py` (satu cell, self-contained; upload/download worker + LTX renderer).
- `backend/tools/worker/colab/worker_nonu.py` + `backend/tools/worker/ltx_scene_renderer.py` (dua file).

Langkah:
1. Buka Colab Runtime GPU (T4/L4/A100). Mount Google Drive (otomatis di script).
2. Colab Secrets: `WORKER_API_TOKEN=<token dari .env>` (opsional `WORKER_API_BASE=http://103.93.162.108:8000/api/worker`).
3. Copy-paste `colab_worker_single.py` ke satu cell lalu Run. Worker akan:
   - heartbeat → `/api/worker/heartbeat` (`colab` online)
   - polling `GET /api/worker/next-job?provider=colab`
   - unduh gambar scene, render LTX via `ltx_scene_renderer`, cache di Drive (`NONU_Studio_Worker`), upload ke `/api/worker/upload-scene`.
4. Jika kuota habis/berhenti, worker berhenti otomatis; job tetap `queued` dan dapat diambil saat worker hidup lagi.

## Alur satu per satu
1. Proyek Full Motion dengan `gpu_provider=auto` memakai Kaggle bila kuota/toggle tersedia.
2. Jika Kaggle tidak tersedia (atau `gpu_provider=colab`/`hf_space`), server membuat `render_jobs` untuk adegan yang belum ada di cache.
3. Worker yang dijalankan (Colab atau HF Space) mengambil satu job, upload, server menandai selesai dan melanjutkan pipeline (`full_motion` → mix → QC).
4. Queue bersifat pull; tidak perlu membuka port/tunnel dari server ke Colab.
