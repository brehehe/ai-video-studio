"""Standalone Kaggle GPU worker. Only motion.json and scene inputs are mounted."""
import json
import os
from pathlib import Path
import subprocess
import sys
import time

MODEL = "Lightricks/LTX-Video"
REVISION = "8984fa25007f376c1a299016d0957a37a2f797bb"


def locate_cache():
    """Find an optional pre-mounted private cache dataset (model + wheels)."""
    root = Path("/kaggle/input")
    if not root.is_dir():
        return None, None
    for entry in sorted(root.iterdir()):
        if not entry.is_dir():
            continue
        wheels = entry / "wheels"
        for model in (entry / "model", entry):
            if (model / "model_index.json").is_file() and (model / "transformer").is_dir():
                return model, wheels if wheels.is_dir() else None
        hf = entry / "hf-cache" / "models--Lightricks--LTX-Video" / "snapshots"
        if hf.is_dir():
            for snap in sorted(hf.iterdir(), reverse=True):
                if (snap / "model_index.json").is_file() and (snap / "transformer").is_dir():
                    return snap, wheels if wheels.is_dir() else None
    return None, None


def ensure_packages(wheels):
    """Install only missing dependencies; use local wheelhouse when mounted."""
    from importlib.metadata import PackageNotFoundError, version
    import importlib
    need = []
    for dist, wanted in (("diffusers", "0.35.2"), ("transformers", "4.55.4")):
        try:
            if version(dist) == wanted:
                continue
        except PackageNotFoundError:
            pass
        need.append(f"{dist}=={wanted}")
    for dist, module, spec in (("accelerate", "accelerate", "accelerate>=1.2,<2"),
                               ("sentencepiece", "sentencepiece", "sentencepiece"),
                               ("imageio-ffmpeg", "imageio_ffmpeg", "imageio-ffmpeg")):
        try:
            importlib.import_module(module)
        except Exception:
            need.append(spec)
    if not need:
        return
    cmd = [sys.executable, "-m", "pip", "install", "-q"]
    if wheels is not None and any(wheels.glob("*")):
        cmd += ["--no-index", "--find-links", str(wheels)]
    subprocess.check_call(cmd + need)


def chunk_counts(frames):
    """Split long LTX clips into overlapping 8k+1 chunks to prevent drift.

    LTX-Video image-to-video degrades on long single shots (>~10 s). Splitting
    into two shorter generations and conditioning chunk 2 on chunk 1's last
    frame keeps motion/timing identical in total frame count while avoiding
    late-shot face melting and hallucinated camera pans.
    """
    frames = int(frames)
    if frames <= 81 or (frames - 1) % 8 != 0:
        return [frames]
    k = (frames - 1) // 8
    k1 = k // 2
    k2 = k - k1
    return [8 * k1 + 1, 8 * k2 + 1]


def frame_to_pil(frame):
    if hasattr(frame, "convert"):
        return frame.convert("RGB")
    import numpy as np
    from PIL import Image
    arr = np.asarray(frame)
    if arr.dtype != np.uint8:
        arr = np.clip(arr * 255.0, 0, 255).astype(np.uint8)
    return Image.fromarray(arr).convert("RGB")


