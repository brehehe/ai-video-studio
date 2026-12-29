"""Gerbang QC visual pra-export untuk Full Motion AI.

Memeriksa sampel 1 fps dari artwork.mp4:
- semua karakter dalam adegan terdeteksi wajahnya (tidak ada smear/wajah hilang),
- ketajaman wajah minimum (deteksi blur/distorsi berat),
- posisi karakter kiri/kanan tidak tertukar sesuai position_lock.
Hasil ditulis ke visual_qc.json dan dipakai QA gate di mix.py.
"""
import os
import subprocess
import sys
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))

FFMPEG = os.environ.get('ANIMATION_FFMPEG', '/usr/bin/ffmpeg')
SHARP_MIN = float(os.environ.get('VISUAL_QC_SHARP_MIN', '3.8'))


def _lapvar(crop):
    g = crop.astype(np.float32).mean(axis=2)
    if g.shape[0] < 3 or g.shape[1] < 3:
        return 0.0
    lap = np.abs(4 * g[1:-1, 1:-1] - g[:-2, 1:-1] - g[2:, 1:-1] - g[1:-1, :-2] - g[1:-1, 2:])
    return float(np.mean(lap))


def analyze(out_dir, plan, bounds, fps=30):
    out = Path(out_dir)
    video = out / 'artwork.mp4'
    if not video.is_file():
        return {'ok': True, 'skipped': True, 'reason': 'artwork.mp4 tidak ditemukan'}
    import face_motion
    shots = plan.get('shots') or []
    if not shots:
        return {'ok': True, 'skipped': True, 'reason': 'tanpa shot'}
    W = 540
    aspect_h = int(round(W * float(plan.get('height') or 1920) / max(1, float(plan.get('width') or 1080))))
    H = aspect_h + (aspect_h % 2)
    raw = subprocess.check_output([
        FFMPEG, '-v', 'error', '-nostdin', '-i', str(video),
        '-vf', f'fps=1,scale={W}:{H}', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-'
    ], timeout=180)
    frame_bytes = W * H * 3
    n = len(raw) // frame_bytes
    if n <= 0:
        return {'ok': False, 'error': 'gagal mengekstrak sampel video'}
    frames = np.frombuffer(raw, np.uint8)[:n * frame_bytes].reshape(n, H, W, 3)
    detect_net = face_motion.network('detect.onnx')
    lock = ((plan.get('artwork') or {}).get('position_lock') or {})
    scenes = []
    all_ok = True
    cum_ms = 0
    for i, sh in enumerate(shots):
        start_s = cum_ms / 1000.0
        cum_ms += int(sh.get('ms') or 0)
        end_s = cum_ms / 1000.0
        expected = len(sh.get('cast') or [])
        marks = ((sh.get('art') or {}).get('cast') or {})
        samples = []
        bad_face = []
        bad_blur = []
        bad_pos = []
        times = [t for t in range(n) if start_s <= t < end_s]
        for t in times:
            frame = frames[t].copy()
            boxes = face_motion.detect(detect_net, frame)
            boxes = sorted(boxes, key=lambda b: b[1])
            sharp = []
            for b in boxes:
                score, cx, cy, bw, bh, _ = b
                x0 = max(0, int(cx - bw * 0.35)); x1 = min(W, int(cx + bw * 0.35))
                y0 = max(0, int(cy - bh * 0.25)); y1 = min(H, int(cy + bh * 0.55))
                if x1 - x0 > 4 and y1 - y0 > 4:
                    sharp.append(_lapvar(frame[y0:y1, x0:x1]))
            centers = [(float(b[1]) / W, float(b[2]) / H, float(b[3]) / W) for b in boxes]
            if expected and len(boxes) < expected:
                bad_face.append(t)
            if sharp and min(sharp) < SHARP_MIN:
                bad_blur.append(t)
            if boxes and lock and marks:
                for name, side in lock.items():
                    if side not in ('left', 'right'):
                        continue
                    mark = marks.get(name)
                    if not isinstance(mark, dict) or 'x' not in mark:
                        continue
                    mx, my = float(mark['x']), float(mark['y'])
                    dists = [((cx - mx) ** 2 + (cy - my) ** 2) ** 0.5 for cx, cy, _ in centers]
                    if not dists:
                        continue
                    k = int(np.argmin(dists))
                    if dists[k] <= 0.35:
                        cx = centers[k][0]
                        if (side == 'left' and cx > 0.5) or (side == 'right' and cx < 0.5):
                            bad_pos.append(t)
            samples.append({'t': t, 'faces': len(boxes), 'centers': [[round(c[0], 3), round(c[1], 3)] for c in centers],
                            'sharp_min': round(min(sharp), 2) if sharp else None})
        ok = len(bad_face) == 0 and len(bad_blur) == 0 and len(bad_pos) == 0
        if not ok:
            all_ok = False
        scenes.append({
            'scene': i + 1, 'ok': ok, 'expected_faces': expected, 'samples': len(times),
            'missing_face_at_s': bad_face, 'blur_at_s': bad_blur, 'position_mismatch_at_s': bad_pos,
            'samples_detail': samples,
        })
    return {
        'ok': all_ok, 'method': 'face_count_sharpness_position_1fps',
        'sharp_min_threshold': SHARP_MIN, 'sample_fps': 1, 'frames_sampled': n,
        'scenes': scenes,
    }
