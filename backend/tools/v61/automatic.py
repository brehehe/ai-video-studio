"""Susun aksi dan properti Canvas dari judul. Model hanya mengisi data, tidak membuat kode."""
import re
import time
from common import CATALOG, ROOT, load_json
from story_assets import explicit_assets, scene_rule
from sound_design import MOTOR_AUDIO

OBJECTS = load_json(ROOT/'objects.json')
NAMES = OBJECTS['names']
TOKENS = re.compile(r'\b(?:'+'|'.join(map(re.escape, sorted(NAMES,key=len,reverse=True)))+r')\b')
MOTIONS = {k:re.compile(r'\b(?:'+v+r')\b') for k,v in OBJECTS['motion'].items()}
WATER = re.compile(r'\b(kolam|danau|pantai|sungai|laut|empang)\b')
VEHICLES = {'airplane','bicycle','automobile','motorcycle','bus','train','ship','sailboat','speedboat','kick-scooter','helicopter','tractor'}
SFX = {'fish':['gesek','tetes','tetes'], 'grow':['jatuh','tetes','tepuk'], 'cook':['desis','sendok','ketuk'],
       'fly':['gesek','gesek','tepuk'], 'chase':['langkah','langkah','jatuh'], 'find':['langkah','ketuk','tepuk'],
       'ride':['motor','gesek','peluit'], 'give':['langkah','gesek','ketuk'], 'show':['gesek','ketuk','tepuk']}


def analyse(prompt):
    p = re.sub(MOTOR_AUDIO, '', prompt.lower())
    p = re.sub(r'\b(?:tanpa|jangan|bukan) (?:ada |pakai )?[\w-]+', '', p)
    names, sets, _ = explicit_assets(p)
    found = {}
    for hit in TOKENS.finditer(p):
        found.setdefault(NAMES[hit[0]], hit[0])
    action = next((kind for kind,rx in MOTIONS.items() if rx.search(p)), 'show')
    water = WATER.search(p)
    if not found and not water and action!='fish':
        return
    if len(names)>2 or len(sets)>1:
        return {'missing':['Satu lokasi dan maksimal dua pemeran untuk aksi ini. Pisahkan adegan dalam dua judul.']}
    if water and sets and sets[0] in ('dapur','kelas'):
        return {'missing':['Pilih latar perairan atau ruangan untuk satu adegan.']}
    if len(found)>3:
        return {'missing':['Pilih maksimal tiga objek utama per cerita.']}
    if not names:
        names=['raka']
    if not re.search(r'\b(sendiri|sendirian|satu tokoh)\b',p) and len(names)==1 and action!='ride':
        names.append('raka' if names[0]!='raka' else 'ibu')
    place=sets[0] if sets else 'dapur' if action=='cook' else 'lapangan' if action in ('ride','fly','chase') else 'kebun'
    shore=water[1] if water else 'kolam' if action=='fish' else ''
    liquid='air'
    if shore:
        liquid=next((k for k in OBJECTS['liquid'] if re.search(r'\b'+shore+r'(?: berisi| dari)? '+k+r'\b',p)), 'air')
    if action=='fish':
        found.pop('fishing-pole',None)
        for key in list(found):
            if found[key].startswith(liquid):
                del found[key]
        if not found:
            partner={'susu':('cookie','biskuit'),'cokelat':('doughnut','donat'),'coklat':('doughnut','donat'),
                     'kopi':('bread','roti'),'madu':('honeybee','lebah'),'teh':('cookie','biskuit')}
            key,label=partner.get(liquid,('hiking-boot','sepatu bot'))
            found[key]=label
    if not found:
        found['fish']='ikan'
    if action=='ride' and not VEHICLES.intersection(found):
        action='show'
    if action=='ride':
        found=dict(sorted(found.items(),key=lambda x:x[0] not in VEHICLES))
    if action=='show' and any(k in OBJECTS['animals'] for k in found):
        action='meet'
    return dict(kind=action, place=place, shore=shore, liquid=liquid, cast=names,
                items=[dict(icon=k,name=v) for k,v in found.items()])


