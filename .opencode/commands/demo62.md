---
description: Jalankan demo paket V6.2 (uji negatif, cek media, render ulang contoh Pak RT)
---
Di root proyek jalankan berurutan dan laporkan keluaran nyata:
1. `(cd studio62 && python3 tes_negatif.py)` — harus 3 DITOLAK sesuai harapan.
2. `python3 studio62/cek.py studio62/Uji_V62_Bel_Pak_RT_3_Adegan.mp4 --lebar 720 --fps 30 --detik 15`.
3. Opsional render ulang: `mkdir -p studio62/out && python3 studio62/render_demo.py studio62/out/pakrt.mp4`
   lalu `python3 studio62/cek.py studio62/out/pakrt.mp4 --lebar 720 --fps 30 --detik 15`.
Jangan menimpa berkas contoh lama; gunakan nama keluaran baru.
