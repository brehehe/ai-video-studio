# AI Video Studio V7 CPU

**Modul tambahan 7.0.0 untuk V6 · 25 Desember 2026**

Buat animasi kartun vertikal dari cerita JSON, tanpa akun layanan video, kredit AI atau GPU. Aset 3D dibangun dari geometri saat render. Paket berjalan sendiri dan menyertakan penghubung Laravel 11 serta panel Livewire 3 opsional. Tidak ada biaya lisensi modul. Biaya VPS, listrik, penyimpanan dan koneksi yang sudah ada tetap berlaku.

## Mulai dari video pertama

Target pemasangan adalah Ubuntu Server 22.04 atau 24.04 dengan Python 3.10+, Blender yang menyediakan Cycles CPU, FFmpeg dengan libx264, AAC, mov_text, serta ffprobe. Pilih pengguna Linux biasa yang boleh memakai sudo untuk APT bila diperlukan. Untuk instalasi tanpa internet, sediakan dependensi tersebut terlebih dahulu. Perintah berikut dijalankan dari direktori yang memuat ZIP. Jika unzip belum ada, pasang melalui sudo apt-get update dan sudo apt-get install -y unzip.

```bash
unzip Studio-V7-CPU.zip
cd Studio-V7-CPU
bash install.sh install
bash install.sh demo
```

Installer memvalidasi checksum internal, memasang hanya dependensi sistem yang belum ada lewat APT, menguji CLI dan merender video singkat sebelum instalasi diselesaikan. Perintah demo menggunakan WAV Indonesia yang disertakan. Lokasi MP4 dicetak di terminal. Tak perlu memasang Qwen, Piper, PHP, Nginx atau database untuk demo mandiri.

| Lokasi | Isi |
|---|---|
| $HOME/.local/opt/studio-v7 | Instalasi pengguna, termasuk contoh |
| $HOME/.local/opt/studio-v7/uji-pertama | Video uji satu detik |
| $HOME/studio-v7-hasil/nia-TANGGAL-JAM | Hasil demo profil preview |
| panduan/INSTALASI.md | Instalasi, tes, kapasitas, perbaikan dan rollback |
| panduan/LARAVEL.md | Pemasangan Laravel 11, antrean, panel dan integrasi |
| panduan/CERITA.md | Kontrak JSON, Qwen, suara, gerakan dan batas |
| panduan/PENGUJIAN.md | Hasil uji aktual dan hal yang perlu diuji di VPS |

## Buat video final

```bash
V7="$HOME/.local/opt/studio-v7"
"$V7/bin/studio" render "$V7/contoh/nia.json" \
  --wav "$V7/contoh/nia.wav" --profile final --threads 4 \
  --out "$HOME/studio-v7-hasil/nia-final-01"
```

Setiap render memerlukan nama direktori keluaran baru. Video final menggunakan 720 × 1280 dan 24 fps. Untuk menghemat CPU, mesin merender 12 pose per detik dan menampilkan setiap pose dua kali. Satu klip dibatasi 60 detik, 24 adegan, 8 ID karakter dan 3 karakter sekaligus dalam satu adegan. Satu gaya tokoh dengan warna berbeda. Dua lokasi dan empat gerakan tersedia. Mulut berubah mengikuti intensitas suara.

## Integrasi

Uji mandiri dahulu. Lanjutkan ke panduan/LARAVEL.md di salinan aplikasi atau staging. Pemasang tidak menulis ke .env, database, Nginx, rute, proyek atau pekerjaan V6. Penghubung membaca format V7. JSON V6 asli dan repositori aplikasi belum tersedia untuk pemetaan otomatis. Gunakan contoh sebagai kontrak baru dan pertahankan V6 untuk proyek lama.

## Asal aset dan perangkat lunak

Kode dan geometri dibuat untuk paket ini. Anda boleh memakai, memodifikasi dan menggabungkan kode serta aset contoh ke aplikasi sendiri. Audio contoh disintesis secara lokal dengan eSpeak NG, suara id+f3. Tidak ada musik, bobot model, perangkat lunak Blender atau pustaka suara pihak ketiga di dalam ZIP. Masing-masing aplikasi eksternal mengikuti lisensinya sendiri. Untuk suara dan aset tambahan, periksa hak penggunaan masing-masing.

Panduan ringkas tersedia di panduan/Panduan-Studio-V7-CPU.pdf. Jika melanjutkan pengembangan di repositori asli, gunakan panduan/PROMPT-INTEGRASI-V6.md bersama kontrak JSON dan contoh di dalam paket.
