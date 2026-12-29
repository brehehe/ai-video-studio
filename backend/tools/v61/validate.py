"""Kontrak data V6.1: normalisasi alias & validasi ketat rencana cerita/shot (Bagian B4)."""
import re
from common import CATALOG, need

RATIOS = ('9:16', '16:9', '1:1')


def _alias_map(section):
    out = {}
    for key, row in CATALOG[section].items():
        out[key.lower()] = key
        for a in row.get('aliases', []):
            out[str(a).lower()] = key
    return out


MOTION_ALIAS = _alias_map('motions')
CAMERA_ALIAS = _alias_map('cameras')
SFX_ALIAS = _alias_map('sfx')

TARGETLESS_OK = ('diam', 'bicara', 'tatap', 'angkat_brow', 'jalan', 'lari', 'mundur', 'mengangguk', 'tertawa', 'lambai',
                   'kaget', 'tepuk_dahi', 'garuk_kepala', 'menggeleng', 'angkat_bahu', 'menunduk', 'tepuk_tangan', 'terdiam', 'sedikit')
TARGET_REQUIRED = ('aduk','tanam','tunjuk', 'angkat', 'tekan', 'sodorkan', 'pegang', 'taruh', 'makan', 'teteskan', 'sembunyi', 'buka_tas')


def canon_motion(v):
    return MOTION_ALIAS.get(str(v or '').strip().lower(), str(v or '').strip().lower())


def canon_camera(v):
    return CAMERA_ALIAS.get(str(v or '').strip().lower(), str(v or '').strip().lower())


def canon_sfx(v):
    return SFX_ALIAS.get(str(v or '').strip().lower(), str(v or '').strip().lower())


def normalize_shot(shot, shot_id=None):
    """Normalisasi alias & nilai bawaan tanpa mengubah makna."""
    s = dict(shot or {})
    if shot_id:
        s['id'] = shot_id
    s['set'] = str(s.get('set') or '').strip().lower()
    s['light'] = str(s.get('light') or 'pagi').strip().lower()
    s['camera'] = canon_camera(s.get('camera') or 'lebar')
    s['cast'] = [str(x).strip() for x in (s.get('cast') or [])]
    s['props'] = [str(x).strip() for x in (s.get('props') or [])]
    acts = []
    for a in s.get('actions') or []:
        acts.append({
            'who': str(a.get('who') or '').strip(),
            'verb': canon_motion(a.get('verb')),
            'target': None if str(a.get('target') or 'none').strip().lower() in ('', 'none', 'null', '-') else str(a.get('target')).strip(),
            'start_ms': _int(a.get('start_ms')),
            'end_ms': _int(a.get('end_ms')),
        })
    s['actions'] = acts
    speech = []
    for sp in s.get('speech') or []:
        speech.append({
            'speaker': str(sp.get('speaker') or '').strip(),
            'words': str(sp.get('words') or '').strip(),
            'start_ms': _int(sp.get('start_ms')),
            'end_ms': _int(sp.get('end_ms')),
        })
    s['speech'] = speech
    s['sfx'] = [{'sound': canon_sfx(e.get('sound')), 'at_ms': _int(e.get('at_ms'))} for e in (s.get('sfx') or [])]
    if s.get('callout'):
        c = dict(s['callout'])
        c['text'] = str(c.get('text') or '').strip()
        c['start_ms'] = _int(c.get('start_ms'))
        c['end_ms'] = _int(c.get('end_ms'))
        c['position'] = str(c.get('position') or 'top').strip().lower()
        s['callout'] = c
    else:
        s['callout'] = None
    s['ms'] = _int(s.get('ms'))
    try:
        s['ms'] = int(round(float(shot.get('ms'))))
    except Exception:
        pass
    return s


def _int(v, default=0):
    try:
        return int(round(float(v)))
    except Exception:
        return default


