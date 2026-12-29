"""Tes suara V6.1 (Tahap 2): uji TTS Indonesia Supertonic 3,
ukur durasi & kejernihan WAV nyata, simpan sampel, dan verifikasi penjadwalan SRT mengikuti durasi aktual.
Jalankan: /opt/studio-v6/voice-env/bin/python -B tools/v61/voice_test.py [out_dir]
"""
import json
import shutil
import sys
import time
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / 'engine'))
import voice  # noqa: E402
from common import dump_json, load_json  # noqa: E402

SENTENCES = [
    (0, 'Beli bakso lima ribu, dapat lima butir.', 'M2', 'narator'),
    (1, 'Lima ribu, dapat lima butir.', 'F2', 'bu_warung'),
    (2, 'Lho, ini kok delapan butir?', 'M5', 'raka'),
    (3, 'Harganya Rp5.000 saja, Bu!', 'M1', 'ketua'),
    (4, 'Delapan butir? Rezeki!', 'M5', 'raka'),
    (5, 'Kata Ibu, olahraga cukup pakai semangat!', 'M5', 'raka'),
    (6, 'Pak RT, mangkoknya belum saya isi.', 'F2', 'bu_warung'),
    (7, 'Lima ribu dapat sebaskom?!', 'F3', 'sari'),
    (8, 'Aduh, kacamataku hilang!', 'M1', 'ketua'),
    (9, 'Sepuluh ribu dapat dua puluh butir, ya?', 'F2', 'bu_warung'),
]
ENGINES = [('supertonic', 'Supertonic 3')]


def analyze(x):
    peak = float(np.max(np.abs(x))) if len(x) else 0.0
    rms = float(np.sqrt(np.mean(x * x))) if len(x) else 0.0
    idx = np.flatnonzero(np.abs(x) > .008)
    lead_ms = float(round(idx[0] * 1000.0 / voice.SR, 1)) if len(idx) else None
    tail_ms = float(round((len(x) - 1 - idx[-1]) * 1000.0 / voice.SR, 1)) if len(idx) else None
    return {'duration_ms': int(round(len(x) * 1000.0 / voice.SR)), 'rms': round(rms, 4), 'peak': round(peak, 3),
            'clipped': bool(peak >= .985), 'lead_silence_ms': lead_ms, 'tail_silence_ms': tail_ms}


