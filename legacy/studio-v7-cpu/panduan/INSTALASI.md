# Instalasi mandiri dan perawatan

## 1. Periksa server

Gunakan akun deploy biasa. VPS 8 vCPU dan RAM 8 GB menjadi sasaran awal. Pastikan masih ada ruang untuk layanan web lain. Pada server produksi, lakukan pengujian saat lalu lintas rendah. Perintah ini hanya membaca kondisi server.

```bash
cat /etc/os-release
id
nproc
free -h
df -h "$HOME" /tmp
python3 --version
```

Mulai dengan setidaknya 5 GB ruang kosong untuk paket sistem dan satu render. Ruang yang dibutuhkan bergantung pada instalasi. Sediakan lebih untuk menyimpan hasil lama. Perhitungan awal render final 60 detik sekitar 2 GB untuk frame sementara, di luar instalasi dan cadangan. Gunakan filesystem lokal yang mendukung flock. Sebaiknya satu antrean untuk satu VPS.

## 2. Instalasi siap pakai

Unggah Studio-V7-CPU.zip ke direktori nonpublik seperti home akun deploy. Di terminal pada direktori tersebut, jalankan perintah di bawah. Bila sudah diekstrak, lanjutkan dari cd.

```bash
unzip Studio-V7-CPU.zip
cd Studio-V7-CPU
sha256sum -c SHA256SUMS
bash install.sh install
bash install.sh demo
```

Jika hanya tersedia terminal root, masuk ke akun deploy dengan su - NAMA_AKUN dan pastikan ZIP dapat dibaca pengguna tersebut. Jangan menjalankan renderer melalui sudo. Installer meminta sudo hanya ketika ada dependensi yang perlu dipasang. Alternatif untuk server yang memisahkan hak akses adalah meminta administrator menjalankan perintah berikut, lalu menjalankan installer sebagai pengguna biasa.

```bash
sudo apt-get update
sudo apt-get install -y --no-install-recommends python3 blender ffmpeg unzip
```

Di Ubuntu, pastikan komponen universe resmi aktif bila paket Blender tidak ditemukan. Periksa dulu nama rilis dan apt-cache policy blender. Untuk Ubuntu yang belum mengaktifkannya, administrator dapat memakai langkah berikut.

```bash
sudo apt-get install -y software-properties-common
sudo add-apt-repository -y universe
sudo apt-get update
```

Jangan menambah PPA acak. Paket Blender dari distribusi dapat berbeda fitur. Uji satu detik memeriksa apakah Cycles tersedia dan dapat menghasilkan gambar. Versi Blender di lingkungan uji dicantumkan di PENGUJIAN.md. Tidak ada proses pemasangan otomatis CUDA, GPU, desktop, model bahasa, layanan cloud, atau perubahan pada web server.

## 3. Uji operasional

```bash
V7="$HOME/.local/opt/studio-v7"
"$V7/bin/studio" doctor
python3 -IB "$V7/tes/test_cli.py"
"$V7/bin/studio" validate "$V7/contoh/duo.json"
OUT="$HOME/studio-v7-hasil/dua-$(date +%s)"
"$V7/bin/studio" render "$V7/contoh/duo.json" --out "$OUT" --profile draft --threads 2
cat "$OUT/status.json"
ffprobe -v error -show_entries stream=codec_name,width,height,nb_frames,duration -of compact "$OUT/video.mp4"
```

Duo tidak memakai suara secara bawaan. Video tetap memiliki trek senyap. Demo Nia menggunakan WAV yang disertakan. Uji berhasil bila status completed, durasi empat detik dan 96 frame untuk duo. Untuk melihat video di komputer, unduh video.mp4 lewat SFTP atau scp. Tidak perlu membuka port baru.

## 4. Pilih kualitas

| Profil | Ukuran | Pose/detik | Sampel | Tujuan |
|---|---|---:|---:|---|
| uji | 144 × 256 | 4 | 1 | Memeriksa pemasangan |
| draft | 270 × 480 | 8 | 2 | Komposisi dan gerakan |
| preview | 360 × 640 | 12 | 4 | Dialog dan transisi |
| final | 720 × 1280 | 12 | 8 | Ekspor akhir |

