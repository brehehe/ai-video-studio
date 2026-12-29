"""Koreografi khusus untuk ide pendek. Brief lain tetap ditangani sutradara bebas."""
import re
import time
from validate import validate_project

# Detik minimum, pemeran, aksi, dua alternatif dialog dan versi narator tunggal.
EPISODES = {
    'tamu': ('Bel Pintu Misterius', ['raka','ibu'], 'gang', ['bel'], """
15 0 pass Bu, ada yang datang!|Bu, ada kiriman!|Raka punya akal.
15 0 ring Bu! Ada tamu!|Bu! Buka, dong!|Dia pura-pura jadi tamu.
45 1 walk Tunggu, Ibu datang!|Iya, sebentar!|Ibu bergegas ke depan.
15 1 open Lho, kok sepi?|Lho, mana tamunya?|Tapi tamunya menghilang.
30 0 search Tadi ada motor, Bu!|Tadi ada yang lewat!|Raka menyalahkan pengendara motor.
60 1 search Yang helmnya merah itu?|Yang tadi belok itu?|Ibu mencari pengendara itu.
60 0 search Iya, yang itu, Bu!|Nah, itu dia!|Raka mengangguk yakin.
30 1 search Paling cuma lewat, Rak.|Motornya sudah jauh, Rak.|Padahal motornya sudah jauh.
45 0 search Mungkin dia malu, Bu.|Mungkin salah rumah, Bu.|Mungkin tamunya malu.
30 1 shut Ibu masuk dulu, ya.|Ya sudah, Ibu masuk.|Ibu mulai curiga.
45 0 wait Nah, mumpung sepi!|Sekali lagi, ah!|Raka belum menyerah.
60 0 wait Kok lama, ya?|Ayo, dong!|Perutnya sudah keroncongan.
30 0 ring Nah, bunyi lagi!|Bu, tamunya balik!|Tamu misterius itu kembali.
30 1 look Eh, tunggu dulu!|Nah, ketahuan!|Kali ini Ibu sudah siap.
45 1 look Coba angkat tanganmu.|Tanganmu ke sini, Nak.|Ibu memeriksa tangan Raka.
60 0 look Ini cuma telunjuk, Bu.|Cuma satu jari, Bu.|Raka mencoba berkilah.
15 1 look Kok tanganmu di situ?|Kamu yang pencet, ya?|Pelakunya ternyata Raka!
30 0 grin Iya, Bu. Aku lapar!|Hehe, aku lapar, Bu!|Alasannya, dia lapar.
15 1 grin Lapar kok pencet bel?|Buat apa pencet bel?|Kenapa dia menekan bel?
15 0 grin Kirain ini bel makan, Bu!|Kirain ini bel makan, Bu!|Kirain itu bel makan!"""),
    'koin': ('Ayah Menanam Uang', ['ayah','ibu'], 'kebun', ['pot','uang','tunas'], """
15 0 show Bu, aku mau nabung!|Bu, lihat tabungan Ayah!|Ayah punya bank baru.
30 1 show Nabung kok pakai pot?|Yah, kok pakai tanah?|Banknya cuma sebuah pot.
15 0 drop Biar uangnya berbunga!|Biar tabunganku berbunga!|Katanya, biar uangnya berbunga.
45 1 wait Memangnya itu bibit?|Sejak kapan duit ditanam?|Ibu tak percaya.
60 0 wait Bibit modal, Bu!|Ini bibit uang, Bu!|Ayah menyebutnya bibit modal.
30 1 wait Yah, itu kalau di bank!|Harusnya di bank, dong!|Ibu menyarankan bank biasa.
15 0 water Tinggal disiram, deh!|Airnya gratis, Bu!|Modalnya cuma air.
45 1 wait Awas, uangnya hanyut!|Pelan-pelan, Yah!|Ibu takut uangnya hanyut.
60 0 wait Tenang, ada saringannya.|Aman, Bu. Sudah kuatur.|Ayah sudah berjaga-jaga.
30 1 wait Eh, tanahnya bergerak!|Lihat, ada yang gerak!|Eh, ada yang bergerak!
15 1 bloom Lho, beneran berbunga!|Kok bisa, Yah?|Bunganya betulan tumbuh!
45 1 bloom Warnanya mirip emas!|Wah, kuningnya cantik!|Warnanya mirip emas.
60 0 bloom Besok tanam dua, ya?|Besok kita tambah, ya?|Ayah ingin menambah modal.
30 0 bloom Tuh, bener, kan, Bu?|Nah, Ayah bilang apa?|Ayah merasa menang.
15 0 bloom Eh, duit Ayah mana?!|Lho, uangku mana?!|Tapi uangnya hilang!
30 1 trail Coba lihat bawah pot!|Tuh, di bawah, Yah!|Ibu menemukan petunjuk.
60 0 trail Jejaknya ke mana, Bu?|Ke mana arahnya, Bu?|Ke mana jejak itu?
45 1 trail Mengarah ke sarang itu!|Tuh, ke lubang kecil itu!|Jejak itu menuju sarang.
30 0 trail Siapa yang ambil, Bu?|Siapa yang bawa kabur?|Siapa yang membawa uangnya?
15 1 ant Semutnya yang nabung!|Yang nabung malah semut!|Yang menabung malah semut!"""),
    'nasi': ('Ibu Menggoreng Beras', ['ibu','raka'], 'dapur', ['wajan','beras','sutil'], """
15 0 pour Mau nasi goreng, Rak?|Nasi goreng spesial, nih!|Sarapan Raka kok berisik?
30 1 fry Bu, itu suara hujan?|Kok kayak hujan, Bu?|Raka mengira turun hujan.
15 1 toss Lho, ini beras mentah!|Bu, itu masih beras!|Isinya masih beras mentah!
30 0 fry Astaga, lupa ditanak!|Aduh, nasinya belum matang!|Ibu lupa menanak nasi.
45 1 fry Bu, kompornya kecilkan!|Bu, pelan-pelan dulu!|Raka meminta api dikecilkan.
60 0 fry Iya, sebentar, Rak!|Ibu coba dulu, ya.|Ibu mencoba menolongnya.
30 1 toss Awas, Bu! Loncat lagi!|Wah, berasnya kabur!|Berasnya malah melompat.
45 0 fry Ada yang kena, Nak?|Kamu aman, Rak?|Ibu mencemaskan Raka.
60 1 fry Hampir masuk saku!|Hampir kena hidung!|Hampir saja kena hidung.
15 0 fry Aduh, gagal, deh!|Yah, batal sarapan!|Sarapan mereka gagal.
30 1 fry Eh, jangan dibuang!|Tunggu, aku punya ide!|Tapi Raka punya ide.
45 0 fry Mau kamu makan?|Kuat digigit, Nak?|Ibu pikir Raka mau makan.
60 1 fry Bisa copot gigiku!|Gigiku bisa patah, Bu!|Giginya bisa copot.
15 1 shake Masukkan ke kaleng, Bu!|Bu, pinjam kalengnya!|Raka meminjam kaleng.
30 0 shake Buat apa, Rak?|Untuk apa kalengnya?|Ibu mulai penasaran.
30 1 music Coba dengar, Bu!|Dengerin, ya, Bu!|Raka memberi contoh.
45 0 music Kok asyik juga, ya?|Ibu ikut, boleh?|Ibu ingin ikut bermain.
60 1 shake Tunggu aba-abaku, Bu!|Sebentar, Bu. Siap?|Raka memberi aba-aba.
15 0 shake Jadi apa ini, Rak?|Terus, ini jadi apa?|Nasib nasi gorengnya?
15 1 music Nasi goreng jadi marakas!|Gagal sarapan, jadi musisi!|Gagal sarapan, jadi musisi!"""),
    'cabai': ('Ibu Menanam Cabai', ['ibu','ayah'], 'halaman', ['tunas','pot'], """
15 0 plant Cabainya mahal banget!|Cabai mahal, tanam sendiri!|Harga cabai bikin Ibu pusing.
30 0 water Semoga panennya banyak!|Biar besok nggak beli!|Ibu mau berhemat.
15 1 bring Bu, aku bawa bibit!|Bu, titip satu, ya!|Ayah punya bibit aneh.
30 0 bring Bibit apa, Yah?|Isinya apa, tuh?|Ibu penasaran.
15 0 packet Lho, kok terasi?!|Yah, itu terasi!|Lho, ternyata terasi!
45 1 packet Harum, kan, Bu?|Ini pilihan terbaik!|Ayah malah bangga.
60 0 packet Harum dari mana?|Jauh-jauh, Yah!|Ibu menutup hidung.
30 1 packet Pasangannya cabai, Bu!|Biar cabainya ada teman!|Katanya, itu teman cabai.
30 0 packet Bau sampai tetangga, nih!|Pantas baunya ke mana-mana!|Baunya sampai ke tetangga.
45 1 packet Sedikit saja, ya?|Cuma satu, kok.|Ayah tetap membujuk.
60 0 packet Jangan banyak-banyak!|Sedikit saja, ya!|Akhirnya Ibu mengizinkan.
15 1 bury Tanam bareng, dong!|Titip di sebelah, ya!|Ayah nekat menanamnya.
30 0 buried Memang bisa tumbuh?|Emang terasi bisa tumbuh?|Memangnya bisa tumbuh?
45 1 buried Kita coba saja, Bu!|Siapa tahu berhasil!|Ayah ingin mencoba.
60 0 buried Nanti kalau gagal?|Kalau nggak tumbuh?|Kalau gagal bagaimana?
30 1 buried Ibu tinggal petik, deh!|Nanti tinggal dipetik!|Katanya tinggal dipetik.
45 0 buried Kok gampang sekali?|Segampang itu, Yah?|Ibu masih ragu.
60 1 buried Nggak usah ngulek lagi!|Ibu tinggal duduk manis!|Ibu tak perlu repot.
15 0 buried Mau panen apa, Yah?|Terus, panen apa?|Mau panen apa?
15 1 sambal Langsung panen sambal!|Ya, panen sambal terasi!|Langsung panen sambal!""")
}


