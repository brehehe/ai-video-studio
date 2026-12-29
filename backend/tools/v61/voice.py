"""TTS Indonesia V6.1: Supertonic 3,
normalisasi teks baca, ukur durasi nyata, penjadwalan ulang, envelope lip-sync, SRT."""
import hashlib
import json
import os
import re
import subprocess
import sys
import wave
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent))
sys.path.insert(0, str(Path(__file__).resolve().parent / 'engine'))
from common import CATALOG, FPS, adapt_plan, dump_json, emit, frame_at, load_json  # noqa: E402

SR = 48000
FRAME_MS = 1000.0 / FPS
SUPERTONIC = Path('/opt/studio-v8/supertonic3')
VOICES = {v['key']: v for v in CATALOG['voices']}
ENGINE_ORDER = ['supertonic']


# --------------------------------------------------------------------------- teks baca
SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas']


def angka_ke_kata(n):
    n = int(n)
    if n < 0:
        return 'minus ' + angka_ke_kata(-n)
    if n < 12:
        return SATUAN[n]
    if n < 20:
        return angka_ke_kata(n - 10) + ' belas'
    if n < 100:
        return (angka_ke_kata(n // 10) + ' puluh ' + angka_ke_kata(n % 10)).strip()
    if n < 200:
        return ('seratus ' + angka_ke_kata(n - 100)).strip()
    if n < 1000:
        return (angka_ke_kata(n // 100) + ' ratus ' + angka_ke_kata(n % 100)).strip()
    if n < 2000:
        return ('seribu ' + angka_ke_kata(n - 1000)).strip()
    if n < 1000000:
        return (angka_ke_kata(n // 1000) + ' ribu ' + angka_ke_kata(n % 1000)).strip()
    if n < 1000000000:
        return (angka_ke_kata(n // 1000000) + ' juta ' + angka_ke_kata(n % 1000000)).strip()
    return (angka_ke_kata(n // 1000000000) + ' miliar ' + angka_ke_kata(n % 1000000000)).strip()


def _rupiah(m):
    num = int(re.sub(r'[^\d]', '', m.group(1)) or '0')
    return ' ' + angka_ke_kata(num) + ' rupiah'


def normalize_spoken(text):
    t = str(text or '').strip()
    t = t.replace('“', '').replace('”', '').replace('"', '').replace('’', "'")
    t = re.sub(r'\bPak\s+RT\b', 'Pak er te', t, flags=re.I)
    t = re.sub(r'\bBu\s+RT\b', 'Bu er te', t, flags=re.I)
    t = re.sub(r'\bRT\b', 'er te', t)
    t = re.sub(r'\bRW\b', 'er we', t)
    t = re.sub(r'\b(pukul|jam)\s*([01]?\d|2[0-3])[.:]([0-5]\d)\b',
               lambda m: m[1]+' '+(angka_ke_kata(m[2]) or 'nol')+
               (' '+angka_ke_kata(m[3]) if int(m[3]) else ' tepat'), t, flags=re.I)
    t = re.sub(r'Rp\.?\s*([\d\.]+)', _rupiah, t, flags=re.I)
    t = re.sub(r'\b(\d{1,3}(?:\.\d{3})+)\b', lambda m: ' ' + angka_ke_kata(int(m.group(1).replace('.', ''))) + ' ', t)
    t = re.sub(r'\b(\d+)\b', lambda m: ' ' + angka_ke_kata(int(m.group(1))) + ' ', t)
    t = t.replace('&', ' dan ').replace('%', ' persen ')
    t = re.sub(r'\s+', ' ', t).strip()
    return t


# --------------------------------------------------------------------------- mesin suara
class SpeechEngine:
    def __init__(self):
        self._sup = None
        self.sup_presets = {}
        self.failed = {}
        self.notes = []

    # ---- Supertonic 3
    def _supertonic(self):
        if self._sup is None:
            import supertonic_helper as h
            opts = h.ort.SessionOptions()
            opts.intra_op_num_threads = 3
            opts.inter_op_num_threads = 1
            opts.add_session_config_entry('session.intra_op.allow_spinning', '0')
            path = str(SUPERTONIC / 'onnx')
            self._sup = h.TextToSpeech(h.load_cfgs(path), h.load_text_processor(path),
                                       *h.load_onnx_all(path, opts, ['CPUExecutionProvider']))
            self._h = h
        return self._sup

    def _speak_super(self, model, text, rate):
        import supertonic_helper as h
        eng = self._supertonic()
        if model not in self.sup_presets:
            self.sup_presets[model] = h.load_voice_style([str(SUPERTONIC / 'voice_styles' / (model + '.json'))])
        raw, _ = eng(text, 'id', self.sup_presets[model], total_step=8,
                     speed=max(.82, min(1.25, float(rate))), silence_duration=.20)
        if raw is None or not np.isfinite(raw).all() or raw.size == 0:
            raise RuntimeError('Supertonic kosong')
        pcm = subprocess.check_output(
            ['ffmpeg', '-nostdin', '-v', 'error', '-f', 'f32le', '-ar', str(eng.sample_rate), '-ac', '1', '-i', 'pipe:0',
             '-af', 'highpass=f=68', '-ar', str(SR), '-f', 'f32le', '-'], input=np.asarray(raw, dtype='<f4').tobytes())
        return np.frombuffer(pcm, '<f4').astype(np.float32).copy()


def trim_silence(x, head=1200, tail=2600, thr=.006):
    idx = np.flatnonzero(np.abs(x) > thr)
    if len(idx) == 0:
        raise RuntimeError('audio hening')
    return x[max(0, idx[0] - head): idx[-1] + tail]


def apply_pitch(x, pitch, speed):
    pitch = float(pitch or 1.0)
    speed = float(speed or 1.0)
    if abs(pitch - 1.0) < .005 and abs(speed - 1.0) < .005:
        return x
    af = []
    if abs(pitch - 1.0) >= .005:
        af.append('asetrate=%d,aresample=%d,atempo=%.5f' % (round(SR * pitch), SR, 1.0 / pitch))
    if abs(speed - 1.0) >= .005:
        af.append('atempo=%.5f' % (1.0 / speed))
    pcm = subprocess.check_output(['ffmpeg', '-nostdin', '-v', 'error', '-f', 'f32le', '-ar', str(SR), '-ac', '1', '-i', 'pipe:0',
                                   '-af', ','.join(af), '-ar', str(SR), '-f', 'f32le', '-'], input=x.astype('<f4').tobytes())
    return np.frombuffer(pcm, '<f4').astype(np.float32).copy()


def normalize_rms(x):
    peak = float(np.max(np.abs(x))) or 1.0
    rms = float(np.sqrt(np.mean(x * x))) or 1e-6
    gain = min(.108 / rms, .90 / peak)
    return (x * gain).astype(np.float32)


def clear_speech(x, words, slot_ms):
    """Filter rumble and even out quiet syllables before measuring lip sync."""
    duration = 1000 * len(x) / SR
    target = min(max(0, slot_ms - 165), 365 * len(words.split()) + 170)
    filters = ['highpass=f=80', 'equalizer=f=290:t=q:w=1.1:g=-1.5',
               'equalizer=f=2850:t=q:w=0.85:g=2',
               'acompressor=threshold=0.105:ratio=2.4:attack=9:release=115:makeup=1.35']
    if target > duration * 1.04:
        filters.append('atempo=%.4f' % max(.86, duration / target))
    pcm = subprocess.check_output(
        ['ffmpeg','-nostdin','-v','error','-f','f32le','-ar',str(SR),'-ac','1','-i','pipe:0',
         '-af',','.join(filters),'-ar',str(SR),'-f','f32le','-'],
        input=x.astype('<f4').tobytes())
    y = np.frombuffer(pcm, '<f4')
    if y.size == 0 or not np.isfinite(y).all():
        raise RuntimeError('Pemrosesan suara gagal.')
    return normalize_rms(y)


def synth(engine, voice_key, spoken, rate, pitch):
    if voice_key not in VOICES or VOICES[voice_key]['engine'] != 'supertonic':
        raise ValueError('Pilih suara Supertonic M1–M5 atau F1–F5.')
    try:
        x = trim_silence(engine._speak_super(voice_key, spoken, rate))
        if len(x) < SR * .08:
            raise RuntimeError('terlalu pendek')
        return normalize_rms(apply_pitch(x, pitch, 1.0)), 'Supertonic 3 ' + voice_key, None
    except Exception as exc:
        engine.failed['supertonic'] = str(exc)[:160]
        raise RuntimeError('Suara Supertonic %s gagal. Coba ulang sintesis. %s' % (voice_key, exc)) from exc


def write_wav(path, x):
    with wave.open(str(path), 'wb') as w:
        w.setparams((1, 2, SR, 0, 'NONE', ''))
        w.writeframes((np.clip(x, -1, 1) * 32760).astype('<i2').tobytes())


def envelope(x, start_ms, end_ms, ms, cum_start_ms, fps=24):
    """Envelope RMS per frame video (0..1) untuk frame shot."""
    fps = int(fps or 24)
    f0 = frame_at(cum_start_ms, fps)
    f1 = frame_at(cum_start_ms + ms, fps)
    nfr = max(1, f1 - f0)
    arr = [0.0] * nfr
    block = SR // fps
    offset = int(round(start_ms * SR / 1000.0))
    vals = []
    for k in range(nfr):
        a = k * block - offset
        b = a + block
        if a >= len(x) or b <= 0:
            vals.append(0.0)
            continue
        seg = x[max(0, a):min(len(x), b)]
        vals.append(float(np.sqrt(np.mean(seg * seg))) if len(seg) else 0.0)
    mx = max(vals) or 1.0
    return [round(min(1.0, v / mx), 3) for v in vals]


def srt_time(ms):
    ms = int(round(ms))
    return '%02d:%02d:%02d,%03d' % (ms // 3600000, ms // 60000 % 60, ms // 1000 % 60, ms % 1000)


STOPWORDS = {'yang', 'dengan', 'untuk', 'dari', 'pada', 'itu', 'ini', 'saja', 'cuma', 'kalau', 'sudah', 'belum',
             'dapat', 'kok', 'ya', 'bu', 'pak', 'bang', 'aku', 'kamu', 'saya', 'dan', 'di', 'ke', 'ada', 'jadi', 'malah'}


def split_phrases(text):
    """Pecah kalimat menjadi frasa 2-5 kata (utamakan batas tanda baca & seimbang)."""
    text = re.sub(r'\s+', ' ', str(text or '').strip())
    if not text:
        return []
    chunks = re.split(r'(?<=[,;:.!?])\s+', text)
    phrases = []
    i = 0
    while i < len(chunks):
        ch = chunks[i].strip()
        i += 1
        if not ch:
            continue
        ws = ch.split()
        if len(ws) == 1 and i < len(chunks):
            nxt = chunks[i].strip()
            i += 1
            ws = ws + nxt.split()
            ch = ' '.join(ws)
        if len(ws) <= 5:
            phrases.append(ch)
            continue
        j = 0
        while j < len(ws):
            left = len(ws) - j
            if left <= 5:
                n = left
            elif left == 6:
                n = 3
            else:
                n = 4
            phrases.append(' '.join(ws[j:j + n]))
            j += n
    out = []
    for ph in phrases:
        if len(ph.split()) == 1:
            if out and len(out[-1].split()) + 1 <= 5:
                out[-1] = out[-1] + ' ' + ph
            elif out:
                pw = out[-1].split()
                if len(pw) >= 3:
                    out[-1] = ' '.join(pw[:-2])
                    out.append(' '.join(pw[-2:]) + ' ' + ph)
                else:
                    out.append(ph)
            else:
                out.append(ph)
        else:
            out.append(ph)
    return out or [text]


def pick_highlight(phrase):
    ws = [re.sub(r'^[^\w]+|[^\w?!]+$', '', w) for w in phrase.split()]
    best, best_score = None, -1
    for w in ws:
        lw = w.lower()
        if not w or lw in STOPWORDS:
            continue
        score = len(w) + (1 if any(c.isdigit() for c in w) else 0)
        if score > best_score:
            best, best_score = w, score
    if best is None and ws:
        best = ws[-1]
    return best or ''


def make_captions(global_lines):
    """Caption per frasa (2-5 kata) dari waktu WAV aktual; pilih satu kata penekanan tiap frasa."""
    caps = []
    for ln in global_lines:
        a0, b0 = int(ln['global_start_ms']), int(ln['global_end_ms'])
        dur = max(1, b0 - a0)
        phrases = split_phrases(ln['text'])
        if not phrases:
            continue
        weights = [max(1, len(re.sub(r'\s+', '', ph))) for ph in phrases]
        total = float(sum(weights))
        cur = a0
        for i, (ph, w) in enumerate(zip(phrases, weights)):
            end = b0 if i == len(phrases) - 1 else int(round(cur + dur * w / total))
            if end - cur < 180 and i < len(phrases) - 1:
                end = cur + 180
            caps.append({'start_ms': int(cur), 'end_ms': int(min(b0, max(cur + 120, end))), 'text': ph,
                         'highlight': pick_highlight(ph), 'line_id': ln['id'], 'speaker': ln['speaker'], 'shot': ln['shot']})
            cur = end
    # rapikan tumpang tindih kecil antar frasa
    for i in range(1, len(caps)):
        if caps[i]['start_ms'] < caps[i - 1]['end_ms']:
            caps[i]['start_ms'] = caps[i - 1]['end_ms']
        if caps[i]['end_ms'] <= caps[i]['start_ms']:
            caps[i]['end_ms'] = caps[i]['start_ms'] + 120
    return caps


def make_srt_captions(captions):
    out = []
    for i, c in enumerate(captions, 1):
        out.append('%d\n%s --> %s\n%s\n' % (i, srt_time(c['start_ms']), srt_time(c['end_ms']), c['text']))
    return '\n'.join(out)


def make_srt(lines):
    out = []
    for i, ln in enumerate(lines, 1):
        out.append('%d\n%s --> %s\n%s\n' % (i, srt_time(ln['global_start_ms']), srt_time(ln['global_end_ms']), ln['text']))
    return '\n'.join(out)


def _emotion_for(who):
    return {
        'narrator': 'hangat', 'dika': 'ingin_tahu', 'raka': 'ceria', 'sari': 'ceria',
        'bang_udin': 'datar', 'bu_guru': 'lembut', 'bu_warung': 'ramah', 'ketua': 'tegas',
        'murid_1': 'ceria', 'murid_2': 'ceria',
    }.get(str(who), 'netral')


def delivery(who, text, profile, cue, slot, beat=None):
    # Supertonic reads punctuation. Leave the words and subtitles intact.
    question = '?' in text
    surprise = '!' in text or bool(re.match(r'^(?:lho|wah|aduh|eh)\b', text, re.I))
    emotion = ('terkejut' if surprise else 'penasaran' if question else
               'jenaka' if cue in ('grin','ant','sambal') else _emotion_for(who))
    speed = {'F2':.88, 'F4':.9, 'M3':.91}.get(profile['voice'],.96)
    pitch = float(profile.get('pitch') or 1)
    if surprise:
        speed += .035
        pitch *= 1.025
    elif question:
        speed -= .035
        pitch *= 1.015
    if cue in ('grin','ant','sambal') or len(text.split()) <= 3:
        speed -= .035
    if beat == 'opening':
        emotion, speed, pitch = 'bercerita', .94, pitch*1.018
    elif beat == 'punchline':
        emotion, speed, pitch = 'jenaka', (.89 if who in ('raka','ibu') else .92), pitch*1.025
    elif beat == 'question' or (cue in ('open','look') and who=='ibu'):
        emotion, speed, pitch = 'curiga', .86, pitch*.985
    elif surprise and cue in ('toss','bloom','packet','ring','look'):
        emotion, speed, pitch = 'terkejut', .945, pitch*1.042
    elif who == 'raka':
        emotion, speed = 'polos', .925
    elif who == 'ayah' and cue in ('grin','show','drop','bury'):
        emotion, speed = 'yakin', .93
    if slot < len(text.split()) * 320:
        speed = max(speed, 1.02)
    if profile.get('locked'):
        speed = max(.82, min(1.25, speed * float(profile.get('speed') or 1)))
    return dict(profile, speed=round(speed, 3), pitch=round(min(1.155, pitch), 3), emotion=emotion)


def project_speech(out, engine, voice, spoken, rate, pitch):
    """Cache privat per baris. Simpan hanya hasil utama, sehingga kegagalan sementara bisa pulih."""
    if out.parent.parent.name != 'animation':
        return synth(engine, voice, spoken, rate, pitch)
    cfg = ['id-62-supertonic-1', SR, VOICES.get(voice), voice, spoken, rate, pitch]
    key = hashlib.sha256(json.dumps(cfg, sort_keys=True).encode()).hexdigest()
    cache = out.parent / 'cache' / 'speech'
    cache.mkdir(parents=True, exist_ok=True)
    wav, meta = cache / (key+'.wav'), cache / (key+'.json')
    try:
        data = load_json(meta)
        if data['source'] == 'Supertonic 3 ' + voice and hashlib.sha256(wav.read_bytes()).hexdigest() == data['hash']:
            with wave.open(str(wav), 'rb') as f:
                x = np.frombuffer(f.readframes(f.getnframes()), '<i2').astype(np.float32) / 32760
            return x, data['source'], None
    except (OSError, KeyError, TypeError, ValueError, wave.Error, EOFError):
        pass
    x, source, note = synth(engine, voice, spoken, rate, pitch)
    if note is None:
        tmp = cache / (key+'.tmp')
        write_wav(tmp, x)
        tmp.replace(wav)
        dump_json(meta, {'source':source, 'hash':hashlib.sha256(wav.read_bytes()).hexdigest()})
        x = (np.clip(x,-1,1)*32760).astype('<i2').astype(np.float32)/32760
    return x, source, note


def synth_plan(out_dir):
    out = Path(out_dir)
    plan = adapt_plan(load_json(out / 'plan.json'))
    from sound_design import assign_voices
    if plan.get('source') != 'nonu_v2':
        assign_voices(plan)
    prepared = load_json(out/'speech_inputs.json') if (out/'speech_inputs.json').is_file() else {}
    expected = (plan.get('artwork') or {}).get('speech_model') or 'local'
    recordings = {}
    if plan.get('source') == 'nonu_v2':
        recordings = {s['scene_order']:s['recording'] for s in load_json(out/'nonu_input.json')['scenes'] if s.get('recording')}
    dlg = out / 'dialogue'
    dlg.mkdir(parents=True, exist_ok=True)
    shots = plan['shots']
    cast = {c['id']: {'voice': c.get('voice') or 'M2', 'pitch': c.get('pitch', 1.0), 'speed': c.get('speed', 1.0), 'locked': bool(c.get('locked'))}
            for c in (plan.get('cast') or [])}
    narrator = dict(plan.get('narrator') or {}) or {'voice': 'M2', 'pitch': 1.0, 'speed': 1.0}
    clarity = (plan.get('options') or {}).get('audio_profile') == 'clear'
    engine = SpeechEngine()
    fps = int(plan.get('fps') or 24)
    lines_out = []
    warnings = []
    cum = 0
    global_lines = []
    for shot in shots:
        sid = shot['id']
        ms = int(shot['ms'])
        speech = shot.get('speech') or []
        st = engine  # alias
        prev_end = -10 ** 9
        new_speech = []
        # 1) sintesis awal semua baris
        synth_rows = []
        for j, sp in enumerate(speech):
            name = '%s_%d' % (sid, j + 1)
            who = sp['speaker']
            prof = cast.get(who) or narrator
            spoken = normalize_spoken(sp['words'])
            if clarity:
                prof = delivery(who, spoken, prof, shot.get('cue'), sp['end_ms'] - sp['start_ms'], shot.get('beat'))
            recording = recordings.get(shot.get('scene_order')) if shot.get('recorded') else None
            external = prepared.get(name)
            if expected != 'local' and not external:
                raise ValueError('Dialog penyedia suara belum lengkap.')
            if external:
                if external['words'] != sp['words']:
                    raise ValueError('Isi rekaman tidak sesuai dengan dialog.')
                recording = external['path']
                spoken = sp['words']
                prof = dict(prof, voice=external['voice'])
            if recording:
                with open(recording,'rb') as audio:
                    pcm = subprocess.check_output(['ffmpeg','-nostdin','-v','error','-protocol_whitelist','pipe',
                        '-i','pipe:0','-vn','-t','21','-ac','1','-ar',str(SR),'-f','f32le','pipe:1'],stdin=audio,timeout=40)
                x = np.frombuffer(pcm,dtype='<f4').copy()
                if not (.15*SR <= len(x) <= 20*SR) or not np.isfinite(x).all() or np.max(abs(x)) < .001:
                    raise ValueError('Durasi rekaman harus 0,15–20 detik dan suara harus terdengar.')
                if external:
                    x = trim_silence(x,head=1800,tail=3600,thr=.003)
                    x, source, note = normalize_rms(x), external['source'], None
                else:
                    x, source, note = normalize_rms(x), 'Rekaman pengguna', None
            else:
                x, source, note = project_speech(out, engine, prof['voice'], spoken, float(prof.get('speed') or 1.0), float(prof.get('pitch') or 1.0))
            if clarity and not recording:
                # Only slow unusually fast utterances, leaving room for reactions.
                slot = sp['end_ms']-sp['start_ms']
                x = clear_speech(x, spoken, slot if plan.get('artwork') or len(x)/SR*4.2 < len(spoken.split()) else 0)
            synth_rows.append({'id': name, 'sp': dict(sp), 'who': who, 'prof': prof, 'spoken': spoken,
                               'x': x, 'source': source, 'note': note, 'dur': len(x) * 1000.0 / SR})
        if plan.get('artwork') and synth_rows:
            # Reserve reaction time and distribute the rest between measured lines.
            count = len(synth_rows)
            total = sum(np.ceil(row['dur']) for row in synth_rows)
            available = ms - 280 - (count - 1) * 160
            if total > available:
                ratio = (available - 70) / total
                if ratio < .80:
                    raise ValueError('Dialog terlalu panjang di adegan %s. Perpanjang durasi adegan.' % sid)
                for row in synth_rows:
                    row['x'] = apply_pitch(row['x'], 1, ratio)
                    row['dur'] = len(row['x'])*1000.0/SR
                    row['note'] = 'tempo %.2fx' % (1/ratio)
                total = sum(np.ceil(row['dur']) for row in synth_rows)
            if total > available+60:
                raise ValueError('Dialog tidak muat di adegan %s. Tambah waktu adegan.' % sid)
            spare = max(0,ms-total)
            lead = min(700, int(spare*.17))
            # Allow an action beat before a new turn and a shorter response to a question.
            weights = [.65 if row['spoken'].rstrip().endswith('?') else 1.10 for row in synth_rows[:-1]]
            room = max(0, spare-lead-180-160*(count-1))
            unit = room/(sum(weights)+.55)
            cursor = lead
            for k,row in enumerate(synth_rows):
                row['sp']['start_ms'] = int(cursor)
                gap = min(1750,160+int(unit*weights[k])) if k<len(weights) else 0
                cursor += int(np.ceil(row['dur'])) + gap
        elif plan.get('source') == 'nonu_v2' and synth_rows:
            cursor = 0
            for index,row in enumerate(synth_rows):
                cursor = max(int(row['sp']['start_ms']), cursor + (130 if index else 0)) + int(np.ceil(row['dur']))
            ms = max(ms, cursor + 120)
            shot['ms'] = ms
            shot['start_frame'] = frame_at(cum, fps)
            shot['end_exclusive'] = frame_at(cum+ms, fps)
        # 2) penjadwalan ulang berdasarkan durasi nyata
        for j, row in enumerate(synth_rows):
            start = int(row['sp']['start_ms'])
            dur = row['dur']
            if j > 0:
                start = max(start, prev_end + 130)
            start = min(start, max(60, ms - 300))
            # perpanjang sedikit bisa: perluas start lebih awal jika masih ada ruang sebelum baris sebelumnya
            if start + dur > ms - 60 and j == 0:
                start = 60
            if start + dur > ms - 60 and row['id'] not in prepared:
                # coba percepat suara secara wajar (maks 1.22x)
                need = dur / max(200.0, (ms - 60 - start))
                factor = min(1.22, max(1.03, need * 1.02))
                spoken = row['spoken']
                try:
                    x2, source2, note2 = project_speech(out, engine, row['prof']['voice'], spoken,
                                               float(row['prof'].get('speed') or 1.0) * factor, float(row['prof'].get('pitch') or 1.0))
                    if clarity:
                        x2 = clear_speech(x2, spoken, 0)
                    if start + len(x2)*1000/SR > ms - 55:
                        fit = (ms - start - 80)/(len(x2)*1000/SR)
                        if .85 <= fit < 1:
                            x2 = apply_pitch(x2, 1, fit)
                    row['x'], row['source'], row['dur'] = x2, source2, len(x2) * 1000.0 / SR
                    row['note'] = 'dipercepat %.2fx' % factor
                    warnings.append('%s dipercepat %.2fx agar muat' % (row['id'], factor))
                except Exception as exc:
                    warnings.append('%s gagal dipercepat: %s' % (row['id'], exc))
            if start + row['dur'] > ms - 40:
                raise ValueError('Dialog terlalu panjang untuk shot %s (%s): butuh %d ms, tersedia %d ms. Persingkat kalimat atau tambah durasi.' %
                                 (sid, row['id'], int(row['dur']), int(ms - 60 - start)))
            # Anchor the question to the cut after measuring the actual WAV.
            # 110 ms before the cut plus 210 ms after it gives a 320 ms breath.
            if len(synth_rows)==1 and shot.get('beat') == 'question':
                start = max(50, round(ms - 110 - row['dur']))
            if len(synth_rows)==1 and shot.get('beat') == 'punchline':
                start = max(60, min(210, round(ms - 55 - row['dur'])))
            end = int(round(start + row['dur']))
            prev_end = end
            wav_path = dlg / (row['id'] + '.wav')
            write_wav(wav_path, row['x'])
            env = envelope(row['x'], start, end, ms, cum, fps)
            emotion = row['prof'].get('emotion') or _emotion_for(row['who'])
            wav_rel = 'dialogue/%s.wav' % row['id']
            wav_hash = hashlib.sha256(wav_path.read_bytes()).hexdigest()
            ln = {'id': row['id'], 'shot': sid, 'speaker': row['who'], 'text': row['sp']['words'],
                  'text_display': row['sp']['words'], 'text_spoken': row['spoken'], 'emotion': emotion,
                  'locked': True, 'spoken': row['spoken'],
                  'start_ms': start, 'end_ms': end, 'duration_ms': end - start, 'measured_ms': end - start,
                  'voice': row['prof']['voice'], 'voice_id': row['prof']['voice'],
                  'source': row['source'], 'model': row['source'], 'sample_rate': SR, 'hash': wav_hash,
                  'wav_ref': wav_rel, 'status': 'ok', 'file': wav_rel, 'envelope': env,
                  'global_start_ms': cum + start, 'global_end_ms': cum + end}
            if row.get('note'):
                ln['note'] = row['note']
            lines_out.append(ln)
            global_lines.append(ln)
            new_speech.append({'id': row['id'], 'speaker': row['who'], 'words': row['sp']['words'],
                               'text_display': row['sp']['words'], 'text_spoken': row['spoken'],
                               'emotion': emotion, 'locked': True, 'wav_ref': wav_rel,
                               'measured_ms': end - start, 'start_ms': start, 'end_ms': end,
                               'voice': row['prof']['voice'], 'voice_id': row['prof']['voice'],
                               'source': row['source'], 'hash': wav_hash})
        if plan.get('source') == 'nonu_v2':
            shot['start_frame'], shot['end_exclusive'] = frame_at(cum,fps), frame_at(cum+ms,fps)
        shot['speech'] = new_speech
        cum += ms
    if plan.get('source') == 'nonu_v2':
        if cum > 120000:
            raise ValueError('Total suara melebihi dua menit. Pisahkan episode untuk menjaga semua dialog.')
        plan['duration_ms'] = cum
        plan['options']['duration_seconds'] = int(round(cum/1000))
    captions = make_captions(global_lines)
    art = plan.get('artwork') or {}
    if not plan.get('artwork'):
        lipsync_mode = 'rms_envelope_approx'
    elif art.get('full_motion'):
        lipsync_mode = 'full_motion_audio_warp'
    elif art.get('motion'):
        lipsync_mode = 'mesh_rms'
    else:
        lipsync_mode = 'none'
    plan['voice'] = {'sample_rate': SR, 'lines': len(lines_out),
                     'sources': sorted(set(l['source'] for l in lines_out)), 'captions': len(captions)}
    plan.setdefault('voice', {})
    plan['voice'].update({'version': '6.2', 'lipsync': lipsync_mode, 'engine_order': [expected] if prepared else ENGINE_ORDER})
    dump_json(out / 'plan.json', plan)
    dump_json(out / 'voice.json', {'version': '6.2', 'sample_rate': SR, 'lines': lines_out, 'captions': captions,
                                   'warnings': warnings, 'failed_engines': engine.failed,
                                   'lipsync': lipsync_mode})
    (out / 'teks.srt').write_text(make_srt_captions(captions), encoding='utf-8')
    return {'ok': True, 'lines': len(lines_out), 'captions': len(captions), 'warnings': warnings,
            'sources': plan['voice']['sources'], 'failed_engines': engine.failed}


if __name__ == '__main__':
    try:
        res = synth_plan(sys.argv[1])
        emit({'status': 'done', **res})
    except Exception as exc:
        emit({'status': 'failed', 'error': str(exc)[:500]})
        sys.exit(2)
