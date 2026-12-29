"""Skrip Blender V6.1 (versi ekspresif): rencana cerita -> panggung 3D -> studio.bin (raster CPU).
Fitur: staging konsisten antar-shot (kiri/kanan menurut manifest cast), gestur & emosi tegas,
aim tangan/kepala ke properti, kesinambungan properti (dipegang/diserahkan), kamera aman tepi + settle.
"""
import json
import sys
from math import sin, cos, pi, sqrt, atan2
from pathlib import Path

import bpy
from mathutils import Vector, Matrix

HERE = Path(__file__).resolve().parent
sys.path[:0] = [str(HERE), str(HERE / 'engine')]
import family_scene
from engine.exporter import export  # noqa: E402
from engine.cast import control, span  # noqa: E402
from engine.geometry import ball, box, cone, group  # noqa: E402
from assets_rig import Actor, ease, smooth  # noqa: E402
from assets_world import make_prop, build_set, PROP_SURFACE  # noqa: E402
from common import frame_at  # noqa: E402

FPS = 24
AF = {'9:16': 1.0, '1:1': 16 / 9, '16:9': (16 / 9) ** 2}
DESK_SLOTS = {'gang': (.98, .04, .58), 'kelas': (.98, .04, .58), 'lapangan': (-1.40, .90, .29)}
FLOOR_SLOTS = [(1.10, -.42), (.82, -.34), (1.42, -.18), (.50, -.44)]
DESK_OFFSETS = [(0.0, .0), (-.12, -.08), (.12, -.07)]
HOLD_VERBS = ('angkat', 'pegang', 'sodorkan', 'taruh', 'makan')


def out_dir():
    return Path(sys.argv[sys.argv.index('--') + 1]).resolve()


def load_json(p, default=None):
    p = Path(p)
    return json.loads(p.read_text(encoding='utf-8')) if p.is_file() else default


# --------------------------------------------------------------------------- staging
def cast_rank(plan):
    return {c['id']: i for i, c in enumerate(plan.get('cast') or [])}


def ordered_cast(shot, rank):
    return sorted(shot.get('cast') or [], key=lambda c: rank.get(c, 99))


def stage_positions(shot, rank):
    cast = ordered_cast(shot, rank)
    blocking = shot.get('blocking') or {}
    if len(cast) <= 2 and blocking:
        pos = {}
        n = len(cast)
        for i, aid in enumerate(cast):
            if aid in blocking and isinstance(blocking[aid], (int, float)):
                pos[aid] = (float(blocking[aid]), shot.get('blocking_y') or 0.0)
            elif n == 1:
                pos[aid] = (0.0, 0.0)
            else:
                pos[aid] = (-.56 if i == 0 else .56, .02)
        if pos:
            return pos
    n = len(cast)
    off = -.22 if shot.get('set') == 'kelas' else 0.0
    if shot['set'] in ('dapur','kebun') and n==2:
        return {cast[0]:(-.305,.0),cast[1]:(.343,.0)}
    if n <= 1:
        x0 = {0: 0.0}.get(0)
        if shot.get('set') == 'kelas':
            xs = [-.24]
        elif shot.get('set') == 'gang':
            xs = [.26]
        else:
            xs = [0.0]
        ys = [0.0]
    elif n == 2:
        xs, ys = [-.62, .62], [.03, .03]
    elif n == 3:
        xs, ys = [-1.02, 0.0, 1.02], [.02, .24, .02]
    else:
        xs, ys = [-1.04, -.35, .35, 1.04], [.02, .20, .20, .02]
    return {aid: (off + xs[i], ys[i]) for i, aid in enumerate(cast)}


def yaw_for(aid, base_pos, shot):
    cast = shot.get('cast') or []
    if len(cast) <= 1:
        return 0.0
    x, _ = base_pos
    return -.12 if x > .08 else (.12 if x < -.08 else 0.0)


