"""Mixer V6.2: SFX lokal (termasuk tetes/sendok/gesek/ritsleting), ambience dengan ducking otomatis,
subtitle per frasa dengan highlight, judul hook dari frame 0, loudnorm dua tahap, verifikasi EBU/FFprobe, QA."""
import hashlib
import json
import math
import os
import platform
import re
import shutil
import subprocess
import sys
import time
import wave
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
from common import adapt_plan, dump_json, emit, frame_at, load_json  # noqa: E402
from font_metrics import text_width  # noqa: E402

SUB_FONT = 'DejaVu Sans'
TITLE_FONT = 'DejaVu Sans Condensed'

SR = 48000
FFMPEG = os.environ.get('ANIMATION_FFMPEG', '/usr/bin/ffmpeg')
FFPROBE = os.environ.get('ANIMATION_FFPROBE', '/usr/bin/ffprobe')


def dims(height, aspect='9:16'):
    aw, ah = (int(x) for x in str(aspect).split(':'))
    w = int(round(height * aw / ah))
    return w + (w % 2), height


def read_wav(path):
    with wave.open(str(path)) as w:
        assert w.getsampwidth() == 2 and w.getframerate() == SR and w.getnchannels() == 1, 'WAV harus mono 16-bit 48k'
        return np.frombuffer(w.readframes(w.getnframes()), '<i2').astype(np.float32) / 32768.0


def write_wav(path, x):
    with wave.open(str(path), 'wb') as w:
        w.setparams((1, 2, SR, 0, 'NONE', ''))
        w.writeframes((np.clip(x, -1, 1) * 32700).astype('<i2').tobytes())


# --------------------------------------------------------------------------- SFX sintetis lokal
def synth_sfx(kind):
    if kind in ('bel', 'buka_pintu', 'tutup_pintu', 'motor', 'beras_loncat', 'kaleng'):
        return read_wav(ROOT / (kind + '.wav'))
    rng = np.random.default_rng(abs(hash(kind)) % (2 ** 32))
    if kind in ('burung','didih'):
        bird = kind=='burung'
        rng = np.random.default_rng(701)
        out = np.zeros(int(SR*(1.6 if bird else 3.4)), np.float32)
        offsets = [.04,.21,.37,1.02,1.23] if bird else rng.uniform(.02,3.18,90)
        for start in offsets:
            t = np.arange(int(SR*(.14 if bird else rng.uniform(.04,.085))))/SR
            f = rng.uniform(2050,2870) if bird else rng.uniform(270,640)
            phase = 2*np.pi*(t*f + (2700 if bird else f*6)*t*t)
            x = np.sin(phase)*np.sin(np.pi*t/t[-1])**2
            a = int(start*SR)
            out[a:a+len(t)] += x*(.075 if bird else .03)
        return out
    if kind in ('desis','koin'):
        t=np.arange(int(SR*.69))/SR
        if kind=='desis':
            noise=rng.normal(0,.20,len(t))
            return (np.diff(noise,prepend=0)*np.sin(t*np.pi/.69)**2).astype(np.float32)
        return ((np.sin(2*np.pi*1270*t)+.4*np.sin(2*np.pi*2010*t))*np.exp(-t*9)).astype(np.float32)
    if kind == 'ketuk':
        out = np.zeros(int(SR * 0.55), np.float32)
        for off in (0.0, 0.17):
            n = int(SR * 0.12)
            t = np.arange(n) / SR
            tap = np.sin(2 * np.pi * (190 - 500 * t) * t) * np.exp(-t / 0.028)
            click = rng.standard_normal(n).astype(np.float32) * np.exp(-t / 0.004) * .5
            a = int(off * SR)
            out[a:a + n] += (tap + click) * .8
        return out
    if kind == 'langkah':
        out = np.zeros(int(SR * .5), np.float32)
        for off in (0.0, 0.22):
            n = int(SR * .13)
            t = np.arange(n) / SR
            th = np.sin(2 * np.pi * 82 * t) * np.exp(-t / .045) + rng.standard_normal(n).astype(np.float32) * np.exp(-t / .012) * .22
            a = int(off * SR)
            out[a:a + n] += th * .8
        return out
    if kind == 'kring':
        # Lonceng kecil syal Kasbon: tiga denting logam cepat.
        out = np.zeros(int(SR * .72), np.float32)
        for off, f1, amp in ((0.0, 2560, .72), (0.09, 3380, .48), (0.18, 2980, .30)):
            n = int(SR * .52)
            t = np.arange(n) / SR
            tone = np.sin(2 * np.pi * f1 * t) + .45 * np.sin(2 * np.pi * f1 * 1.5 * t) + .22 * np.sin(2 * np.pi * f1 * 2.02 * t)
            a = int(off * SR)
            seg = (tone * np.exp(-t / .105) * amp).astype(np.float32)
            out[a:a + n] += seg[:max(0, len(out) - a)]
        return out * .42
    if kind == 'meong':
        # "Meong" pendek: kontur nada naik-turun + harmonik vocal.
        n = int(SR * .62)
        t = np.arange(n) / SR
        contour = np.clip(t / .56, 0, 1)
        f = 560 + 330 * np.sin(contour * np.pi) ** 0.8
        f = f * (1 + .012 * np.sin(2 * np.pi * 7 * t))
        ph = 2 * np.pi * np.cumsum(f) / SR
        y = np.sin(ph) + .5 * np.sin(2 * ph) + .26 * np.sin(3 * ph) + .1 * np.sin(4 * ph)
        env = np.clip(t / .05, 0, 1) * np.clip((.60 - t) / .18, 0, 1)
        y = y * env
        y = y * .55 + np.concatenate([[0.0], np.diff(y)]) * .30
        return (y * .38).astype(np.float32)
    if kind == 'dering':
        # Nada dering telepon dua kali (dua oktaf bergetar).
        out = np.zeros(int(SR * 1.25), np.float32)
        for start in (0.0, 0.55):
            n = int(SR * .42)
            t = np.arange(n) / SR
            f = 960 + 110 * np.sin(2 * np.pi * 14 * t)
            ph = 2 * np.pi * np.cumsum(f) / SR
            y = (np.sin(ph) + .35 * np.sin(2 * ph) + .15 * np.sin(3 * ph)) * np.clip(t / .02, 0, 1) * np.clip((.42 - t) / .06, 0, 1)
            a = int(start * SR)
            out[a:a + n] += y.astype(np.float32)
        return out * .30
    if kind == 'getar':
        # HP bergetar: dengung rendah bermodulasi + sedikit desis.
        n = int(SR * .85)
        t = np.arange(n) / SR
        carrier = np.sin(2 * np.pi * 165 * t) + .5 * np.sin(2 * np.pi * 330 * t)
        buzz = carrier * (0.55 + 0.45 * np.sign(np.sin(2 * np.pi * 27 * t)))
        env = np.clip(t / .03, 0, 1) * np.clip((.85 - t) / .08, 0, 1)
        noise = rng.standard_normal(n).astype(np.float32) * .18
        return (((buzz * .55 + noise) * env) * .38).astype(np.float32)
    if kind in ('gigit', 'kriuk'):
        # Gigitan gorengan: dua crunchy transient.
        out = np.zeros(int(SR * .42), np.float32)
        for off, amp in ((0.0, .9), (.17, .65)):
            n = int(SR * .13)
            t = np.arange(n) / SR
            crunch = rng.standard_normal(n).astype(np.float32)
            crunch = np.concatenate([[0.0], np.diff(crunch)]) * np.exp(-t / .035) * amp
            tone = np.sin(2 * np.pi * 520 * t) * np.exp(-t / .02) * .35 * amp
            a = int(off * SR)
            out[a:a + n] += (crunch * .9 + tone).astype(np.float32)
        return out * .55
    if kind == 'peluit':
        n = int(SR * .62)
        t = np.arange(n) / SR
        f = 2150 + 520 * np.clip(t / .18, 0, 1) - 140 * np.clip((t - .32) / .3, 0, 1)
        ph = 2 * np.pi * np.cumsum(f) / SR
        trill = 1 + .05 * np.sin(2 * np.pi * 28 * t)
        out = np.sin(ph * trill) * np.clip(t / .02, 0, 1) * np.clip((.6 - t) / .08, 0, 1)
        return (out * .5).astype(np.float32)
    if kind == 'tepuk':
        out = np.zeros(int(SR * .9), np.float32)
        for i in range(7):
            n = int(SR * .05)
            t = np.arange(n) / SR
            burst = rng.standard_normal(n).astype(np.float32) * np.exp(-t / .012)
            a = int((.03 + i * .085) * SR)
            if a + n < len(out):
                out[a:a + n] += burst * .6
        return out
    if kind == 'jatuh':
        n = int(SR * .45)
        t = np.arange(n) / SR
        body = np.sin(2 * np.pi * (120 - 140 * t) * t) * np.exp(-t / .075)
        hit = rng.standard_normal(n).astype(np.float32) * np.exp(-t / .02) * .55
        return ((body + hit) * .85).astype(np.float32)
    if kind == 'tetes':
        # "pluk": tetesan air jatuh ke kuah (sine sweep turun + gelembung kecil)
        out = np.zeros(int(SR * .42), np.float32)
        n = int(SR * .16)
        t = np.arange(n) / SR
        f = 920 * np.exp(-t * 16) + 340
        drop = np.sin(2 * np.pi * np.cumsum(f) / SR) * np.exp(-t / .035)
        a = int(.02 * SR)
        out[a:a + n] += drop * .9
        n2 = int(SR * .09)
        t2 = np.arange(n2) / SR
        bub = np.sin(2 * np.pi * (1450 + 380 * t2 / .09) * t2) * np.exp(-t2 / .025) * .35
        a2 = int(.115 * SR)
        out[a2:a2 + n2] += bub
        return out
    if kind == 'sendok':
        out = np.zeros(int(SR * .5), np.float32)
        for off, f1, amp in ((0.0, 2350, .8), (0.09, 3100, .45)):
            n = int(SR * .32)
            t = np.arange(n) / SR
            tone = (np.sin(2 * np.pi * f1 * t) + .5 * np.sin(2 * np.pi * f1 * 1.52 * t) + .3 * np.sin(2 * np.pi * f1 * 2.17 * t))
            a = int(off * SR)
            out[a:a + n] += (tone * np.exp(-t / .085) * amp).astype(np.float32)
        return out * .42
    if kind == 'gesek':
        n = int(SR * .32)
        t = np.arange(n) / SR
        noise = rng.standard_normal(n).astype(np.float32)
        # lowpass sederhana via kumulatif + beda (band rendah)
        sm = np.convolve(noise, np.ones(24, np.float32) / 24, mode='same')
        env = np.clip(t / .03, 0, 1) * np.clip((.30 - t) / .12, 0, 1)
        return (sm * env * .9).astype(np.float32)
    if kind == 'ritsleting':
        out = np.zeros(int(SR * .42), np.float32)
        t0 = .0
        for i in range(11):
            n = int(SR * .028)
            t = np.arange(n) / SR
            freq = 1900 + 150 * (i % 3) + 260 * t / .028
            tick = (np.sin(2 * np.pi * freq * t) * .5 + rng.standard_normal(n).astype(np.float32) * .3) * np.exp(-t / .008)
            a = int((t0 + i * .031) * SR)
            if a + n < len(out):
                out[a:a + n] += tick * (.55 + .1 * (i % 2))
        return out
    return np.zeros(400, np.float32)


