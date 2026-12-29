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

from ltx_scene_renderer import render_job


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
