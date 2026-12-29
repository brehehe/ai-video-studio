# === NONU Colab Worker (self-contained) ===
# Tempel di satu cell Colab; isi WORKER_API_TOKEN lewat Colab Secrets.

import gc
import os
import time
from pathlib import Path

MODEL = "Lightricks/LTX-Video"
REVISION = "8984fa25007f376c1a299016d0957a37a2f797bb"
_PIPE = None
_PIPE_CFG = None


def chunk_counts(frames):
    frames = int(frames)
    if frames <= 81 or (frames - 1) % 8 != 0:
        return [frames]
    k = (frames - 1) // 8
    k1 = k // 2
    return [8 * k1 + 1, 8 * (k - k1) + 1]


def _frame_to_pil(frame):
    if hasattr(frame, "convert"):
        return frame.convert("RGB")
    import numpy as np
    from PIL import Image
    arr = np.asarray(frame)
    if arr.dtype != np.uint8:
        arr = np.clip(arr * 255.0, 0, 255).astype(np.uint8)
    return Image.fromarray(arr).convert("RGB")


def load_pipe(model=MODEL, revision=REVISION, cache_dir=None):
    global _PIPE, _PIPE_CFG
    cfg = (model, revision, cache_dir)
    if _PIPE is not None and _PIPE_CFG == cfg:
        return _PIPE
    import torch
    from diffusers import LTXImageToVideoPipeline
    if not torch.cuda.is_available():
        raise RuntimeError("GPU CUDA tidak tersedia di worker ini.")
    dtype = torch.bfloat16 if torch.cuda.get_device_capability()[0] >= 8 else torch.float16
    kw = dict(revision=revision, torch_dtype=torch.bfloat16, use_safetensors=True)
    if cache_dir:
        kw["cache_dir"] = str(cache_dir)
    pipe = LTXImageToVideoPipeline.from_pretrained(model, **kw)
    pipe.transformer.to(dtype=dtype)
    pipe.vae.to(dtype=dtype)
    if hasattr(pipe.vae, "enable_tiling"):
        pipe.vae.enable_tiling()
    pipe.enable_model_cpu_offload()
    pipe.set_progress_bar_config(disable=True)
    _PIPE, _PIPE_CFG = pipe, cfg
    return pipe