def prop_base_pos(shot, kind, index, cpos, rank):
    side = 1 if (index % 2 == 0) else -1
    cast = ordered_cast(shot, rank)
    if PROP_SURFACE.get(kind) == 'desk':
        bx, by, bz = DESK_SLOTS.get(shot.get('set'), (.98, .04, .58))
        ox, oy = DESK_OFFSETS[index % len(DESK_OFFSETS)]
        if shot.get('set') == 'lapangan':
            ox, oy = (index % 3 - 1) * .22, (index % 2) * .04
        if len(cast) == 1 and shot.get('set') in ('gang', 'kelas'):
            bx = cpos[cast[0]][0] + .60
            ox, oy = 0.0, .02
        return [bx + ox, by + oy, bz]
    if kind == 'gerobak':
        return [1.16, -.36, 0.0]
    if kind == 'sepatu':
        return [0.55, 0.25, 0.0]
    if kind == 'tas' and cast and any(a.get('verb') == 'buka_tas' and a.get('target') == 'tas' for a in (shot.get('actions') or [])):
        ax, ay = cpos[cast[0]]
        return [ax + .46, ay - .10, 0.0]
    fx, fy = FLOOR_SLOTS[index % len(FLOOR_SLOTS)]
    if index > 1 and side < 0:
        fx = -fx
    return [fx, fy, 0.0]


def receiver_for(who, cast):
    """Penerima serahan: aktor lain dalam shot (menurut urutan manifest)."""
    others = [c for c in cast if c != who]
    return others[0] if others else who


def prepare_shot_props(plan, rank):
    """Rencana kepemilikan properti per shot (kesinambungan antar-potongan)."""
    carry = {}
    shots_plan = []
    for si, shot in enumerate(plan['shots']):
        cast = ordered_cast(shot, rank)
        cpos = stage_positions(shot, rank)
        actions = shot.get('actions') or []
        ms = float(shot['ms'])
        per = {}
        for idx, pk in enumerate(shot.get('props') or []):
            base = prop_base_pos(shot, pk, idx, cpos, rank)
            holds = sorted([a for a in actions if a.get('target') == pk and a.get('verb') in HOLD_VERBS],
                           key=lambda a: a['start_ms'])
            cur = carry.get(pk) if carry.get(pk) in cast else None
            # properti sudah dipegang sejak awal bila aksi pegang/angkat dimulai sangat awal,
            # atau aksi 'sodorkan' (barang dibawa sejak awal shot)
            if cur is None and holds and holds[0]['who'] in cast:
                first = holds[0]
                if first['verb'] == 'sodorkan' or (first['verb'] in ('angkat', 'pegang', 'makan') and first['start_ms'] <= .24 * ms):
                    cur = first['who']
            timeline = [(0, cur, False)]
            for a in holds:
                verb, who, st, en = a['verb'], a['who'], int(a['start_ms']), int(a['end_ms'])
                if who not in cast:
                    continue
                if verb in ('angkat', 'pegang', 'makan'):
                    if cur != who:
                        timeline.append((st, who, False))
                    cur = who
                elif verb == 'sodorkan':
                    if cur != who:
                        timeline.append((st, who, False))
                    cur = who
                    recv = receiver_for(who, cast)
                    timeline.append((en, recv, False))
                    cur = recv
                elif verb == 'taruh':
                    if cur != who:
                        timeline.append((st, who, False))
                    timeline.append((en, None, True))
                    cur = None
            carry[pk] = cur if cur in cast else None
            # rapikan timeline: urut & buang entri berurutan sama
            timeline.sort(key=lambda e: e[0])
            clean = []
            for e in timeline:
                if clean and clean[-1][0] == e[0]:
                    clean[-1] = e
                else:
                    clean.append(e)
            per[pk] = {'base': base, 'timeline': clean, 'index': idx}
        shots_plan.append(per)
    return shots_plan


def prop_holder(entry, t_ms):
    holder, fixed = entry['timeline'][0][1], entry['timeline'][0][2]
    for tm, h, f in entry['timeline']:
        if tm <= t_ms:
            holder, fixed = h, f
        else:
            break
    return holder, fixed