def safe_text(value, speaker, previous, max_words=7):
    from local_director import spoken_line
    line=spoken_line(value,speaker)
    if not 2<=len(line.split())<=max_words or len(line)>49 or re.search(
            r'[:…<>]|\b(?:kamera|tokoh|narator|adegan|pacar|kekasih|dialog|shot|baris)\w*',line,re.I):
        return
    if line.lower().strip(' .!?') in {x.lower().strip(' .!?') for x in previous}:
        return
    return line


def lines_for(visual,n,lead):
    item=visual['items'][0]['name']
    kind=visual['kind']
    if kind=='fish':
        pond=visual['shore']+(' '+visual['liquid'] if visual['liquid']!='air' else '')
        a=f'{lead} memancing di {pond}.'
        ask=f'Emang ada ikan di {pond}?'
        joke={'biskuit':'Ikannya lagi sarapan, Kek!' if lead=='Kakek' else 'Ikannya lagi sarapan!',
              'sepatu bot':'Ikannya sudah jalan kaki!','ikan':'Nah, sekarang ikannya bisa berenang!'}
        ending=joke.get(item, 'Kok malah dapat '+item+'?')
        if item=='biskuit':
            ending='Pantes, umpannya dicelup dulu!' if visual['liquid']=='teh' else 'Biskuit! Pantes kolamnya susu!'
        core=[a,ask,'Ssst, umpannya digigit!','Wah, berat juga!','Dapat ikan apa?',ending]
        middle=['Ada, asal sabar.','Kok pelampungnya goyang?','Kayaknya ada yang lapar.','Jangan sampai lepas!']
    else:
        verb,hook,joke={
            'grow':('menanam','Kok cepat sekali tumbuhnya?','Besok tanam potnya juga!'),
            'cook':('memasak','Wangi apa, nih?','Yang matang cuma idenya!'),
            'ride':('naik','Pelan sedikit, dong!','Lho, kok balik lagi?'),
            'fly':('menerbangkan','Kok bisa terbang?','Turunnya pakai tangga, ya?'),
            'chase':('mengejar','Cepat, nanti kabur!','Aduh, aku kalah lari!'),
            'find':('mencari','Terakhir lihat di mana?','Dari tadi di depan mata!'),
            'give':('membawa','Ini buat siapa?','Buat yang nanya, dong!'),
            'meet':('bertemu','Kok dia ikut kita?','Dia mau ikut makan!'),
            'show':('menemukan','Kok bisa ada di sini?','Ternyata punya tetangga!')}[kind]
        core=[f'{lead} {verb} {item}.',hook,'Coba lihat sini!','Eh, tunggu dulu!','Terus, gimana dong?',joke]
        if kind=='give':
            core=[f'{lead} membawa {item}.','Ini buat siapa?',f'Kamu mau {item}?','Mau banget, dong!','Siapa yang paling penasaran?',joke]
        if kind=='find':
            core=[f'{lead} mencari {item}.',hook,'Tadi dekat kakiku.','Eh, coba lihat bawah!','Lho, kok ada di sini?',f'{item.capitalize()}nya ikut mencari!']
        middle=['Wah, aku baru tahu!','Kamu yakin, nih?',f'Lihat, itu {item}!', 'Aku punya ide!']
    extras=['Coba lebih dekat.','Eh, jangan buru-buru!','Kenapa begitu, ya?','Tunggu aba-abaku.','Aku sudah siap!','Satu, dua, tiga!',
            'Kamu dengar itu?','Pelan sedikit, dong!','Boleh aku bantu?','Sebentar lagi, nih!','Hati-hati, ya!','Nah, hampir berhasil!',
            'Jangan kedip dulu!','Wah, aku penasaran!']
    return core[:2]+(middle+extras)[:n-6]+core[2:]


