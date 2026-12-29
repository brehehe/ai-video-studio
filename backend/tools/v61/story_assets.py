"""Batas akting dan alternatif dialog untuk koreografi dengan interaksi benda."""
import re
from common import ROOT, load_json

SCENE_RULES = load_json(ROOT / 'scene_rules.json')


def scene_rule(prompt):
    # Avoid forcing unrelated stories into a single set when the brief spans locations.
    found = [r for r in SCENE_RULES if re.search(r'\b(?:'+r['pattern']+r')\b',prompt,re.I)]
    if len(found) != 1 or re.search(r'\b(?:tanpa|jangan|bukan|tidak)\s+(?:suara\s+)?(?:bel|pot|wajan|buku|bakso)\b',prompt,re.I):
        return None
    return found[0]


def stage_objects(plan, prompt):
    rule = scene_rule(prompt)
    for sh in plan['shots']:
        props = set(sh.get('props', []))
        if not rule or not props.intersection(rule['props']):
            continue
        if rule['key'] == 'porch':
            if sh['set'] not in ('gang','halaman') or props != {'bel'} or len(sh['cast']) > 2:
                continue
            if not sh.get('cue') and not sh.get('sfx') and not re.search(r'\btanpa (?:sfx|efek suara)\b', prompt, re.I):
                if any(a['verb']=='tekan' and a['target']=='bel' for a in sh.get('actions',[])):
                    sh.setdefault('sfx',[]).append(dict(sound='bel',at_ms=round(sh['ms']*.15)))
        sh['layout'] = rule['key']
        sh['placement'] = rule['detail']


def constraints(prompt,seconds):
    from sound_design import MOTOR_AUDIO
    p=re.sub(MOTOR_AUDIO, '', prompt.lower())
    missing=[w for w in ('dinosaurus','robot','pesawat','laut','kucing','bebek','kambing','harimau','mobil','sepeda','kapal','naga','bulan','mangga','motor','kelinci') if re.search(r'\b'+w+r'\b',p)]
    if missing:
        return {'missing':missing}
    cast,places,_=explicit_assets(prompt)
    flexible = seconds < 30 or bool(re.search('serius|edukasi|tutorial|sendirian|satu tokoh',p))
    if 'beras' in p and 'goreng' in p and not flexible and set(cast)<=set(['ibu','raka','sari','dika']) and set(places)<=set(['dapur']):
        return dict(family='beras',titles=['NASINYA KE MANA?','NASI GORENG KOK KERAS?','KOK MASIH BERBUNYI?'],
                    endings=['Nasi goreng perlu dimasak dulu','Yang matang cuma rencana Ibu'])
    if 'uang' in p and ('tanam' in p or 'menanam' in p) and not flexible and set(cast)<=set(['ayah','raka','sari','dika']) and set(places)<=set(['kebun']):
        return dict(family='uang',titles=['POHON DUIT AYAH','UANG KOK DISIRAM?','BUNGA TABUNGAN AYAH'],
                    endings=['Bunga bank bukan bunga pot','Uang tumbuh kalau ditabung'])
    if seconds==15 and 'kuah' in p and 'dika' in p and 'obat mata' in p:
        return dict(reference='kuah',titles=['KUAHNYA MANA?!'],endings=['Dika mengira kuah obat mata'])
    if seconds==15 and 'sepatu' in p and 'raka' in p and 'tali' in p:
        return dict(reference='sepatu',titles=['SEPATUNYA MANA?!'],endings=['Raka hanya membawa tali'])
    if seconds==20 and 'bayangan' in p and 'pohon' in p:
        return dict(reference='bayangan',titles=['BAYANGAN BERPINDAH?','KENAPA BAYANGAN BERUBAH?'],endings=['Arah bayangan berlawanan dengan arah cahaya'])
    return {}


