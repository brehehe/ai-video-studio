"""Render CPU dengan Canvas 2D atau Blender dan raster C++ untuk proyek 3D."""
import hashlib
import json
import os
import shutil
import subprocess
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
from common import CATALOG, FPS, dump_json, emit, frame_at, load_json, need  # noqa: E402

ENGINE = ROOT / 'engine'
RASTER = ENGINE / 'raster'
BLENDER = os.environ.get('ANIMATION_BLENDER', '/opt/studio-hd30/blender/blender')


def dims(height, aspect='9:16'):
    try:
        aw, ah = (int(x) for x in str(aspect).split(':'))
    except Exception:
        aw, ah = 9, 16
    w = int(round(height * aw / ah))
    return w + (w % 2), height


def frame_bounds(plan):
    fps = int(plan.get('fps') or 24)
    bounds = [0]
    cum = 0
    for sh in plan['shots']:
        cum += int(sh['ms'])
        bounds.append(frame_at(cum, fps))
        if bounds[-1] <= bounds[-2]:
            bounds[-1] = bounds[-2] + 1
    return bounds


def plan_signature(out):
    h = hashlib.sha256()
    for name in ('plan.json', 'voice.json'):
        p = Path(out) / name
        h.update(p.read_bytes() if p.exists() else b'')
    for src in ('build_scene.py', 'assets_rig.py', 'assets_world.py','family_scene.py', 'engine/exporter.py', 'engine/geometry.py', 'engine/cast.py','../canvas/scene.mjs','../canvas/render.mjs'):
        p = ROOT / src
        h.update(p.read_bytes() if p.exists() else b'')
    return h.hexdigest()


def run_build(out, force=False):
    out = Path(out)
    if load_json(out/'plan.json').get('artwork'):
        return {'renderer':'illustrated','cached':False}
    if canvas_mode(load_json(out / 'plan.json')):
        return {'renderer': 'canvas2d', 'cached': False}
    sig = plan_signature(out)
    sig_file = out / 'studio.sig'
    if not force and sig_file.is_file() and sig_file.read_text().strip() == sig and (out / 'studio.bin').is_file():
        return {'cached': True, 'seconds': 0.0}
    for f in ('studio.bin', 'scene.blend'):
        try:
            (out / f).unlink()
        except FileNotFoundError:
            pass
    t0 = time.time()
    cmd = [BLENDER, '-b', '--factory-startup', '--disable-autoexec', '-noaudio', '-t', '4',
           '--python-exit-code', '7', '-P', str(ROOT / 'build_scene.py'), '--', str(out)]
    log = out / 'build.log'
    with open(log, 'wb') as lf:
        proc = subprocess.run(cmd, cwd=str(out), stdout=lf, stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL, timeout=3600)
    ok = proc.returncode == 0 and (out / 'studio.bin').is_file() and (out / 'studio.bin').stat().st_size > 1000
    if not ok:
        tail = log.read_text(errors='replace')[-1200:] if log.exists() else ''
        raise RuntimeError('Blender build gagal (kode %s): %s' % (proc.returncode, tail.replace('\n', ' | ')[-600:]))
    sig_file.write_text(sig)
    return {'cached': False, 'seconds': round(time.time() - t0, 2)}


def canvas_mode(plan):
    return plan.get('options', {}).get('visual_engine') == 'canvas2d'


