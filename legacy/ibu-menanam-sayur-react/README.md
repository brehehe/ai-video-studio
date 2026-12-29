# Ibu Menanam Sayur · React

Proyek ini menyertakan MP4 asli, komponen React, kode animasi yang menggambar 450 frame, audio final, data gerak mulut, font, dan skrip ekspor. Durasi episode 15 detik dengan resolusi 720 × 1280 pada 30 fps.

## Memulai

Ekstrak ZIP, lalu buka terminal di folder yang berisi `package.json`. Gunakan Node.js 24 dengan npm. Untuk ekspor dan pemeriksaan, siapkan FFmpeg yang mendukung libx264 dan AAC serta ffprobe di PATH.

```sh
node --version
npm ci
npm run dev
```

Buka alamat lokal yang ditampilkan Vite. Instalasi pertama membutuhkan internet untuk mengambil dependensi. Pemutaran dan ekspor episode ini menggunakan aset lokal tanpa kunci API, GPU khusus, Blender, Remotion, atau layanan pembuat video.

## Dua cara melihat animasi

- **Video asli** memutar MP4 acuan. Gunakan ini untuk melihat tampilan akhir yang sama dengan video yang dibagikan.
- **Canvas React** menggambar ulang setiap frame dari kode sesuai waktu putar. Audio tetap bersumber dari MP4 acuan. Font, antialiasing, dan kelancaran tampilan bisa sedikit berbeda antarperamban. Pembaruan kode gambar terlihat di mode ini.
- Pilih salah satu dari lima adegan, geser posisi, atau tekan tombol maju dan mundur satu frame. Setelah mengeklik pemutar, tombol panah kiri dan kanan juga bisa dipakai.
- **Unduh MP4** menyimpan salinan video asli, termasuk ketika mode Canvas sedang aktif. Gunakan perintah ekspor untuk membuat MP4 dari kode yang sudah diubah.

## Membuat ulang MP4

Jalankan dari folder proyek.

```sh
ffmpeg -version
ffprobe -version
npm run render
npm run verify
```

Hasil ada di `hasil/Ibu-Menanam-Sayur.mp4`. Render berikutnya memperbarui berkas di folder hasil. MP4 di `public/` tetap terpisah sebagai acuan. Simpan salinan hasil sebelumnya jika ingin mempertahankannya.

Renderer menggambar semua frame dengan Node.js dan @napi-rs/canvas, lalu FFmpeg menggabungkan PNG dan `assets/mix.wav`. Ekspor tidak membaca MP4 acuan. Berkas PNG sementara dibersihkan setelah proses selesai. Sediakan sekurangnya 500 MB ruang kosong untuk pekerjaan render ini di luar kebutuhan instalasi.

Untuk VPS 8 vCPU dan RAM 8 GB, mulai dengan satu render pada satu waktu. Bawaan memakai maksimal tiga proses gambar. Jika VPS juga melayani aplikasi lain, contoh pengaturan yang lebih ringan di Linux dan macOS adalah `WORKERS=2 npm run render`. Variabel ini mengatur jumlah proses gambar, sedangkan FFmpeg mengatur thread enkode sendiri.

### Membandingkan hasil

`npm run verify` memeriksa resolusi, durasi audio, codec, fps, dan jumlah frame. Selanjutnya skrip membandingkan SHA-256 kedua MP4. Jika file berbeda, skrip juga memeriksa hasil decoding gambar dan audio. Perubahan isi, platform CPU, font, atau versi FFmpeg bisa menyebabkan perbedaan. Setelah Anda mengedit judul atau adegan, perbedaan terhadap acuan memang diharapkan.

Saat diuji dengan Node.js 24.24.0, @napi-rs/canvas 0.1.100 dan FFmpeg 7.1.6 di Linux, hasil ekspor standar identik hingga setiap byte dengan MP4 acuan. Nilai SHA-256 acuan adalah `020f02eef89138793796000fa593d293b40c16c444b3d2f1a3fa79e06a322149`.

## Mengubah episode

| Lokasi | Isi dan cara mengubah |
| --- | --- |
| `src/episode.json` | Dua baris judul dan daftar subtitle berbentuk [detik mulai, detik selesai, teks]. Apit kata penting dengan tanda bintang agar berwarna kuning. |
| `src/animation.js` | Kode gambar bersama. Fungsi mother dan father mengatur tubuh serta ekspresi. Fungsi camera, magic, headline, dan subtitle mengatur kamera, kejutan akhir, judul dan teks. |
| `src/env.json` | 450 nilai amplitudo dialog untuk gerakan mulut Ibu dan Bapak. Waktu saat tiap tokoh berbicara ditetapkan di kode animasi. |
| `assets/mix.wav` | Audio stereo 48 kHz berdurasi 15 detik, sudah mencakup ketiga suara, suasana kebun, dan efek. |
| `public/fonts/` | Dua font Open Sans yang digunakan oleh Node dan browser, beserta lisensi. |
| `src/KebunPlayer.jsx` | Kontrol React, urutan adegan, dan sinkronisasi waktu. |
| `renderer/worker.mjs` | Pembuatan rangkaian PNG dari kode animasi. |
| `renderer/render.mjs` | Pengaturan FFmpeg untuk H.264 High, CRF 14, preset fast, yuv420p, AAC stereo 192 kbps. |

Contoh perubahan sederhana adalah mengganti dua baris `title` di `src/episode.json` menjadi `["IBU TANAM CABAI", "KOK ADA TERASI?"]`. Buka mode Canvas React dan periksa apakah teks masih muat. Jalankan `npm run render` lalu buka MP4 di folder hasil.

Paket ini khusus satu episode. Mengganti teks tidak mengubah suara atau gerakan. Untuk episode lain, buat audio baru, sesuaikan waktu dialog, data amplitudo, gerak, properti dan kamera, lalu render kembali. Audio yang disertakan merupakan campuran final. Profil suara, kredensial layanan, dan rekaman terpisah tidak disertakan.

## Memasang pada proyek React + Vite yang sudah ada

1. Buat subfolder `src/kebun/` di aplikasi Anda. Salin `KebunPlayer.jsx`, `animation.js`, `studio.css`, `episode.json`, dan `env.json` dari folder `src/` ke subfolder tersebut.
2. Salin isi `public/` ke `public/kebun/` di aplikasi Anda. Biarkan nama dan susunan berkas tetap sama.
3. Gunakan komponen di halaman React seperti berikut. Sesuaikan lokasi impor dengan struktur proyek.

```jsx
import React from 'react'
import KebunPlayer from './kebun/KebunPlayer.jsx'

export default function HalamanVideo() {
  return <KebunPlayer base="/kebun/" />
}
```

Jika aplikasi Anda diakses melalui subdirektori, sesuaikan `base` dengan URL aset publik. Untuk Next.js atau proyek selain Vite, ganti nilai bawaan `import.meta.env.BASE_URL` di parameter komponen dengan URL folder aset. Komponen perlu dijalankan di browser. Biarkan renderer Node terpisah dari bundel browser.

Untuk membuat versi produksi dari contoh yang disertakan, jalankan `npm run build` dan `npm run preview`. Vite menaruh hasil build di `dist/`. Gunakan server HTTP untuk membuka hasil build.
