"""Utilitas bersama V6.1."""
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent
CATALOG = json.loads((ROOT / 'catalog.json').read_text(encoding='utf-8'))
FPS = 24


def need(ok, msg):
    if not ok:
        raise ValueError(msg)


def load_json(path):
    return json.loads(Path(path).read_text(encoding='utf-8'))


def dump_json(path, data):
    Path(path).parent.mkdir(parents=True, exist_ok=True)
    Path(path).write_text(json.dumps(data, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')


def emit(obj):
    print(json.dumps(obj, ensure_ascii=False), flush=True)


def find_mentions(text, mapping):
    low = (text or '').lower()
    return [key for key, pat in mapping.items() if re.search(pat, low)]


def plan_fps(plan):
    return int(plan.get('fps') or 24)


def frame_at(ms, fps):
    """round(ms*fps/1000) setengah ke atas, sama dengan PHP round() dan Math.round()."""
    import math
    return int(math.floor(float(ms) * int(fps) / 1000.0 + 0.5))


_EMO = {'narrator': 'hangat', 'dika': 'ingin_tahu', 'raka': 'ceria', 'sari': 'ceria',
        'bang_udin': 'datar', 'bu_guru': 'lembut', 'bu_warung': 'ramah', 'ketua': 'tegas'}


def adapt_plan(plan):
    """Adapter V6.1 -> V6.2 (idempoten, tidak menghapus field lama). Proyek lama tetap terbaca."""
    if not isinstance(plan, dict) or plan.get('schema') in ('studio62', 'nonu_v2'):
        return plan
    fps = int(plan.get('fps') or 24)
    ratio = plan.get('ratio') or '9:16'
    dims = {'9:16': (720, 1280), '16:9': (1280, 720), '1:1': (720, 720)}.get(ratio, (720, 1280))
    shots = plan.get('shots') or []
    total = int(plan.get('duration_ms') or sum(int(s.get('ms') or 0) for s in shots))
    any_actor = any((sp.get('speaker') not in (None, 'narrator')) for sh in shots for sp in (sh.get('speech') or []))
    plan.update({
        'schema': 'studio61-adapter',
        'width': int(plan.get('width') or dims[0]), 'height': int(plan.get('height') or dims[1]),
        'target_ms': int(plan.get('target_ms') or total),
        'title_mode': plan.get('title_mode') or 'hook',
        'style_id': plan.get('style_id') or plan.get('style') or 'kampung_3d',
        'idea': plan.get('idea') or plan.get('premise') or '',
        'narrator_id': plan.get('narrator_id') or (plan.get('narrator') or {}).get('voice') or 'M2',
        'narration': plan.get('narration') or ('hybrid' if any_actor else 'single_narrator'),
        'captions': plan.get('captions') or 'burned_and_srt',
        'speaker_consistency': bool(plan.get('speaker_consistency', True)),
        'audio_required': bool(plan.get('audio_required', True)),
        'camera': plan.get('camera') or 'story_driven',
        'missing_assets': list(plan.get('missing_assets') or []),
    })
    opts = plan.get('options') if isinstance(plan.get('options'), dict) else {}
    opts.setdefault('callouts', False)
    opts['fps'] = fps
    opts.setdefault('title_mode', plan['title_mode'])
    plan['options'] = opts
    prev, cum = 0, 0
    for i, sh in enumerate(shots):
        cum += int(sh.get('ms') or 0)
        end = frame_at(cum, fps)
        if i == len(shots) - 1:
            end = frame_at(total, fps)
        if end <= prev:
            end = prev + 1
        cam = sh.get('camera') or 'lebar'
        sh.setdefault('start_frame', prev)
        sh.setdefault('end_exclusive', end)
        sh.setdefault('scene_id', 'scene_%d' % (i // 2 + 1))
        sh.setdefault('shot_id', sh.get('id'))
        sh.setdefault('intent', 'detail' if cam == 'detail_benda' else ('reaction' if cam == 'reaksi' else 'dialogue'))
        sh.setdefault('subject_ids', list(sh.get('cast') or []))
        sh.setdefault('framing', cam)
        sh.setdefault('look_at', 'subject')
        sh.setdefault('pose_in', {'state': 'mulai'})
        sh.setdefault('pose_out', {'state': 'selesai'})
        sh.setdefault('handoff', [])
        sh.setdefault('caption_safe_area', {'x': [0.07, 0.93], 'y': [0.72, 0.81]})
        for sp in sh.get('speech') or []:
            sp.setdefault('text_display', sp.get('words'))
            sp.setdefault('text_spoken', sp.get('spoken') or sp.get('words'))
            sp.setdefault('emotion', _EMO.get(sp.get('speaker'), 'netral'))
            sp.setdefault('locked', True)
            if sp.get('measured_ms') is None and sp.get('end_ms') is not None and sp.get('start_ms') is not None:
                sp['measured_ms'] = max(0, int(sp['end_ms']) - int(sp['start_ms']))
        prev = end
    return plan