def main():
    started = time.monotonic()
    manifest, = Path("/kaggle/input").rglob("motion.json")
    data = json.loads(manifest.read_text())
    os.environ.update(HF_HOME=os.environ.get("NONU_HF_HOME", "/tmp/ltx-hub"), HF_HUB_DISABLE_XET="1",
                      HF_HUB_DOWNLOAD_TIMEOUT="180", USE_TF="0", USE_FLAX="0")
    model_dir, wheels_dir = locate_cache()
    if model_dir is not None:
        print("Model cache:", model_dir, "wheels:", bool(wheels_dir), flush=True)
    ensure_packages(wheels_dir)
    print("Dependencies ready in %.1fs" % (time.monotonic() - started), flush=True)
    import torch
    import numpy as np
    from PIL import Image, ImageOps
    from diffusers import LTXImageToVideoPipeline
    from diffusers.utils import export_to_video

    if not torch.cuda.is_available():
        raise RuntimeError("Kaggle GPU unavailable")
    gpu = torch.cuda.get_device_name(0)
    print("GPU", gpu, flush=True)
    dtype = torch.bfloat16 if torch.cuda.get_device_capability()[0] >= 8 else torch.float16
    if model_dir is not None:
        pipe = LTXImageToVideoPipeline.from_pretrained(
            str(model_dir), torch_dtype=torch.bfloat16, use_safetensors=True, local_files_only=True)
    else:
        pipe = LTXImageToVideoPipeline.from_pretrained(
            MODEL, revision=REVISION, torch_dtype=torch.bfloat16, use_safetensors=True)
    pipe.transformer.to(dtype=dtype)
    pipe.vae.to(dtype=dtype)
    pipe.vae.enable_tiling()
    pipe.enable_model_cpu_offload()
    pipe.set_progress_bar_config(disable=True)
    print("Model ready in %.1fs" % (time.monotonic() - started), flush=True)
    steps = max(8, min(50, int(data.get("steps") or 36)))
    import gc
    quality = str(data.get("resolution") or "high").lower()
    table = {
        "standard": {"9:16": (384, 672), "16:9": (672, 384), "1:1": (512, 512), "4:5": (448, 576)},
        "high": {"9:16": (512, 896), "16:9": (896, 512), "1:1": (768, 768), "4:5": (576, 720)},
    }
    fallback = {
        "9:16": [(448, 768), (384, 672)], "16:9": [(768, 448), (672, 384)],
        "1:1": [(640, 640), (512, 512)], "4:5": [(512, 640), (448, 576)],
    }
    ratio = data["ratio"]
    primary = table.get(quality, table["high"]).get(ratio, (512, 896))
    candidates = [primary] + [wh for wh in fallback.get(ratio, []) if wh != primary]
    negative = ("blurry, low resolution, frozen, still photograph, distorted faces, melting face, deformed mouth, "
                "extra fingers, extra hands, duplicated limbs, duplicated people, flickering, cuts, text, subtitles, watermark")
    results = []
    for i, scene in enumerate(data["scenes"], 1):
        i = scene.get("number", i)
        scene_started = time.monotonic()
        print("Scene", i, "start", round(time.monotonic() - started, 1), flush=True)
        with Image.open(manifest.parent / scene["file"]) as src:
            source = ImageOps.exif_transpose(src).convert("RGB")
        frames = 8 * max(4, min(20, round(scene["duration"] * 1.5))) + 1
        seed = int(scene.get("seed", 63100+i))
        frames = int(scene.get("frames", frames))
        counts = chunk_counts(frames)
        continue_default = ("Continuing seamlessly from this exact frame; keep every character in the same locked "
                            "screen positions, same faces and clothing, natural subtle motion, steady locked tripod "
                            "camera, no cuts, no zoom, no pan. ")
        video = None
        used = None
        last_error = None
        used_seeds = []
        for (w, h) in candidates:
            try:
                image = ImageOps.fit(source, (w, h))
                current_image = image
                parts = []
                used_seeds = []
                with torch.inference_mode():
                    for ci, cframes in enumerate(counts):
                        if ci == 0:
                            prompt_text = scene["prompt"]
                        else:
                            prompt_text = scene.get("prompt_continue") or (continue_default + scene["prompt"])
                        seed_c = seed + ci
                        pos, mask, neg, nmask = pipe.encode_prompt(
                            prompt=prompt_text, negative_prompt=negative, dtype=dtype, device="cuda")
                        part = pipe(image=current_image, prompt_embeds=pos, prompt_attention_mask=mask,
                                    negative_prompt_embeds=neg, negative_prompt_attention_mask=nmask,
                                    width=w, height=h, num_frames=cframes, frame_rate=24,
                                    num_inference_steps=steps, guidance_scale=3.0,
                                    generator=torch.Generator("cuda").manual_seed(seed_c)).frames[0]
                        part_list = list(part)
                        if not part_list:
                            raise ValueError("Empty chunk")
                        if ci == 0:
                            parts.extend(part_list)
                        else:
                            # The first frame of chunk N is the conditioned last frame of chunk N-1.
                            parts.extend(part_list[1:])
                        current_image = frame_to_pil(part_list[-1])
                        used_seeds.append(seed_c)
                        del part, part_list
                video = parts
                used = (w, h)
                break
            except (torch.cuda.OutOfMemoryError, RuntimeError) as exc:
                if not isinstance(exc, torch.cuda.OutOfMemoryError) and "out of memory" not in str(exc).lower():
                    raise
                last_error = exc
                video = None
                gc.collect()
                torch.cuda.empty_cache()
                print("Retry lower resolution", w, h, flush=True)
        if video is None or used is None:
            raise RuntimeError("LTX GPU out of memory at all resolutions") from last_error
        if len(video) != frames or min(np.asarray(f).std() for f in video) < 1:
            raise ValueError(f"Invalid frames: got {len(video)} expected {frames}")
        name = f"motion_{i}.mp4"
        export_to_video(video, name, fps=12, quality=9)
        results.append({"name": name, "frames": frames, "seed": seed, "width": used[0], "height": used[1],
                        "fallback": used != primary, "chunks": counts, "chunk_seeds": used_seeds,
                        "seconds": int(round(time.monotonic() - scene_started))})
        print("Scene", i, "done", results[-1], flush=True)
        del video
        torch.cuda.empty_cache()
    Path("motion_result.json").write_text(json.dumps({
        "gpu": gpu, "model": MODEL, "revision": REVISION, "requested_resolution": quality,
        "primary": list(primary), "steps": steps, "model_source": "cache" if model_dir is not None else "hub",
        "clips": results, "seconds": int(time.monotonic() - started)}))
    print("Motion complete", flush=True)


if __name__ == "__main__":
    main()