def compute_walk(base_x, base_y, actions, t, scale, ms):
    """Posisi root (x, y), status jalan/lari, dan arah hadap selama berjalan."""
    x, y = base_x, base_y
    walk = None
    for a in sorted(actions, key=lambda a: a['start_ms']):
        verb, st, en = a['verb'], a['start_ms'], a['end_ms']
        if t < st:
            continue
        p = ease((min(t, en) - st) / max(1.0, en - st))
        r = max(0.0, min(1.0, (t - st) / max(1.0, en - st)))
        if verb == 'jalan':
            d = 1 if base_x <= .18 else -1
            from_x, to_x = base_x - d * 1.18 * scale, base_x
            x = from_x + (to_x - from_x) * p
            if st <= t < en:
                dur = (en - st) / 1000.0
                walk = {'kind': 'jalan', 'dir': d, 'phase': (t - st) / 1000.0 * 9.6 * max(.85, min(1.35, .55 / max(.28, dur / 2.4))),
                        'turn': min(smooth(.02, .16, r), 1 - smooth(.86, 1, r)), 'rate': 1.0}
        elif verb == 'lari':
            # lari tetap di dalam bingkai: sprint cepat ke arah tengah/lawan (tidak keluar tepi)
            if st > .22 * ms:
                d = -1 if base_x > .18 else 1
                from_x, to_x = base_x, base_x + d * .62 * scale
            else:
                d = 1 if base_x <= .18 else -1
                from_x, to_x = base_x - d * 1.9 * scale, base_x
            x = from_x + (to_x - from_x) * p
            if st <= t < en:
                walk = {'kind': 'lari', 'dir': d, 'phase': (t - st) / 1000.0 * 16.5,
                        'turn': min(smooth(.02, .14, r), 1 - smooth(.88, 1, r)), 'rate': 1.0}
        elif verb == 'mundur':
            y = base_y + .24 * scale * p
    return x, y, walk


def emotion_for(verbs):
    if 'kaget' in verbs:
        return 'kaget', True
    if 'sembunyi' in verbs:
        return 'malu', False
    if 'makan' in verbs:
        return 'senang', False
    if 'angkat_brow' in verbs and not ({'tertawa', 'menunduk', 'tepuk_dahi', 'garuk_kepala', 'angkat_bahu', 'menggeleng', 'terdiam'} & verbs):
        return 'heran', False
    return _emotion_for2(verbs)


def _emotion_for2(verbs):
    if 'tertawa' in verbs:
        return 'senang', False
    if 'menunduk' in verbs:
        return 'malu', False
    if 'terdiam' in verbs:
        return 'datar', False
    if 'tepuk_dahi' in verbs:
        return 'kesal', False
    if 'garuk_kepala' in verbs or 'angkat_bahu' in verbs or 'menggeleng' in verbs:
        return 'bingung', False
    if 'angkat_brow' in verbs:
        return 'kaget', False
    return 'netral', False