def validate_shot(shot, ms=None, cast_ids=None, extra_errors=None):
    """Kembalikan daftar kesalahan untuk satu shot. cast_ids: himpunan aktor yang boleh tampil (None = semua katalog)."""
    err = list(extra_errors or [])
    s = shot
    allowed_actors = set(cast_ids) if cast_ids is not None else set(CATALOG['actors'])
    dur = ms if ms is not None else s.get('ms', 0)
    if not isinstance(dur, int) or dur < 500 or dur > 60000:
        err.append('ms shot harus bilangan bulat 500..60000')
    if s.get('set') not in CATALOG['sets']:
        err.append('set tidak tersedia: %s' % s.get('set'))
    elif s.get('light') not in CATALOG['sets'][s['set']]['lights']:
        err.append('light tidak tersedia untuk set %s: %s' % (s.get('set'), s.get('light')))
    if s.get('camera') not in CATALOG['cameras']:
        err.append('camera tidak tersedia: %s' % s.get('camera'))
    cast = [c for c in (s.get('cast') or [])]
    if not cast and s.get('set') != 'halaman' and not s.get('allow_empty_cast'):
        err.append('cast kosong; minimal 1 pemeran')
    if len(cast) > 4:
        err.append('cast maksimal 4 pemeran per shot')
    if len(set(cast)) != len(cast):
        err.append('cast duplikat')
    for c in cast:
        if c not in allowed_actors:
            err.append('cast tidak dikenal/tidak ada di manifest proyek: %s' % c)
    props = [p for p in (s.get('props') or [])]
    if s.get('layout') == 'porch' and (s.get('set') not in ('gang','halaman') or set(props) != {'bel'} or len(cast)>2):
        err.append('Bel pintu perlu dinding teras dan maksimal dua tokoh.')
    if len(set(props)) != len(props):
        err.append('props duplikat')
    for p in props:
        if p not in CATALOG['props']:
            err.append('props tidak tersedia: %s' % p)
    for a in s.get('actions') or []:
        if a.get('who') not in cast:
            err.append('aksi who=%s tidak ada di cast shot' % a.get('who'))
        v = a.get('verb')
        if v not in CATALOG['motions']:
            err.append('verb tidak tersedia: %s' % v)
        t = a.get('target')
        if v in TARGET_REQUIRED:
            if not t:
                err.append('aksi %s perlu target properti' % v)
            elif t not in props:
                err.append('target %s tidak ada di props shot' % t)
        elif v in TARGETLESS_OK and t not in (None, 'none'):
            pass  # target opsional diabaikan untuk gerak tanpa target
        st, en = a.get('start_ms'), a.get('end_ms')
        if not isinstance(st, int) or not isinstance(en, int) or st < 0 or en <= st or en > dur:
            err.append('waktu aksi %s di luar 0..%d (%s..%s)' % (v, dur, st, en))
    if len(s.get('actions') or []) > 12:
        err.append('aksi maksimal 12 per shot')
    speech = s.get('speech') or []
    if len(speech) > 4:
        err.append('speech maksimal 4 baris per shot')
    spans = []
    for sp in speech:
        if sp.get('speaker') not in (*cast, 'narrator'):
            err.append('speaker tidak dikenal: %s' % sp.get('speaker'))
        w = (sp.get('words') or '').strip()
        if not w:
            err.append('speech kosong')
        if len(w) > 200:
            err.append('speech terlalu panjang (>200 karakter)')
        st, en = sp.get('start_ms'), sp.get('end_ms')
        if not isinstance(st, int) or not isinstance(en, int) or st < 0 or en <= st or en > dur:
            err.append('waktu speech di luar 0..%d (%s..%s)' % (dur, st, en))
        else:
            spans.append((st, en, sp.get('speaker')))
    spans.sort()
    for i in range(1, len(spans)):
        if spans[i][0] < spans[i - 1][1]:
            err.append('speech tumpang tindih (%s dan %s)' % (spans[i - 1][2], spans[i][2]))
    for e in s.get('sfx') or []:
        if e.get('sound') not in CATALOG['sfx']:
            err.append('sfx tidak tersedia: %s' % e.get('sound'))
        if not isinstance(e.get('at_ms'), int) or e['at_ms'] < 0 or e['at_ms'] >= max(1, dur):
            err.append('waktu sfx di luar 0..ms: %s' % e.get('at_ms'))
    co = s.get('callout')
    if co:
        if not co.get('text') or len(co['text']) > 28:
            err.append('callout.text wajib 1..28 karakter')
        if not isinstance(co.get('start_ms'), int) or not isinstance(co.get('end_ms'), int) or not (0 <= co['start_ms'] < co['end_ms'] <= dur):
            err.append('waktu callout di luar 0..ms')
        if co.get('position') not in ('top', 'bottom', 'left', 'right'):
            err.append('callout.position tidak dikenal: %s' % co.get('position'))
    return err


def validate_project(project):
    """Validasi keseluruhan proyek (B4). Mengembalikan daftar kesalahan."""
    err = []
    if not isinstance(project, dict):
        return ['project harus objek']
    if project.get('ratio') not in RATIOS:
        err.append('ratio tidak dikenal: %s' % project.get('ratio'))
    if _int(project.get('fps')) not in (24, 30):
        err.append('fps harus 24 atau 30')
    dur = _int(project.get('duration_ms'))
    if dur < 5000 or dur > 120000:
        err.append('duration_ms harus 5000..120000 (maks 2 menit)')
    shots = project.get('shots') or []
    # Mode artwork (JSON episode / script bergambar) boleh 1 scene; itu 1 shot utuh tanpa shot penutup tambahan.
    allow_single = (project.get('planner') or {}).get('mode') == 'illustrated_script' or bool(project.get('artwork'))
    min_shots = 1 if allow_single else 2
    if not (min_shots <= len(shots) <= 24):
        err.append('jumlah shot harus %d..24' % min_shots)
    cast_manifest = project.get('cast') or []
    cast_ids = [c.get('id') for c in cast_manifest if isinstance(c, dict)]
    if len(cast_ids) != len(set(cast_ids)):
        err.append('cast manifest duplikat')
    for c in cast_manifest:
        known = c.get('id') in CATALOG['actors']
        custom = bool(c.get('custom')) and bool(c.get('rig')) and bool(c.get('shirt'))
        if not known and not custom:
            err.append('cast manifest tidak dikenal: %s' % c.get('id'))
        if c.get('voice') is not None and c.get('voice') not in {v['key'] for v in CATALOG['voices']}:
            err.append('voice tidak dikenal: %s' % c.get('voice'))
    if 'illustration' in project:
        from automatic import validate_illustration
        err.extend(validate_illustration(project['illustration'],cast_ids,shots))
    total = 0
    seen = set()
    for i, s in enumerate(shots):
        sid = s.get('id')
        if not isinstance(sid,str) or not re.fullmatch(r'[A-Za-z0-9_-]{1,48}',sid) or sid in seen:
            err.append('id shot kosong/duplikat: %s' % sid)
        seen.add(sid)
        ms = s.get('ms')
        if not isinstance(ms, int) or ms < 1000:
            err.append('%s: ms minimal 1000' % sid)
        else:
            total += ms
        err += ['%s: %s' % (sid, e) for e in validate_shot(s, ms, cast_ids)]
    if total != dur:
        err.append('total ms shot (%d) tidak sama dengan duration_ms (%d)' % (total, dur))
    return err
