"""Tes kesiapan lokal. Tidak menjalankan inferensi, memulai render, atau mengubah proyek."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

from common import CATALOG
from local_director import Qwen


def check(cfg):
    root=Path(__file__).resolve().parent
    storage=Path(cfg['storage'])
    results={}
    def probe(name,fn):
        try:
            val=fn()
            if not val:
                raise ValueError('tidak tersedia')
            results[name]=dict(ok=True,value=val)
        except Exception as exc:
            results[name]=dict(ok=False,reason=str(exc)[:170])

    def version(cmd):
        return subprocess.check_output(cmd,timeout=12,stderr=subprocess.DEVNULL,text=True).splitlines()[0][:90]
    def ollama():
        opts={**cfg['llm'],'timeout':5}
        q=Qwen(opts,62)
        return dict(model=q.model,digest=q.digest)
    def filters():
        import re
        txt=subprocess.check_output([cfg['ffmpeg'],'-hide_banner','-filters'],timeout=10,text=True)
        need=['ass','loudnorm','ebur128','silencedetect','tile']
        return need if all(re.search(r'\s'+key+r'\s',txt) for key in need) else False
    def neural():
        from voice import SUPERTONIC
        return all((SUPERTONIC/'voice_styles'/(key+'.json')).is_file() for key in [g+str(i) for g in 'MF' for i in range(1,6)]) and any(SUPERTONIC.rglob('*.onnx'))
    def fonts():
        from font_metrics import text_width
        return all(text_width('UJI',48,name)>0 for name in ('DejaVu Sans','DejaVu Sans Condensed'))
    def memory():
        for row in Path('/proc/meminfo').read_text().splitlines():
            if row.startswith('MemAvailable:'):
                mib=int(row.split()[1])//1024
                return mib if mib>=cfg['memory'] else False
    def disk():
        mib=shutil.disk_usage(storage).free//1048576
        return mib if mib>=cfg['disk'] and os.access(storage,os.W_OK|os.X_OK) else False
    probe('catalog',lambda: CATALOG['version'])
    probe('rig',lambda: len(CATALOG['actors']) if all((root/name).is_file() for name in ['assets_rig.py','family_scene.py','assets_world.py','build_scene.py']) else 0)
    probe('ollama',ollama)
    probe('blender',lambda:version([cfg['blender'],'--version']))
    def canvas():
        cwd = root.parent / 'canvas'
        check = "const c=require('@napi-rs/canvas'); if(!c.createCanvas(8,8).toBuffer('image/png').length)process.exit(1);console.log(process.version)"
        return subprocess.check_output(['node','-e',check],cwd=cwd,timeout=12,text=True,stderr=subprocess.DEVNULL).strip() if (cwd/'render.mjs').is_file() and (cwd/'scene.mjs').is_file() else False
    probe('canvas2d',canvas)
    probe('raster',lambda:os.access(root/'engine'/'raster',os.X_OK))
    probe('ffmpeg',lambda:version([cfg['ffmpeg'],'-version']))
    probe('ffprobe',lambda:version([cfg['ffprobe'],'-version']))
    probe('filters',filters)
    probe('fonts',fonts)
    probe('supertonic',neural)
    probe('studio_audio',lambda: all((root/(name+'.wav')).stat().st_size>4800
                                      for name in ('bel','buka_pintu','tutup_pintu','motor','komedi','misteri','beras_loncat','kaleng','dapur')))
    probe('storage_free_mib',disk)
    probe('memory_available_mib',memory)
    return dict(ok=all(r['ok'] for r in results.values()),checks=results)


if __name__=='__main__':
    report=check(json.load(sys.stdin))
    print(json.dumps(report))
    sys.exit(0 if report['ok'] else 1)