def draw(out, plan, frame_list, height, aa, png=True, target_dir=None, start_number=0, jpg_target=None):
    out = Path(out)
    w, h = dims(height, plan.get('ratio', '9:16'))
    fps = int(plan.get('fps') or 24)
    if canvas_mode(plan):
        cmd = ['node', str(ROOT.parent / 'canvas' / 'render.mjs'), str(w), str(h),
               str(jpg_target or '-'), json.dumps(frame_list), json.dumps(frame_bounds(plan))]
        def render_part(part):
            result = subprocess.run([*cmd[:-2], json.dumps(part), cmd[-1]], cwd=out,
                                    capture_output=True, timeout=300)
            if result.returncode:
                raise RuntimeError('Canvas 2D gagal: '+result.stderr.decode(errors='replace')[:540])
        if png and len(frame_list) >= 12:
            from concurrent.futures import ThreadPoolExecutor
            with ThreadPoolExecutor(max_workers=3) as pool:
                list(pool.map(render_part, (frame_list[i::3] for i in range(3))))
        else:
            render_part(frame_list)
        return
    env = dict(os.environ, OMP_NUM_THREADS='4', HEIGHT=str(height), AA=str(aa), ASPECT=plan.get('ratio', '9:16'))
    env['V10_GRADE'] = os.environ.get('ANIMATION_GRADE', '1.16,1.06,0.010,0.085')
    env['OUTLINE'] = os.environ.get('ANIMATION_OUTLINE', '1')
    with subprocess.Popen([str(RASTER), *map(str, frame_list)], cwd=str(out), env=env,
                          stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, stdin=subprocess.DEVNULL) as proc:
        try:
            if png:
                tdir = out / (target_dir or 'frames')
                tdir.mkdir(parents=True, exist_ok=True)
                cmd = ['ffmpeg', '-nostdin', '-v', 'error', '-y', '-f', 'rawvideo', '-s', '%dx%d' % (w, h),
                       '-pix_fmt', 'rgb24', '-framerate', str(fps), '-i', 'pipe:0', '-threads', '1',
                       '-atomic_writing', '1', '-start_number', str(start_number), '-compression_level', '1',
                       str(tdir / '%05d.png')]
            else:
                jpg_target = Path(jpg_target)
                jpg_target.parent.mkdir(parents=True, exist_ok=True)
                cmd = ['ffmpeg', '-nostdin', '-v', 'error', '-y', '-f', 'rawvideo', '-s', '%dx%d' % (w, h),
                       '-pix_fmt', 'rgb24', '-framerate', str(fps), '-i', 'pipe:0', '-threads', '1',
                       '-vf', 'tile=%dx1' % len(frame_list), '-q:v', '2', '-frames:v', '1', str(jpg_target)]
            subprocess.run(cmd, stdin=proc.stdout, check=True)
        finally:
            try:
                proc.stdout.close()
            except Exception:
                pass
        rc = proc.wait()
        if rc != 0:
            raise RuntimeError('raster keluar dengan kode %s' % rc)


def render_previews(out, plan):
    out = Path(out)
    bounds = frame_bounds(plan)
    total = len(plan['shots'])
    previews = []
    for i, sh in enumerate(plan['shots']):
        f0, f1 = bounds[i], bounds[i + 1]
        idx = f0 + max(0, min(f1 - f0 - 1, int((f1 - f0) * 0.45)))
        target = out / 'previews' / ('shot-%02d.jpg' % (i + 1))
        # Periksa keadaan tepat sebelum dan sesudah cut, serta titik aksi bila ada.
        cues = [int(s['at_ms']) for s in sh.get('sfx', []) if 'at_ms' in s]
        if cues:
            idx = min(f1-2, max(f0+1, f0+frame_at(cues[0], int(plan.get('fps') or 24))))
        samples = [f0,idx,f1-1]
        draw(out, plan, samples, 640, 1, png=False, jpg_target=target)
        if target.stat().st_size < 1000:
            raise RuntimeError('pratinjau kosong untuk %s' % sh['id'])
        previews.append({'shot': sh['id'], 'frame': idx, 'frames': samples, 'file': 'previews/shot-%02d.jpg' % (i + 1),
                         'bytes': target.stat().st_size})
        emit({'stage': 'previewing', 'done': i + 1, 'total': total, 'shot': sh['id']})
    dump_json(out / 'previews' / 'index.json', previews)
    return previews


