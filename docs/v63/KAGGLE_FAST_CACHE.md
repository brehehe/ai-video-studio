# Kaggle Full Motion — Cache Cepat & Selective Re-render

## Yang sudah aktif otomatis
- **Reuse klip per adegan** (`KaggleMotion::reuse`): adegan yang durasi, ilustrasi, prompt, seed, resolusi, dan rasio-nya sama dengan proyek leluhur yang sudah selesai akan disalin dari cache dan tidak dikirim ke GPU. Pencarian leluhur hingga 12 tingkat sehingga revisi yang parent langsungnya gagal tetap bisa memakai klip bagus dari revisi sebelumnya.
- **Manifest job jelas**: `motion.json` memuat `job_id`, `project_id`, `enforce_full_motion`, `forbid_still_frames_on_dialogue`, `blocking_contract`, `steps`, dan hanya scene yang perlu diproses.
- **Optimasi lokal**: lip sync hanya me-warp ROI mulut + landmark penutur aktif; ekspor turunan mix berjalan paralel.
- **Langkah inferensi**: default 36; bisa diturunkan per proyek lewat opsi artwork `motion_steps` (20–44) bila ingin lebih cepat dengan sedikit trade-off kualitas.

## Cache model & dependensi di Kaggle (opsional, sekali siapkan)
Kernel `ltx_kernel.py` otomatis mendeteksi dataset cache di `/kaggle/input`:
- `model/model_index.json` (snapshot pipeline LTX-Video) atau `hf-cache/models--Lightricks--LTX-Video/snapshots/<rev>`
- `wheels/` (wheelhouse pip opsional)

Jika ada, kernel memuat model langsung dari cache lokal dan skip pip install yang sudah cocok; jika tidak, kembali ke HuggingFace + pip seperti biasa.

Setelah dataset privat `username/nonu-ltx-cache` dibuat dan diunggah, aktifkan di `.env`:

```env
KAGGLE_CACHE_DATASET=totiyononugroho/nonu-ltx-cache
```

Tanpa dataset tersebut sistem tetap berjalan normal (cold start tiap sesi). Ukuran snapshot model ±28 GB karena repo `Lightricks/LTX-Video` menyimpan text encoder FP32; karena itu cache ini opsional dan tidak diunduh otomatis oleh VPS.