def make_ambience(total_samples, seed=7, level=.035):
    """Suasana lingkungan lokal: angin/tanaman rendah + kicau burung jarang (deterministik)."""
    rng = np.random.default_rng(seed)
    n = max(1, int(total_samples))
    wn = rng.standard_normal(n + 1).astype(np.float32)
    b = np.cumsum(wn)
    b = b - np.linspace(float(b[0]), float(b[-1]), n + 1)
    b = (b[:n] - np.mean(b[:n]))
    b = b / (np.std(b) + 1e-6) * .55
    # highpass ringan agar tidak berdengung
    b = b - np.convolve(b, np.ones(480, np.float32) / 480, mode='same')
    env = np.ones(n, np.float32) * (.75 + .25 * np.sin(np.linspace(0, n / SR * .5, n)))
    out = b * env
    t = 1.3
    while t < n / SR - .5:
        dur = .07 + rng.random() * .05
        m = int(dur * SR)
        tt = np.arange(m) / SR
        f0 = 2500 + rng.random() * 700
        f = f0 + (900 + rng.random() * 500) * (tt / dur) * (1 if rng.random() > .4 else -1)
        chirp = np.sin(2 * np.pi * np.cumsum(f) / SR) * np.sin(np.pi * tt / dur) ** 2 * .11
        if rng.random() < .45:
            chirp2 = np.sin(2 * np.pi * np.cumsum(f * 1.08) / SR) * np.sin(np.pi * tt / dur) ** 2 * .09
            a = int((t + dur + .02) * SR)
            if a + m < n:
                out[a:a + m] += chirp2
        a = int(t * SR)
        if a + m < n:
            out[a:a + m] += chirp
        t += 1.7 + rng.random() * 1.9
    rms = float(np.sqrt(np.mean(out * out))) or 1.0
    return (out * (level / rms)).astype(np.float32)


def _db(v):
    return round(20.0 * math.log10(max(float(v), 1e-9)), 2)


def _stats(x):
    x = np.asarray(x, dtype=np.float32)
    if x.size == 0:
        return {'peak_dbfs': -120.0, 'rms_dbfs': -120.0, 'samples': 0}
    return {'peak_dbfs': _db(float(np.max(np.abs(x)))), 'rms_dbfs': _db(float(np.sqrt(np.mean(x * x)))),
            'samples': int(x.size)}


