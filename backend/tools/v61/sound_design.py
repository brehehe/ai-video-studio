"""Pemilihan suara pemain, musik, serta efek dari aksi dalam naskah."""
import re
from common import CATALOG

KEYS = [v['key'] for v in CATALOG['voices'] if v['engine'] == 'supertonic']
MOTOR_AUDIO = r'\b(?:suara|bunyi|deru|efek|mendengar|terdengar)\s+(?:mesin\s+)?(?:sepeda\s+)?motor\b'
EFFECTS = {
    'motor': MOTOR_AUDIO + r'|\bmotor (?:lewat|melintas|datang|berlalu|menderu)\b',
    'ketuk': r'\b(?:mengetuk|ketuk(?:an)?|tok tok)\b',
    'buka_pintu': r'\b(?:(?:membuka|buka|bukakan) pintu|pintu (?:terbuka|dibuka))\b',
    'tutup_pintu': r'\b(?:(?:menutup|tutup|banting) pintu|pintu (?:tertutup|ditutup|dibanting))\b',
    'bel': r'\b(?:bel (?:pintu|rumah|berbunyi|bunyi)|(?:tekan|menekan|suara|bunyi|membunyikan) bel|ding dong)\b',
    'langkah': r'\b(?:langkah kaki|melangkah|berjalan mendekat)\b',
    'tepuk': r'\b(?:ber)?tepuk tangan\b',
    'peluit': r'\b(?:suara peluit|meniup peluit)\b',
    'jatuh': r'\b(?:terjatuh|jatuh ke lantai)\b',
    'tetes': r'\b(?:air menetes|tetesan air)\b',
    'ritsleting': r'\b(?:menarik|membuka) (?:ritsleting|resleting)\b',
    'sendok': r'\b(?:denting sendok|sendok berdenting)\b',
    'desis': r'\b(?:menggoreng|mendesis)\b',
    'koin': r'\b(?:koin jatuh|denting koin)\b',
    'beras_loncat': r'\bberas(?:nya)? (?:meloncat|meletup|loncat|melompat)\b',
    'kaleng': r'\b(?:marakas|(?:mengocok|mengguncang) kaleng|kaleng dikocok)\b',
    'gesek': r'\bgesekan kain\b',
}


def assign_voices(plan, requested=None):
    profiles = {c['id']: c for c in plan['cast']}
    profiles['narrator'] = plan.setdefault('narrator', {'voice':'M2'})
    active = {line['speaker'] for sh in plan['shots'] for line in sh.get('speech', [])}
    requested = requested or {}
    taken = set()
    # Pilihan eksplisit lebih dulu. Pertahankan warna suara bawaan jika masih tersedia.
    order = sorted(profiles, key=lambda name: (name not in active, name not in requested, name != 'narrator'))
    for name in order:
        spec = profiles[name]
        key = requested.get(name) or spec.get('voice')
        if key not in KEYS:
            key = 'F2' if key == 'nina' else CATALOG['actors'].get(name, {}).get('voice', 'M2')
        if key in taken and name in active:
            choices = [k for k in KEYS if k not in taken]
            key = next((k for k in choices if k[0] == key[0]), choices[0] if choices else key)
        spec['voice'] = key
        if name in active:
            taken.add(key)
    plan['narrator_id'] = profiles['narrator']['voice']


def design(plan, prompt, raw):
    requested = dict(raw.get('actor_voices') or {})
    if raw.get('narrator_voice'):
        requested['narrator'] = raw['narrator_voice']
    elif raw.get('visual_engine') == 'canvas2d':
        requested['narrator'] = 'F5'
    assign_voices(plan, requested)
    mode = raw.get('background', 'auto')
    if re.search(r'\btanpa (?:musik|backsound)', prompt, re.I):
        mode = 'off'
    if mode not in ('komedi','soft','misteri','off'):
        mode = ('misteri' if re.search(r'\b(?:bel|pintu|motor|misteri\w*|kejutan|tamu)\b',prompt,re.I)
                else 'soft' if re.search(r'\b(?:tenang|lembut|edukasi|haru|sedih)\b', prompt, re.I) else 'komedi')
    plan['options'].update(audio_profile='clear', background=mode)
    shots = plan['shots']
    if re.search(r'\btanpa (?:sfx|efek suara)\b',prompt,re.I):
        for sh in shots:
            sh['sfx'] = []
        return
    if plan.get('planner',{}).get('strategy','').startswith('canvas_'):
        return
    # Pertahankan efek koreografi yang sudah dijadwalkan. Cocokkan ucapan dulu,
    # lalu tempatkan isyarat lain sesuai urutan dalam arahan.
    present = {e['sound'] for sh in shots for e in sh.get('sfx', [])}
    def matches(text):
        return sorted((m.start(), k) for k, pattern in EFFECTS.items()
                      if k not in present and (m := re.search(pattern, text, re.I))
                      and not re.search(r'(?:tanpa|jangan|tidak|bukan|gagal)\s*$', text[:m.start()], re.I))
    def place(sh, key):
        if not sh.get('sfx'):
            sh['sfx'] = [dict(sound=key, at_ms=80)]
            present.add(key)
    for sh in shots:
        found = matches(' '.join(sp['words'] for sp in sh.get('speech', [])))
        if found:
            place(sh, found[0][1])
    cues = matches(prompt)
    available = [sh for sh in shots if not sh.get('sfx')]
    cues = cues[:len(available)]
    for i, (_, key) in enumerate(cues):
        place(available[i*len(available)//len(cues)], key)
    for sh in shots:
        speech = sh.get('speech', [])
        if sh.get('sfx') and sh['sfx'][0]['at_ms'] == 80 and len(speech) == 1:
            # Beri ruang untuk serangan awal efek. Penjadwal dapat memajukan
            # ucapan lagi bila durasi hasil sintesis membutuhkan ruang ekstra.
            line = speech[0]
            line['start_ms'] = max(line['start_ms'], min(660, line['end_ms'] - 360 * len(line['words'].split())))