def story(prompt,options,raw,q,visual):
    from planner import assemble_project, make_shot, _light_for
    from validate import validate_project
    from local_director import DirectorError
    start=time.monotonic()
    if visual.get('missing'):
        return dict(ok=True,status='needs_asset',title=prompt[:60],premise=prompt[:240],missing=visual['missing'])
    actors=visual['cast']
    seconds=options['duration_seconds']
    n=min(24,max(6,round(seconds/3)))
    mode=raw.get('narration','hybrid')
    if re.search(r'tanpa (?:suara )?nara(?:tor|si)',prompt,re.I):
        mode='dialogue'
    elif re.search(r'satu narator|narator tunggal',prompt,re.I):
        mode='single'
    speakers=['narrator' if mode=='single' or (mode=='hybrid' and i==0) else actors[i%len(actors)] for i in range(n)]
    kind=visual['kind']
    lead=CATALOG['actors'][actors[0]]['label']
    defaults=lines_for(visual,n,lead)
    cues=['setup','action']+['wait']*(n-6)+['surprise','pull','question','reveal']
    lines=[]
    corrections=[]
    title=re.split(r'[.!?\n,]',prompt,1)[0]
    title=re.sub(r'\b(?:tanpa (?:narator|musik|judul|efek suara)|\d+ (?:detik|dtk))\b','',title,flags=re.I)
    title=' '.join(title.split()).strip(' “”.!')[:54] or prompt[:32]
    ending=re.search(r'\b(?:ternyata|akhirnya)\b[^.!?]{2,70}',prompt,re.I)
    quotes=re.findall(r'(?:berkata|bilang|menjawab|bertanya|ucapkan|dialog wajib)\s*[:,]?\s*["“]([^"”]{2,80})["”]',prompt,re.I)
    if len(quotes)>n:
        raise DirectorError('Terlalu banyak dialog wajib untuk durasi ini.')
    # For detailed prompts, provide the purpose of each shot instead of fixed dialogue.
    goals=['pancing rasa penasaran','mulai aksi']+['lanjutkan percakapan sesuai judul']*(n-6)+[
        'reaksi terkejut','muncul petunjuk','pertanyaan singkat','jawab dengan lelucon sesuai benda']
    custom=len(prompt.split())>7 or bool(ending) or len(visual['items'])>1 or mode=='single'
    # Restrict model output to narrative data. The animation uses trusted geometry only.
    for first in range(0,n,6):
        ids={f'{j+1}_{speakers[j]}':j for j in range(first,min(n,first+6))}
        brief=dict(ide=prompt[:850],lokasi=visual['shore'] or visual['place'],benda=[x['name'] for x in visual['items']],
                   acuan={k:goals[j] if custom or (kind not in ('fish','find','give') and 0<j<n-1) else defaults[j] for k,j in ids.items()},sebelumnya=lines[-3:],jumlah=n,
                   akhir=ending[0] if ending else defaults[-1])
        role=('Penulis komedi keluarga Indonesia. Buat percakapan baru sesuai judul. Tiap baris 3–6 kata. '
              'Pertahankan aksi, urutan, nama dan benda dari acuan. Hanya ucapan penutur, tanpa label atau petunjuk. '
              'Pertanyaan dijawab langsung. Kejutan hanya pada baris terakhir cerita. '
              'Narator berbicara sebagai orang ketiga. Jangan mengulang kalimat.')
        try:
            block=q.ask('B1.dialog',role,brief,{k:58 for k in ids})
        except DirectorError as exc:
            if not str(exc).startswith('plan_invalid'):
                raise
            block={}
        for k,j in ids.items():
            candidate=safe_text(block.get(k,''),speakers[j],lines,6 if seconds==15 else 7)
            if not candidate:
                corrections.append(j+1)
            text=candidate or defaults[j]
            if j==0 and mode!='dialogue' and len(defaults[0].split())<=7 and kind=='fish':
                text=defaults[0]
            if j==n-1 and ending and len(ending[0].split())<=7:
                text=ending[0].capitalize()+'!'
            if j>=n-len(quotes):
                text=quotes[j-n]
            lines.append(text)
    shots=[]
    start_ms=0
    for j,(speaker,cue,text) in enumerate(zip(speakers,cues,lines)):
        end=round((j+1)*1000*seconds/n)
        ms=end-start_ms
        start_ms=end
        actor=actors[0] if speaker=='narrator' else speaker
        beat='opening' if j==0 else 'question' if j==n-2 else 'punchline' if j==n-1 else 'dialogue'
        camera='detail_benda' if cue in ('action','reveal') else 'reaksi' if cue in ('surprise','question') else 'dua_tokoh'
        actions=[(actor,'kaget' if cue=='surprise' else 'bicara' if speaker!='narrator' else 'tatap',None,.04,.93)]
        effects=SFX.get(kind,SFX['show'])
        sound={'action':effects[0],'surprise':effects[1],'reveal':effects[2]}.get(cue)
        if sound=='motor' and not any(it['icon'] in ('automobile','motorcycle','bus','tractor') for it in visual['items']):
            sound='gesek'
        sh=make_shot(f's{j+1}',ms,visual['place'],_light_for(prompt,visual['place']),actors,[],camera,actions,
                     [dict(speaker=speaker,words=text,at=.12 if sound else .07,to=.96)],[(sound,.07)] if sound else [])
        sh.update(cue=cue,focus=actor,beat=beat,layout='automatic',placement=describe(visual))
        shots.append(sh)
    plan=assemble_project(prompt,options,title,prompt[:240],'komedi',actors,shots,'ollama_local',q.model)
    plan['illustration']=visual
    plan['planner']=dict(q.proof(),strategy='canvas_dynamic',repaired_lines=corrections,review_dialogue=True)
    if mode=='dialogue':
        plan['narration']='dialogue'
    errors=validate_project(plan)
    if errors:raise DirectorError('Periksa naskah. '+errors[0])
    return dict(ok=True,status='ready',plan=plan,meta=dict(planner=plan['planner'],seconds=round(time.monotonic()-start,2)))


