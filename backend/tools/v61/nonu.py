"""NONU Studio v2.0 — builder rencana dari proyek NONU (scene, karakter kustom, ilustrasi).
Analisis ilustrasi lokal CPU (FFmpeg + NumPy, tanpa jaringan): palet, cahaya/suasana, horizon, sisi subjek.
Menghasilkan plan.json yang kompatibel dengan engine V6.2 (cast kustom, style human_realistic, palette/blocking).
"""
import json
import math
import os
import re
import subprocess
import tempfile
import sys
import zlib
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
from common import CATALOG, dump_json, emit, load_json  # noqa: E402

FFMPEG = os.environ.get('ANIMATION_FFMPEG', '/usr/bin/ffmpeg')
SET_LIGHTS = {k: v.get('lights', ['pagi']) for k, v in CATALOG.get('sets', {}).items()}


# --------------------------------------------------------------------------- utilitas warna
def rgb_to_hex(rgb):
    return ''.join('%02X' % int(max(0, min(255, round(float(c) * 255)))) for c in rgb)


def hex_to_rgb(h):
    h = str(h or '888888').lstrip('#!')
    return np.array([int(h[i:i + 2], 16) / 255.0 for i in (0, 2, 4)], dtype=np.float32)


def _clamp_rgb(rgb, lo=0.0, hi=1.0):
    return np.clip(rgb, lo, hi)


def _rgb_lum(rgb):
    return float(0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2])


def _adjust_palette_for_light(pal, light):
    out = dict(pal)
    for k in ('sky', 'ground', 'far', 'grass'):
        if k not in out:
            continue
        c = hex_to_rgb(out[k])
        if light == 'malam':
            c = c * 0.34 + np.array([0.02, 0.03, 0.07], dtype=np.float32)
        elif light == 'mendung':
            g = float(c.mean())
            c = c * .72 + g * .28
            c = c * .88
        elif light == 'sore':
            c = c * np.array([1.04, .96, .86], dtype=np.float32)
        elif light == 'siang':
            c = np.clip(c * 1.05 + .02, 0, 1)
        elif light == 'pagi':
            c = np.clip(c * 1.02 + .015, 0, 1)
        out[k] = rgb_to_hex(c)
    return out