def shot_cache(out, bounds, height, aa, plan):
    """Key by renderer, shot inputs, voice envelope, frame range and carried props."""
    root = os.getenv('NONU_FRAME_CACHE')
    if not root:
        return {}
    cache = Path(root)
    cache.mkdir(parents=True, exist_ok=True)
    entries = sorted((d for d in cache.iterdir() if d.is_dir()), key=lambda d:d.stat().st_mtime, reverse=True)
    used = 0
    for folder in entries:
        used += sum(p.stat().st_size for p in folder.glob('*.png'))
        if used > 2*1024**3 or time.time()-folder.stat().st_mtime > 7*86400:
            shutil.rmtree(folder, ignore_errors=True)
    result = {}
    base = hashlib.sha256(RASTER.read_bytes())
    for src in ['build_scene.py','assets_rig.py','assets_world.py','engine/exporter.py','engine/geometry.py','engine/cast.py']:
        base.update((ROOT/src).read_bytes())
    base.update(str((height, aa, plan['ratio'], plan['fps'], plan['style'],
                     os.environ.get('ANIMATION_GRADE'), os.environ.get('ANIMATION_OUTLINE'))).encode())
    voice = load_json(out/'voice.json')['lines']
    carry = []
    for index, shot in enumerate(plan['shots']):
        key = base.copy()
        payload = [shot, plan['cast'], bounds[index:index+2], carry,
                   [line['envelope'] for line in voice if line['shot']==shot['id']]]
        key.update(json.dumps(payload, sort_keys=True, separators=(',', ':')).encode())
        result[index] = cache/key.hexdigest()
        for act in shot['actions']:
            if act.get('target'):
                carry.append((act['target'],act['verb'],act['who'],shot['cast']))
    return result


def render_final(out, plan, height=1280, aa=None, resume=True, chunk=36, reuse=None):
    out = Path(out)
    bounds = frame_bounds(plan)
    n = bounds[-1]
    height = int(height)
    aa = int(aa or (2 if height >= 960 and plan.get('planner',{}).get('mode')!='ollama_local' else 1))
    t0 = time.time()
    if plan.get('artwork'):
        motion = []
        gpu = None
        if plan['artwork'].get('full_motion'):
            from full_motion import assemble
            gpu = assemble(out, plan, bounds)
        elif plan['artwork'].get('motion'):
            from face_motion import prepare
            motion = prepare(out,plan)
        if not gpu:
            subprocess.run(['node', str(ROOT.parent/'canvas/illustrated.mjs')],cwd=out,check=True,timeout=1800)
        report = dict(engine='kaggle_ltx' if gpu else 'illustrated', gpu=gpu, face_motion=motion, frames=n, fps=plan['fps'], bounds=bounds, width=plan['width'],
                      height=height, duration_ms=plan['duration_ms'], cuts=load_json(out/'cuts.json'),
                      render_seconds=round(time.time()-t0,2))
        dump_json(out/'render_report.json', report)
        return dict(frames=n,height=height,seconds=report['render_seconds'])
    if canvas_mode(plan):
        chunk = max(chunk, 60)
    frames_dir = out / 'frames'
    frames_dir.mkdir(parents=True, exist_ok=True)
    if reuse:
        for item in reuse:
            src_dir = Path(item.get('dir') or '')
            if not src_dir.is_dir():
                continue
            for f in range(int(item['start']), int(item['end'])):
                src = src_dir / ('%05d.png' % f)
                dst = frames_dir / ('%05d.png' % f)
                if src.is_file() and src.stat().st_size > 0 and not (dst.is_file() and dst.stat().st_size > 0):
                    try:
                        os.link(src, dst)
                    except Exception:
                        shutil.copyfile(src, dst)
    cache = shot_cache(out, bounds, height, aa, plan) if plan.get('source')=='nonu_v2' else {}
    reused_shots = []
    processed = 0
    rendered_chunks = 0
    for si, sh in enumerate(plan['shots']):
        a, b = bounds[si], bounds[si + 1]
        folder = cache.get(si)
        if folder and (folder/'complete').exists():
            for offset in range(b-a):
                try:
                    os.link(folder/('%05d.png' % offset), frames_dir/('%05d.png' % (a+offset)))
                except OSError:
                    break
            else:
                reused_shots.append(sh['id'])
        for j in range(a, b, chunk):
            stop = min(b, j + chunk)
            paths = [frames_dir / ('%05d.png' % f) for f in range(j, stop)]
            if resume and all(p.is_file() and p.stat().st_size > 0 for p in paths):
                processed = stop
                continue
            for p in paths:
                try:
                    p.unlink()
                except FileNotFoundError:
                    pass
            draw(out, plan, list(range(j, stop)), height, aa, png=True, target_dir='frames', start_number=j)
            if not all(p.is_file() and p.stat().st_size > 0 for p in paths):
                raise RuntimeError('frame %d..%d tidak lengkap' % (j, stop - 1))
            rendered_chunks += 1
            processed = stop
            emit({'stage': 'rendering', 'done': processed, 'total': n, 'seconds': round(time.time() - t0, 1)})
        if folder and sh['id'] not in reused_shots and shutil.disk_usage(out).free > 3*1024**3:
            try:
                folder.mkdir(exist_ok=True)
                for offset in range(b-a):
                    dst = folder/('%05d.png' % offset)
                    dst.unlink(missing_ok=True)
                    os.link(frames_dir/('%05d.png' % (a+offset)), dst)
                (folder/'complete').touch()
            except OSError:
                shutil.rmtree(folder,ignore_errors=True)
    if canvas_mode(plan):
        # A job made entirely from cached shots still needs its own cover.
        cover_frame = int(plan['fps'] * .8)
        shutil.copyfile(frames_dir / ('%05d.png' % cover_frame), out / 'cover.png')
    if processed < n:
        processed = n
    emit({'stage': 'rendering', 'done': processed, 'total': n, 'seconds': round(time.time() - t0, 1)})
    w, h = dims(height, plan.get('ratio', '9:16'))
    fps = int(plan.get('fps') or 24)
    shots = []
    for i, sh in enumerate(plan['shots']):
        shots.append({'id': sh['id'], 'start_ms': sum(int(x['ms']) for x in plan['shots'][:i]), 'ms': int(sh['ms']),
                      'start_frame': bounds[i], 'end_exclusive': bounds[i + 1],
                      'camera': sh.get('camera'), 'set': sh.get('set')})
    report = {
        'version': '6.2', 'engine': 'v6.2', 'frames': n, 'fps': fps, 'width': w, 'height': h,
        'duration_ms': int(plan.get('duration_ms') or sum(int(x['ms']) for x in plan['shots'])),
        'bounds': bounds, 'shots': shots, 'height_arg': height, 'aa': aa,
        'render_seconds': round(time.time() - t0, 2), 'rendered_chunks': rendered_chunks,
        'reused': bool(reuse or reused_shots), 'reused_shots': reused_shots, 'resumed': bool(resume), 'chunk': int(chunk),
        'engine_bin_sha256': hashlib.sha256((ENGINE / 'raster').read_bytes()).hexdigest() if not canvas_mode(plan) and (ENGINE / 'raster').is_file() else None,
        'generated_at': time.strftime('%Y-%m-%dT%H:%M:%S%z'),
    }
    dump_json(out / 'render_report.json', report)
    return {'frames': n, 'height': height, 'aa': aa, 'seconds': round(time.time() - t0, 2), 'rendered_chunks': rendered_chunks}