def describe(v):
    place=v['shore'] or v['place']
    if v['shore'] and v['liquid']!='air':place+=' '+v['liquid']
    return place.capitalize()+' · '+('Pancing, pelampung, ' if v['kind']=='fish' else '')+', '.join(x['name']+(' (ilustrasi sederhana)' if 'recipe' in x else '') for x in v['items'])

# Only finite, typed drawing primitives can cross the model/renderer boundary.
SHAPES=['botol','kotak','tabung','tas','cangkir','mangkuk','buah','bantal','mainan','tidak cocok']
COLORS=['merah','kuning','biru','hijau','ungu','jingga','putih','cokelat','merah muda','hitam']
DETAILS=['pegangan','roda','tutup','daun','pita','garis','polos']


def new_object(prompt, q, hint=None):
    """Use a bounded illustration recipe for a named object absent from the library."""
    from local_director import DirectorError
    p=prompt.lower()
    cast,places,known=explicit_assets(p)
    if known or scene_rule(prompt) or len(places)>1 or len(cast)>2:
        return
    match=next(((kind,rx.search(p)) for kind,rx in MOTIONS.items() if rx.search(p)), None)
    if not match and not hint:
        return
    name=(hint or '').lower().strip()
    if not name and match:
        rest=p[match[1].end():].strip()
        rest=re.sub(r'^(?:sebuah|sebiji|sepotong|satu|si|sang) +','',rest)
        token=re.match(r'[a-z][a-z-]{2,23}\b',rest)
        if not token:
            return
        name=token[0]
    if (not re.fullmatch(r'[a-z][a-z -]{1,27}',name) or name not in p or name in NAMES or
        name in ('itu','yang','lalu','untuk','sambil','pagi','malam','teman','adik','rumah','kampung','bersama','sama','berdua','dengan','sendiri','taman','langit','tiba-tiba','petualangan') or
        any(explicit_assets(name))):
        return
    color=next((color for color in reversed(COLORS) if re.search(r'\b'+color+r'\b',p)),None)
    defaults={'termos':('botol','tutup'),'rantang':('tabung','pegangan'),'celengan':('buah','garis'),
              'kardus':('kotak','garis'),'teko':('botol','pegangan'),'guling':('bantal','garis'),
              'koper':('tas','roda'),'stoples':('tabung','tutup'),'toples':('tabung','tutup'),
              'gelas':('cangkir','polos'),'cangkir':('cangkir','pegangan'),'gerobak':('kotak','roda')}
    base,detail=defaults.get(name,(None,None))
    try:
        recipe=q.ask('B1.objek','Rancang satu benda sederhana untuk kartun. Pilih bentuk fisik paling mirip dan detailnya. Jika manusia, hewan, tempat, konsep abstrak atau bentuk tidak mirip, pilih tidak cocok.',
                     dict(judul=prompt[:400],benda=name),
                     dict(bentuk=[base] if base else SHAPES,warna=[color] if color else COLORS,detail=[detail] if detail else DETAILS))
    except DirectorError as exc:
        if not str(exc).startswith('plan_invalid'):
            raise
        recipe={'bentuk':base or 'tidak cocok','warna':color or 'biru','detail':detail or 'polos'}
    if recipe['bentuk']=='tidak cocok':
        return dict(missing=[name])
    actor=cast or ['raka']
    if len(actor)==1 and not re.search(r'\b(sendiri|sendirian|satu tokoh)\b',p):
        actor.append('raka' if actor[0]!='raka' else 'ibu')
    kind=match[0] if match and match[0] not in ('ride','fish') else 'show'
    return dict(kind=kind,place=places[0] if places else 'dapur' if kind=='cook' else 'halaman',
                shore='',liquid='air',cast=actor,items=[dict(name=name,recipe=recipe)])