def render_job(job, image_path, out_path, cache_dir=None, log=print):
    """Render satu scene. Mengembalikan metadata {path,width,height,frames,seconds}."""
    import torch
    import numpy as np
    from PIL import Image, ImageOps
    from diffusers.utils import export_to_video

    started = time.monotonic()
    frames = int(job.get("expected_frames") or 97)
    seed = int(job.get("seed") or 63101)
    steps = max(16, min(50, int(job.get("steps") or 36)))
    quality = str(job.get("resolution") or "high").lower()
    aspect = str(job.get("aspect_ratio") or "9:16")
    if aspect not in ("9:16", "16:9", "1:1"):
        aspect = "9:16"
    tables = {
        "standard": {"9:16": (384, 672), "16:9": (672, 384), "1:1": (512, 512)},
        "high": {"9:16": (512, 896), "16:9": (896, 512), "1:1": (768, 768)},
    }
    fallback = {
        "9:16": [(448, 768), (384, 672)],
        "16:9": [(768, 448), (672, 384)],
        "1:1": [(640, 640), (512, 512)],
    }
    primary = tables.get(quality, tables["high"]).get(aspect, (512, 896))
    candidates = [primary] + [wh for wh in fallback.get(aspect, []) if wh != primary]
    counts = chunk_counts(frames)
    negative = ("blurry, low resolution, frozen, still photograph, distorted faces, melting face, deformed mouth, "
                "extra fingers, extra hands, duplicated limbs, duplicated people, flickering, cuts, text, subtitles, watermark")
    pipe = load_pipe(job.get("model") or MODEL, job.get("revision") or REVISION, cache_dir)
    dtype = torch.bfloat16 if torch.cuda.get_device_capability()[0] >= 8 else torch.float16
    with Image.open(image_path) as src:
        source = ImageOps.exif_transpose(src).convert("RGB")
    video, used, last_error = None, None, None
    for (w, h) in candidates:
        try:
            current = ImageOps.fit(source, (w, h))
            parts = []
            with torch.inference_mode():
                for ci, cframes in enumerate(counts):
                    if ci == 0:
                        prompt_text = job.get("prompt") or ""
                    else:
                        pc = job.get("prompt_continue")
                        prompt_text = pc if pc else ("Continuing seamlessly from this exact frame; keep locked positions, "
                                                     "same faces, subtle motion, steady camera, no cuts, no zoom, no pan. " + (job.get("prompt") or ""))
                    pos, mask, neg, nmask = pipe.encode_prompt(prompt=prompt_text, negative_prompt=negative,
                                                               dtype=dtype, device="cuda")
                    part = pipe(image=current, prompt_embeds=pos, prompt_attention_mask=mask,
                                negative_prompt_embeds=neg, negative_prompt_attention_mask=nmask,
                                width=w, height=h, num_frames=cframes, frame_rate=24,
                                num_inference_steps=steps, guidance_scale=3.0,
                                generator=torch.Generator("cuda").manual_seed(seed + ci)).frames[0]
                    plist = list(part)
                    if not plist:
                        raise ValueError("Empty chunk")
                    parts.extend(plist if ci == 0 else plist[1:])
                    current = _frame_to_pil(plist[-1])
                    del part, plist
            if len(parts) != frames or min(np.asarray(f).std() for f in parts) < 1:
                raise RuntimeError(f"Frame tidak valid: {len(parts)} != {frames}")
            video, used = parts, (w, h)
            break
        except (torch.cuda.OutOfMemoryError, RuntimeError) as exc:
            if not isinstance(exc, torch.cuda.OutOfMemoryError) and "out of memory" not in str(exc).lower():
                raise
            last_error = exc
            gc.collect()
            torch.cuda.empty_cache()
            log(f"OOM {w}x{h}, coba resolusi lebih rendah...")
    if video is None or used is None:
        raise RuntimeError("GPU OOM di semua resolusi") from last_error
    Path(out_path).parent.mkdir(parents=True, exist_ok=True)
    export_to_video(video, str(out_path), fps=12, quality=9)
    del video
    torch.cuda.empty_cache()
    meta = {"path": str(out_path), "width": used[0], "height": used[1], "frames": frames,
            "seconds": round(time.monotonic() - started, 1), "chunks": counts}
    log(f"Render selesai {meta}")
    return meta


"""NONU Studio v6.3 — Google Colab GPU worker (pull queue).
Tempel token di Colab Secrets sebagai WORKER_API_TOKEN, atau set env WORKER_API_TOKEN.
Worker mengambil 1 job (next-job), render LTX, cache di Google Drive, upload hasil.
"""
import json
import os
import subprocess
import time
from pathlib import Path

import requests

try:
    from google.colab import userdata  # type: ignore
    from google.colab import drive  # type: ignore
except Exception:
    userdata = None
    drive = None




def secret(name, default=""):
    if os.environ.get(name):
        return os.environ[name]
    if userdata is not None:
        try:
            return userdata.get(name)
        except Exception:
            pass
    return default


API_BASE = secret("WORKER_API_BASE", "http://103.93.162.108:8000/api/worker").rstrip("/")
TOKEN = secret("WORKER_API_TOKEN", "")
PROVIDER = os.environ.get("WORKER_PROVIDER", "colab")
WORKER_NAME = os.environ.get("WORKER_NAME", "colab-" + os.uname().nodename[:16] if hasattr(os, "uname") else "colab")

if drive is not None and not Path("/content/drive/MyDrive").exists():
    try:
        drive.mount("/content/drive")
    except Exception as exc:
        print("[WARN] Google Drive tidak terpasang:", exc)

if Path("/content/drive/MyDrive").exists():
    WORK_DIR = Path(os.environ.get("WORK_DIR", "/content/drive/MyDrive/NONU_Studio_Worker"))
else:
    WORK_DIR = Path(os.environ.get("WORK_DIR", "/content/NONU_Studio_Worker"))