def choreography(guide,outline,seconds):
    rice=guide['family']=='beras'
    lead,child=('ibu','raka') if rice else ('ayah','sari')
    child=guide.get('child',child)
    # Sub-aksi pilihan untuk durasi yang lebih panjang, selalu sebelum penutup.
    if rice:
        rows=[
        ('narrator','Ibu mau bikin nasi goreng kilat.|Pagi ini Ibu mengejar waktu.'),
        (lead,'Raka, sarapan lima menit lagi!|Sebentar lagi sarapannya siap!'),
        (child,'Kok bunyinya kayak hujan, Bu?|Bu, kenapa wajannya berisik?'),
        (lead,'Ini resep baru, langsung digoreng.|Ibu coba cara cepat, Nak.'),
        (child,'Itu kan beras mentah, Bu!|Lho, itu beras dari karung!'),
        (lead,'Iya, biar hemat waktu masak.|Iya dong, kan mau digoreng.'),
        (child,'Nasinya sudah dimasak belum?|Tapi nasinya ada di mana?'),
        (lead,'Aduh, Ibu lupa masak nasinya!|Waduh, nasinya belum jadi!'),
        (child,'Yang matang baru rencana Ibu!|Kalau begitu, namanya beras goreng!')]
        extra=[(lead,'Coba dengar, renyah sekali, kan?'),(child,'Renyah atau keras seperti batu?'),
               (lead,'Ibu aduk lagi sebentar, ya.'),(child,'Masih bunyi, Bu!'),(lead,'Padahal apinya sudah kecil.'),
               (child,'Coba lihat satu butir ini.'),(lead,'Putih bersih, bagus sekali.'),(child,'Masih sama seperti tadi!'),(lead,'Ada yang kurang, ya?')]
        if 'rencana' in outline['akhir']:
            rows[-1]=(child,'Yang matang baru rencana Ibu!|Rencananya matang, berasnya belum!')
    else:
        rows=[
        ('narrator','Ayah punya cara baru menabung.|Pagi ini Ayah sibuk berkebun.'),
        (child,'Ayah mau menanam apa?|Itu bibit apa, Yah?'),
        (lead,'Uang jajan Ayah, dong!|Ayah mau menanam uang.'),
        (child,'Kok uangnya masuk pot?|Uang ditanam di tanah?'),
        (lead,'Kata orang, uang bisa berbunga.|Ayah sedang menunggu bunganya.'),
        (child,'Bunga uang itu di bank, Yah!|Yang berbunga itu tabungan di bank!'),
        (lead,'Lho, yang hijau ini apa?|Tapi ini sudah tumbuh, lho!'),
        (child,'Itu cabai yang kutanam kemarin!|Itu bibit cabai punyaku!'),
        (lead,'Pantas, tabungan Ayah pedas sekali!|Waduh, saldo Ayah jadi sambal!')]
        extra=[(child,'Terus, kapan kita panen?'),(lead,'Tunggu saja sampai besok pagi.'),(child,'Kalau hujan, bagaimana?'),
               (lead,'Kita pindahkan ke teras.'),(child,'Kalau tumbuh seribu daun?'),(lead,'Ayah traktir kamu es krim.'),
               (child,'Kalau cuma satu daun?'),(lead,'Kita bagi dua es krimnya.'),(child,'Tapi Ayah lupa satu hal.')]
        if 'ditabung' in outline['akhir']:
            rows[5]=(child,'Kalau mau bertambah, ditabung, Yah!|Uang itu ditabung di bank, Yah!')
    n=max(0,min(len(extra),round(seconds*.3)-len(rows)))
    rows[5:5]=extra[:n]
    beats=[]
    for i,(actor,line) in enumerate(rows):
        cams=(['dekat'] if i==0 else ['detail_benda'] if i==2 or i==len(rows)-3 and not rice else
              ['dua_tokoh'] if i==len(rows)-1 else ['dekat','reaksi'] if i%3 else ['dua_tokoh','gerak_mendekat'])
        verbs=['angkat_brow','mengangguk'] if i<3 else ['tertawa','tepuk_dahi'] if i==len(rows)-1 else ['kaget','menggeleng','angkat_bahu','garuk_kepala']
        lines=line.replace('Raka',child.title()).split('|')
        goal='awal' if i==0 else 'balasan lucu' if i==len(rows)-1 else 'aksi dan reaksi'
        if guide.get('custom'):
            goal+=('. '+('perlihatkan isi wajan' if rice else 'masukkan uang ke pot') if i==2 else
                   '. Tunas cabai muncul' if not rice and i==len(rows)-3 else '. Ikuti alur ide pengguna')
            lines=None
        beats.append((actor,cams,verbs,lines,goal))
    return ('dapur' if rice else 'kebun',[lead,child],['wajan','beras','sutil'] if rice else ['pot','uang','tunas'],beats)


def explicit_assets(prompt):
    """Kunci nama tokoh, lokasi, dan benda yang memang ditulis pemilik ide."""
    from common import CATALOG
    def named(group, aliases):
        names = {k.replace('_',' '):k for k in CATALOG[group]}
        names.update(aliases)
        exp = r'\b(?:'+ '|'.join(re.escape(k) for k in sorted(names,key=len,reverse=True)) +r')\b'
        return list(dict.fromkeys(names[m[0]] for m in re.finditer(exp,prompt.lower())))
    cast=named('actors',{'pak rt':'ketua','ibu guru':'bu_guru','pak udin':'bang_udin'})
    places=named('sets',{'warung':'gang','sekolah':'kelas','taman':'kebun'})
    props=named('props',{'mangkuk':'mangkok','bakso':'mangkok','duit':'uang','spatula':'sutil'})
    return cast,places,props


def constrain_outline(prompt,fields):
    cast,places,props=explicit_assets(prompt)
    if cast:
        fields['utama']=[cast[0]]
    if len(cast)>1 or cast and re.search(r'\b(sendiri|sendirian|satu tokoh)\b',prompt,re.I):
        fields['teman']=[cast[min(len(cast)-1,1)]]
    rule = scene_rule(prompt)
    if places:
        fields['lokasi']=places[:1]
    elif rule:
        fields['lokasi']=[rule['place']]
    if rule and not props:
        fields['benda']=[rule['props'][0]]
    if props:
        fields['benda']=props[:1]
    if re.search('lelucon|lolucon|komedi|lucu', prompt, re.I):
        fields['genre']=['komedi']
    elif re.search('edukasi|penjelasan|pelajaran', prompt, re.I):
        fields['genre']=['edukasi']
