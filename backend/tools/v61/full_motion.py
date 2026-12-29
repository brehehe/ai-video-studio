"""Validate Kaggle clips and retime them to the project's exact scene boundaries."""
import json
import subprocess
from pathlib import Path

from common import dump_json, emit, load_json
from ltx_kernel import MODEL, REVISION


def inspect_clip(path, expected):
    info = json.loads(subprocess.check_output([
        'ffprobe', '-v', 'error', '-count_frames', '-select_streams', 'v:0',
        '-show_entries', 'stream=width,height,nb_read_frames,codec_name', '-of', 'json', str(path)
    ], timeout=90))['streams'][0]
    if (info['codec_name'] != 'h264' or int(info['nb_read_frames']) != expected
            or not 2 <= expected <= 161 or max(info['width'], info['height']) > 1024):
        raise RuntimeError(f'Klip GPU tidak valid: {path.name}')
    pixels = subprocess.check_output([
        'ffmpeg', '-v', 'error', '-i', str(path), '-vf', 'scale=48:48,format=gray',
        '-f', 'rawvideo', '-'], timeout=90)
    size = 48 * 48
    diffs = [sum(abs(a-b) for a, b in zip(pixels[:size], pixels[k:k+size])) / size
             for k in range(size, len(pixels), size)]
    if not diffs or max(diffs) < 1:
        raise RuntimeError(f'Klip GPU tidak menunjukkan gerakan: {path.name}')
    return dict(width=info['width'], height=info['height'], change=round(max(diffs), 2))


def assemble(out, plan, bounds):
    out = Path(out)
    clips = out.parent/'kaggle'/'clips'
    meta = load_json(clips/'motion_result.json')
    if (meta.get('model') != MODEL or meta.get('revision') != REVISION or not meta.get('gpu')
            or len(meta['clips']) != len(plan['shots'])):
        raise RuntimeError('Hasil Kaggle tidak sesuai proyek.')
    fps, w, h = plan['fps'], plan['width'], plan['height']
    cmd = ['ffmpeg', '-v', 'error', '-nostdin', '-y', '-filter_complex_threads', '3']
    filters, cuts, labels = [], [], []
    timeline = out.parent/'cache'/'cuts.json'
    # Full Motion AI tidak boleh memakai foto diam; edit timeline lama (jika ada) diabaikan kecuali no_stills=false eksplisit.
    no_stills = bool(plan.get('artwork', {}).get('no_stills', True))
    edits = load_json(timeline) if (timeline.is_file() and not no_stills) else {}
    sources = load_json(out/'nonu_input.json')['scenes'] if edits else []
    ranges = plan['artwork'].get('motion_ranges') or []
    for i, clip in enumerate(meta['clips']):
        path = clips/f'motion_{i+1}.mp4'
        frames = int(clip['frames'])
        if clip['name'] != path.name:
            raise RuntimeError('Urutan klip GPU salah.')
        metrics = inspect_clip(path, frames)
        length = bounds[i+1] - bounds[i]
        cuts.append(dict(scene=i+1, start=bounds[i], end=bounds[i+1], source_frames=frames,
                         stills=False, **metrics))
        start, stop = 0, frames
        if i < len(ranges) and ranges[i]:
            start = int(frames*ranges[i]['start']/100)
            stop = min(frames,max(start+2,round(frames*ranges[i]['end']/100)))
        parts = edits.get(str(i+1)) or [dict(start=start,stop=stop,length=length)]
        if sum(piece['length'] for piece in parts) != length:
            raise ValueError('Durasi potongan tidak sesuai adegan.')
        cuts[-1]['segments'] = parts
        for piece in parts:
            idx = len(labels)
            labels.append(f'[v{idx}]')
            count = int(piece['length'])
            photo = piece.get('photo')
            source = sources[i]['illustration_path'] if photo else path
            cmd.extend(['-threads', '2', '-i', str(source)])
            crop = ''
            if 'crop' in piece:
                cw,ch,x,y = map(int,piece['crop'])
                crop = f'crop={cw}:{ch}:{x}:{y},'
            if photo:
                time_filter = f'loop=loop={count}:size=1:start=0,settb=AVTB,setpts=N/({fps}*TB),'
            else:
                begin, end = int(piece['start']), int(piece['stop'])
                if not 0 <= begin < end <= frames:
                    raise ValueError('Rentang gerakan tidak valid.')
                time_filter = (f'trim=start_frame={begin}:end_frame={end},settb=AVTB,'
                               f'setpts=N*{count}/({end-begin}*{fps}*TB),')
            filters.append(
                f'[{idx}:v]{time_filter}fps={fps},tpad=stop_mode=clone:stop_duration=2,'
                f'trim=end_frame={count},setpts=PTS-STARTPTS,{crop}'
                f'scale={w}:{h}:force_original_aspect_ratio=increase:flags=lanczos,'
                f'crop={w}:{h},setsar=1,format=yuv420p[v{idx}]')
        emit({'stage':'rendering', 'done':bounds[i], 'total':bounds[-1]})
    filters.append(''.join(labels) + f'concat=n={len(labels)}:v=1:a=0[out]')
    subprocess.run(cmd + ['-filter_complex', ';'.join(filters), '-map', '[out]', '-an',
                          '-c:v', 'libx264', '-threads', '4', '-preset', 'veryfast', '-crf', '15',
                          '-r', str(fps), 'artwork.mp4'], cwd=out, check=True, timeout=1500)
    # Audio-driven mouth movement for the active speaker on the full-motion video.
    lip = {'applied': False, 'reason': 'not-run'}
    try:
        from lip_sync import apply_lip_sync
        lip = apply_lip_sync(out, plan, bounds)
    except Exception as exc:
        raise RuntimeError('Lip sync gagal: ' + str(exc)[:300]) from exc
    meta['lip_sync'] = lip
    subprocess.run(['ffmpeg','-v','error','-y','-i','artwork.mp4','-frames:v','1','poster.png'],
                   cwd=out, check=True, timeout=60)
    dump_json(out/'cuts.json', cuts)
    emit({'stage':'rendering','done':bounds[-1], 'total':bounds[-1]})
    return meta
