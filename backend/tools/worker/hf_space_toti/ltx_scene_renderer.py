"""Renderer LTX-Video untuk GPU worker eksternal NONU (Colab / HF Space).
Menerima job dari API (prompt, seed, durasi, expected_frames, aspect_ratio) dan
menghasilkan MP4 12 fps dengan jumlah frame tepat sesuai kontrak.
"""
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
