#!/usr/bin/env python3
"""Render cerita tetap menggunakan C++17 dan FFmpeg, tanpa jaringan."""
import argparse, os, subprocess as sp, tempfile, shutil, time
from pathlib import Path
home=Path(__file__).resolve().parent/'film'
def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('output',type=Path)
    p.add_argument('--cepat',action='store_true',help='360x640, 30 fps untuk pratinjau')
    a=p.parse_args()
    out=a.output.resolve()
    if out.suffix.lower()!='.mp4' or out.exists(): p.error('Gunakan nama MP4 baru')
    out.parent.mkdir(exist_ok=True,parents=True)
    W=360 if a.cepat else 1080
    w=360 if a.cepat else 720
    start=time.monotonic()
    with tempfile.TemporaryDirectory(dir=out.parent) as td:
        exe=Path(td)/'pakrt'
        movie=Path(td)/'film.mp4'
        sp.run(['g++','-std=c++17','-O3','-ffast-math','pakrt.cpp','-o',str(exe)],cwd=home,check=True)
        cmd=['ffmpeg','-nostdin','-hide_banner','-v','error','-filter_threads','2','-f','rawvideo','-pixel_format','rgb24',
             '-video_size',f'{W}x{W*16//9}','-framerate','30','-i','pipe:0','-i','campuran.flac',
             '-map','0:v','-map','1:a','-vf',f'scale={w}:{w*16//9}:flags=lanczos:out_color_matrix=bt709,format=yuv420p,ass=teks.ass',
             '-colorspace','bt709','-color_primaries','bt709','-color_trc','bt709','-c:v','libx264','-threads','2',
             '-crf','16','-preset','veryfast','-c:a','aac','-b:a','160k','-ar','48000','-movflags','+faststart',str(movie)]
        with sp.Popen([str(exe),str(W),'0','450','mulut.txt'],cwd=home,stdout=sp.PIPE) as pr:
            try:
                sp.run(cmd,stdin=pr.stdout,cwd=home,check=True)
            finally: pr.stdout.close()
            if pr.wait(): raise SystemExit('Render gagal')
        os.link(movie,out)
    print('450 frame, 15 detik. Waktu proses %.1f detik.'%(time.monotonic()-start),out)
if __name__=='__main__':main()