def choose(prompt):
    from story_assets import constraints, explicit_assets
    p = prompt.lower()
    clean = re.sub(r'\b(?:\d+ *(?:detik|dtk)|2d|judul|buatkan|animasi)\b', '',p)
    clean = ' '.join(clean.strip(' :“”".!').split())
    if re.fullmatch(r'(?:video |komedi |kartun )*bel pintu misterius(?:[., ]+raka dan ibu mendengar suara sepeda motor lewat,? lalu bel berbunyi dan ibu membuka pintu)?[.! ]*', clean):
        return 'tamu'
    if (constraints(prompt, 15).get('missing') or
            re.search(r'["“”]|judul|kecuali|jangan|bukan|tanpa (?!narator)|sendiri|edukasi|serius|tutorial|akhirnya|ternyata', p)):
        return
    cast, places, items = map(set, explicit_assets(prompt))
    p = re.sub(r'\b(?:tanpa narator|(?:15|20|30|45|60)\s*(?:detik|dtk)|2d|kartun|buatkan|buat|animasi|video|komedi|lelucon|lolucon)\b', '',p)
    p = ' '.join(re.findall(r'\w+',p))
    if re.search(r'\b(?:ibu|mama)\b.*(?:tanam|nanam).*?(?:sayur|cabai|cabe)', p):
        if cast <= {'ibu','ayah'} and places <= {'kebun','halaman'} and items <= {'pot','tunas'}:
            if len(p.split()) <= 5 or ('terasi' in p and 'sambal' in p and len(p.split()) <= 24):
                return 'cabai'
    if re.fullmatch(r'(?:ayah|bapak|papa) (?:menanam|tanam|nanam) (?:uang|duit|koin)(?: di (?:pot|kebun))?', p):
        return 'koin'
    if re.fullmatch(r'(?:ibu|mama) (?:menggoreng|goreng) beras(?: di (?:wajan|dapur))?', p):
        return 'nasi'


