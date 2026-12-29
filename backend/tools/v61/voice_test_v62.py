"""Uji lima kalimat V6.2 dengan tiga peran suara (narator, Dika, Bang Udin).
Keluaran: voice_audition.wav (gabungan berurutan, sela 350 ms), WAV tiap baris, report.json.
Jalankan: /opt/studio-v6/voice-env/bin/python -B tools/v61/voice_test_v62.py <out_dir>
"""
import hashlib
import json
import math
import subprocess
import sys
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / 'engine'))
import voice  # noqa: E402
from common import dump_json  # noqa: E402

SR = voice.SR
LINES = [
    ('narator', 'M2', 1.0, 1.0, 'Hangat, langsung masuk cerita, tekanan pada "sedikit".', 'Dika cuma minta sedikit kuah.'),
    ('dika', 'M5', 1.08, 1.05, 'Ramah, ringan, tidak terdengar seperti pembaca berita.', 'Sedikit aja ya, Bang.'),
    ('bang_udin', 'M3', 0.94, 0.94, 'Dua bagian terdengar terpisah, datar dan yakin.', 'Siap. Sedikit.'),
    ('dika', 'M5', 1.08, 1.05, 'Intonasi bertanya, kata "mata" utuh, vokal akhir jelas.', 'Bang, itu kuah apa obat mata?'),
    ('narator', 'M2', 1.0, 1.0, 'Singkatan dan angka diucapkan tepat.', 'Pak RT membeli bakso seharga Rp5.000.'),
]


def db(v):
    return round(20.0 * math.log10(max(float(v), 1e-9)), 2)


def measure(path):
    p = subprocess.run(['ffmpeg', '-nostdin', '-hide_banner', '-nostats', '-i', str(path), '-vn',
                        '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11:print_format=json', '-f', 'null', '-'],
                       stderr=subprocess.PIPE, stdout=subprocess.DEVNULL)
    err = p.stderr.decode('utf-8', 'replace')
    import re
    m = re.findall(r'\{[^{}]*"input_i"[^{}]*\}', err)
    if not m:
        return None
    try:
        j = json.loads(m[-1])
        return {'input_i': float(j['input_i']), 'input_tp': float(j['input_tp']), 'input_lra': float(j['input_lra'])}
    except Exception:
        return None


def main():
    out = Path(sys.argv[1] if len(sys.argv) > 1 else (ROOT / 'voice-audition-v62'))
    out.mkdir(parents=True, exist_ok=True)
    engine = voice.SpeechEngine()
    gap = np.zeros(int(SR * 0.35), dtype=np.float32)
    parts, rows = [], []
    for i, (role, vkey, pitch, speed, note, text) in enumerate(LINES, 1):
        spoken = voice.normalize_spoken(text)
        x, source, extra = voice.synth(engine, vkey, spoken, speed, pitch)
        name = '%02d_%s.wav' % (i, role)
        voice.write_wav(out / name, x)
        dur = len(x) / float(SR)
        rows.append({'no': i, 'role': role, 'voice': vkey, 'pitch': pitch, 'speed': speed,
                     'text_display': text, 'text_spoken': spoken, 'file': name,
                     'engine': source, 'sample_rate': SR, 'duration_s': round(dur, 3),
                     'peak_dbfs': db(float(np.max(np.abs(x)))), 'rms_dbfs': db(float(np.sqrt(np.mean(x * x)))),
                     'hash_sha256': hashlib.sha256((out / name).read_bytes()).hexdigest(),
                     'status': 'ok', 'note': note, 'detail': extra})
        parts.append(x)
        if i < len(LINES):
            parts.append(gap)
    mixed = np.concatenate(parts)
    voice.write_wav(out / 'voice_audition.wav', mixed / max(1.0, float(np.max(np.abs(mixed))) / .95))
    meas = measure(out / 'voice_audition.wav') or {}
    report = {
        'version': '6.2', 'sample_rate': SR, 'channels': 1,
        'sentence_count': len(rows), 'gap_ms': 350,
        'total_duration_s': round(sum(r['duration_s'] for r in rows) + 0.35 * (len(rows) - 1), 3),
        'sources': sorted(set(r['engine'] for r in rows)),
        'failed_engines': engine.failed,
        'lines': rows,
        'audition': {'file': 'voice_audition.wav', 'loudness': meas,
                     'status': 'menunggu tinjauan dengar',
                     'note': 'Uji teknis TTS selesai; penilaian kualitas dengar dilakukan manusia.'},
        'mapping': {
            'narator': {'voice': 'M2', 'profil': 'Supertonic 3 M2, hangat dan jelas'},
            'dika': {'voice': 'M5', 'profil': 'Supertonic 3 M5, anak cepat dan ingin tahu'},
            'bang_udin': {'voice': 'M3', 'profil': 'Supertonic 3 M3, dewasa dengan jeda datar'},
        },
    }
    dump_json(out / 'report.json', report)
    print(json.dumps({'ok': True, 'out': str(out), 'lines': len(rows), 'sources': report['sources'],
                      'total_duration_s': report['total_duration_s'], 'loudness': meas}, ensure_ascii=False))


if __name__ == '__main__':
    main()