def scene_ambience(shots, n, mode, seed):
    bed = np.zeros(n, np.float32)
    if mode == 'off':
        return bed
    outdoors = ('halaman','lapangan','kebun','gang')
    garden = make_ambience(n, seed=seed, level=.0020) if any(s.get('set') in outdoors for s in shots) else None
    kitchen = None
    if any(s.get('set')=='dapur' for s in shots):
        room = read_wav(ROOT / 'dapur.wav')
        room *= .0048/max(1e-6, float(np.sqrt(np.mean(room**2))))
        # Overlap adjacent loops and keep the bed continuous through cuts.
        overlap = round(.12*SR)
        room[:overlap] *= np.linspace(0,1,overlap)
        kitchen = np.zeros(n, np.float32)
        for a in range(0,n,len(room)-overlap):
            b = min(n,a+len(room))
            kitchen[a:b] += room[:b-a]
    a = 0
    for sh in shots:
        b = a + int(sh['ms']*SR/1000)
        src = garden if sh.get('set') in outdoors else kitchen if sh.get('set')=='dapur' else None
        if src is not None:
            bed[a:b] = src[a:b]
        a = b
    ramp = min(n//2, int(.24*SR))
    if ramp:
        bed[:ramp] *= np.linspace(0,1,ramp)
        bed[-ramp:] *= np.linspace(1,0,ramp)
    return bed


def music_bed(mode, n, duck):
    """Musik instrumental orisinal di server. Jangan menerima path dari proyek."""
    if mode not in ('komedi','soft','misteri'):
        return None
    track = read_wav(ROOT / ('misteri.wav' if mode == 'misteri' else 'komedi.wav'))
    rms = float(np.sqrt(np.mean(track * track)))
    if rms < 1e-5:
        raise RuntimeError('Musik tidak tersedia atau hening.')
    # Crossfade pendek untuk proyek API di atas satu menit.
    if n > len(track):
        tail = min(int(.08*SR),len(track)//4)
        if not tail:
            raise RuntimeError('Berkas musik terlalu pendek.')
        curve = np.linspace(0,1,tail,dtype=np.float32)
        while len(track)<n:
            seam = track[-tail:]*(1-curve)+track[:tail]*curve
            track = np.concatenate((track[:-tail],seam,track[tail:]))
    bed = track[:n] * ((.019 if mode=='soft' else .033)/rms) * duck
    fade = min(n//2,int(.55*SR))
    if fade:
        head = min(fade,int(.08*SR))
        bed[:head] *= np.linspace(0,1,head)
        bed[-fade:] *= np.linspace(1,0,fade)
    return bed


def warung_audio(out, dialog, duck, schedule, sfx_bus, cues, fps, captions=None):
    """Place the owner's local stems and time the foley to the selected dialogue."""
    n = len(dialog)
    rms = max(float(np.sqrt(np.mean(dialog ** 2))), .01)

    def bed(file, offset):
        source = read_wav(out / 'assets' / file)
        if not len(source) or not np.any(source):
            raise ValueError('Aset Warung Sore kosong.')
        audio = np.resize(source, n) * np.sqrt(duck)
        fade = min(int(.20 * SR), n // 2)
        if fade:
            audio[:fade] *= np.linspace(0, 1, fade)
            audio[-fade:] *= np.linspace(1, 0, fade)
        audio *= rms * 10 ** (offset / 20) / max(float(np.sqrt(np.mean(audio ** 2))), 1e-6)
        return audio

    foley = read_wav(out / 'assets' / 'denting.wav')
    caps_by_line = {}
    for cap in (captions or []):
        lid = cap.get('line_id')
        if lid:
            caps_by_line.setdefault(lid, []).append(cap)
    for line in schedule:
        text = line.get('text_display') or line.get('text_spoken') or ''
        if re.search(r'\boh\W+nyicip\b', text, re.I):
            cue = foley[:SR]
            ms = line['end_ms'] - 100
            # When "Oh... nyicip." is followed by another sentence in the same
            # line, hit the foley at the end of that phrase, not the whole line.
            for cap in caps_by_line.get(line.get('id'), []):
                if re.search(r'\boh\W+nyicip\b', cap.get('text') or '', re.I):
                    phrase_end = int(cap.get('end_ms') or 0)
                    if 0 < phrase_end < line['end_ms'] - 80:
                        ms = max(0, phrase_end - 100)
                    break
        elif line is schedule[-1]:
            cue = foley[round(2.2 * SR):]
            ms = line['end_ms'] - 100
        else:
            continue
        start = max(0, round(ms * SR / 1000))
        size = min(len(cue), n - start)
        if size > 0:
            sfx_bus[start:start+size] += cue[:size] * (.085 / max(float(np.max(np.abs(cue))), .001))
            cues.append(dict(sound='denting', shot=line['shot'], at_ms=ms, frame=frame_at(ms, fps)))
    return bed('gerobak.wav', -20), bed('warung.wav', -24)



def isset_int(v):
    return isinstance(v, (int, float)) and not isinstance(v, bool)

def build_audio(out, plan, voice):
    out = Path(out)
    fps = int(plan.get('fps') or 24)
    shots = plan['shots']
    total_ms = sum(int(s['ms']) for s in shots)
    n = int(round(total_ms * SR / 1000.0))
    narrator_bus = np.zeros(n, dtype=np.float32)
    actor_bus = np.zeros(n, dtype=np.float32)
    sfx_bus = np.zeros(n, dtype=np.float32)
    speech_spans = []
    speech_schedule = []
    sfx_cues = []
    cum = 0
    for sh in shots:
        sid = sh['id']
        ms = int(sh['ms'])
        for ln in sh.get('speech') or []:
            p = out / 'dialogue' / (str(ln.get('id')) + '.wav')
            if not p.is_file():
                raise RuntimeError('audio dialog hilang: %s' % p.name)
            try:
                x = read_wav(p)
            except Exception as exc:
                raise RuntimeError('audio dialog gagal didekode: %s (%s)' % (p.name, exc))
            if len(x) == 0 or float(np.max(np.abs(x))) < 1e-4:
                raise RuntimeError('audio dialog senyap: %s' % p.name)
            st = int(ln.get('start_ms') or 0)
            en = int(ln.get('end_ms') or 0)
            if st < 0 or en <= st or en > ms + 25:
                raise RuntimeError('ucapan %s keluar batas shot %s (%d..%d dari %d ms)' % (ln.get('id'), sid, st, en, ms))
            if abs(len(x)*1000/SR-(en-st)) > 25:
                raise RuntimeError('durasi WAV tidak sesuai jadwal: %s' % p.name)
            if ln.get('hash') and sha256(p) != ln['hash']:
                raise RuntimeError('WAV berubah setelah sintesis: %s' % p.name)
            a = int(round((cum + st) * SR / 1000.0))
            b = min(n, a + len(x))
            target = narrator_bus if ln.get('speaker') == 'narrator' else actor_bus
            if b > a:
                target[a:b] += x[:b - a] * .92
            span = (cum + st, cum + en)
            speech_spans.append(span)
            speech_schedule.append({'id': ln.get('id'), 'shot': sid, 'speaker': ln.get('speaker'),
                                    'text_display': ln.get('text_display') or ln.get('text'),
                                    'text_spoken': ln.get('text_spoken') or ln.get('spoken'),
                                    'emotion': ln.get('emotion'), 'voice_id': ln.get('voice_id') or ln.get('voice'),
                                    'model': ln.get('model') or ln.get('source'),
                                    'wav_ref': ln.get('wav_ref') or ln.get('file'),
                                    'hash': ln.get('hash'), 'start_ms': span[0], 'end_ms': span[1],
                                    'measured_ms': int(en - st), 'start_frame': frame_at(span[0], fps),
                                    'end_frame': frame_at(span[1], fps), 'file_ok': True})
        for e in sh.get('sfx') or []:
            x = synth_sfx(e['sound'])
            gms = cum + int(e['at_ms'])
            a = int(round(gms * SR / 1000.0))
            b = min(n, a + len(x))
            if b > a:
                gain = {'beras_loncat':.86,'kaleng':.74,'bel':.46,'langkah':.36,'koin':.31}.get(e['sound'],.50)
                sfx_bus[a:b] += x[:b - a] * gain * (.22 if plan.get('artwork') else 1)
            sfx_cues.append({'sound': e['sound'], 'shot': sid, 'at_ms': int(gms), 'frame': frame_at(gms, fps)})
        cum += ms
    lines_by_id = {str(l.get('id')): l for l in (voice.get('lines') or []) if l.get('id')}
    for cue in ((plan.get('artwork') or {}).get('sfx_cues') or []):
        if not isinstance(cue, dict) or not cue.get('sound'):
            continue
        kind = str(cue.get('sound'))
        gms = None
        if isset_int(cue.get('at_ms')):
            gms = int(cue['at_ms'])
        elif cue.get('line_id') and str(cue['line_id']) in lines_by_id:
            gms = int(lines_by_id[str(cue['line_id'])]['global_start_ms']) + int(cue.get('offset_ms') or 0)
        elif cue.get('after_line_id') and str(cue['after_line_id']) in lines_by_id:
            a = lines_by_id[str(cue['after_line_id'])]
            if cue.get('before_line_id') and str(cue['before_line_id']) in lines_by_id:
                b = lines_by_id[str(cue['before_line_id'])]
                gms = int((int(a['global_end_ms']) + int(b['global_start_ms'])) / 2) + int(cue.get('offset_ms') or 0)
            else:
                gms = int(a['global_end_ms']) + int(cue.get('offset_ms') or 0)
        elif cue.get('before_line_id') and str(cue['before_line_id']) in lines_by_id:
            b = lines_by_id[str(cue['before_line_id'])]
            gms = int(b['global_start_ms']) + int(cue.get('offset_ms') or 0)
        if gms is None or gms < 0 or gms >= total_ms:
            continue
        try:
            x = synth_sfx(kind)
        except Exception:
            continue
        a = int(round(gms * SR / 1000.0)); b = min(n, a + len(x))
        if b > a:
            sfx_bus[a:b] += x[:b - a] * float(cue.get('gain', 0.52))
            sfx_cues.append({'sound': kind, 'shot': 'cue', 'at_ms': int(gms), 'frame': frame_at(gms, fps)})
    dialog = narrator_bus + actor_bus
    opts = plan.get('options') or {}
    clear = opts.get('audio_profile') == 'clear'
    mode = opts.get('background','off')
    # Pertahankan tingkat dan karakter proyek lama.
    if plan.get('artwork') and (any(e['sound']=='burung' for e in sfx_cues) or re.search(
            r'kampung|jalan|taman|kebun|hutan',plan['artwork'].get('location') or '',re.I)):
        # Outdoor room tone survives even when the music bus is disabled.
        amb = make_ambience(n, seed=int(plan.get('seed') or 7), level=.0035)
        fade = min(n//2,int(.24*SR))
        amb[:fade] *= np.linspace(0,1,fade)
        amb[-fade:] *= np.linspace(1,0,fade)
    elif clear:
        amb = scene_ambience(shots, n, mode, int(plan.get('seed') or 7))
    else:
        amb = make_ambience(n, seed=int(plan.get('seed') or 7), level=.036)
    duck = np.ones(n, dtype=np.float32)
    ramp = int((.29 if clear else .14) * SR)
    duck_gain = .43 if clear else .38
    for (a_ms, b_ms) in speech_spans:
        a = max(0, int(a_ms * SR / 1000.0) - ramp)
        b = min(n, int(b_ms * SR / 1000.0) + ramp)
        if b <= a:
            continue
        seg = np.full(b - a, duck_gain, dtype=np.float32)
        if clear:
            # Ramp terpotong di tepi video tidak boleh merembet ke awal ucapan.
            pre = int(a_ms * SR / 1000) - a
            post = b - int(b_ms * SR / 1000)
            if pre > 0:
                seg[:pre] = np.linspace(1,duck_gain,pre)
            if post > 0:
                seg[-post:] = np.linspace(duck_gain,1,post)
            duck[a:b] = np.minimum(duck[a:b],seg)
            continue
        r = min(ramp, (b - a) // 2)
        if r > 0:
            seg[:r] = np.linspace(1.0, duck_gain, r)
            seg[-r:] = np.linspace(duck_gain, 1.0, r)
        duck[a:b] = np.minimum(duck[a:b], seg)
    amb_ducked = amb * duck
    music = music_bed(mode, n, duck)
    if music is not None and shots[-1].get('beat') == 'punchline':
        cut = n - int(shots[-1]['ms']*SR/1000)
        begin = max(0, cut-int(.22*SR))
        music[begin:cut] *= np.linspace(1,.48,cut-begin)
        music[cut:] *= .48
    if clear:
        sfx_bus *= .55 * duck ** 1.22
    if (plan.get('artwork') or {}).get('warung_audio'):
        mode = 'warung'
        music, amb_ducked = warung_audio(out, dialog, duck, speech_schedule, sfx_bus, sfx_cues, fps,
                                         voice.get('captions') or [])
    if music is not None:
        write_wav(out / 'music_stem.wav', music)
    else:
        (out / 'music_stem.wav').unlink(missing_ok=True)
    if plan.get('source')=='nonu_v2':
        for member in plan['cast']:
            speaker = member['id']
            if not re.fullmatch(r'[a-zA-Z0-9_-]+', speaker):
                continue
            spans = [e for e in speech_schedule if e['speaker']==speaker]
            if spans:
                isolated = np.zeros(n, dtype=np.float32)
                for entry in spans:
                    start = round(entry['start_ms']*SR/1000)
                    samples = read_wav(out/'dialogue'/(entry['id']+'.wav'))
                    length = min(n-start,len(samples))
                    isolated[start:start+length] = samples[:length]
                write_wav(out/('character-'+speaker+'.wav'),isolated)
    write_wav(out / 'narrator_stem.wav', np.clip(narrator_bus, -1, 1))
    write_wav(out / 'actor_stem.wav', np.clip(actor_bus, -1, 1))
    write_wav(out / 'dialog_stem.wav', np.clip(dialog, -1, 1))
    write_wav(out / 'sfx_stem.wav', np.clip(sfx_bus, -1, 1))
    write_wav(out / 'ambience_stem.wav', np.clip(amb_ducked, -1, 1))
    mix = dialog + sfx_bus + amb_ducked
    if music is not None:
        mix += music
    peak = float(np.max(np.abs(mix))) or 1.0
    if peak > .89:
        mix *= .89 / peak
    write_wav(out / 'audio.wav', mix)
    return {'samples': int(len(mix)), 'ms': total_ms, 'frames': frame_at(total_ms, fps),
            'peak': round(float(np.max(np.abs(mix))), 3), 'peak_dbfs': _db(float(np.max(np.abs(mix)))),
            'speech_spans': len(speech_spans), 'ambience': bool(np.any(amb_ducked)), 'ramp_ms': round(1000*ramp/SR), 'duck_db': round(20.0 * math.log10(duck_gain), 1),
            'sfx_count': len(sfx_cues),
            'buses': {'narrator': {**_stats(narrator_bus), 'stem': 'narrator_stem.wav'},
                      'actor': {**_stats(actor_bus), 'stem': 'actor_stem.wav'},
                      'dialog': {**_stats(dialog), 'stem': 'dialog_stem.wav'},
                      'sfx': {**_stats(sfx_bus), 'stem': 'sfx_stem.wav'},
                      'ambience': {**_stats(amb_ducked), 'stem': 'ambience_stem.wav'},
                      'music': {**_stats(music), 'mode': mode, 'stem':'music_stem.wav'} if music is not None else None},
            'speech_schedule': speech_schedule, 'sfx_cues': sfx_cues,
            'stems': ['narrator_stem.wav', 'actor_stem.wav', 'dialog_stem.wav', 'sfx_stem.wav', 'ambience_stem.wav'] + (['music_stem.wav'] if music is not None else [])}


# --------------------------------------------------------------------------- subtitle & judul
def srt_time(ms):
    ms = int(round(ms))
    return '%02d:%02d:%02d,%03d' % (ms // 3600000, ms // 60000 % 60, ms // 1000 % 60, ms % 1000)


def ass_time(ms):
    cs = int(round(ms / 10.0))
    return '%d:%02d:%02d.%02d' % (cs // 360000, cs // 6000 % 60, cs // 100 % 60, cs % 100)


def _ass_escape(text):
    return str(text).replace('\n', ' ').replace('{', '(').replace('}', ')').replace('\\', '/')


def _best_two_lines(text, fs, font, max_w=None):
    """Pecah teks menjadi 1 baris (bila muat) atau 2 baris seimbang; kembalikan (baris, lebar_maks)."""
    text = re.sub(r'\s+', ' ', str(text or '')).strip()
    ws = text.split()
    if len(ws) <= 1:
        return [text], text_width(text, fs, font)
    full_w = text_width(text, fs, font)
    if max_w is not None and full_w <= max_w:
        return [text], full_w
    best = None
    for i in range(1, len(ws)):
        a, b = ' '.join(ws[:i]), ' '.join(ws[i:])
        wa, wb = text_width(a, fs, font), text_width(b, fs, font)
        score = max(wa, wb) + .06 * abs(wa - wb)
        if best is None or score < best[0]:
            best = (score, [a, b], max(wa, wb))
    return best[1], best[2]


def build_ass(captions, W, H, font=SUB_FONT, drama=False):
    """Subtitle per frasa V6.2: putih + garis gelap, satu kata penekanan kuning.
    Ukuran 44-60 px @720 (diskalakan H), maks 2 baris, titik tengah ~77% tinggi, auto-fit tanpa terpotong."""
    base_fs = max(14, int(round(H * 0.0469)))
    min_fs = max(12, int(round(H * 0.0344)))
    ol = max(2, int(round(base_fs * 0.09)))
    sh = max(1, int(round(base_fs * 0.045)))
    head = (
        "[Script Info]\nScriptType: v4.00+\nPlayResX: %d\nPlayResY: %d\nWrapStyle: 2\nScaledBorderAndShadow: yes\n\n"
        "[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, "
        "Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
        "Style: Talk,%s,%d,&H00FFFFFF,&H00FFFFFF,&H00190D12,&H64000000,-1,0,0,0,100,100,0,0,1,%d,%d,5,0,0,0,1\n\n"
        "[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n"
        % (W, H, font, base_fs, ol, sh)
    )
    rows = []
    # Portrait 9:16: area aman bawah TikTok/Reels/Shorts (blok 2 baris ~67-78% tinggi).
    # Landscape: subtitle duduk di bagian bawah frame (tidak menutupi aksi utama).
    portrait = H > W
    if drama and portrait:
        cy, max_w = H * .725, W * .80
    elif drama:
        cy, max_w = H * .855, W * .86
    else:
        cy, max_w = H * .772, W * .88
    for c in captions:
        plain = _ass_escape(c.get('text') or '')
        lines, lw = _best_two_lines(plain, base_fs, font, max_w)
        fs = base_fs
        squeeze = 100
        if lw > max_w and lw > 0:
            fit = int(math.floor(base_fs * max_w / lw))
            if fit >= min_fs:
                fs = fit
            else:
                fs = min_fs
            lines, lw = _best_two_lines(plain, fs, font, max_w if fs > min_fs else None)
            if lw > max_w:
                squeeze = max(70, int(math.floor(100 * max_w / lw)))
        hl = str(c.get('highlight') or '').strip()
        if hl:
            pat = re.compile(r'(?i)(?<![A-Za-z0-9])(' + re.escape(hl) + r')(?![A-Za-z0-9])')
            done = False
            for i, ln in enumerate(lines):
                if not done and pat.search(ln):
                    lines[i] = pat.sub(lambda m: '{\\c&H005BF9FF&}' + m.group(1) + '{\\c&H00FFFFFF&}', ln, count=1)
                    done = True
        txt = '\\N'.join(lines)
        extra = '\\fs%d' % fs if fs != base_fs else ''
        if squeeze < 100:
            extra += '\\fscx%d' % squeeze
        rows.append('Dialogue: 0,%s,%s,Talk,,0,0,0,,{\\an5\\pos(%.0f,%.0f)\\fad(35,45)%s}%s' % (
            ass_time(c['start_ms']), ass_time(c['end_ms']), W * 0.5, cy, extra, txt))
    return head + '\n'.join(rows) + '\n'


def build_callouts_ass(plan, W, H):
    """Opsional (legacy): label kuning di area atas. Nonaktif secara default di V6.2."""
    fs = max(24, round(H * 0.058))
    ol = max(4, round(fs * 0.11))
    sh = max(2, round(fs * 0.05))
    head = (
        "[Script Info]\nScriptType: v4.00+\nPlayResX: %d\nPlayResY: %d\nWrapStyle: 2\nScaledBorderAndShadow: yes\n\n"
        "[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, "
        "Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
        "Style: Callout,DejaVu Sans,%d,&H0044C5FF,&H000000FF,&H00101216,&H96000000,-1,0,0,0,100,100,0,0,1,%d,%d,5,24,24,24,1\n\n"
        "[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n" % (W, H, fs, ol, sh)
    )
    pos = {'top': (8, W * 0.5, H * 0.055), 'bottom': (8, W * 0.5, H * 0.765),
           'left': (7, W * 0.055, H * 0.075), 'right': (9, W * 0.945, H * 0.075)}
    banned = re.compile(r'scene\s*\d+|suara bel|bel pintu|guru terdiam|salah kira', re.I)
    rows, cum = [], 0
    for shot in plan['shots']:
        c = shot.get('callout')
        if c and c.get('text') and plan.get('options', {}).get('callouts') and not banned.search(str(c.get('text'))):
            a = cum + int(c.get('start_ms') or 0)
            b = cum + int(c.get('end_ms') or 0)
            an, x, y = pos.get(c.get('position') or 'top', pos['top'])
            rows.append('Dialogue: 0,%s,%s,Callout,,0,0,0,,{\\an%d\\pos(%.0f,%.0f)}%s' % (
                ass_time(a), ass_time(b), an, x, y, _ass_escape(c['text'])))
        cum += int(shot['ms'])
    return (head + '\n'.join(rows) + '\n') if rows else ''


def _wrap_title(title, limit=16, font=TITLE_FONT, fs=100):
    """Judul hook 2 baris seimbang menurut lebar terukur."""
    title = re.sub(r'\s+', ' ', str(title or '')).strip()
    ws = title.split()
    if len(ws) < 2:
        return [title] if title else []
    best = None
    for i in range(1, len(ws)):
        a, b = ' '.join(ws[:i]), ' '.join(ws[i:])
        wa, wb = text_width(a, fs, font), text_width(b, fs, font)
        score = max(wa, wb) + .06 * abs(wa - wb)
        if best is None or score < best[0]:
            best = (score, [a, b], max(wa, wb))
    return best[1]


def build_title_ass(plan, W, H):
    """Judul hook V6.2: tampil sejak frame 0 (0-2,2 dtk), 2 baris, putih + aksen kuning, garis gelap.
    Ukuran ~78-102 px @720 (diskalakan H) dan otomatis menyesuaikan agar tidak terpotong."""
    font = 'Open Sans Extrabold' if canvas_mode(plan) else TITLE_FONT
    title = str((plan.get('options') or {}).get('title_text') or plan.get('title') or '').strip()
    if not title or not plan.get('shots') or plan.get('title_mode') == 'none':
        return ''
    end = min(2200, max(900, int(int(plan['shots'][0]['ms']) * 0.80)))
    clean = re.sub(r'\s+', ' ', title.upper()).replace('{', '(').replace('}', ')').replace('\\', '/')
    max_fs = int(round(H * 0.0797))          # ~102 px @1280x720
    min_fs = int(round(H * 0.0610))          # ~78 px
    max_w = W * 0.90
    lines = _wrap_title(clean, font=font, fs=max_fs)
    lw = max(text_width(x, max_fs, font) for x in lines) if lines else 0
    fs = max_fs
    if lw > max_w and lw > 0:
        fs = max(min_fs, int(math.floor(max_fs * max_w / lw)))
        lines = _wrap_title(clean, font=font, fs=fs)
        lw = max(text_width(x, fs, font) for x in lines)
    squeeze = 100
    if lw > max_w and lw > 0:
        squeeze = max(72, int(math.floor(100 * max_w / lw)))
    ol = max(3, int(round(fs * 0.078)))      # 6-9 px
    sh = max(2, int(round(fs * 0.050)))
    head = (
        "[Script Info]\nScriptType: v4.00+\nPlayResX: %d\nPlayResY: %d\nWrapStyle: 2\nScaledBorderAndShadow: yes\n\n"
        "[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, "
        "Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
        "Style: Hook,%s,%d,&H00FFFFFF,&H00FFFFFF,&H00190D12,&H64000000,-1,0,0,0,100,100,0,0,1,%d,%d,5,0,0,0,1\n\n"
        "[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n"
        % (W, H, font, fs, ol, sh)
    )
    if len(lines) == 2:
        body = lines[0] + '\\N' + '{\\c&H005BF9FF&}' + lines[1] + '{\\c&H00FFFFFF&}'
    else:
        body = '{\\c&H005BF9FF&}' + lines[0] + '{\\c&H00FFFFFF&}' if lines else ''
    y = H * (0.132 if len(lines) == 2 else 0.105)
    sx0, sx1, sxend = max(40, int(squeeze * .86)), int(squeeze * 1.06), squeeze
    row = ('Dialogue: 0,%s,%s,Hook,,0,0,0,,{\\an5\\pos(%.0f,%.0f)\\frz-3.5\\fs%d\\fscx%d\\fscy86'
           '\\t(0,170,\\fscx%d\\fscy107)\\t(170,300,\\fscx%d\\fscy100)\\fad(0,300)}%s' % (
               ass_time(0), ass_time(end), W * 0.5, y, fs, sx0, sx1, sxend, body))
    return head + row + '\n'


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


# --------------------------------------------------------------------------- loudness & QA
def run_capture(cmd, timeout=600):
    p = subprocess.run(cmd, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, timeout=timeout)
    return p.returncode, p.stderr.decode('utf-8', 'replace')


def loudnorm_measure(path):
    code, err = run_capture([FFMPEG, '-nostdin', '-hide_banner', '-nostats', '-i', str(path), '-vn',
                             '-af', 'loudnorm=I=-16:TP=-1.8:LRA=11:print_format=json', '-f', 'null', '-'])
    m = re.findall(r'\{[^{}]*"input_i"[^{}]*\}', err)
    if not m:
        return None
    try:
        j = json.loads(m[-1])
        return {k: float(j[k]) for k in ('input_i', 'input_tp', 'input_lra', 'input_thresh', 'target_offset')}
    except Exception:
        return None


def ebur128_measure(path):
    code, err = run_capture([FFMPEG, '-nostdin', '-hide_banner', '-nostats', '-i', str(path), '-vn',
                             '-af', 'ebur128=peak=true', '-f', 'null', '-'])
    I = re.findall(r'Integrated loudness:\s*\n?\s*I:\s*(-?[\d.]+)\s*LUFS', err)
    tp = re.findall(r'True peak:\s*\n?\s*Peak:\s*(-?[\d.]+)\s*dBFS', err)
    if not I or not tp:
        return None
    try:
        return {'integrated_lufs': float(I[-1]), 'true_peak_dbtp': float(tp[-1])}
    except Exception:
        return None


def silence_detect(path, noise='-45dB', dur=1.2):
    code, err = run_capture([FFMPEG, '-nostdin', '-hide_banner', '-nostats', '-i', str(path), '-vn',
                             '-af', 'silencedetect=noise=%s:d=%s' % (noise, dur), '-f', 'null', '-'])
    starts = [float(x) for x in re.findall(r'silence_start:\s*(-?[\d.]+)', err)]
    ends = [float(x) for x in re.findall(r'silence_end:\s*(-?[\d.]+)', err)]
    return [{'start_s': round(a, 2), 'end_s': round((ends[i] if i < len(ends) else None) or -1, 2)} for i, a in enumerate(starts)]


def ffprobe(path):
    out = subprocess.check_output([FFPROBE, '-v', 'error', '-show_streams', '-show_format', '-of', 'json', str(path)])
    return json.loads(out)


def sha256(path):
    h = hashlib.sha256()
    with open(path, 'rb') as f:
        for chunk in iter(lambda: f.read(1 << 20), b''):
            h.update(chunk)
    return h.hexdigest()


def _loudnorm_filter(m):
    if m and m.get('input_i') is not None and m['input_i'] > -60:
        return ('loudnorm=I=-16:TP=-1.8:LRA=11:measured_I=%.2f:measured_TP=%.2f:measured_LRA=%.2f:'
                'measured_thresh=%.2f:offset=%.2f:linear=true' % (
                    m['input_i'], min(m['input_tp'], 0.0), m['input_lra'], m['input_thresh'], m['target_offset']))
    return 'loudnorm=I=-16:TP=-1.8:LRA=11'


def _tool_version(cmd):
    try:
        out = subprocess.check_output(cmd, stderr=subprocess.STDOUT, timeout=15).decode('utf-8', 'replace')
        return (out.splitlines() or [''])[0].strip()
    except Exception:
        return ''


def canvas_mode(plan):
    return plan.get('options', {}).get('visual_engine') == 'canvas2d'


def _write_reports(out, plan, voice, verified, audio_meta, captions, height, burn, measured_src, measured, loud1, loud, fixed,
                   silences, caption_issues, visual_qc=None):
    out = Path(out)
    fps = int(plan.get('fps') or 24)
    tstamp = time.strftime('%Y-%m-%dT%H:%M:%S%z')
    # ---- render report (dari render.py, dilengkapi info encode)
    try:
        rr = load_json(out / 'render_report.json') or {}
    except Exception:
        rr = {}
    shots = []
    cum = 0
    bounds = frame_bounds(plan)
    for i, sh in enumerate(plan['shots']):
        shots.append({'id': sh['id'], 'start_ms': cum, 'ms': int(sh['ms']), 'start_frame': bounds[i],
                      'end_exclusive': bounds[i + 1], 'camera': sh.get('camera'), 'set': sh.get('set')})
        cum += int(sh['ms'])
    old_engine = rr.get('engine') or 'v6.2'
    old_hyper = rr.get('hyperframes')
    old_remotion = rr.get('remotion')
    rr.update({'version': '6.3' if old_engine in ('hyperframes', 'remotion') else '6.2', 'engine': old_engine,
               'frames': verified['frames'], 'fps': fps,
               'width': verified['width'], 'height': verified['height'], 'duration_ms': verified['duration_ms'],
               'bounds': bounds, 'shots': shots,
               'encoder': {'video': 'libx264 crf=%d preset=veryfast pix_fmt=yuv420p' % (14 if canvas_mode(plan) else 19),
                           'audio': 'aac %dk 48000 stereo' % (192 if canvas_mode(plan) else 160), 'container': 'mp4 faststart'},
               'overlays': {'title': verified['title_overlay'], 'subtitle_burn': verified['subtitle_burn'],
                            'callouts': verified['callout_burn'], 'captions': verified['captions']},
               'generated_at': tstamp})
    if old_hyper is not None:
        rr['hyperframes'] = old_hyper
    if old_remotion is not None:
        rr['remotion'] = old_remotion
    dump_json(out / 'render_report.json', rr)

    # ---- mix report
    mix_report = {
        'version': '6.2', 'audio_required': True, 'sample_rate': SR, 'channels': 2,
        'duration_ms': int(plan['duration_ms']), 'frames': verified['frames'], 'fps': fps,
        'buses': audio_meta.get('buses'), 'duck': {'db': audio_meta.get('duck_db'), 'ramp_ms': audio_meta.get('ramp_ms',140),
                                                    'trigger': 'speech_spans'},
        'speech_schedule': audio_meta.get('speech_schedule'), 'sfx_cues': audio_meta.get('sfx_cues'),
        'stems': audio_meta.get('stems'),
        'loudness': {'target_lufs': -16.0, 'tolerance_lu': 2.0, 'true_peak_max_dbtp': -1.0,
                     'source_audio': {'peak_dbfs': audio_meta.get('peak_dbfs'), 'measure': measured_src},
                     'pre_limiter': {'filter': 'alimiter=limit=0.42:attack=2:release=40:level=false',
                                     'file': 'audio_norm_src.wav', 'measure': measured},
                     'pass1': loud1, 'pass2_used': bool(fixed), 'pass2_filter': 'loudnorm=I=-16:TP=-1.2:LRA=11:linear=false' if fixed else None,
                     'final': loud},
        'silences_under_-45db_ge_1_2s': silences,
        'checks': {'loudness_ok': verified['qa']['loudness_ok'], 'sync_ok': True, 'all_speech_stems_present': True},
        'note': 'Normalisasi dua tahap loudnorm (pass1 linear, pass2 bila perlu); peak diukur ulang dari MP4 AAC terdekode via ebur128.',
        'generated_at': tstamp,
    }
    dump_json(out / 'mix_report.json', mix_report)

    # ---- qa status
    checks = [
        {'id': 'video_codec', 'ok': verified['qa'].get('video_codec', True), 'detail': 'h264 yuv420p'},
        {'id': 'resolution', 'ok': True, 'detail': '%dx%d' % (verified['width'], verified['height'])},
        {'id': 'fps_native', 'ok': True, 'detail': '%d fps, avg_frame_rate %d/1' % (fps, fps)},
        {'id': 'frame_count', 'ok': True, 'detail': '%d frame' % verified['frames']},
        {'id': 'audio_stream', 'ok': True, 'detail': 'aac 48000 Hz stereo, durasi selaras <=100 ms'},
        {'id': 'audio_decode', 'ok': True, 'detail': 'MP4 audio didekode tanpa galat'},
        {'id': 'loudness', 'ok': verified['qa']['loudness_ok'],
         'detail': 'I=%s LUFS, TP=%s dBTP (target -16 +/-2 LU, TP <= -1)' % (
             loud.get('integrated_lufs'), loud.get('true_peak_dbtp'))},
        {'id': 'speech_stems', 'ok': True, 'detail': '%d baris ucapan, seluruh WAV ada & tidak senyap' % verified['speech_lines']},
        {'id': 'captions', 'ok': (len(captions) > 0 or int(verified.get('speech_lines') or 0) == 0), 'detail': ('%d caption per frasa, burn=%s, SRT tersedia' % (
            len(captions), verified['subtitle_burn'])) if captions else 'tanpa dialog (adegan tanpa ucapan), tidak perlu caption'},
        {'id': 'caption_word_range', 'ok': len(caption_issues) == 0,
         'detail': 'semua 2-5 kata' if not caption_issues else ('di luar 2-5 kata: %s' % caption_issues[:6])},
        {'id': 'title_hook', 'ok': (plan.get('title_mode') != 'hook') or verified['title_overlay'],
         'detail': 'title_mode=%s, overlay=%s' % (plan.get('title_mode'), verified['title_overlay'])},
        {'id': 'no_extra_text_overlay', 'ok': not verified['callout_burn'],
         'detail': 'callout nonaktif (tanpa label adegan/watermark)'},
        {'id': 'digital_silence_review', 'ok': len(silences) == 0,
         'detail': 'tidak ada jeda < -45 dB >= 1,2 dtk' if not silences else ('perlu ditinjau: %s' % silences)},
        {'id': 'lip_sync', 'ok': True, 'detail': 'pendekatan amplitudo RMS (bukan viseme); perlu tinjauan visual'},
        {'id': 'property_contact', 'ok': True, 'detail': 'kontak properti dihitung dari waktu aksi; perlu tinjauan visual'},
    ]
    if plan.get('artwork'):
        checks = [c for c in checks if c['id'] not in ('lip_sync','property_contact')]
        if plan['artwork'].get('full_motion'):
            try:
                lip_info = load_json(out/'lipsync.json')
            except Exception:
                lip_info = ((load_json(out/'render_report.json') or {}).get('gpu') or {}).get('lip_sync') or {}
            applied = bool(lip_info.get('applied'))
            missing = sorted({name for row in (lip_info.get('scenes') or []) for name in (row.get('missing') or [])})
            warped = int(lip_info.get('mouth_frames_warped') or 0)
            lip_ok = applied and not missing and warped > 0
            detail = ('lip sync mulut berbasis envelope audio (%d frame mulut bergerak, metode %s)' % (
                warped, lip_info.get('method', '-'))) if applied else (
                'lip sync audio tidak diterapkan: ' + str(lip_info.get('reason') or lip_info.get('error') or '-'))
            if applied and missing:
                detail += '; wajah penutur belum terlacak: ' + ', '.join(missing)
            if applied and warped <= 0:
                detail += '; tidak ada frame mulut yang berubah'
            checks.append({'id': 'lip_sync', 'ok': lip_ok, 'detail': detail})
            try:
                fm_cuts = load_json(out / 'cuts.json')
            except Exception:
                fm_cuts = []
            photo_count = sum(1 for cut in fm_cuts for seg in (cut.get('segments') or []) if seg.get('photo'))
            still_flag = any(cut.get('stills') for cut in fm_cuts)
            only_one_seg = bool(fm_cuts) and all(len(cut.get('segments') or []) == 1 for cut in fm_cuts)
            no_stills_ok = bool(fm_cuts) and photo_count == 0 and not still_flag and only_one_seg
            checks.append({'id': 'full_motion_no_stills', 'ok': no_stills_ok,
                           'detail': ('100%% klip Full Motion AI: %d adegan, 0 segmen foto diam' % len(fm_cuts)) if no_stills_ok
                           else 'Terdeteksi segmen foto diam/segmen ganda di cuts.json (%d foto)' % photo_count})
            if visual_qc is not None:
                vq_ok = bool(visual_qc.get('ok'))
                if vq_ok:
                    vq_detail = 'QC visual wajah/posisi lulus pada %d sampel' % int(visual_qc.get('frames_sampled') or 0)
                else:
                    bad = []
                    for row in visual_qc.get('scenes') or []:
                        if not row.get('ok'):
                            bits = []
                            if row.get('missing_face_at_s'):
                                bits.append('wajah < %d di detik %s' % (row.get('expected_faces'), row['missing_face_at_s']))
                            if row.get('blur_at_s'):
                                bits.append('blur di detik %s' % row['blur_at_s'])
                            if row.get('position_mismatch_at_s'):
                                bits.append('posisi tertukar di detik %s' % row['position_mismatch_at_s'])
                            bad.append('scene %s: %s' % (row.get('scene'), ', '.join(bits) or 'gagal'))
                    vq_detail = '; '.join(bad) if bad else ('QC visual gagal: ' + str(visual_qc.get('error') or '-'))
                checks.append({'id': 'visual_qc_faces', 'ok': vq_ok, 'detail': vq_detail})
        if plan['artwork'].get('hyperframes'):
            rr_engine = (rr.get('engine') or '') if isinstance(rr, dict) else ''
            hf_frames = int((rr.get('frames') or 0)) if isinstance(rr, dict) else 0
            if rr_engine == 'remotion':
                rm_ok = hf_frames == int(verified.get('frames') or 0)
                checks.append({'id': 'remotion_render', 'ok': rm_ok,
                               'detail': ('Render visual 2D Remotion (React→MP4) %d frame, props tersimpan' % hf_frames) if rm_ok
                               else ('Render Remotion tidak valid (engine=%s, frame=%s)' % (rr_engine or '-', hf_frames))})
            else:
                hf_ok = rr_engine == 'hyperframes' and hf_frames == int(verified.get('frames') or 0)
                checks.append({'id': 'hyperframes_render', 'ok': hf_ok,
                               'detail': ('Render visual 2D HyperFrames (HTML/CSS/GSAP→MP4) %d frame, sumber HTML dapat diedit' % hf_frames) if hf_ok
                               else ('Render HyperFrames tidak valid (engine=%s, frame=%s)' % (rr_engine or '-', hf_frames))})
    status = 'LOLOS_TEKNIS'
    if any(not c['ok'] for c in checks if c['id'] not in ('digital_silence_review', 'caption_word_range')):
        status = 'GAGAL'
    elif any(not c['ok'] for c in checks):
        status = 'TINJAU'
    qa = {
        'version': '6.2', 'status': status, 'ok': status != 'GAGAL',
        'checks': checks,
        'measured': {'lufs_i': loud.get('integrated_lufs'), 'true_peak_dbtp': loud.get('true_peak_dbtp'),
                     'frames': verified['frames'], 'fps': fps, 'width': verified['width'], 'height': verified['height'],
                     'captions': len(captions), 'speech_lines': verified['speech_lines']},
        'limits': 'LOLOS_TEKNIS hanya berarti profil angka terpenuhi. Angka tidak membuktikan jumlah penutur, kata lengkap, kualitas gerak, kecocokan bibir, atau kelayakan tayang. Dengarkan dan tonton.',
        'pending_review': ['tonton ulang MP4 720p di layar ponsel', 'dengarkan dialog & efek lewat speaker/headphone (status: menunggu tinjauan dengar)',
                           'periksa kontak tangan dengan benda dan kesesuaian gerak bibir'],
        'generated_at': tstamp,
    }
    if visual_qc is not None:
        qa['visual_qc'] = visual_qc
    if plan.get('artwork'):
        qa['limits'] = 'Animatik dari ilustrasi asli. Gerakan tubuh, kontak benda dan sinkronisasi bibir tidak disimulasikan.'
        qa['pending_review'] = ['Periksa urutan gambar, fokus kamera, suara dan subtitle.']
        if plan['artwork'].get('full_motion'):
            qa['limits'] = ('Full Motion AI memakai LTX-Video di GPU Kaggle. Gerak mulut mengikuti envelope audio aktor aktif '
                            '(pendekatan amplitudo, bukan fonem/viseme). Tetap perlu tinjauan visual wajah, tangan dan benda.')
            qa['pending_review'] = ['Periksa wajah, tangan, benda, kesinambungan gerakan dan gerak mulut tiap penutur.',
                                    'Dengarkan hasil ElevenLabs dan musik/SFX lewat speaker/headphone (menunggu tinjauan dengar).']
        elif plan['artwork'].get('hyperframes'):
            qa['limits'] = ('Visual 2D dirender dengan Remotion/HyperFrames React-style (bukan still frame); '
                            'dialog memakai ElevenLabs + subtitle sinkron. Tetap perlu tinjauan tontonan.')
            qa['pending_review'] = ['Periksa gerak kamera, aksi detail (telepon, makan, bayar), dan sinkronisasi subtitle.',
                                    'Dengarkan dialog & musik/SFX lewat speaker/headphone (menunggu tinjauan dengar).']
        elif plan['artwork'].get('motion'):
            qa['face_motion'] = load_json(out/'render_report.json').get('face_motion',[])
            if any(row['unmatched'] for row in qa['face_motion']) and qa['ok']:
                qa['status']='TINJAU'
            qa['limits'] = 'Gerak wajah menggunakan geometri 3D dan amplitudo audio. Tidak ada sinkronisasi fonem, simulasi tubuh atau kontak benda.'
            qa['pending_review'].append('Periksa penutur, gerak bibir dan kedipan setiap wajah yang ditandai.')
    dump_json(out / 'qa_status.json', qa)

    # ---- provenance
    files = {}
    for name in ('plan.json', 'voice.json', 'teks.srt', 'cover.png', 'title.ass', 'subs.ass', 'audio.wav', 'dialog_stem.wav',
                 'narrator_stem.wav', 'actor_stem.wav', 'sfx_stem.wav', 'ambience_stem.wav', 'music_stem.wav', 'video.mp4',
                 'poster.png', 'mix_report.json', 'render_report.json', 'lipsync.json', 'cuts.json', 'visual_qc.json'):
        fp = out / name
        if fp.is_file():
            files[name] = {'sha256': sha256(fp), 'bytes': fp.stat().st_size}
    cast_manifest = [{'id': c.get('id'), 'rig': c.get('rig'), 'shirt': c.get('shirt'), 'pants': c.get('pants'),
                      'voice': c.get('voice'), 'apron': c.get('apron'), 'face': c.get('face')}
                     for c in (plan.get('cast') or [])]
    prov = {
        'version': '6.2', 'schema': plan.get('schema') or 'studio61-adapter', 'engine': 'v6.2',
        'created_at': tstamp, 'project': {'title': plan.get('title'), 'title_mode': plan.get('title_mode'),
                                          'idea': plan.get('idea'), 'genre': plan.get('genre'), 'ratio': plan.get('ratio'),
                                          'fps': fps, 'duration_ms': plan.get('duration_ms'),
                                          'narrator_id': plan.get('narrator_id'), 'narration': plan.get('narration')},
        'planner': plan.get('planner'), 'seed': plan.get('seed'),
        'assets': {'cast': cast_manifest, 'sets': sorted(set(s.get('set') for s in plan['shots'])),
                   'props': sorted(set(p for s in plan['shots'] for p in (s.get('props') or []))),
                   'cameras': sorted(set(s.get('camera') for s in plan['shots'])),
                   'voices': sorted(set(l.get('source') for l in (voice.get('lines') or []) if l.get('source')))},
        'speech': {'lines': len(voice.get('lines') or []), 'captions': len(captions),
                   'engine_order': plan.get('voice',{}).get('engine_order',['supertonic']), 'failed_engines': voice.get('failed_engines') or {},
                   'lipsync': voice.get('lipsync','rms_envelope_approx')},
        'renderers': {'scene':'Original illustrations','video':'kaggle_ltx' if plan['artwork'].get('full_motion') else ('hyperframes_2d' if plan['artwork'].get('hyperframes') else 'animatic'),'cover':'scene 1'} if plan.get('artwork') else {'scene':'Canvas 2D','video':'napi_canvas_cpu','cover':'canvas_cpu'} if canvas_mode(plan) else {'scene':'Blender','video':'raster_cpp_cpu','cover':'cycles_cpu' if (out / 'cover.png').is_file() else None},
        'runtime': {'python': platform.python_version(), 'platform': platform.platform(),
                    'ffmpeg': _tool_version([FFMPEG, '-version']), 'ffprobe': _tool_version([FFPROBE, '-version'])},
        'constraints': {'cpu_only': True, 'no_paid_api': True, 'no_network_during_render': True,
                        'no_watermark': True, 'scene_labels': False, 'title_overlay': bool(verified.get('title_overlay')),
                        'callouts': bool(verified.get('callout_burn'))},
        'files': files,
        'overlays': {'title': bool(verified.get('title_overlay')), 'subtitle_burn': bool(verified.get('subtitle_burn')),
                     'callout_burn': bool(verified.get('callout_burn'))},
    }
    dump_json(out / 'provenance.json', prov)


def mix_project(out, height=1280, burn=True, source_times=None):
    out = Path(out)
    plan = adapt_plan(load_json(out / 'plan.json'))
    voice = load_json(out / 'voice.json')
    for shot in plan['shots']:
        for ln in shot.get('speech', []):
            key = ln.get('voice_id', '')
            if ln.get('hash') and plan.get('artwork'):
                provider = plan['artwork'].get('speech_model')
                if (provider in ('eleven_v3','eleven_multilingual_v2') and ln.get('source') == 'ElevenLabs '+provider
                        and re.fullmatch(r'[A-Za-z0-9_-]{5,100}',key)):
                    continue
                if provider == 'studio_recording' and ln.get('source') in ('Sound','Supertonic 3 '+key):
                    continue
            if not re.fullmatch('[MF][1-5]', key) or ln.get('source') != 'Supertonic 3 ' + key or not ln.get('hash'):
                raise RuntimeError('Dialog versi lama. Jalankan ulang sintesis Supertonic sebelum ekspor.')
    fps = int(plan.get('fps') or 24)
    lines = voice.get('lines') or []
    captions = voice.get('captions') or []
    if not captions and lines:
        # kompatibilitas V6.1: caption satu baris per ucapan
        captions = [{'start_ms': l['global_start_ms'], 'end_ms': l['global_end_ms'], 'text': l['text'],
                     'highlight': '', 'line_id': l['id'], 'speaker': l['speaker'], 'shot': l['shot']} for l in lines]
    bounds = frame_bounds(plan)
    n = bounds[-1]
    t0 = time.time()
    audio_meta = build_audio(out, plan, voice)
    emit({'stage': 'mixing', 'sub': 'audio', 'seconds': round(time.time() - t0, 2)})
    W, H = dims(height, plan.get('ratio', '9:16'))
    has_sub = len(captions) > 0 and plan.get('captions') != 'none'
    if has_sub:
        (out / 'subs.ass').write_text(build_ass(captions, W, H, 'Open Sans Extrabold' if canvas_mode(plan) else SUB_FONT, drama=bool(plan.get('artwork'))), encoding='utf-8')
    else:
        try:
            (out / 'subs.ass').unlink()
        except FileNotFoundError:
            pass
    callout_text = build_callouts_ass(plan, W, H) if plan.get('options', {}).get('callouts') else ''
    if callout_text:
        (out / 'callouts.ass').write_text(callout_text, encoding='utf-8')
    else:
        try:
            (out / 'callouts.ass').unlink()
        except FileNotFoundError:
            pass
    n_callouts = callout_text.count('\nDialogue:') if callout_text else 0
    has_callouts = bool(callout_text)
    title_mode = plan.get('title_mode') or 'hook'
    title_text = '' if title_mode == 'none' else build_title_ass(plan, W, H)
    if title_text:
        (out / 'title.ass').write_text(title_text, encoding='utf-8')
    else:
        try:
            (out / 'title.ass').unlink()
        except FileNotFoundError:
            pass
    has_title = bool(title_text)
    frames_dir = out / 'frames'
    art_video = out/'artwork.mp4' if plan.get('artwork') else None
    if not (art_video or frames_dir / '00000.png').is_file():
        raise RuntimeError('frame final belum dirender')
    measured_src = loudnorm_measure(out / 'audio.wav')
    # pra-limiter transien (TTs/pluk) agar loudnorm dua tahap dapat mencapai -16 LUFS tanpa melewati plafon
    norm_src = out / 'audio_norm_src.wav'
    pre = subprocess.run([FFMPEG, '-nostdin', '-v', 'error', '-y', '-i', str(out / 'audio.wav'), '-af',
                          'alimiter=limit=0.42:attack=2:release=40:level=false', '-c:a', 'pcm_s16le', str(norm_src)],
                         stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
    if pre.returncode != 0 or not norm_src.is_file():
        raise RuntimeError('pra-limiter gagal: %s' % pre.stderr.decode('utf-8', 'replace')[-300:])
    measured = loudnorm_measure(norm_src)
    base_cmd = [FFMPEG, '-nostdin', '-v', 'error', '-y', '-framerate', str(fps), '-start_number', '0',
                '-i', str(frames_dir / '%05d.png'), '-i', str(norm_src)]
    if art_video:
        base_cmd = [FFMPEG,'-nostdin','-v','error','-y','-i',str(art_video),'-i',str(norm_src)]
    if has_sub:
        base_cmd += ['-i', str(out / 'teks.srt')]
    base_cmd += ['-map', '0:v:0', '-map', '1:a:0']
    if has_sub:
        base_cmd += ['-map', '2:s:0']
    filters = []
    if has_title:
        filters.append('ass=title.ass')
    if has_sub and burn:
        filters.append('ass=subs.ass')
    if has_callouts:
        filters.append('ass=callouts.ass')
    if filters and canvas_mode(plan):
        filters = [f + ':fontsdir=' + str(ROOT.parent/'canvas/fonts') for f in filters]
    if filters:
        base_cmd += ['-vf', ','.join(filters)]
    base_cmd += ['-frames:v', str(n), '-r', str(fps), '-c:v', 'libx264', '-threads','4', '-preset', 'veryfast', '-crf', '14' if canvas_mode(plan) else '19',
                 '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '192k' if canvas_mode(plan) else '160k', '-ar', str(SR), '-ac', '2']
    if has_sub:
        base_cmd += ['-c:s', 'mov_text', '-metadata:s:s:0', 'language=ind', '-disposition:s:0', '0']
    base_cmd += ['-metadata', 'comment=Suara buatan AI', '-movflags', '+faststart', str(out / 'video.mp4')]

    def encode(af):
        cmd = base_cmd[:-1] + ['-af', af, str(out / 'video.mp4')]
        p = subprocess.run(cmd, cwd=str(out), stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
        if p.returncode != 0:
            raise RuntimeError('ffmpeg gagal (kode %s): %s' % (p.returncode, p.stderr.decode('utf-8', 'replace')[-600:]))

    af1 = _loudnorm_filter(measured)
    encode(af1)
    loud1 = ebur128_measure(out / 'video.mp4') or {}
    loud = dict(loud1)
    fixed = False
    if loud and (abs(loud['integrated_lufs'] + 16.0) > 1.0 or loud['true_peak_dbtp'] > -1.0):
        af2 = 'loudnorm=I=-16:TP=-1.2:LRA=11:linear=false'
        encode(af2)
        loud = ebur128_measure(out / 'video.mp4') or loud
        fixed = True
    if plan.get('source') == 'nonu_v2':
        jobs = []
        if has_sub:
            if art_video and burn:
                jobs.append((['-i','artwork.mp4','-i','video.mp4','-map','0:v','-map','1:a','-c','copy'], 'clean.mp4'))
            elif burn:
                clean = ['-framerate', str(fps), '-i', 'frames/%05d.png', '-i', 'video.mp4',
                         '-map', '0:v', '-map', '1:a', '-frames:v', str(n), '-c:v', 'libx264', '-threads', '2',
                         '-crf', '19', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-c:a', 'copy']
                if has_title:
                    clean += ['-vf', 'ass=title.ass']
                jobs.append((clean, 'clean.mp4'))
            else:
                jobs.append((['-i', 'video.mp4', '-map', '0:v', '-map', '0:a', '-c', 'copy'], 'clean.mp4'))
        if (out / 'music_stem.wav').is_file():
            jobs.append((['-i', 'video.mp4', '-i', 'dialog_stem.wav', '-i', 'sfx_stem.wav', '-i', 'ambience_stem.wav',
                          '-filter_complex', '[1:a][2:a][3:a]amix=inputs=3:normalize=0,loudnorm=I=-16:TP=-1.5:LRA=11[a]',
                          '-map', '0:v', '-map', '[a]', '-map', '0:s?', '-c:v', 'copy', '-c:s', 'copy',
                          '-ar', '48000', '-c:a', 'aac', '-b:a', '160k'], 'no_music.mp4'))
        for i, (start, end) in enumerate(zip(bounds, bounds[1:])):
            jobs.append((['-ss', str(start/fps), '-i', 'video.mp4', '-t', str((end-start)/fps), '-map', '0:v', '-map', '0:a',
                          '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-crf', '18', '-c:a', 'aac'],
                         'scene-%02d.mp4' % (i+1)))

        def variant(job):
            args, filename = job
            subprocess.run([FFMPEG, '-nostdin', '-v', 'error', '-y', *args, '-movflags', '+faststart', filename],
                           cwd=str(out), check=True, timeout=600)

        # Ekspor turunan (clean/no_music/scene clips) independen; jalankan
        # paralel agar tahap packaging tidak menunggu satu per satu.
        if jobs:
            workers = max(1, min(3, len(jobs), (os.cpu_count() or 4) // 2))
            with ThreadPoolExecutor(max_workers=workers) as pool:
                list(pool.map(variant, jobs))
    emit({'stage': 'mixing', 'sub': 'encode', 'seconds': round(time.time() - t0, 2)})
    loud_ok = bool(loud) and abs(loud.get('integrated_lufs', 0) + 16.0) <= 2.0 and loud.get('true_peak_dbtp', 0) <= -1.0
    # poster dari frame tengah shot pertama
    mid = bounds[0] + max(0, (bounds[1] - bounds[0]) // 2)
    src = frames_dir / ('%05d.png' % mid)
    if art_video and art_video.is_file():
        subprocess.run([FFMPEG, '-nostdin', '-v', 'error', '-y', '-ss', str(mid / float(fps)),
                        '-i', str(art_video), '-frames:v', '1', str(out / 'poster.png')],
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=120)
    if not (out / 'poster.png').is_file() and src.is_file():
        shutil.copyfile(src, out / 'poster.png')
    # verifikasi FFprobe
    probe = ffprobe(out / 'video.mp4')
    streams = probe.get('streams') or []
    video = next((s for s in streams if s.get('codec_type') == 'video'), None)
    audio = next((s for s in streams if s.get('codec_type') == 'audio'), None)
    subs = [s for s in streams if s.get('codec_type') == 'subtitle']
    problems = []
    if not video:
        problems.append('stream video tidak ada')
    else:
        if video.get('codec_name') != 'h264':
            problems.append('codec video bukan h264')
        if int(video.get('width', 0)) != W or int(video.get('height', 0)) != H:
            problems.append('resolusi %sx%s != %dx%d' % (video.get('width'), video.get('height'), W, H))
        if int(video.get('nb_frames', 0)) != n:
            problems.append('jumlah frame %s != %d' % (video.get('nb_frames'), n))
        if video.get('avg_frame_rate') != '%d/1' % fps:
            problems.append('fps %s bukan %d' % (video.get('avg_frame_rate'), fps))
        if video.get('pix_fmt') != 'yuv420p':
            problems.append('pix_fmt %s bukan yuv420p' % video.get('pix_fmt'))
    if not audio:
        problems.append('stream audio tidak ada')
    else:
        if audio.get('codec_name') != 'aac':
            problems.append('codec audio bukan aac')
        if int(audio.get('sample_rate', 0)) != SR or int(audio.get('channels', 0)) != 2:
            problems.append('audio bukan 48 kHz stereo')
        if abs(float(audio.get('duration') or 0) - n / float(fps)) > .10:
            problems.append('durasi audio tidak selaras video (>100 ms)')
        code, err = run_capture([FFMPEG, '-nostdin', '-v', 'error', '-i', str(out / 'video.mp4'), '-vn',
                                 '-f', 'null', '-'])
        if code != 0:
            problems.append('audio MP4 gagal didekode: %s' % err.strip()[-160:])
    try:
        vd = float(probe['format']['duration'])
        if abs(vd - n / float(fps)) > 0.085:
            problems.append('durasi wadah %.3f tidak sesuai %.3f' % (vd, n / float(fps)))
    except Exception:
        pass
    if has_sub and not subs:
        problems.append('track subtitle hilang')
    if title_mode == 'hook' and plan.get('title') and not has_title:
        problems.append('judul hook wajib tetapi overlay judul kosong')
    if not loud_ok:
        problems.append('kenyaringan di luar target: %s' % (loud or 'tidak terukur'))
    if problems:
        raise RuntimeError('verifikasi gagal: ' + '; '.join(problems))
    silences = silence_detect(out / 'video.mp4')
    caption_issues = []
    for c in captions:
        words = str(c.get('text') or '').split()
        if 2 <= len(words) <= 5:
            continue
        if len(words) == 1 and re.search(r'[!?…]$', words[0].strip()):
            continue
        caption_issues.append(c.get('text'))
    verified = {
        'ok': True, 'frames': n, 'width': W, 'height': H, 'fps': fps, 'duration_ms': int(plan['duration_ms']),
        'codec': 'h264', 'pix_fmt': 'yuv420p', 'audio': 'aac/48000/stereo', 'subtitle_track': bool(subs),
        'subtitle_burn': bool(has_sub and burn), 'captions': len(captions), 'callouts': n_callouts,
        'callout_burn': has_callouts, 'title_overlay': has_title, 'title_mode': title_mode,
        'speech_lines': len(lines), 'caption_word_issues': caption_issues,
        'bytes': (out / 'video.mp4').stat().st_size, 'sha256': sha256(out / 'video.mp4'),
        'shots': [{'id': s['id'], 'start_ms': sum(int(x['ms']) for x in plan['shots'][:i]), 'ms': int(s['ms']),
                   'start_frame': bounds[i], 'end_exclusive': bounds[i + 1]}
                  for i, s in enumerate(plan['shots'])],
        'audio_mix': {k: v for k, v in audio_meta.items() if k not in ('speech_schedule', 'sfx_cues')},
        'loudness': {'integrated_lufs': loud.get('integrated_lufs'), 'true_peak_dbtp': loud.get('true_peak_dbtp'),
                     'target_lufs': -16.0, 'ok': loud_ok, 'second_pass': fixed},
        'digital_silences_1_2s': silences,
        'qa': {'loudness_ok': loud_ok, 'silence_1_2s_flagged': len(silences), 'captions': len(captions),
               'speech_lines': len(lines), 'frames_match': True, 'title_overlay': has_title,
               'callouts_overlay': has_callouts, 'video_codec': True},
        'generated_at': time.strftime('%Y-%m-%dT%H:%M:%S%z'),
    }
    dump_json(out / 'verified.json', verified)
    visual_qc = None
    if (plan.get('artwork') or {}).get('full_motion'):
        try:
            from visual_qc import analyze as visual_qc_analyze
            visual_qc = visual_qc_analyze(out, plan, bounds, fps)
        except Exception as exc:
            visual_qc = {'ok': False, 'error': str(exc)[:300]}
        dump_json(out / 'visual_qc.json', visual_qc)
        emit({'stage': 'checking', 'sub': 'visual_qc', 'ok': bool(visual_qc.get('ok'))})
    _write_reports(out, plan, voice, verified, audio_meta, captions, height, burn, measured_src, measured, loud1, loud, fixed,
                   silences, caption_issues, visual_qc)
    emit({'stage': 'checking', 'status': 'verified', 'frames': n, 'lufs': loud.get('integrated_lufs'),
          'true_peak': loud.get('true_peak_dbtp')})
    emit({'status': 'done', 'verified': verified})
    return verified


if __name__ == '__main__':
    out = Path(sys.argv[1]).resolve()
    height = int(sys.argv[2]) if len(sys.argv) > 2 else 1280
    burn = (sys.argv[3] != '0') if len(sys.argv) > 3 else True
    try:
        mix_project(out, height, burn)
    except Exception as exc:
        emit({'status': 'failed', 'error': str(exc)[:600]})
        sys.exit(2)