Seluruh MP4 menggunakan H.264, yuv420p, 24 fps, dan audio AAC. FFmpeg mengulang frame sesuai profil, tanpa interpolasi. Jika caption ada, tersedia teks.srt dan trek subtitle Indonesia yang dapat diaktifkan. Pemutar tertentu menyembunyikan subtitle. Untuk membakar teks langsung ke gambar, jika FFmpeg Anda menyediakan filter subtitles, lakukan dari folder keluaran.

```bash
ffmpeg -n -i video.mp4 -map 0:v:0 -map 0:a:0 -vf "subtitles=teks.srt" \
  -c:v libx264 -crf 18 -pix_fmt yuv420p -c:a copy -movflags +faststart video-teks.mp4
```

Keluaran juga berisi audio.wav, poster.png, dan status.json. Saat proses berjalan, nilai done menunjukkan banyaknya frame unik yang sudah dirender. Hanya gunakan video ketika status completed. Folder sementara .work-* dihapus setelah proses selesai atau ketika kegagalan tertangani. Jika listrik mati atau proses dimatikan paksa, pastikan proses sudah berhenti sebelum mengarsipkan sisa folder render tersebut.

## 5. Pengelolaan sumber daya

Mulai dari 2–4 thread. Maksimum yang diterima CLI adalah 6. Jalankan Qwen, TTS dan Blender bergantian. Pengunci .studio-v7.lock melindungi satu direktori induk keluaran pada CLI. Pekerjaan aplikasi dijalankan oleh satu worker khusus. Jangan menjalankan dua worker dengan antrean yang sama di VPS ini. Opsi --threads mengendalikan pekerjaan render, bukan jaminan batas total pemakaian CPU proses. Gunakan batas systemd untuk pengaturan lebih ketat.

Jika ingin merender cerita lebih panjang, pisahkan per bagian hingga 60 detik, pertahankan parameter yang sama lalu satukan video dan audio di V6. Gabungkan ulang waktu subtitle dari tiap klip jika ingin memakai subtitle sepanjang cerita.

## 6. Diagnostik

| Gejala | Tindakan |
|---|---|
| command not found | Periksa PATH dengan command -v blender ffmpeg ffprobe python3. Jalankan bash install.sh deps. |
| Permission denied | Gunakan akun pemilik hasil. Cek izin setiap direktori dengan namei -l. Pastikan volume mengizinkan eksekusi. |
| Cycles tidak ada | Periksa blender -v dan paket Blender yang menyertakan Cycles. Ulangi video uji. |
| Killed atau status 137 | Periksa free -h, log kernel dan batas systemd. Hentikan beban lain, pakai draft dan dua thread. |
| Audio terlalu panjang | Tambah durasi scene atau perpendek narasi. Gunakan WAV PCM 16-bit. |
| JSON ditolak | Gunakan studio validate. Nama properti, gerakan dan lokasi dibatasi. |
| Disk kurang | Arsipkan hasil lama di luar direktori aplikasi. Hindari menghapus file pekerjaan aktif. |
| Status queued terus | Periksa koneksi antrean, izin dan hanya satu worker khusus. Lihat LARAVEL.md. |
| Waktu habis | Bagi klip lebih pendek, uji draft, periksa durasi dan beban. Gunakan ID baru setelah kegagalan. |

## 7. Kembali ke kondisi semula

Jika penghubung Laravel aktif, ikuti rollback LARAVEL.md dahulu. Modul mandiri tidak memasang daemon, tidak mengubah PATH dan tidak menempel pada V6. Untuk menonaktifkannya, pindahkan direktori instalasi ketika tidak ada render.

```bash
mv "$HOME/.local/opt/studio-v7" "$HOME/.local/opt/studio-v7.nonaktif-$(date +%s)"
```

Simpan hasil di $HOME/studio-v7-hasil. Blender, Python dan FFmpeg dari APT dibiarkan terpasang agar aplikasi lain tidak terganggu. Jangan hapus Python atau FFmpeg yang dipakai V6.
