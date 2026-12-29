# AI Video Studio V8 · Mulai di sini

1. **Lihat** [storyboard](Storyboard-Bazar-Sekolah-V8.pdf). Lima gambar berasal dari Blender. Perhatikan hubungan tokoh, antrean dan tulisan pada papan.
2. **Baca** [master prompt](MASTER-PROMPT-V8-Blender-Voice-Agent.md). Untuk menyusun episode, lampirkan Markdown tersebut dan tulis brief Anda. Untuk mengembangkan aplikasi, gunakan mode `BANGUN` pada salinan kerja yang diizinkan.
3. **Coba** [contoh harian](prompt/05-Prompt-Harian.md). Prompt pendek memakai aturan dari master. Bila agen hanya menerima satu dokumen, gunakan master saja.
4. **Buka** [adegan uji](blender/Bazar-Sekolah.blend) di Blender. Pilih tampilan kamera lalu mainkan frame 1–120. Gunakan mode material atau render untuk menilai warna. Lima PNG dalam folder yang sama menunjukkan sudut terpilih.
5. **Periksa** contoh bazar, arahan rekaman dan takarir draf di folder `contoh`. Lihat [panduan terdahulu](panduan/Panduan-Blender-Agent-AI-Video-Studio-V8.md) untuk pembahasan Bimo, Bang Oji dan episode kiper sekolah. Gunakan master terbaru bila ada dua instruksi pembuka.

## Prompt pertama untuk agen coding

```text
Baca MULAI-DI-SINI.md dan MASTER-PROMPT-V8-Blender-Voice-Agent.md dari paket
ini, lalu petakan ke repositori yang sedang aktif. MODE = BANGUN.
Pertahankan jalur V6 dan V7. Mulai dari audit dan tes regresi, kemudian
implementasikan adapter V8, registri karakter, pembangun lokasi, jadwal
suara dan pemeriksaan sesuai bagian 07 dan 09. Pakai contoh bazar sebagai
uji perencanaan dan contoh kiper untuk kontak. Jangan menganggap adegan
bazar sudah menjadi mesin pembuat semua lokasi. Laporkan hasil aktual.
```

## Isi dan batasan

- `prompt/` memuat instruksi teks yang bisa diberikan ke agen. Tidak ada pemasangan otomatis pada aplikasi, server atau akun.
- `blender/bazar.py` membangun satu contoh dengan Blender Python. Berkas `.blend` disertakan agar bisa dibuka tanpa menjalankan skrip. Sudah diperiksa di Blender 4.3.2 dengan Cycles CPU. Model sederhana masih memerlukan rig produksi dan pekerjaan akting.
- `contoh/bazar.plan.json`, `contoh/bazar.rekam.csv` dan `contoh/bazar.draf.srt` mengikuti naskah rencana 36 detik. Cocokkan ulang dengan WAV ketika tersedia. Ketiganya tidak mengikuti studi kamera lima detik.
- `contoh/kiper.*.json` berisi tiga fragmen skema sebelumnya. Angka S05 dalam proyek kiper mengacu pada Pak Darto. Angka S05 dalam bazar mengacu pada Pak RT. Gunakan ID proyek bersama ID shot.
- `cek/` memeriksa beberapa kondisi khusus contoh, belum menjadi validator produksi. Tidak ada audio, video final 36 detik, model suara, kredensial, atau layanan berbayar di paket.

## Uji lokal opsional

Dari folder hasil ekstraksi, jalankan perintah berikut bila Python 3.10+ dan Blender sudah tersedia di PATH. Baca skrip sebelum menjalankannya.

```bash
python3 cek/cek_contoh.py
blender -b blender/Bazar-Sekolah.blend -t 4 --python-exit-code 1 -P cek/cek_blender.py
```

Untuk membuat salinan adegan dan satu frame resolusi ringan di folder keluaran kosong, gunakan perintah berikut. Angka sampel rendah berguna untuk memeriksa posisi. Naikkan sesuai kemampuan mesin.

```bash
blender -b -t 4 -noaudio --factory-startup --python-exit-code 1 -P blender/bazar.py -- --out uji-bazar-01 --frames 1 --width 324 --samples 8
```

Untuk membangun ulang konfigurasi gambar paket, gunakan folder kosong lain dan opsi `--frames 1,96,37,55,84 --width 540 --samples 128`. Pilih folder lain tiap percobaan. Berkas contoh tidak memakai aset eksternal. Bangun dan ukur satu frame sebelum memutuskan render panjang.
