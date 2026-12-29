"""Pemeriksaan struktur dan jadwal untuk contoh V8 di paket ini. Python 3.10+."""
import json, re, struct, sys
from pathlib import Path
root = Path(__file__).resolve().parent.parent
def read(name):
    return json.loads((root/'contoh'/name).read_text(encoding='utf-8'))
def check(ok, explanation):
    if not ok: raise ValueError(explanation)
def validate(p):
    check(p['version']==8 and p['fps']==24 and p['frame_count']==864, 'Versi atau waktu dasar bazar')
    check(len(set(p['cast']))==len(p['cast'])==12,'Diperlukan 12 ID berbeda')
    check(p['story_lead'] in p['cast'],'Tokoh utama di luar cast')
    end=0
    voice_ids=set()
    last_audio=0
    for n,shot in enumerate(p['shots'],1):
        key=shot['shot_id']
        a,b=shot['frames']
        check(key==f'S{n:02}' and a==end and b>a,key+' jadwal tidak bersambung')
        check(shot['visual_focus'] in p['cast'],key+' fokus tidak ditemukan')
        end=b
        for line in shot['dialogue']:
            i,j=line['frames']
            check(a<=i<j<=b and i>=last_audio,key+' waktu suara keluar atau tumpang tindih')
            last_audio=j
            who=line['speaker']
            check(who in p['cast']+['narator'],key+' suara tidak terdaftar')
            check(line['id'] not in voice_ids,key+' ID cue duplikat')
            voice_ids.add(line['id'])
            check(line['voice_id']==who+'_id_01',key+' suara tidak konsisten')
            check(line['lip_sync_target']==(None if who=='narator' else who),key+' target mulut salah')
    check(end==p['frame_count'] and len(p['shots'])==12,'Durasi atau jumlah shot salah')
    directions=p['voice_directions']
    check(len(voice_ids)==len(directions)==10 and voice_ids=={d['cue_id'] for d in directions},'Lembar suara tidak cocok')
    pupils={i for i in p['cast'] if i.startswith('murid_')}
    check(len(pupils)==8 and len(p['continuity'])==2,'Periksa delapan murid dan dua momen uji')
    for c,counts in zip(p['continuity'],[(8,0),(4,4)]):
        check(set(c['A']+c['B'])==pupils and (len(c['A']),len(c['B']))==counts,'Hitungan antrean')
    check([e['frame'] for e in p['audio_events']]==[472,492],'Waktu FX papan')
def verify_examples():
    p=read('bazar.plan.json')
    validate(p)
    start=read('kiper.S01.json')
    ids=[a['id'] for a in start['cast_placements']]
    for g in start['crowd']['groups']:
        check(len(g['ids'])==len(g['offset_frames']),'Jumlah offset figuran')
        ids+=g['ids']
    check(len(ids)==len(set(ids))==12,'Pemeran kiper')
    s=read('kiper.S05.json')
    f=s['contacts'][0]['start_frame']
    check(f==284 and any(e.get('frame')==f for e in s['audio_events']),'Kontak kiper')
    turn=read('kiper.S07.json')['dialogue'][0]
    check(turn['speaker']==turn['lip_sync_target']=='raka','Target bibir Raka')
    for frame in (1,37,55,84,96):
        with (root/'blender'/f'F{frame:03}.png').open('rb') as fh:
            header=fh.read(24)
            check(header[:8]==b'\x89PNG\r\n\x1a\n' and struct.unpack('>II',header[16:])==(540,960),'Gambar '+str(frame))
    check((root/'blender'/'Bazar-Sekolah.blend').stat().st_size>1000,'Scene hilang')
    print('OK | Bazar 12 tokoh, 12 shot, 864 frame, 10 cue | Kiper S01/S05/S07 | 5 PNG')
if __name__=='__main__':
    verify_examples()

