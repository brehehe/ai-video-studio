"""NONU Studio v6.3 — HuggingFace Space GPU worker (satu job per klik).
Set Space secrets: WORKER_API_BASE=http://103.93.162.108:8000/api/worker
                   WORKER_API_TOKEN=<token dari .env server>
"""
import os
import tempfile
import time
from pathlib import Path

import gradio as gr
import requests

from ltx_scene_renderer import render_job

try:
    import spaces
    GPU = spaces.GPU
except Exception:
    GPU = None

API_DEFAULT = os.environ.get("WORKER_API_BASE", "http://103.93.162.108:8000/api/worker")
TOKEN_DEFAULT = os.environ.get("WORKER_API_TOKEN", "")
PROVIDER = "hf_space"
WORKER_NAME = os.environ.get("WORKER_NAME", "hf-space-toti")


def gpu_decorator(fn):
    if GPU is None:
        return fn
    try:
        return GPU(duration=1200)(fn)
    except Exception:
        try:
            return GPU(fn)
        except Exception:
            return fn


def _headers(token):
    return {"Authorization": f"Bearer {token}", "X-Worker-Provider": PROVIDER, "X-Worker-Id": WORKER_NAME}


def _heartbeat(api_base, token):
    try:
        requests.post(f"{api_base.rstrip('/')}/heartbeat", headers=_headers(token), timeout=15,
                      json={"provider": PROVIDER, "worker": WORKER_NAME, "gpu": "ZeroGPU A10G", "note": "hf space worker aktif"})
    except Exception:
        pass


def _job_path(job, workdir):
    return Path(workdir) / (job.get("output_filename") or f"motion_{job.get('scene_order', 1)}.mp4")


@gpu_decorator
def take_one_job(api_base, token, progress=gr.Progress()):
    api_base = (api_base or API_DEFAULT).strip().rstrip("/")
    token = (token or TOKEN_DEFAULT).strip()
    if not token:
        return "Isi WORKER_API_TOKEN dulu (Space secrets atau kolom di bawah)."
    headers = _headers(token)
    _heartbeat(api_base, token)
    try:
        res = requests.get(f"{api_base}/next-job", headers=headers,
                           params={"provider": PROVIDER, "worker": WORKER_NAME}, timeout=30)
    except Exception as exc:
        return f"Gagal menghubungi API: {exc}"
    if res.status_code == 204:
        return "Tidak ada antrean untuk hf_space."
    if res.status_code != 200:
        return f"API error HTTP {res.status_code}: {res.text[:240]}"
    job = res.json()
    job_id = job.get("job_id")
    progress(0.05, desc=f"Job {job_id} diambil; unduh gambar…")
    started = time.time()
    try:
        with tempfile.TemporaryDirectory() as tmp:
            img = Path(tmp) / "scene.jpg"
            r = requests.get(job["image_url"], headers=headers, timeout=60)
            r.raise_for_status()
            img.write_bytes(r.content)
            out = _job_path(job, tmp)
            meta = render_job(job, img, out, cache_dir=Path(tmp) / "hf-cache",
                              log=lambda m: progress(0.5, desc=str(m)[:80]))
            if int(job.get("expected_frames") or 0) and meta["frames"] != int(job["expected_frames"]):
                raise RuntimeError(f"Frame {meta['frames']} != {job['expected_frames']}")
            progress(0.9, desc="Upload klip…")
            with open(out, "rb") as fh:
                up = requests.post(job["upload_url"], headers=headers,
                                   data={"job_id": job_id, "project_id": job["project_id"], "scene_id": job["scene_id"]},
                                   files={"video": (out.name, fh, "video/mp4")}, timeout=300)
            if up.status_code != 200:
                raise RuntimeError(f"Upload HTTP {up.status_code}: {up.text[:240]}")
        return f"Selesai job {job_id} dalam {time.time()-started:.1f} dtk · {meta['width']}x{meta['height']} · {meta['frames']} frame."
    except Exception as exc:
        try:
            requests.post(job.get("fail_url", f"{api_base}/jobs/{job_id}/fail"), headers=headers,
                          json={"error": str(exc)[:900]}, timeout=20)
        except Exception:
            pass
        return f"Gagal job {job_id}: {exc}"


with gr.Blocks(title="NONU Worker — HF Space") as demo:
    gr.Markdown("## NONU Studio v6.3 — HuggingFace Space GPU Worker\nAmbil **satu job Full Motion** per klik (ZeroGPU / kuota HF Anda). Pastikan Space secrets `WORKER_API_BASE` dan `WORKER_API_TOKEN` terisi.")
    api_base = gr.Textbox(label="API Base", value=API_DEFAULT)
    token = gr.Textbox(label="Worker Token", value=TOKEN_DEFAULT, type="password")
    btn = gr.Button("Ambil & Render 1 Job", variant="primary")
    out = gr.Textbox(label="Status", lines=4)
    btn.click(take_one_job, inputs=[api_base, token], outputs=out)

if __name__ == "__main__":
    demo.launch(server_name="0.0.0.0", server_port=int(os.environ.get("PORT", "7860")))