def main():
    out = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else (ROOT / 'voice-tests').resolve()
    out.mkdir(parents=True, exist_ok=True)
    eng = voice.SpeechEngine()
    rows, failures = [], []
    t_all = time.time()
    for idx, text, vkey, role in SENTENCES:
        spoken = voice.normalize_spoken(text)
        for ename, elabel in ENGINES:
            t0 = time.time()
            model = vkey
            x, _, _ = voice.synth(eng, vkey, spoken, 1.0, 1.0)
            secs = round(time.time() - t0, 2)
            wav = out / ('%s__%s__%02d.wav' % (ename, model, idx))
            voice.write_wav(wav, x)
            st = analyze(x)
            ok = bool((0.4 <= st['duration_ms'] / 1000.0 <= 9.0) and not st['clipped'] and st['rms'] > 0.025 and st['lead_silence_ms'] is not None and st['lead_silence_ms'] < 120 and st['tail_silence_ms'] < 160)
            row = {'id': idx, 'role': role, 'text': text, 'spoken_text': spoken, 'voice_key': vkey, 'engine': ename,
                   'engine_label': elabel, 'model': model, 'file': wav.name, 'synthesis_seconds': secs, **st, 'ok': ok}
            rows.append(row)
            if not ok:
                failures.append(row)
    total_secs = round(time.time() - t_all, 2)

    # ---- simulasi penjadwalan pipeline nyata pada rencana bakso 15 dtk (durasi WAV aktual → SRT)
    import planner
    sim = {'ok': False}
    try:
        work = out / '_timing_check'
        if work.exists():
            shutil.rmtree(work)
        work.mkdir(parents=True)
        res = planner.plan_project({'prompt': 'Beli bakso lima ribu, dapatnya seabrek.', 'options': {'duration_seconds': 15, 'ratio': '9:16', 'use_ai': False}})
        dump_json(work / 'plan.json', res['plan'])
        vres = voice.synth_plan(work)
        plan2 = load_json(work / 'plan.json')
        vman = load_json(work / 'voice.json')
        lines = vman['lines']
        cum = 0
        overlap, outside, missing = [], [], []
        for sh in plan2['shots']:
            prev_end = -1
            for sp in sh['speech']:
                ln = next((l for l in lines if l['id'] == sp.get('id')), None)
                if not ln or not (work / ln['file']).is_file():
                    missing.append(sp.get('id'))
                    continue
                if ln['start_ms'] < prev_end:
                    overlap.append(ln['id'])
                if ln['end_ms'] > sh['ms']:
                    outside.append(ln['id'])
                prev_end = ln['end_ms']
            cum += sh['ms']
        srt = (work / 'teks.srt').read_text(encoding='utf-8') if (work / 'teks.srt').is_file() else ''
        sim = {'ok': bool(not overlap and not outside and not missing and bool(srt)), 'shots': len(plan2['shots']),
               'lines': len(lines), 'overlap': overlap, 'outside': outside, 'missing': missing,
               'durations_ms': {l['id']: l['duration_ms'] for l in lines},
               'sources': vres.get('sources'), 'warnings': vres.get('warnings', [])}
    except Exception as exc:
        sim = {'ok': False, 'error': str(exc)[:300]}

    report = {
        'generated_at': time.strftime('%Y-%m-%dT%H:%M:%S'),
        'engines_tested': [e[0] for e in ENGINES],
        'sentences': len(SENTENCES), 'samples': len(rows), 'total_seconds': total_secs,
        'passed': sum(1 for r in rows if r['ok']), 'failed': len(failures),
        'engine_summary': {},
        'timing_simulation': sim,
        'samples_detail': rows,
    }
    for ename, elabel in ENGINES:
        sub = [r for r in rows if r['engine'] == ename]
        durs = [r['duration_ms'] for r in sub]
        report['engine_summary'][ename] = {
            'label': elabel, 'ok': sum(1 for r in sub if r['ok']), 'total': len(sub),
            'avg_duration_ms': int(round(sum(durs) / max(1, len(durs)))), 'min_ms': min(durs), 'max_ms': max(durs),
            'avg_synthesis_seconds': round(sum(r['synthesis_seconds'] for r in sub) / max(1, len(sub)), 2),
            'clipped': sum(1 for r in sub if r['clipped']),
        }
    dump_json(out / 'report.json', report)
    # halaman dengar sederhana
    html = ['<!doctype html><meta charset="utf-8"><title>V6.1 Uji Suara</title><style>body{font-family:system-ui;background:#0f172a;color:#e2e8f0;padding:24px;max-width:960px;margin:auto} .row{border:1px solid #334155;border-radius:10px;padding:10px 14px;margin:8px 0;background:#1e293b} audio{vertical-align:middle;width:240px} code{color:#fbbf24} .ok{color:#34d399}.bad{color:#fb7185}</style>',
            '<h1>V6.1 · Uji Suara TTS Indonesia</h1><p>%d kalimat × %d mesin = %d sampel · lulus %d · total %.1f dtk</p>' % (
                len(SENTENCES), len(ENGINES), len(rows), report['passed'], total_secs)]
    for ename, elabel in ENGINES:
        s = report['engine_summary'][ename]
        html.append('<h2>%s — %d/%d ok · rata-rata %d ms · sintesis %.2f dtk</h2>' % (elabel, s['ok'], s['total'], s['avg_duration_ms'], s['avg_synthesis_seconds']))
        for r in rows:
            if r['engine'] != ename:
                continue
            html.append('<div class="row"><span class="%s">%s</span> <b>%02d</b> <code>%s</code> — "%s" → <i>%s</i> · %d ms · rms %.3f · puncak %.2f<br><audio controls preload="none" src="%s"></audio></div>' % (
                'ok' if r['ok'] else 'bad', 'OK' if r['ok'] else 'X', r['id'], r['voice_key'], r['text'], r['spoken_text'], r['duration_ms'], r['rms'], r['peak'], r['file']))
    html.append('<h2>Simulasi penjadwalan pipeline (rencana bakso 15 dtk)</h2><pre>%s</pre>' % json.dumps(sim, ensure_ascii=False, indent=1))
    (out / 'index.html').write_text('\n'.join(html), encoding='utf-8')
    print(json.dumps({k: v for k, v in report.items() if k != 'samples_detail'}, ensure_ascii=False)[:1800])


if __name__ == '__main__':
    main()