def recovery_line(index, count, previous, props, narrator=False):
    label=CATALOG['props'][props[0]]['label'].lower() if props else 'itu'
    if narrator:
        rows=['Mereka mencoba cara lain.','Ada yang terasa aneh.','Muncul petunjuk baru.','Semuanya jadi penasaran.','Rahasianya mulai terungkap.','Akhirnya, semua ikut tertawa.']
    else:
        rows=['Coba perhatikan '+label+'!','Eh, kok bisa begitu?','Aku punya ide!','Kamu yakin, nih?','Sebentar, coba lihat lagi.','Wah, ternyata begitu caranya!']
    start=min(5,index*5//max(1,count-1))
    return next(x for x in rows[start:]+rows[:start] if x.lower().strip(' .?!') not in
                {s.lower().strip(' .?!') for s in previous[-4:]})


def validate_illustration(visual,cast,shots):
    if not isinstance(visual,dict) or visual.get('kind') not in {*MOTIONS,'show','meet'}:
        return ['Jenis ilustrasi tidak dikenal.']
    if visual.get('cast')!=cast or not 1<=len(cast)<=2 or any(sh.get('cast')!=cast for sh in shots):
        return ['Pemeran ilustrasi berubah.']
    items=visual.get('items')
    if not isinstance(items,list) or not 1<=len(items)<=3:
        return ['Perlu satu hingga tiga benda.']
    for item in items:
        if not isinstance(item,dict) or not isinstance(item.get('name'),str) or len(item['name'])>40:
            return ['Nama benda tidak valid.']
        if 'recipe' in item:
            recipe=item['recipe']
            if (not isinstance(recipe,dict) or recipe.get('bentuk') not in SHAPES[:-1] or
                recipe.get('warna') not in COLORS or recipe.get('detail') not in DETAILS):
                return ['Periksa bentuk, warna, dan detail benda.']
        elif not isinstance(item.get('icon'),str) or item['icon'] not in OBJECTS['labels']:
            return ['Ilustrasi tidak tersedia.']
    if visual.get('liquid') not in OBJECTS['liquid'] or visual.get('shore') not in ('','kolam','pantai','laut','empang','danau','sungai'):
        return ['Periksa lokasi dan jenis air.']
    return []