# --------------------------------------------------------------------------- kamera
def camera_for(shot, si, u, cpos, prop_world, actors, rank, nframes_ms, shake=0.0):
    """Kembalikan (cx, cz, width, cy). Semua peserta dijaga di dalam batas aman bingkai."""
    cam = shot.get('camera') or 'lebar'
    cast = ordered_cast(shot, rank)
    xs = [cpos[c][0] for c in cast] or [0.0]
    first_speaker = next((sp['speaker'] for sp in shot.get('speech') or [] if sp['speaker'] in cast), None)
    last_speaker = next((sp['speaker'] for sp in reversed(shot.get('speech') or []) if sp['speaker'] in cast), None)
    focus = first_speaker or (cast[0] if cast else None)
    e = ease(u)

    def fit(minx, maxx, margin, base_cx, base_w):
        need = (maxx - minx) + 2 * margin
        w = max(base_w, need)
        lo = maxx + margin - w / 2.0
        hi = minx - margin + w / 2.0
        cx = min(max(base_cx, lo), hi) if lo <= hi else (minx + maxx) / 2.0
        return cx, w

    def bounds(aid, margin, pad=0.30):
        x = cpos[aid][0]
        return x - pad, x + pad

    def actor_pad(aid):
        return .30 * (actors[aid].s if aid in actors else 1.0)

    if shot['set'] in ('dapur','kebun') and cast:
        subject=shot.get('focus') if shot.get('focus') in cast else focus
        x=cpos[subject][0]
        if cam=='detail_benda':
            return -.07,1.026,.746-.058*e,-.46
        if cam in ('dekat','reaksi'):
            return x*.92+.014*sin(si+u*3), (1.117 if not actors[subject].child else .98), (1.035 if si==0 else .842)-.049*e,0
        return 0,1.08,1.424+(.18*(1-e) if cam=='gerak_mendekat' else 0),0
    if shot.get('focus') in cast and cam in ('dekat','reaksi'):
        who=shot['focus']
        return cpos[who][0], .84 if actors[who].child else 1.10, 1.094-.052*e, 0
    if cam=='detail_benda' and 'buku' in prop_world:
        px,py,pz=prop_world['buku']
        return px,pz+.08,.83-.065*e,py
    if cam == 'halaman':
        return 0.0, 1.05, 3.90, 0.0
    if cam == 'dua_tokoh' and len(cast) >= 2:
        pair = cast[:2]
        xs2 = sorted(cpos[c][0] for c in pair)
        cx, width = fit(xs2[0] - actor_pad(pair[0]), xs2[-1] + actor_pad(pair[1]), .36, (xs2[0] + xs2[-1]) / 2, max(2.75, xs2[-1] - xs2[0] + 1.95))
        cz, cy = 1.02, 0.0
    elif cam in ('dekat', 'reaksi'):
        who = focus if cam == 'dekat' else (last_speaker or focus)
        cx0 = cpos[who][0] if who in cpos else 0.0
        pad = actor_pad(who) if who else .3
        child = bool(who and who in actors and actors[who].child)
        if cam == 'dekat':
            base_w = 1.46 - .05 * ease(min(1.0, u * 2.0))
            cz = .58 if child else .68
            cx, width = fit(cx0 - pad, cx0 + pad, .26, cx0, base_w)
        else:
            base_w = 1.56 - .07 * ease(min(1.0, u * 2.3))
            cz = .56 if child else .66
            cx, width = fit(cx0 - pad, cx0 + pad, .26, cx0, base_w)
        cy = 0.0
    elif cam == 'detail_benda':
        pname = (shot.get('props') or [None])[0]
        if pname and pname in prop_world:
            px, py, pz = prop_world[pname]
            cx0, pz = px, pz
        else:
            cx0, pz = 0.0, .5
        base_w = 1.58 - .16 * ease(min(1.0, u * 2.2))
        cx, width = fit(cx0 - .42, cx0 + .42, .14, cx0, base_w)
        cz = max(.52, pz + .28)
        cy = 0.0
    elif cam == 'gerak_mendekat':
        xs_sorted = sorted(xs)
        cxs = (xs_sorted[0] + xs_sorted[-1]) / 2.0
        span_x = xs_sorted[-1] - xs_sorted[0]
        end_w = max(2.6, span_x + 2.05)
        start_w = max(4.15, span_x + 2.7)
        cx, width = fit(min(xs) - .3, max(xs) + .3, .34, cxs, start_w + (end_w - start_w) * e)
        cz, cy = 1.09 - .06 * e, 0.0
    else:  # lebar
        cx0 = 0.0
        cx, width = fit(min(xs) - .3, max(xs) + .3, .42, cx0, 4.05)
        cx += .07 * (e - .5)
        cz, cy = 1.11, 0.0
    # drift halus + guncangan kaget
    cx += .018 * sin(si * 1.7 + u * 2.0) + shake * .018 * sin(si * 3.1 + u * 41.0)
    cz += shake * .006 * sin(si * 2.3 + u * 53.0)
    return cx, cz, width, cy


