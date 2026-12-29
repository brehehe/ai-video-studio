# Studio V6.2 · Cara mencoba

Paket ini berisi empat perintah bawaan OpenCode dalam format Markdown, master prompt, video contoh, kode untuk render ulang contoh tetap, subtitle dan pemeriksa media. Paket ini dapat digunakan tanpa mengirim video ke layanan lain. Suara demo berasal dari video Pak RT Anda yang sudah disunting dan dicampur dengan efek baru. Gunakan sesuai hak Anda atas sumber audio. Belum ada model TTS baru atau aplikasi Laravel lengkap di paket.

## 1 · Tonton dan uji terlebih dahulu

Ekstrak ZIP ke direktori tersendiri. Buka terminal di dalam folder yang berisi README ini. Tonton MP4 yang disertakan. Untuk memeriksa atau merender ulang tanpa OpenCode, jalankan perintah berikut. Gunakan nama keluaran baru setiap kali.

```bash
python3 studio62/cek.py Uji_V62_Bel_Pak_RT_3_Adegan.mp4 --lebar 720 --fps 30 --detik 15
python3 studio62/tes_negatif.py
python3 studio62/render_demo.py hasil/cepat.mp4 --cepat
python3 studio62/render_demo.py hasil/pakrt.mp4
python3 studio62/cek.py hasil/pakrt.mp4 --lebar 720 --fps 30 --detik 15
```

Pemeriksa memakai Python 3.10+, FFmpeg dan FFprobe. Untuk render ulang gunakan sistem Linux dengan g++ C++17, FFmpeg dengan libass, libx264 dan AAC, font Open Sans ExtraBold dan penyimpanan lokal yang mendukung hard link. Font lain dapat mengubah ukuran teks. Render memakai CPU, tidak membutuhkan Blender untuk cerita demo. Jalur generik yang direkomendasikan memakai Blender dan mesin suara proyek. Tidak ada instalasi Python tambahan untuk demo.

```bash
python3 --version
g++ --version
ffprobe -version
ffmpeg -hide_banner -filters | grep -E ' ass |loudnorm|silencedetect'
ffmpeg -hide_banner -encoders | grep -E 'libx264| aac '
fc-match "Open Sans Extrabold"
```

Bila salah satu dependensi Linux belum terpasang, berikut contoh penyiapan di mesin pengembangan Ubuntu dengan repositori paket yang sesuai. Tinjau rencana paket sebelum menyetujui perubahan sistem. Jangan jalankan pada server produksi yang dikelola pihak lain tanpa otorisasi.

```bash
sudo apt-get update
sudo apt-get install python3 g++ ffmpeg fontconfig fonts-open-sans
```

## 2 · Pasang perintah di satu proyek OpenCode

Dari direktori ekstraksi yang sama, ganti contoh lokasi berikut dengan direktori proyek aplikasi Anda. Tidak perlu sudo untuk pemasang ini. Pemeriksaan awal tidak menulis berkas. Pemasang tidak mengubah file lama atau konfigurasi provider.

```bash
python3 pasang.py --cek /lokasi/proyek-studio
python3 pasang.py /lokasi/proyek-studio
```

Buka kembali OpenCode dari root proyek, gunakan DeepSeek yang sudah dikonfigurasi dan pilih agen dengan izin pengembangan. Ketik perintah berikut di kolom prompt OpenCode, satu per satu. Jika perintah belum muncul pada versi Anda, buka berkas Markdown di .opencode/commands dan tempel isi setelah frontmatter.

| Perintah | Kegunaan |
|---|---|
| `/demo62` | Mengompilasi animasi tetap, mengekspor MP4 dengan suara bawaan, menjalankan uji negatif dan QA. |
| `/studio62` | Mengarahkan agen untuk membaca master prompt, mengaudit dan memperbaiki aplikasi proyek, lalu menjalankan pengujian. Gunakan cabang pengembangan. |
| `/bakso62` | Menguji aplikasi asli dengan cerita bakso, tiga pemeran suara dan alur generik. Membutuhkan kode aplikasi, katalog dan TTS yang berfungsi. |
| `/cek62 studio62/out/pakrt.mp4` | Memeriksa keluaran yang sudah ada. Sesuaikan lokasi bila nama berubah. |

Perintah OpenCode mengirim instruksi kepada agen. Eksekusi mengikuti izin setempat dan biaya penyedia model. Jalur terminal pada langkah 1 cukup untuk menjalankan demo secara lokal tanpa akses model. Menambahkan folder ini tidak dengan sendirinya menambahkan fitur ke Laravel.

## 3 · Baca hasil dengan benar

`LOLOS_TEKNIS` menunjukkan profil angka yang diminta terpenuhi. `TINJAU` perlu pemeriksaan manual lebih lanjut. `GAGAL` mengembalikan kode proses 1. Pemeriksa untuk MP4 lokal pendek hingga 120 detik ini memeriksa trek video dan audio pertama. Pencocokan gambar kecil hanyalah indikator pengulangan, tidak menguji alur gerakan. Pemeriksaan hening tidak mengenali kata atau pemeran. Lihat studio62/hasil_qa.json untuk acuan bawaan. Tonton kembali judul, momen penekanan bel, serah terima mangkuk dan reaksi pada detik terakhir. Dengarkan semua dialog melalui speaker ponsel.

## 4 · Isi folder film

pakrt.cpp memuat geometri, animasi dan kamera terprogram. mulut.txt memuat amplitudo ucapan yang telah disesuaikan terhadap 450 frame. campuran.flac berisi audio final yang diedit. teks.ass memuat judul dan subtitle bergaya. ucapan.srt adalah subtitle terpisah, jadi matikan subtitle eksternal saat memutar versi bertulisan agar teks tidak ganda. Mengganti dialog memerlukan pembaruan audio, gerak mulut, subtitle dan timing.
