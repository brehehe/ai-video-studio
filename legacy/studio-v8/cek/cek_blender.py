"""Jalankan lewat Blender dalam mode background setelah membuka berkas contoh."""
import bpy
from math import pi
s=bpy.context.scene
cast=[o['cast_id'] for o in s.objects if 'cast_id' in o]
expected={'raka','sari','bu_lina','pak_rt'}|{f'murid_{i:02}' for i in range(1,9)}
if set(cast)!=expected or len(cast)!=12: raise ValueError("Daftar tokoh tidak lengkap")
if s.render.fps!=24 or (s.frame_start,s.frame_end)!=(1,120):raise ValueError('Linimasa berubah')
if len(s.timeline_markers)!=4:raise ValueError("Marker kamera")
for f,n in [(1,'01'),(37,'02'),(55,'03'),(84,'03'),(96,'04')]:
    s.frame_set(f)
    if not s.camera.name.startswith(n):raise ValueError(f'Kamera pada frame {f}')
    if f in [55,84] and abs(s.objects['papan_B'].rotation_euler.z-(pi if f==55 else 0))>.1:
        raise ValueError("Papan tidak berputar")
print('OK | 12 tokoh, 4 kamera, 120 frame lokal, poros B')

