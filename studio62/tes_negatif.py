"""Buktikan bahwa trek hilang, hening, dan terpotong ditolak."""
import subprocess as sp, tempfile
from pathlib import Path
from cek import audit
with tempfile.TemporaryDirectory() as d:
    for case in ['hilang','hening','pendek']:
        path=Path(d)/(case+'.mp4')
        c=['ffmpeg','-v','error','-f','lavfi','-i','testsrc2=size=144x256:rate=30:duration=3']
        if case!='hilang':
            c+=['-f','lavfi','-i','anullsrc=r=48000:cl=mono:d=3' if case=='hening' else 'sine=f=440:r=48000:d=1','-c:a','aac']
        sp.run(c+['-c:v','libx264','-threads','2',str(path)],check=True)
        r=audit(path,3,144,30)
        key={'hilang':'Tidak ada trek','hening':'Audio senyap','pendek':'Selisih durasi'}[case]
        if r['status']!='GAGAL' or not any(s.startswith(key) for s in r['gagal']): raise ValueError(str(r))
        print('DITOLAK sesuai harapan', case, r['gagal'])
