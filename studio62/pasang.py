#!/usr/bin/env python3
"""Salin file baru ke satu folder proyek. Tidak menyentuh konfigurasi global."""
from pathlib import Path
from argparse import ArgumentParser
from shutil import copyfileobj

p=ArgumentParser(description=__doc__)
p.add_argument('proyek',type=Path)
p.add_argument('--cek',action='store_true',help='tampilkan rencana saja')
a=p.parse_args()
root=a.proyek.resolve(strict=True)
src=Path(__file__).resolve().parent
if not root.is_dir() or root==Path(root.anchor) or root==Path.home() or root==src:
    p.error('Pilih direktori proyek tersendiri')
files=['studio62/'+x for x in ['MASTER_PROMPT_V6_2_OPENCODE_DEEPSEEK.md','cek.py','tes_negatif.py','render_demo.py',
        'hasil_qa.json','film/pakrt.cpp','film/mulut.txt','film/teks.ass','film/ucapan.srt','film/campuran.flac']]
files+=['.opencode/commands/'+x+'.md' for x in ['studio62','demo62','bakso62','cek62']]
plan=[]
for file in files:
    item=src/file
    if not item.is_file() or not item.resolve().is_relative_to(src): p.error('Paket tidak lengkap '+file)
    dest=root/file
    if any(x.is_symlink() for x in (dest,*dest.parents)): p.error('Path memakai symlink '+file)
    if dest.exists():
        if dest.is_file() and item.read_bytes()==dest.read_bytes(): continue
        p.error('Berkas berbeda sudah ada. Tidak ditimpa '+file)
    if any(x.exists() and not x.is_dir() for x in dest.parents): p.error('Direktori terhalang '+file)
    plan.append((item,dest))
for item,dest in plan:
    print('Rencana' if a.cek else 'Pasang',dest.relative_to(root))
    if a.cek: continue
    dest.parent.mkdir(mode=0o750,parents=True,exist_ok=True)
    with item.open('rb') as reader,dest.open('xb') as writer: copyfileobj(reader,writer)
print(len(plan),'file baru.' if not a.cek else 'file akan ditambahkan.')