WORK_DIR.mkdir(parents=True, exist_ok=True)
HEADERS = {"Authorization": f"Bearer {TOKEN}", "X-Worker-Provider": PROVIDER, "X-Worker-Id": WORKER_NAME}


def probe_frames(path):
    try:
        out = subprocess.check_output(["ffprobe", "-v", "error", "-count_frames", "-select_streams", "v:0",
                                       "-show_entries", "stream=nb_read_frames", "-of", "csv=p=0", str(path)], timeout=30)
        return int(out.decode().strip().split(",")[0])
    except Exception:
        return 0


def download_image(job, target):
    url = job["image_url"]
    res = requests.get(url, headers=HEADERS, timeout=60)
    res.raise_for_status()
    target.write_bytes(res.content)
    return target


def upload_result(job, path):
    with open(path, "rb") as fh:
        res = requests.post(
            job["upload_url"], headers=HEADERS,
            data={"job_id": job["job_id"], "project_id": job["project_id"], "scene_id": job["scene_id"]},
            files={"video": (job.get("output_filename") or "motion.mp4", fh, "video/mp4")},
            timeout=300,
        )
    print(f"[UPLOAD] {job['job_id']} -> HTTP {res.status_code}: {res.text[:300]}")
    return res


def heartbeat():
    try:
        requests.post(f"{API_BASE}/heartbeat", headers=HEADERS, timeout=15, json={
            "provider": PROVIDER, "worker": WORKER_NAME, "note": "colab worker aktif",
            "gpu": os.environ.get("WORKER_GPU", "Colab GPU"),
        })
    except Exception as exc:
        print("[HEARTBEAT]", str(exc)[:120])


def main_loop(poll_seconds=15):
    if not TOKEN:
        raise SystemExit("WORKER_API_TOKEN belum diisi (Colab Secrets / env).")
    print(f"[WORKER] {WORKER_NAME} -> {API_BASE} (dir {WORK_DIR})")
    while True:
        heartbeat()
        job = None
        try:
            res = requests.get(f"{API_BASE}/next-job", headers=HEADERS,
                               params={"provider": PROVIDER, "worker": WORKER_NAME}, timeout=30)
            if res.status_code == 204:
                print("Tidak ada antrean. Tunggu 15 detik...")
                time.sleep(poll_seconds)
                continue
            if res.status_code == 401:
                print("[ERROR] Token ditolak (401). Periksa WORKER_API_TOKEN.")
                time.sleep(30)
                continue
            res.raise_for_status()
            job = res.json()
            job_id = job["job_id"]
            expected = int(job.get("expected_frames") or 0)
            out_name = job.get("output_filename") or f"motion_{job.get('scene_order', 1)}.mp4"
            cached = WORK_DIR / f"{job_id}_{out_name}"
            if cached.exists() and cached.stat().st_size > 1000 and (not expected or probe_frames(cached) == expected):
                print(f"[CACHE] {cached.name} sudah ada di Drive; upload ulang.")
                result_path = cached
            else:
                print(f"[RENDER] {job_id} scene {job.get('scene_order')} ({job.get('duration_sec')}s, {expected} frame) ...")
                img = download_image(job, WORK_DIR / f"{job_id}_scene.jpg")
                meta = render_job(job, img, cached, cache_dir=WORK_DIR / "hf-cache")
                if expected and meta["frames"] != expected:
                    raise RuntimeError(f"frame hasil {meta['frames']} != target {expected}")
                result_path = cached
            up = upload_result(job, result_path)
            if up.status_code != 200:
                print("[WARN] upload gagal:", up.status_code)
            else:
                print(f"[SELESAI] {out_name} diupload.")
        except Exception as exc:
            print("[ERROR]", str(exc)[:500])
            if job:
                try:
                    requests.post(job.get("fail_url", f"{API_BASE}/jobs/{job['job_id']}/fail"), headers=HEADERS,
                                  json={"error": str(exc)[:900]}, timeout=20)
                except Exception:
                    pass
            time.sleep(10)
        time.sleep(2)


if __name__ == "__main__":
    main_loop()