def episode(prompt, options, raw, q):
    mode = raw.get('narration', 'hybrid')
    if re.search(r'tanpa (?:suara )?nara(?:tor|si)',prompt,re.I):
        mode = 'dialogue'
    elif re.search('satu narator|narator tunggal',prompt,re.I):
        mode = 'single'
    key = choose(re.sub(r'\b(?:tanpa (?:suara )?nara(?:tor|si)|satu narator|narator tunggal)\b','',prompt,flags=re.I))
    seconds = options['duration_seconds']
    if not key or seconds > 60:
        return
    from planner import make_shot, assemble_project, _light_for
    started = time.monotonic()
    title, actors, place, props, script = EPISODES[key]
    if key == 'cabai' and 'kebun' in prompt.lower():
        place = 'kebun'
    selected = []
    for line in script.strip().splitlines():
        choices, narration = line.rsplit('|', 1)
        if int(line.split()[0]) <= seconds:
            selected.append((choices.split(' ',3), narration))
    rows = [item[0] for item in selected]
    # The short cut skips Raka admitting he's hungry.
    if key == 'tamu' and seconds < 30:
        rows[-2][3] = 'Buat apa pencet bel?|Kok pencet bel sendiri?'
    lines = {str(i): [actors[int(a)], text.split('|')] for i,(_,a,_,text) in enumerate(rows)}
    fields = {i:['0','1'] for i in lines}
    fields['waktu'] = ['pagi','siang','sore']
    picks = q.ask('B1.dialog', 'Sutradara komedi keluarga. Pilih indeks kalimat 0 atau 1 per adegan agar dialog menyambung dan lucu. Jangan ubah urutan.',
                  {'ide':prompt,'adegan':lines}, fields)
    shots = []
    for i, (_, a, cue, text) in enumerate(rows):
        ms = round((i+1)*seconds*1000/len(rows))-round(i*seconds*1000/len(rows))
        if seconds <= 30:
            # Short lead-in, more time for the first surprise and a clean stop.
            timing = [2350,2480,2600,2480,2250,2840] if seconds < 30 else [
                2240,2470,2690,2520,2590,2570,2410,2500,2600,2360,2240,2810]
            ms = round(sum(timing[:i+1])*seconds*1000/sum(timing))-round(sum(timing[:i])*seconds*1000/sum(timing))
        who = actors[int(a)]
        words = text.split('|')[int(picks[str(i)])]
        narrate = mode == 'single' or (mode == 'hybrid' and i == 0)
        if narrate:
            words = selected[i][1].replace('di halaman','di kebun' if place == 'kebun' else 'di halaman')
        cam = 'dua_tokoh' if i == 0 else 'dekat' if i%2 else 'gerak_mendekat'
        if cue in ('ant','sambal','drop','bury','music'):
            cam = 'detail_benda'
        actions = [(who,'tatap' if narrate else 'bicara',None,.04,.94),(actors[1-int(a)],'angkat_brow' if i%2 else 'mengangguk',None,.2,.88)]
        if cue in ('fry','toss'):
            actions.append(('ibu','aduk','wajan',0,1))
        if cue == 'drop':
            actions.append(('ayah','tanam','uang',.1,.73))
        sound = {
            'drop':'koin', 'water':'tetes', 'bury':'jatuh', 'bring':'langkah',
            'pour':'desis', 'toss':'beras_loncat', 'music':'kaleng', 'walk':'langkah',
            'ring':'bel', 'shut':'tutup_pintu', 'open':'buka_pintu', 'pass':'motor',
        }.get(cue)
        if cue == 'look' and i and rows[i-1][2] == 'ring':
            sound = 'buka_pintu'
        when = {
            'ring':.22, 'open':.07, 'shut':.72, 'look':.04, 'walk':.08, 'drop':.61,
            'water':.37, 'bring':.10, 'toss':.08, 'music':.03, 'pour':.04, 'pass':.02,
        }.get(cue, .57)
        lead = {
            'ring':.36, 'open':.29, 'look':.22, 'shut':.04, 'toss':.24,
            'bring':.24, 'music':.21, 'pass':.12,
        }.get(cue, .07)
        cues = [(sound,when)] if sound else []
        if cue=='open' and seconds <= 30:
            cues.insert(0,('langkah',.0))
            cues[-1]=('buka_pintu',.16)
        if cue=='ring' and i>2:
            lead=.39
        beat = 'opening' if i==0 else 'punchline' if i==len(rows)-1 else 'question' if i==len(rows)-2 else 'dialogue'
        if beat == 'punchline':
            lead = 210/ms
        who_speaks = 'narrator' if narrate else who
        daylight = 'pagi' if key in ('koin','cabai') and not re.search('siang|sore|mendung',prompt,re.I) else picks['waktu']
        shot = make_shot('s%d'%(i+1), ms, place, _light_for(prompt,place,daylight), actors, props, cam, actions,
                         [dict(speaker=who_speaks, words=words, at=lead,to=.96)], cues)
        shot.update(cue=cue, focus=who, beat=beat)
        shots.append(shot)
    plan = assemble_project(prompt,options,title,prompt,'komedi',actors,shots,'ollama_local',q.model)
    plan['planner'] = dict(q.proof(), strategy='canvas_'+key, outline={'judul':title,'waktu':shots[0]['light']})
    if mode == 'dialogue':
        plan['narration'] = 'dialogue'
    errors = validate_project(plan)
    if errors:
        raise ValueError(errors[0])
    return dict(ok=True,status='ready',plan=plan,meta=dict(planner=plan['planner'],seconds=round(time.monotonic()-started,2)))