def main():
    cmd = sys.argv[1]
    out = Path(sys.argv[2]).resolve()
    opts = {}
    for a in sys.argv[3:]:
        if a.startswith('--'):
            k, _, v = a[2:].partition('=')
            opts[k] = v if v != '' else '1'
    plan = load_json(out / 'plan.json')
    if cmd == 'build':
        res = run_build(out, force=bool(opts.get('force')))
        emit({'stage': 'build', **res})
    elif cmd == 'preview':
        try:
            t0 = time.time()
            rb = run_build(out)
            emit({'stage': 'build', **rb})
            prev = render_previews(out, plan)
            emit({'status': 'done', 'previews': len(prev), 'build': rb, 'seconds': round(time.time() - t0, 2)})
        except Exception as exc:
            emit({'status': 'failed', 'error': str(exc)[:600]})
            sys.exit(2)
    elif cmd == 'final':
        try:
            rb = run_build(out)
            emit({'stage': 'build', **rb})
            reuse = None
            if opts.get('reuse'):
                try:
                    reuse = load_json(opts['reuse'])
                except Exception:
                    reuse = None
            res = render_final(out, plan, height=int(opts.get('height') or 1280), aa=int(opts['aa']) if 'aa' in opts else None,
                               resume=opts.get('resume', '1') != '0', chunk=int(opts.get('chunk') or 36), reuse=reuse)
            emit({'status': 'done', **res})
        except Exception as exc:
            emit({'status': 'failed', 'error': str(exc)[:600]})
            sys.exit(2)
    else:
        emit({'status': 'failed', 'error': 'perintah render tidak dikenal: %s' % cmd})
        sys.exit(2)


if __name__ == '__main__':
    main()
