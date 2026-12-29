#!/usr/bin/env python3
"""Pemeriksaan teknis video pendek lokal. Python 3.10+ dan FFmpeg."""
from argparse import ArgumentParser
from pathlib import Path
from fractions import Fraction
import subprocess as sp, json, re, math, sys

def run(cmd):
    r=sp.run(cmd,stdout=sp.PIPE,stderr=sp.PIPE,text=True,timeout=360,check=False)
    if r.returncode: raise ValueError((r.stderr or 'Proses gagal')[-520:])
    return r.stdout, r.stderr

def audit(name,seconds=None,width=None,fps=None):
    path=Path(name).resolve(strict=True)
    if not path.is_file(): raise ValueError('Bukan berkas lokal')
    fail=[]; warn=[]
    js=run(['ffprobe','-v','error','-show_streams','-show_format','-of','json',str(path)])[0]
    info=json.loads(js)
    get=lambda kind:next((s for s in info['streams'] if s['codec_type']==kind),None)
    v,a=get('video'),get('audio')
    if v is None: raise ValueError('Trek video tidak ada')
    sec=float(v.get('duration',info['format'].get('duration',0)))
    if not 0<sec<=120: raise ValueError('Pemeriksa ini untuk klip sampai 120 detik')
    rate=float(Fraction(v['avg_frame_rate']))
    if not 0<rate<=120: raise ValueError('FPS di luar profil')
    report={'file':path.name,'durasi_video_s':sec,'ukuran':[v['width'],v['height']],'fps_rerata':round(rate,4),
            'video':v['codec_name'],'piksel':v.get('pix_fmt'),'gagal':fail,'periksa':warn}
    if width and (v['width']!=width or v['height']*9!=width*16): fail.append('Ukuran tidak sesuai target 9:16')
    if seconds and abs(sec-seconds)>1/rate+.001: fail.append('Durasi meleset lebih dari 1 frame')
    if fps and abs(rate-fps)>.01: fail.append('FPS meleset')
    if v['codec_name']!='h264' or v.get('pix_fmt')!='yuv420p': warn.append('Periksa dukungan pemutar untuk format ini')
    base=['ffmpeg','-nostdin','-hide_banner','-xerror','-nostats','-threads','2','-filter_threads','1','-i',str(path)]
    dig=run(base+['-an','-map','0:v:0','-vf','scale=160:-2:flags=area,format=gray','-fps_mode','passthrough','-f','framemd5','-'])[0]
    frames=[s.rsplit(',',1)[-1].strip() for s in dig.splitlines() if s.strip() and not s.startswith('#')]
    if not frames: fail.append('Video kosong')
    report['frame_decode']=len(frames)
    if fps and seconds and abs(len(frames)-round(seconds*fps))>1: fail.append('Jumlah frame meleset')
    same=0; longest=0
    for x,y in zip(frames,frames[1:]):
        same=same+1 if x==y else 0
        longest=max(longest,same)
    report['frame_identik_berurutan_tambahan']=longest
    if longest/rate>.6: warn.append('Gambar kecil identik berulang lebih dari 0,6 detik')
    if not a: fail.append('Tidak ada trek audio')
    else:
        asec=float(a['duration']) if 'duration' in a else None
        report.update(audio=a['codec_name'],durasi_audio_s=asec,sample_rate=int(a['sample_rate']),kanal=a['channels'])
        if asec is None: warn.append('Durasi audio tidak tercatat')
        elif abs(asec-sec)>.10: fail.append('Selisih durasi audio dan video lebih dari 100 ms')
        if a['codec_name']!='aac' or a['sample_rate']!='48000': warn.append('Profil audio yang dituju AAC 48 kHz')
        log=run(base+['-vn','-map','0:a:0','-af','silencedetect=noise=-45dB:d=1.2,loudnorm=I=-16:TP=-2:LRA=8:print_format=json','-f','null','-'])[1]
        m=re.search(r'\{\s*"input_i".*?\}',log,re.S)
        if not m: raise ValueError('Pengukuran loudnorm tidak ditemukan')
        lv=json.loads(m.group(0)); i=float(lv['input_i']); tp=float(lv['input_tp'])
        report['LUFS_I']=i if math.isfinite(i) else None
        report['dBTP']=tp if math.isfinite(tp) else None
        if not math.isfinite(i) or i<-40: fail.append('Audio senyap atau terlampau pelan')
        elif not -18<=i<=-14: fail.append('Di luar sasaran internal -16 ± 2 LUFS')
        if tp>-1: fail.append('True peak melebihi -1 dBTP')
        report['hening_mulai_s']=[float(t) for t in re.findall(r'silence_start: ([0-9.]+)',log)]
        if report['hening_mulai_s']: warn.append('Cek jeda hening >=1,2 detik di bawah -45 dB')
    report['status']='GAGAL' if fail else ('TINJAU' if warn else 'LOLOS_TEKNIS')
    report['batas']='Angka tidak membuktikan jumlah penutur, kata lengkap, kualitas gerak, kecocokan bibir, atau kelayakan tayang. Dengarkan dan tonton.'
    return report

if __name__=='__main__':
    p=ArgumentParser(description=__doc__)
    p.add_argument('mp4'); p.add_argument('--detik',type=float); p.add_argument('--lebar',type=int);p.add_argument('--fps',type=float)
    a=p.parse_args()
    try: result=audit(a.mp4,a.detik,a.lebar,a.fps)
    except Exception as e: result={'status':'GAGAL','gagal':[str(e)]}
    print(json.dumps(result,ensure_ascii=False,indent=2,allow_nan=False))
    sys.exit(1 if result['status']=='GAGAL' else 0)