# --------------------------------------------------------------------------- utama
def main():
    out = out_dir()
    plan = load_json(out / 'plan.json')
    voice = load_json(out / 'voice.json', {'lines': []}) or {'lines': []}
    fps = int(plan.get('fps') or 24)
    shots = plan['shots']
    shot_starts = []
    cum = 0
    for sh in shots:
        shot_starts.append(cum)
        cum += int(sh['ms'])
    total_ms = float(cum)
    cum = 0
    bounds = [0]
    for sh in shots:
        cum += int(sh['ms'])
        b = frame_at(cum, fps)
        if b <= bounds[-1]:
            b = bounds[-1] + 1
        bounds.append(b)
    n = bounds[-1]
    rank = cast_rank(plan)
    shot_prop_plans = prepare_shot_props(plan, rank)

    env = {}
    for ln in voice.get('lines') or []:
        env.setdefault((ln['shot'], ln['speaker']), []).append(ln)

    def talk_level(sid, aid, k):
        lvl = 0.0
        for ln in env.get((sid, aid), []):
            arr = ln.get('envelope') or []
            if 0 <= k < len(arr):
                lvl = max(lvl, float(arr[k]))
        return min(1.0, lvl)

    bpy.ops.wm.read_factory_settings(use_empty=True)
    scene = bpy.context.scene
    scene.frame_start = 1
    scene.frame_end = n
    scene.render.engine='CYCLES'
    scene.cycles.device='CPU'
    scene.cycles.samples=4
    scene.render.fps = fps
    scene.render.resolution_x = 720
    scene.render.resolution_y = 1280
    scene.render.resolution_percentage = 100
    bpy.ops.object.camera_add()
    cam = bpy.context.object
    scene.camera = cam
    cam.data.type = 'ORTHO'
    cam.data.sensor_fit = 'HORIZONTAL'
    scene.world = bpy.data.worlds.new('Langit')
    scene.world.color = (.55, .72, .86)

    set_keys = []
    set_palettes = {}
    for sh in shots:
        pal = sh.get('palette') if isinstance(sh.get('palette'), dict) else {}
        pal_key = tuple(sorted((str(k), str(v)) for k, v in pal.items()))
        k = (sh['set'], sh.get('light', 'pagi'), pal_key)
        if k not in set_palettes:
            set_palettes[k] = pal
        if k not in set_keys:
            set_keys.append(k)
    sets = {}
    for k in set_keys:
        table = plan.get('source') != 'nonu_v2' or any(
            PROP_SURFACE.get(p) == 'desk' for sh in shots if sh['set'] == k[0] for p in sh.get('props', []))
        gp = build_set(k[0], k[1], set_palettes.get(k), terrace_table=table)
        gp.location = (0, 0, 0)
        sets[k] = gp
    prop_kinds = []
    for sh in shots:
        for p in sh.get('props') or []:
            if p not in prop_kinds:
                prop_kinds.append(p)
    props = {}
    for pk in prop_kinds:
        gp = make_prop(pk)
        gp.location = (300, 0, 0)
        props[pk] = gp
    spec_by_id = {c['id']: c for c in plan.get('cast') or []}
    actors = {}
    for i, (aid, spec) in enumerate(spec_by_id.items()):
        if any(s['set'] in ('dapur','kebun') for s in shots) and spec.get('rig')=='anak':
            spec=dict(spec,scale=.854)
        a = Actor(spec, i)
        a.root.location = (300, 0, 0)
        actors[aid] = a

    controls = [cam, *sets.values(), *props.values()]
    for a in actors.values():
        controls += a.controls

    filmfile, save = export(out, scene, cam, n)

    keys = {}

    def keyframe(o, field, f):
        raw = getattr(o, field)
        v = raw if isinstance(raw, float) else tuple(raw)
        k = (o, field)
        if k in keys:
            old, last = keys[k]
            if v == old:
                return
            if last < f - 2:
                setattr(o, field, old)
                o.keyframe_insert(data_path=field, frame=f)
                setattr(o, field, v)
        o.keyframe_insert(data_path=field, frame=f + 1)
        keys[k] = v, f

    prev_props = {}  # posisi properti frame sebelumnya (untuk aim)
    # ------ loop frame
    def animate(f):
        si = 0
        for i in range(len(shots)):
            if bounds[i] <= f < bounds[i + 1]:
                si = i
                break
        sh = shots[si]
        sid = sh['id']
        f0, f1 = bounds[si], bounds[si + 1]
        nfr = max(1, f1 - f0)
        k = f - f0
        u = k / max(1, nfr - 1)
        t_ms = k * 1000.0 / fps
        t_abs = shot_starts[si] + t_ms
        ms = float(sh['ms'])
        cast = ordered_cast(sh, rank)
        cpos = stage_positions(sh, rank)
        actions = sh.get('actions') or []
        pal = sh.get('palette') if isinstance(sh.get('palette'), dict) else {}
        pal_key = tuple(sorted((str(k), str(v)) for k, v in pal.items()))
        active_set_key = (sh['set'], sh.get('light', 'pagi'), pal_key)
        for key, gp in sets.items():
            gp.location.x = 0 if key == active_set_key else 200
        # tebak posisi properti untuk bidikan (pakai frame sebelumnya bila sedang dipegang)
        aim_props = {}
        for pk, entry in shot_prop_plans[si].items():
            holder, fixed = prop_holder(entry, t_ms)
            if holder is not None and holder in prev_props:
                aim_props[pk] = prev_props[pk]
            elif holder is not None and holder in actors:
                # perkiraan posisi tangan sebelum pose: pakai posisi default + depan
                hx, hy = cpos.get(holder, (0, 0))
                aim_props[pk] = (hx + .25, hy - .30, 1.0)
            else:
                aim_props[pk] = tuple(entry['base'])
        # pembicara aktif
        speakers = [sp['speaker'] for sp in (sh.get('speech') or []) if sp['speaker'] in cast]
        cur_speaker = None
        for sp in sh.get('speech') or []:
            if sp['start_ms'] <= t_ms <= sp['end_ms'] and sp['speaker'] in cast:
                cur_speaker = sp['speaker']
                break
        # ---------------- aktor
        detail_only = (sh.get('camera') == 'detail_benda')
        for aid in cast:
            a = actors[aid]
            bx, by = cpos[aid]
            x, y, walk = compute_walk(bx, by, [act for act in actions if act['who']==aid], t_ms, a.s, ms)
            yaw0 = yaw_for(aid, (bx, by), sh)
            yaw = yaw0
            if walk:
                yaw = yaw0 * (1 - walk['turn']) + (pi / 2 * walk['dir']) * walk['turn']
            gestures = []
            verbs = set()
            for act in actions:
                if act['who'] != aid:
                    continue
                st, en = act['start_ms'], act['end_ms']
                if st <= t_ms <= en:
                    uu = (t_ms - st) / max(1.0, en - st)
                    gestures.append({'verb': act['verb'], 'u': uu})
                    verbs.add(act['verb'])
            emo, fast = emotion_for(verbs)
            talk = talk_level(sid, aid, k)
            # arah pandang / aim hand (root-local vector dari kepala ke fokus)
            target_world = None
            for act in actions:
                if act['who'] == aid and act.get('target') in aim_props and act['verb'] in ('tekan', 'tunjuk', 'angkat', 'sodorkan', 'pegang', 'taruh'):
                    if act['start_ms'] - 200 <= t_ms:
                        target_world = aim_props[act['target']]
                        break
            if target_world is None:
                if cur_speaker == aid or not speakers:
                    # menghadap kamera / lawan bicara terdekat
                    others = [c for c in cast if c != aid]
                    if others and not speakers:
                        ox, oy = cpos[others[0]]
                        target_world = (ox, oy, 1.05)
                    elif cur_speaker == aid and others and t_ms < (sh.get('speech') or [{}])[0].get('end_ms', 0) + 100:
                        ox, oy = cpos[others[0]]
                        target_world = (ox, oy, 1.0) if len(cast) > 1 else (x, -3.0, 1.15)
                    else:
                        target_world = (x, -3.0, 1.15)
                elif cur_speaker and cur_speaker != aid and cur_speaker in cpos:
                    sx, sy = cpos[cur_speaker]
                    target_world = (sx, sy, 1.10)
                else:
                    others = [c for c in cast if c != aid]
                    if others:
                        ox, oy = cpos[others[0]]
                        target_world = (ox, oy, 1.05)
                    else:
                        target_world = (x, -3.0, 1.15)
            dxw, dyw, dzw = target_world[0] - x, target_world[1] - y, target_world[2]
            lx = cos(yaw) * dxw + sin(yaw) * dyw
            ly = -sin(yaw) * dxw + cos(yaw) * dyw
            head_h = a.hip + .38 * a.s + .48 * a.s
            aim = (lx, ly, dzw - head_h)
            if sh['set'] in ('dapur','kebun'):
                aim = (lx*.54, -1.0, dzw-head_h)
            state = {'pos': (x, y, 0), 'yaw': yaw, 'walk': walk, 'gestures': gestures, 'emotion': emo,
                     'emo_fast': fast, 'talk': talk, 'aim_local': aim}
            if aid==cast[0] and 'sutil' in sh['props']:
                time=t_abs/1000
                state['grip']=(.24+.069*sin(time*4),-.353+.034*cos(time*4),.235+.012*sin(time*8))
            if aid==cast[0] and 'uang' in sh['props'] and si<3:
                state['grip']=(.263,-.34,.155+.025*sin(t_abs*.005))
            if 'baskom' in shot_prop_plans[si]:
                state['carry_basin'] = prop_holder(shot_prop_plans[si]['baskom'],t_ms)[0] == aid
            a.pose(f, state)
            a.bind_root((x, y, 0), yaw)
            a.root.scale = (.001, .001, .001) if detail_only and sh['set'] not in ('dapur','kebun') and 'buku' not in sh['props'] else (1, 1, 1)
        # aktor tidak tampil
        for aid, a in actors.items():
            if aid not in cast:
                a.root.location = (300, 0, 0)
                a.root.scale = (1, 1, 1)
        # ---------------- properti (kesinambungan + serahan)
        cur_props = {}
        is_halaman = (sh.get('camera') == 'halaman')
        u_day = max(0.0, min(1.0, t_abs / max(1.0, total_ms)))
        theta = -1.05 + 2.10 * u_day
        for pk, entry in shot_prop_plans[si].items():
            if pk not in props:
                continue
            shot_props_ = sh.get('props') or []
            if pk in family_scene.KINDS:
                p,angle,scale=family_scene.stage(pk,sh,u,t_abs/1000,si,len(shots),actors,cast,cpos)
                props[pk].location=p
                props[pk].rotation_euler=(0,angle if pk!='beras' else 0,angle if pk=='beras' else 0)
                props[pk].scale=(scale,)*3
                cur_props[pk]=p
                continue
            if is_halaman and pk in ('pohon', 'bayangan', 'matahari'):
                sc = (1.0, 1.0, 1.0)
                if pk == 'pohon':
                    p = (0.0, 0.15, 0.0)
                elif pk == 'matahari':
                    p = (1.25 * sin(theta), 3.6, 1.95 + 0.42 * cos(theta))
                else:
                    L = 0.55 + 1.10 * (1.0 - cos(theta)) / (1.0 - cos(1.05))
                    p = (-sin(theta) * (0.05 + L / 2.0), 0.15, 0.028)
                    sc = (L, 1.0, 1.0)
                props[pk].location = p
                props[pk].rotation_euler = (0, 0, 0)
                props[pk].scale = sc
                cur_props[pk] = p
                continue
            if detail_only and 'mangkok' in shot_props_ and 'sendok' in shot_props_:
                if pk == 'mangkok':
                    p = (-.06, 0.0, 0.0)
                elif pk == 'sendok':
                    p = (.54, 0.0, .72)
                elif pk == 'tetes':
                    act = next((a for a in actions if a['verb'] == 'teteskan'), None)
                    if act and act['start_ms'] <= t_ms <= act['end_ms']:
                        uu = (t_ms - act['start_ms']) / max(1.0, act['end_ms'] - act['start_ms'])
                        if uu < .32:
                            p = (.06, 0.0, .705)
                        else:
                            pp = min(1.0, (uu - .32) / .68)
                            p = (-.06, 0.0, .705 + (.245 - .705) * (pp * pp))
                    else:
                        p = (300.0, 0.0, 0.0)
                else:
                    p = tuple(entry['base'])
                props[pk].location = p
                props[pk].rotation_euler = (0, 0, 0)
                props[pk].scale = (1.0, 1.0, 1.0)
                cur_props[pk] = p
                continue
            holder, fixed = prop_holder(entry, t_ms)
            base = entry['base']
            if holder is not None and holder in actors and holder in cast:
                a = actors[holder]
                if pk == 'baskom':
                    midpoint = (a.hand_world(-1) + a.hand_world(1)) * .5
                    radius = (a.hand_local[1] - a.hand_local[-1]).length * .5
                    scale = radius / .332
                    p = (midpoint.x, midpoint.y, midpoint.z - .222 * scale)
                    props[pk].location = p
                    props[pk].rotation_euler = (0, 0, a.root.rotation_euler.z)
                    props[pk].scale = (scale,scale,scale)
                    cur_props[pk] = p
                    continue
                hl = a.hand_local.get(1) or Vector((0, 0, 0))
                yaw = a.root.rotation_euler.z
                ax, ay, az = a.root.location
                hv = hl + Vector((0, 0, a.chest.location.z))
                px = ax + cos(yaw) * hv.x - sin(yaw) * hv.y
                py = ay + sin(yaw) * hv.x + cos(yaw) * hv.y
                pz = az + hv.z
                p = (px, py - .025, max(.02, pz + .02 - .075 * a.s))
            else:
                p = tuple(base)
            px, py, pz = p
            # animasi tekan: properti bergetar/tertekan saat aksi 'tekan' aktif (terlihat di insert shot)
            pressing = False
            for act in actions:
                if act['verb'] == 'tekan' and act.get('target') == pk and act['start_ms'] <= t_ms <= act['end_ms']:
                    pressing = True
            if pressing:
                pz -= .022 + .012 * abs(sin(f * 1.9))
                px += .006 * sin(f * 2.3)
            props[pk].location = (px, py, pz)
            props[pk].rotation_euler = (1.16, .06, -.1) if pk=='buku' and holder in cast else (0, 0, .0)
            props[pk].scale = (1.0, 1.0, 1.0)
            cur_props[pk] = (px, py, pz)
        for pk, gp in props.items():
            if pk not in (sh.get('props') or []):
                gp.location = (300, 0, 0)
        prev_props.update(cur_props)
        # ---------------- kamera
        # shake saat ada gestur kaget
        shake = 0.0
        for act in actions:
            if act['verb'] == 'kaget' and act['start_ms'] <= t_ms <= act['end_ms']:
                uu = (t_ms - act['start_ms']) / max(1.0, act['end_ms'] - act['start_ms'])
                shake = max(shake, (1.0 - uu) * (1.0 if uu < .25 else .45))
        cam_prop_world = {pk: cur_props.get(pk, tuple(e['base'])) for pk, e in shot_prop_plans[si].items()}
        cx, cz, width, cy = camera_for(sh, si, u, cpos, cam_prop_world, actors, rank, ms, shake)
        aspect = plan.get('ratio', '9:16')
        if (plan.get('source') == 'nonu_v2' and aspect == '9:16' and sh['set'] == 'gang'
                and len(cast) == 2 and sh.get('camera') in ('lebar', 'dua_tokoh', 'gerak_mendekat')):
            xs = [actors[c].root.location.x for c in cast]
            cx, cz = sum(xs) / 2, .90
            margin = 1.33 if sh['camera'] == 'lebar' else 1.05
            width = max(1.80, abs(xs[0] - xs[1]) + margin)
        width *= AF.get(aspect, 1.0)
        e = ease(u)
        cam.data.ortho_scale = width if sh.get('camera') == 'halaman' else width * (1 - .014 * e)
        target = Vector((cx, cy, cz))
        elev = .38 if detail_only and sh['set'] in ('dapur','kebun') else .13
        loc = target + Vector((0, -cos(elev) * 17, sin(elev) * 17))
        cam.location = loc
        cam.rotation_euler = (target - loc).to_track_quat('-Z', 'Y').to_euler()

    for f in range(n):
        animate(f)
        save()
        if f % 4 == 0 or f == n - 1:
            for o in controls:
                for field in ('location', 'rotation_euler', 'scale'):
                    keyframe(o, field, f)
            keyframe(cam.data, 'ortho_scale', f)

    filmfile.close()
    for a in bpy.data.actions:
        for fc in a.fcurves:
            for pt in fc.keyframe_points:
                pt.interpolation = 'LINEAR'
    scene.frame_set(1)
    try:
        bpy.ops.wm.save_as_mainfile(filepath=str(out / 'scene.blend'), compress=True)
    except Exception as exc:
        print('WARN save blend:', exc, flush=True)
    if plan.get('planner',{}).get('mode')=='ollama_local':
        # Sampul bersih dari satu pose aktual. Frame animasi tetap memakai eksportir CPU.
        scene.frame_set(min(bounds[1],max(1,1+int(fps*.42))))
        scene.render.resolution_x,scene.render.resolution_y={
            '9:16':(720,1280),'16:9':(1280,720),'1:1':(960,960)
        }[plan['ratio']]
        scene.cycles.max_bounces=1
        scene.cycles.use_denoising=True
        scene.view_settings.view_transform='Standard'
        bpy.ops.object.light_add(type='AREA',location=(-2,-3,4.5))
        lamp=bpy.context.object
        lamp.rotation_euler=(-lamp.location).to_track_quat('-Z','Y').to_euler()
        lamp.data.energy=208
        lamp.data.shape='DISK'
        lamp.data.size=3.2
        scene.render.image_settings.file_format='PNG'
        scene.render.filepath=str(out / 'cover.tmp.png')
        bpy.ops.render.render(write_still=True)
        (out / 'cover.tmp.png').replace(out / 'cover.png')
    print('BUILD_OK frames=%d shots=%d' % (n, len(shots)), flush=True)


if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        import traceback
        traceback.print_exc()
        print('BUILD_FAIL', exc, flush=True)
        sys.exit(7)
