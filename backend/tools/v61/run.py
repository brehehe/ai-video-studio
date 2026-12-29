"""CLI tunggal V6.1 untuk dipanggil worker Laravel.
Perintah: plan | voice | preview | final | mix
Setiap baris stdout adalah objek JSON (progres); baris terakhir memuat status.
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
from common import adapt_plan, dump_json, emit, load_json  # noqa: E402


def opts(argv):
    out = {}
    for a in argv:
        if a.startswith('--'):
            k, _, v = a[2:].partition('=')
            out[k] = v if v != '' else '1'
    return out


def main():
    if len(sys.argv) < 3:
        emit({'status': 'failed', 'error': 'pemakaian: run.py <plan|voice|preview|final|mix> <out_dir> [opsi]'})
        sys.exit(2)
    cmd = sys.argv[1]
    out = Path(sys.argv[2]).resolve()
    out.mkdir(parents=True, exist_ok=True)
    o = opts(sys.argv[3:])
    try:
        if cmd in ('voice','preview','final','mix'):
            from validate import validate_project
            errors=validate_project(adapt_plan(load_json(out / 'plan.json')))
            if errors:
                raise ValueError('Rencana belum valid. '+errors[0])
        if cmd == 'plan':
            import planner
            src = Path(sys.argv[3]) if len(sys.argv) > 3 and not sys.argv[3].startswith('--') else None
            payload = load_json(src) if src else json.load(sys.stdin)
            res = planner.plan_project(payload)
            dump_json(out / 'plan_result.json', res)
            if res.get('status') == 'ready' and res.get('plan'):
                dump_json(out / 'plan.json', res['plan'])
            emit(res)
        elif cmd == 'nonu-build':
            import nonu
            res = nonu.build_plan(out)
            emit({'status': 'done', **res})
        elif cmd == 'voice':
            import voice
            res = voice.synth_plan(out)
            emit({'status': 'done', **res})
        elif cmd in ('preview', 'final'):
            import render
            plan = load_json(out / 'plan.json')
            rb = render.run_build(out, force=bool(o.get('force')))
            emit({'stage': 'build', **rb})
            if cmd == 'preview':
                prev = render.render_previews(out, plan)
                emit({'status': 'done', 'stage': 'previewing', 'previews': len(prev), 'build': rb})
            else:
                height = int(o.get('height') or 1280)
                aa = int(o['aa']) if 'aa' in o else None
                reuse = None
                if o.get('reuse'):
                    reuse = load_json(o['reuse'])
                res = render.render_final(out, plan, height=height, aa=aa, resume=o.get('resume', '1') != '0',
                                          chunk=int(o.get('chunk') or 36), reuse=reuse)
                emit({'status': 'done', 'stage': 'rendering', **res})
        elif cmd == 'mix':
            import mix
            height = int(o.get('height') or 1280)
            burn = o.get('burn', '1') != '0'
            verified = mix.mix_project(out, height=height, burn=burn)
            emit({'status': 'done', 'stage': 'checking', 'verified': verified})
        elif cmd == 'validate-shot':
            from validate import normalize_shot, validate_shot
            payload = load_json(sys.argv[3])
            shot = normalize_shot(payload.get('shot') or {}, payload.get('shot_id'))
            errs = validate_shot(shot, int(payload.get('ms') or shot.get('ms') or 0), payload.get('cast_ids'))
            emit({'ok': not errs, 'errors': errs, 'shot': shot})
        elif cmd == 'validate-plan':
            from validate import normalize_shot, validate_project
            payload = load_json(sys.argv[3])
            plan = adapt_plan(payload.get('plan') or {})
            plan['shots'] = [normalize_shot(s, s.get('id')) for s in (plan.get('shots') or [])]
            errs = validate_project(plan)
            emit({'ok': not errs, 'errors': errs, 'plan': plan})
        else:
            raise ValueError('perintah tidak dikenal: %s' % cmd)
    except Exception as exc:
        emit({'status': 'failed', 'error': str(exc)[:800]})
        sys.exit(2)


if __name__ == '__main__':
    main()