# --------------------------------------------------------------------------- analisis ilustrasi
def analyze_image(path):
    """Ekstraksi lokal: palet/langit-tanah, kecerahan, kehangatan, horizon, sisi subjek, saran kamera/cahaya."""
    p = Path(path)
    if not p.is_file():
        raise FileNotFoundError('ilustrasi tidak ditemukan: %s' % path)
    W, H = 48, 64
    raw = subprocess.check_output([FFMPEG, '-nostdin', '-v', 'error', '-i', str(p), '-vf',
                                   'scale=%d:%d:flags=area,format=rgb24' % (W, H), '-frames:v', '1', '-f', 'rawvideo', '-'])
    arr = np.frombuffer(raw, dtype=np.uint8)
    if arr.size < W * H * 3:
        raise RuntimeError('gambar tidak dapat didekode: %s' % p.name)
    arr = arr[:W * H * 3].reshape(H, W, 3).astype(np.float32) / 255.0
    lum = 0.299 * arr[..., 0] + 0.587 * arr[..., 1] + 0.114 * arr[..., 2]
    top = arr[:max(4, H // 4)].reshape(-1, 3).mean(axis=0)
    bottom = arr[-max(6, H // 4):].reshape(-1, 3).mean(axis=0)
    # horizon: baris dengan perubahan warna/luminansi terbesar di rentang 18%..82%
    row_mean = arr.mean(axis=1)
    diffs = np.abs(np.diff(row_mean, axis=0)).sum(axis=1) + np.abs(np.diff(lum.mean(axis=1))) * 1.5
    lo, hi = int(H * 0.18), int(H * 0.82)
    horizon_row = int(lo + np.argmax(diffs[lo:hi])) if hi > lo else H // 2
    horizon_ratio = round(1.0 - horizon_row / float(H), 3)  # 0.5 = tengah; makin besar = langit makin banyak
    # energi tepi di pita tengah → sisi subjek
    band = lum[int(H * .18):int(H * .82)]
    ex = np.abs(np.diff(band, axis=1)).mean(axis=0)
    ey = np.abs(np.diff(band, axis=0)).mean(axis=1)
    col_ek = ex + ey.mean() * .4
    third = W // 3
    l_e = float(col_ek[:third].sum())
    c_e = float(col_ek[third:2 * third].sum())
    r_e = float(col_ek[2 * third:].sum())
    tot = l_e + c_e + r_e + 1e-6
    side_scores = {'left': l_e / tot, 'center': c_e / tot, 'right': r_e / tot}
    subject_side = max(side_scores, key=side_scores.get)
    if max(side_scores.values()) < 0.38:
        subject_side = 'center'
    # kuantisasi warna dominan (k-means deterministik kasar)
    pix = arr.reshape(-1, 3)
    lum_pix = 0.299 * pix[:, 0] + 0.587 * pix[:, 1] + 0.114 * pix[:, 2]
    order = np.argsort(lum_pix)
    centers = np.stack([
        pix[order[int(len(order) * 0.08)]],
        pix[order[int(len(order) * 0.35)]],
        pix[order[int(len(order) * 0.65)]],
        pix[order[int(len(order) * 0.92)]],
    ]).astype(np.float32)
    for _ in range(6):
        d = ((pix[:, None, :] - centers[None, :, :]) ** 2).sum(axis=2)
        lab = d.argmin(axis=1)
        for k in range(4):
            sel = pix[lab == k]
            if len(sel) > 0:
                centers[k] = sel.mean(axis=0)
    counts = np.bincount(lab, minlength=4)
    dom = [(rgb_to_hex(centers[k]), round(float(counts[k]) / len(pix), 3)) for k in np.argsort(-counts)]
    lum_mean = float(lum.mean())
    sat = float((arr.max(axis=2) - arr.min(axis=2)).mean())
    warm = float(arr[..., 0].mean() - arr[..., 2].mean())
    green_bottom = float(bottom[1] - (bottom[0] + bottom[2]) / 2.0)
    # suasana/cahaya
    if lum_mean < 0.30:
        light = 'malam'
    elif warm > 0.085 and lum_mean < 0.70:
        light = 'sore'
    elif lum_mean > 0.66 and warm < 0.055 and sat > 0.12:
        light = 'siang'
    elif lum_mean < 0.52 and sat < 0.16:
        light = 'mendung'
    else:
        light = 'pagi'
    if light == 'malam' and lum_mean > 0.22:
        light = 'sore'
    if warm > 0.11 and light == 'pagi':
        light = 'sore'
    sky_col = _clamp_rgb(top * 1.05 + 0.03, 0.12, 0.96)
    ground_col = _clamp_rgb(bottom, 0.10, 0.92)
    far_col = _clamp_rgb((top * 0.45 + bottom * 0.55) * 0.92, 0.10, 0.88)
    grass_col = ground_col if green_bottom > 0.015 else _clamp_rgb(ground_col * np.array([0.92, 0.98, 0.88]), 0.10, 0.90)
    palette = {
        'sky': rgb_to_hex(sky_col), 'ground': rgb_to_hex(ground_col),
        'far': rgb_to_hex(far_col), 'grass': rgb_to_hex(grass_col),
    }
    mood = {'malam': 'malam sunyi', 'sore': 'sore hangat', 'siang': 'siang cerah',
            'pagi': 'pagi segar', 'mendung': 'mendung lembut'}[light]
    camera_hint = 'dekat' if horizon_ratio < 0.42 else ('lebar' if horizon_ratio > 0.62 else 'dua_tokoh')
    return {
        'file': p.name, 'width': int(W), 'height': int(H), 'brightness': round(lum_mean, 3),
        'saturation': round(sat, 3), 'warmth': round(warm, 3), 'green_bottom': round(green_bottom, 3),
        'horizon_ratio': horizon_ratio, 'subject_side': subject_side, 'side_scores': {k: round(v, 3) for k, v in side_scores.items()},
        'light': light, 'mood': mood, 'camera_hint': camera_hint, 'palette': palette,
        'dominant_colors': [c for c, _ in dom], 'method': 'local-cpu-ffmpeg-numpy',
        'note': 'Ilustrasi dipakai sebagai acuan palet, suasana cahaya, komposisi/blocking, dan saran kamera; elemen akhir dirender seragam mengikuti gaya proyek.',
    }


# --------------------------------------------------------------------------- pilihan set/cahaya/kamera
def choose_set(text, analysis=None, scene_order=1):
    low = (text or '').lower()
    rules = [
        (r'kelas|sekolah|guru|belajar|papan tulis|murid|ujian', 'kelas'),
        (r'dapur|masak|memasak|wajan|kompor|menggoreng|sayur|garam|rese[p]?', 'dapur'),
        (r'kebun|menanam|berkebun|panen|sawah|lahan|bibit', 'kebun'),
        (r'lapangan|bola|olahraga|sepak|peluit|gawang|skor', 'lapangan'),
        (r'halaman|rumah|pohon|taman|pagar|bayangan|teras', 'halaman'),
        (r'bakso|gerobak|warung|pasar|kampung|gang|jalan|penjual|pedagang', 'gang'),
    ]
    for pat, sid in rules:
        if re.search(pat, low) and sid in SET_LIGHTS:
            return sid
    if analysis:
        pal = analysis.get('palette') or {}
        g = hex_to_rgb(pal.get('grass', '888888'))
        if analysis.get('green_bottom', 0) > 0.04 and 'halaman' in SET_LIGHTS:
            return 'halaman' if scene_order % 2 == 1 else ('kebun' if 'kebun' in SET_LIGHTS else 'halaman')
        if _rgb_lum(g) < 0.35 and 'gang' in SET_LIGHTS:
            return 'gang'
    return 'gang' if 'gang' in SET_LIGHTS else next(iter(SET_LIGHTS))


def choose_light(text, set_id, analysis=None):
    low = (text or '').lower()
    allowed = SET_LIGHTS.get(set_id, ['pagi'])
    for word, light in (('malam', 'malam'), ('mendung', 'mendung'), ('hujan', 'mendung'),
                        ('sore', 'sore'), ('petang', 'sore'), ('senja', 'sore'),
                        ('siang', 'siang'), ('pagi', 'pagi')):
        if word in low and light in allowed:
            return light
    if analysis and analysis.get('light') in allowed:
        return analysis['light']
    for fallback in ('sore', 'pagi', 'siang'):
        if fallback in allowed:
            return fallback
    return allowed[0]


def choose_camera(scene_idx, total_scenes, cast_ids, analysis=None, order=1):
    n = len(cast_ids)
    if n == 0:
        return 'lebar'
    if analysis:
        side = analysis.get('subject_side')
        hint = analysis.get('camera_hint')
        if n == 1:
            return 'dekat' if hint == 'dekat' or scene_idx > 0 else ('lebar' if hint == 'lebar' else 'dekat')
        if n >= 3:
            return 'lebar' if scene_idx == 0 else 'gerak_mendekat'
        if scene_idx == 0:
            return 'lebar' if hint == 'lebar' else 'dua_tokoh'
        if hint == 'dekat':
            return 'dekat'
        if side in ('left', 'right') and scene_idx % 3 == 1:
            return 'dekat'
        return 'dua_tokoh' if scene_idx % 2 == 1 else 'gerak_mendekat'
    if n == 1:
        return 'dekat' if scene_idx == 0 else ('reaksi' if scene_idx % 4 == 3 else 'dekat')
    if n >= 3:
        return 'lebar' if scene_idx == 0 else 'gerak_mendekat'
    cycle = ['dua_tokoh', 'dekat', 'dua_tokoh', 'gerak_mendekat']
    return 'lebar' if scene_idx == 0 and total_scenes >= 3 else cycle[scene_idx % len(cycle)]


# --------------------------------------------------------------------------- teks → ucapan & aksi
def _norm_name(s):
    s = str(s or '').strip().lower().lstrip('@')
    s = re.sub(r'[^\w\s]', '', s, flags=re.UNICODE)
    return re.sub(r'\s+', ' ', s).strip()


def build_alias_map(characters):
    amap = {}
    for c in characters:
        names = [c.get('name'), c.get('label')] + list(c.get('aliases') or [])
        for n in names:
            k = _norm_name(n)
            if k:
                amap[k] = c['id']
                amap[k.replace(' ', '')] = c['id']
    return amap


def _match_speaker(prefix, amap):
    k = _norm_name(prefix)
    if k in ('narator', 'narrator', 'pengisi suara narator'):
        return 'narrator'
    if k in amap:
        return amap[k]
    if k.replace(' ', '') in amap:
        return amap[k.replace(' ', '')]
    return None


def extract_speech(narration, characters, cast_ids, scene_order=1):
    amap = build_alias_map(characters)
    text = str(narration or '').strip()
    if not text:
        return []
    # token pembicara yang dikenal (untuk memecah dialog beruntun dalam satu baris)
    tokens = ['Narator', 'narrator', 'NARRATOR']
    for c in characters:
        for nm in [c.get('name'), c.get('label')] + list(c.get('aliases') or []):
            nm = str(nm or '').strip().lstrip('@')
            if nm and len(nm) >= 2:
                tokens.append(nm)
    tokens = sorted(set(tokens), key=len, reverse=True)
    inline = re.compile(r'(?=(?:^|\s)@?(?:' + '|'.join(re.escape(t) for t in tokens) + r')\s*[:：])', re.IGNORECASE)
    raw_lines = [l.strip() for l in re.split(r'\n+', text) if l.strip()]
    expanded = []
    for line in raw_lines:
        marked = inline.split(line)
        if len(marked) > 1:
            # re.split dengan lookahead: potongan pertama bisa kosong
            for seg in marked:
                seg = seg.strip()
                if seg:
                    expanded.append(seg)
        else:
            expanded.append(line)
    out = []
    for raw in expanded:
        who = None
        spoken = raw
        m = re.match(r'^@?([A-Za-zÀ-ÿ][\w .\'-]{1,40}?)\s*[:：]\s*(.*)$', raw, re.UNICODE)
        if m:
            cand = _match_speaker(m.group(1), amap)
            if cand:
                who = cand
                spoken = m.group(2).strip()
        if who is None and len(cast_ids) == 1 and re.match(r'^["“\']', raw):
            who = cast_ids[0]
            spoken = raw
        spoken = spoken.strip().strip('"“”\'').strip()
        spoken = re.sub(r'\([^)]*\)', ' ', spoken)  # abaikan arahan panggung dalam tanda kurung
        spoken = re.sub(r'\s+', ' ', spoken).strip()
        if not spoken:
            continue
        who = who or 'narrator'
        # pecah kalimat panjang (maks ~150 karakter) agar subtitle tetap nyaman
        sentences = re.split(r'(?<=[.!?…])\s+', spoken)
        buf = ''
        pieces = []
        for sent in sentences:
            cand = (buf + ' ' + sent).strip()
            if buf and len(cand) > 150:
                pieces.append(buf)
                buf = sent
            else:
                buf = cand
        if buf:
            pieces.append(buf)
        for piece in pieces:
            piece = piece[:200].strip()
            if piece:
                out.append({'speaker': who, 'words': piece})
    # maksimum 4 baris per shot: gabungkan dengan baris sebelumnya
    while len(out) > 4:
        last = out.pop()
        if out[-1]['speaker'] == last['speaker']:
            out[-1]['words'] = (out[-1]['words'] + ' ' + last['words']).strip()[:200]
        else:
            out.append(last)
            break
    if len(out) > 4:
        raise ValueError('Maksimal empat ucapan per adegan. Pisahkan dialog agar semua kalimat terdengar.')
    return out


GESTURE_RULES = [
    (r'kaget|terkejut|wow|tiba-tiba', ['kaget', 'angkat_brow']),
    (r'sedih|menangis|kecewa|murung', ['menunduk', 'terdiam']),
    (r'marah|kesal|jengkel', ['menggeleng', 'menunduk']),
    (r'malu|tersipu|grogi', ['menunduk', 'angkat_bahu']),
    (r'bingung|heran|garuk', ['garuk_kepala', 'angkat_bahu']),
    (r'tertawa|senang|gembira|ceria|tersenyum|ramah|memesan|membeli', ['tertawa', 'mengangguk']),
    (r'menunjuk|menunjukkan|yakin', ['angkat_brow', 'mengangguk']),
    (r'melambai|berpamitan|menyambut', ['lambai', 'mengangguk']),
    (r'berpikir|merenung|tenang', ['tatap', 'mengangguk']),
    (r'makan|menyantap', ['mengangguk', 'sedikit']),
]


def gestures_for(action_emotion, idx=0):
    low = str(action_emotion or '').lower()
    verbs = []
    for pat, items in GESTURE_RULES:
        if re.search(pat, low):
            verbs = list(items)
            break
    if not verbs:
        verbs = ['mengangguk', 'angkat_brow']
    return verbs[:2]


PROP_RULES = [
    (r'bakso|gerobak', ['gerobak']),
    (r'bakso|mangkok|mangkuk|kuah', ['mangkok']),
    (r'kuah|sendok', ['sendok']),
    (r'baskom', ['baskom']),
    (r'bola|sepak', ['bola']),
    (r'peluit', ['peluit']),
    (r'buku', ['buku']),
    (r'penghapus', ['penghapus']),
    (r'\btas\b', ['tas']),
    (r'tali', ['tali']),
    (r'sepatu', ['sepatu']),
]


def props_for(text):
    low = str(text or '').lower()
    props = []
    for pat, items in PROP_RULES:
        if re.search(pat, low):
            for it in items:
                if it in CATALOG.get('props', {}) and it not in props:
                    props.append(it)
    return props[:3]


def sfx_for(text, set_id):
    low = str(text or '').lower()
    sfx = []
    if re.search(r'bel\b|pintu', low) and 'bel' in CATALOG.get('sfx', {}):
        sfx.append({'sound': 'bel', 'at_ms': 0})
    if re.search(r'langkah|datang|jalan|menghampiri', low) and 'langkah' in CATALOG.get('sfx', {}):
        sfx.append({'sound': 'langkah', 'at_ms': 0})
    if re.search(r'makan|memesan|membeli|bakso|kuah', low) and 'sendok' in CATALOG.get('sfx', {}):
        sfx.append({'sound': 'sendok', 'at_ms': 0})
    return sfx[:2]


# --------------------------------------------------------------------------- builder utama
def transcribe(recording):
    with tempfile.TemporaryDirectory() as td:
        wav = Path(td)/'take.wav'
        with open(recording,'rb') as source:
            subprocess.run([FFMPEG,'-nostdin','-v','error','-protocol_whitelist','pipe','-i','pipe:0',
                            '-vn','-ac','1','-ar','16000','-t','21',str(wav)],stdin=source,timeout=30,check=True)
        subprocess.run(['/opt/whisper.cpp/build/bin/whisper-cli','-m','/opt/whisper.cpp/models/ggml-base.bin',
                        '-l','id','-t','4','-np','-otxt','-of',str(wav),'-f',str(wav)],
                       stdout=subprocess.DEVNULL,timeout=90,check=True)
        text = ' '.join(Path(str(wav)+'.txt').read_text().split())
        if not text or len(text)>200:
            raise ValueError('Transkrip kosong atau melebihi 200 karakter. Isi teks adegan secara manual.')
        return text


def build_plan(out_dir):
    out = Path(out_dir)
    data = load_json(out / 'nonu_input.json')
    project = data.get('project') or {}
    opts = project.get('options') or {}
    characters = data.get('characters') or []
    char_by_id = {c['id']: c for c in characters}
    scenes = data.get('scenes') or []
    if not scenes:
        raise ValueError('Proyek tidak memiliki scene.')
    style = project.get('visual_style') or '3d_cartoon'
    if style not in ('3d_cartoon', '2d_cartoon', 'human_realistic'):
        style = '3d_cartoon'
    fps = int(opts.get('fps') or 30)
    seed = zlib.crc32(str(project.get('id') or project.get('title') or 'nonu').encode('utf-8')) & 0x7fffffff
    title = str(project.get('title') or 'Video NONU').strip()[:80]
    title_text = str(opts.get('title_text') or '').strip()[:120] or title
    narrator_voice = opts.get('narrator_voice') or 'M2'
    if narrator_voice not in {v['key'] for v in CATALOG.get('voices', [])}:
        narrator_voice = 'M2'
    title_mode = opts.get('title_mode') if opts.get('title_mode') in ('hook', 'none') else 'hook'

    emit({'stage': 'storyboard', 'message': 'Menganalisis ilustrasi & menyusun adegan…'})

    analyses = []
    shots = []
    speech_speakers = set()
    total_scenes = len(scenes)

    def make_shot(sid, ms, set_id, light, cast, props, camera, actions, speech, scene_order,
                  palette=None, blocking=None, allow_empty=False, kind='scene', extra=None):
        speech_out = []
        for i, sp in enumerate(speech[:4]):
            n = max(1, len(speech[:4]))
            a = int(round(ms * (.08 + .84 * i / n)))
            b = int(round(ms * (.08 + .84 * (i + 1) / n))) - 80
            a = max(30, min(ms - 250, a))
            b = max(a + 250, min(ms - 40, b))
            speech_out.append({'speaker': sp['speaker'], 'words': sp['words'], 'start_ms': a, 'end_ms': b})
            if sp['speaker'] != 'narrator':
                speech_speakers.add(sp['speaker'])
        acts = []
        ncast = max(1, len(cast))
        for ci, cid in enumerate(cast):
            for gi, verb in enumerate(actions.get(cid, ['mengangguk'])):
                if verb not in CATALOG.get('motions', {}):
                    verb = 'mengangguk'
                st = int(ms * min(.62, .18 + gi * .28 + ci * .04))
                en = int(ms * min(.94, .84 - gi * .12))
                if en - st < 250:
                    st, en = int(ms * .25), int(ms * .82)
                acts.append({'who': cid, 'verb': verb, 'target': None, 'start_ms': st, 'end_ms': en})
        if not acts and cast:
            acts.append({'who': cast[0], 'verb': 'mengangguk', 'target': None, 'start_ms': int(ms * .25), 'end_ms': int(ms * .8)})
        shot = {
            'id': sid, 'ms': int(ms), 'set': set_id, 'light': light, 'cast': list(cast), 'props': list(props),
            'camera': camera, 'actions': acts, 'speech': speech_out, 'sfx': [],
            'callout': None, 'scene_order': scene_order, 'kind': kind,
            'start_frame': 0, 'end_exclusive': 0,
        }
        if palette:
            shot['palette'] = palette
        if blocking:
            shot['blocking'] = blocking
        if allow_empty:
            shot['allow_empty_cast'] = True
        if extra:
            shot.update(extra)
        return shot

    carrier = None
    for idx, sc in enumerate(scenes):
        sid = 's%d' % (idx + 1)
        order = int(sc.get('scene_order') or (idx + 1))
        text = str(sc.get('narration_text') or '').strip()
        dur_ms = int(round(float(sc.get('duration_sec') or 5.0) * 1000))
        dur_ms = max(1800, dur_ms)
        cast = [c for c in (sc.get('character_ids') or []) if c in char_by_id]
        # batasi maksimum 3 pemeran per shot (engine mendukung 4)
        if len(cast)>4:
            raise ValueError('Maksimal empat pemeran dalam satu adegan. Pilih pemeran di editor.')
        if sc.get('recording') and text=='[Transkripsi otomatis]':
            speaker = char_by_id[cast[0]]['name'] if len(cast)==1 else 'Narator'
            text = speaker + ': ' + transcribe(sc['recording'])
        analysis = None
        ill = sc.get('illustration_path')
        if ill and Path(ill).is_file():
            try:
                analysis = analyze_image(ill)
            except Exception as exc:
                analysis = {'error': str(exc), 'file': Path(ill).name, 'method': 'failed'}
        analyses.append({'scene_order': order, 'analysis': analysis, 'set': None, 'light': None, 'camera': None, 'speech': [], 'cast': cast})
        direction = sc.get('direction') or {}
        visual = (sc.get('vision') or {}).get('description', '')
        hints = ' '.join([text, sc.get('action_emotion') or '', direction.get('illustration') or '', visual])
        set_id = direction.get('location') if direction.get('location') in SET_LIGHTS else choose_set(hints, analysis, order)
        light = choose_light(hints, set_id, analysis)
        palette = _adjust_palette_for_light(analysis['palette'], light) if analysis and analysis.get('palette') else None
        camera = direction.get('camera') or choose_camera(idx, total_scenes, cast, analysis, order)
        if camera not in CATALOG['cameras'] or (camera == 'dua_tokoh' and len(cast) < 2):
            camera = 'dekat' if cast else 'lebar'
        blocking = None
        if analysis and len(cast) >= 2:
            side = analysis.get('subject_side')
            if side == 'right':
                xs = [.56, -.56, 0.0]
            elif side == 'center':
                xs = [-.42, .42, 0.0]
            else:
                xs = [-.56, .56, 0.0]
            if len(cast) <= 2:
                blocking = {cast[i]: xs[i] for i in range(len(cast))}
        emotion = str(sc.get('action_emotion') or 'berbicara dan bereaksi')
        actions = {cid: gestures_for(emotion, i) for i, cid in enumerate(cast)}
        art = direction.get('art') if opts.get('artwork') else None
        if art:
            if not ill or not Path(ill).is_file():
                raise ValueError('Gambar adegan %s tidak tersedia.' % order)
            speakers = {c['name']: c['id'] for c in characters}
            speakers['Narator'] = 'narrator'
            speech = [dict(speaker=speakers[line['speaker']], words=line['words']) for line in art['lines']]
        else:
            speech = extract_speech(text, characters, cast, order)
        if len(cast) == 1 and sc.get('recording') and ':' not in text and speech:
            speech[0]['speaker'] = cast[0]
        props = props_for(hints)
        named = {c['id']: c['name'] for c in characters if c['id'] in cast}
        if any(name.lower() in emotion.lower() for name in named.values()):
            actions = {cid:['tatap'] for cid in cast}
        for cid, name in named.items():
            part = re.search(r'(?<!\w)' + re.escape(name) + r'\b([^.,;!?]{0,85})', emotion + '. ' + text, re.I)
            personal = part.group(1) if part else (emotion if len(cast)==1 else '')
            if personal:
                actions[cid] = gestures_for(personal)
                if re.search(r'berjalan|melangkah|berlari', personal, re.I):
                    actions[cid].insert(0, 'lari' if 'berlari' in personal.lower() else 'jalan')
                if re.search(r'(bawa|mengangkat|memegang|menenteng).*baskom', personal, re.I):
                    carrier = cid
        if re.search(r'menaruh|meletakkan|menurunkan', emotion, re.I):
            carrier = None
        if carrier in cast:
            explicit = (emotion + ' ' + text).lower().replace('mangkuk', 'mangkok')
            props = (['baskom'] + [p for p in props if p != 'baskom' and
                                   (p not in ('mangkok', 'sendok') or p in explicit)])[:3]
        ms = max(1600, min(20000, dur_ms))
        shot = make_shot(sid, ms, set_id, light, cast, props, camera, actions, speech, order,
                         palette=palette, blocking=blocking, allow_empty=(len(cast) == 0),
                         extra={'action_emotion': emotion, 'has_illustration': bool(analysis and not analysis.get('error'))})
        if sc.get('recording'):
            if len(speech) != 1:
                raise ValueError('Gunakan satu baris suara per adegan untuk rekaman sendiri.')
            shot['recorded'] = True
        if carrier in cast:
            shot['actions'].append(dict(who=carrier, verb='pegang', target='baskom', start_ms=0, end_ms=ms))
        # sfx pada waktu absolut shot
        for e in (sfx_for(hints, set_id) if opts.get('sfx',True) else []):
            at = int(round(ms * .18)) if e['sound'] != 'sendok' else int(round(ms * .25))
            shot['sfx'].append({'sound': e['sound'], 'at_ms': max(40, min(ms - 40, at))})
        if art:
            shot['art'] = art
            sound = art.get('sfx', '').lower()
            shot['sfx'] = []
            if sound:
                shot['sfx'] = [dict(sound=k, at_ms=int(ms*u)) for k,u,pat in [
                    ('burung',.025,r'burung|kicau'), ('didih',.28,r'didih|kuah|rebus'),
                    ('sendok',.71,r'centong|sendok|denting|garpu'), ('langkah',.16,r'langkah'),
                    ('ketuk',.51,r'ketuk'), ('bel',.60,r'\bbel\b')] if re.search(pat,sound)]
        shots.append(shot)
        analyses[-1].update({'set': set_id, 'light': light, 'camera': camera, 'speech': speech, 'cast': cast,
                             'palette_override': palette, 'blocking': blocking,
                             'props': props, 'action_emotion': emotion})

    # ---- intro / outro opsional (clip narator dengan karakter utama)
    def add_card(kind, text, source_shot, position):
        nonlocal shots
        txt = str(text or '').strip()
        if not txt:
            return
        ms = int(max(1800, min(4200, 900 + len(txt) * 65)))
        cast = list(source_shot.get('cast') or [])[:2]
        actions = {cid: ['lambai', 'mengangguk'] for cid in cast}
        sp = [{'speaker': 'narrator', 'words': txt}]
        cam = 'dua_tokoh' if len(cast) >= 2 else ('dekat' if cast else source_shot.get('camera') or 'lebar')
        card = make_shot('%s' % kind, ms, source_shot['set'], source_shot['light'], cast,
                         [], cam, actions, sp, 0 if kind == 'intro' else 999,
                         palette=source_shot.get('palette'), allow_empty=(len(cast) == 0), kind=kind)
        card['sfx'] = []
        if kind == 'intro':
            shots.insert(0, card)
        else:
            shots.append(card)
        analyses.append({'scene_order': card['scene_order'], 'kind': kind, 'analysis': None, 'set': card['set'],
                         'light': card['light'], 'camera': cam, 'speech': sp, 'cast': cast})

    add_card('intro', opts.get('intro_text'), shots[0], 'start')
    add_card('outro', opts.get('outro_text'), shots[-1], 'end')

    # minimal 2 shot (validator proyek) — mode artwork/JSON episode boleh 1 shot utuh.
    if len(shots) < 2 and not opts.get('artwork'):
        src = shots[0]
        close = make_shot('s2', 2000, src['set'], src['light'], src.get('cast') or [], src.get('props') or [],
                          'dekat' if src.get('cast') else 'lebar', {cid: ['mengangguk'] for cid in (src.get('cast') or [])},
                          [], int(src.get('scene_order') or 1) + 1, palette=src.get('palette'),
                          allow_empty=not src.get('cast'), kind='closing')
        shots.append(close)

    # total durasi 5..120 detik
    total_ms = sum(int(s['ms']) for s in shots)
    if total_ms < 5000:
        shots[-1]['ms'] += 5000 - total_ms
    total_ms = sum(int(s['ms']) for s in shots)
    if total_ms > 120000:
        factor = 119000.0 / total_ms
        for s in shots:
            s['ms'] = max(1000, int(s['ms'] * factor))
        total_ms = sum(int(s['ms']) for s in shots)

    # nomor ulang & batas frame kumulatif setengah ke atas
    def frame_at_local(ms):
        return int(math.floor(float(ms) * fps / 1000.0 + 0.5))
    prev = 0
    cum = 0
    for i, sh in enumerate(shots):
        sh['id'] = 's%d' % (i + 1)
        cum += int(sh['ms'])
        end = frame_at_local(cum)
        if i == len(shots) - 1:
            end = frame_at_local(total_ms)
        if end <= prev:
            end = prev + 1
        sh['start_frame'] = prev
        sh['end_exclusive'] = end
        sh['scene_id'] = 'scene_%d' % (sh.get('scene_order') or (i + 1))
        sh['shot_id'] = sh['id']
        sh['intent'] = 'detail' if sh.get('camera') == 'detail_benda' else ('reaction' if sh.get('camera') == 'reaksi' else 'dialogue')
        sh['subject_ids'] = list(sh.get('cast') or [])
        sh['framing'] = sh.get('camera')
        sh['look_at'] = 'subject'
        sh['pose_in'] = {'state': 'mulai'}
        sh['pose_out'] = {'state': 'selesai'}
        sh['handoff'] = []
        sh['caption_safe_area'] = {'x': [0.07, 0.93], 'y': [0.72, 0.81]}
        prev = end

    has_actor_speech = bool(speech_speakers)
    narration_mode = 'hybrid' if has_actor_speech else ('single_narrator' if any(s['speech'] for s in shots) else 'none')
    cast_manifest = []
    for c in characters:
        spec = dict(c)
        spec['custom'] = True
        spec['style_type'] = style
        if style == 'human_realistic':
            spec['apron'] = ''
            spec['skin'] = spec.get('skin') or 'E3B088'
        else:
            spec['skin'] = spec.get('skin') or 'F7E8CE'
        cast_manifest.append(spec)

    genre = 'edukasi' if re.search(r'belajar|mengapa|bagaimana|cara|edukasi|penjelasan|kenapa', (project.get('narrative_raw') or '').lower()) else (
        'komedi' if re.search(r'lucu|kocak|komedi|tertawa|kaget|malu', (project.get('narrative_raw') or '').lower()) else 'cerita')
    bgm = bool(opts.get('bgm', True))
    ratio = opts.get('ratio','9:16')
    width, height = {'9:16': (720,1280), '16:9': (1280,720), '1:1': (1080,1080)}[ratio]
    if opts.get('resolution') == 'fullhd':
        width, height = {'9:16':(1080,1920),'16:9':(1920,1080),'1:1':(1080,1080)}[ratio]
    plan = {
        'version': '6.2', 'schema': 'nonu_v2', 'source': 'nonu_v2',
        'title': title, 'title_mode': title_mode, 'style': style, 'style_id': style,
        'ratio': ratio, 'width': width, 'height': height, 'fps': fps,
        'seed': seed, 'duration_ms': int(total_ms), 'target_ms': int(total_ms),
        'idea': str(project.get('narrative_raw') or '')[:1000],
        'premise': str(project.get('narrative_raw') or '')[:240],
        'genre': genre,
        'narrator_id': narrator_voice, 'narration': narration_mode, 'captions': opts.get('caption','burned_and_srt'),
        'speaker_consistency': True, 'audio_required': True, 'camera': 'story_driven',
        'missing_assets': [],
        'options': {
            'duration_seconds': int(round(total_ms / 1000.0)), 'ratio': ratio, 'fps': fps,
            'title_mode': title_mode, 'title_text': title_text,
            'production_mode': opts.get('production_mode') or 'full_automatic', 'callouts': False,
            'background': opts.get('music_mode','soft') if bgm else 'off', 'audio_profile': 'clear',
            'bgm': bgm, 'source': 'nonu_v2',
        },
        'planner': {'mode': 'nonu-hybrid', 'model': opts.get('director','parser-lokal+image-analysis')},
        'narrator': {'voice': narrator_voice, 'pitch': 1.0, 'speed': 1.0},
        'cast': cast_manifest, 'shots': shots,
        'nonu': {
            'project_id': project.get('id'), 'visual_style': style,
            'analyses': [{'scene_order': a.get('scene_order'), 'kind': a.get('kind'),
                          'analysis': a.get('analysis'), 'set': a.get('set'), 'light': a.get('light'),
                          'camera': a.get('camera'), 'cast': a.get('cast'), 'speech': a.get('speech'),
                          'palette_override': a.get('palette_override'), 'blocking': a.get('blocking')}
                         for a in analyses],
        },
    }
    if opts.get('artwork'):
        plan['artwork'] = {k:opts['artwork'].get(k) for k in ('style','genre','location','warung_audio','motion','full_motion','motion_prompts','speech_model','motion_ranges','motion_resolution','motion_steps','no_stills','position_lock','eleven_settings','hyperframes','sfx_cues')}
        plan['planner'] = {'mode':'illustrated_script','model':'script'}
    # validasi rencana dengan validator engine
    from validate import validate_project, normalize_shot
    plan['shots'] = [normalize_shot(s, s.get('id')) for s in plan['shots']]
    errs = validate_project(plan)
    if errs:
        raise ValueError('Rencana NONU tidak valid: ' + '; '.join(errs[:5]))
    dump_json(out / 'plan.json', plan)
    dump_json(out / 'nonu_analysis.json', {'version': '2.0', 'style': style, 'scenes': plan['nonu']['analyses'],
                                           'title': title, 'total_ms': total_ms, 'fps': fps})
    emit({'stage': 'storyboard', 'status': 'done', 'shots': len(plan['shots']), 'duration_ms': total_ms,
          'analyses': len(plan['nonu']['analyses'])})
    return {'ok': True, 'status': 'done', 'shots': len(plan['shots']), 'duration_ms': total_ms,
            'cast': len(cast_manifest), 'narration': narration_mode}


if __name__ == '__main__':
    try:
        res = build_plan(sys.argv[1])
        print(json.dumps(res, ensure_ascii=False))
    except Exception as exc:
        emit({'status': 'failed', 'error': str(exc)[:700]})
        sys.exit(2)
