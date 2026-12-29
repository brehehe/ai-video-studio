# Hasil pengujian dan batas rilis 7.0.0

## Lingkungan dan keluaran

Uji dilakukan di ruang kerja Debian 13 dengan Blender 4.3.2, FFmpeg 7.1.6 dan Cycles CPU tanpa GPU. Ini bukan pengukuran VPS pengguna. Denoising bawaan Blender dimatikan karena build uji tidak menyertakan OpenImageDenoise. FFmpeg menggunakan filter hqdn3d ringan.

| Pengujian | Hasil |
|---|---|
| Nia, 3 adegan, 1 tokoh, suara Indonesia | Lulus, 8 detik 720 × 1280, 96 frame unik, 192 frame video, 6 thread, 196,33 detik waktu proses |
| Dua tokoh dan dua adegan | Lulus, profil draft 4 detik, 32 frame unik, 96 frame video, 4 thread, 5,53 detik waktu proses |
| Tanpa caption dan WAV | Lulus, 1,25 detik, 30 frame keluaran, trek AAC senyap |
| WAV lebih panjang daripada klip | Ditolak sebelum Blender, status failed, tidak menerbitkan MP4 |
| Tes CLI otomatis | 16 lulus, termasuk format, ID, durasi, audio, Qwen dengan respons simulasi dan perlindungan output |
| Instalasi mandiri | Uji lokal dengan dependensi siap pakai, termasuk render uji dan validasi |
| Penghubung Laravel | Empat kelas PHP dimuat menggunakan PHP 8.3 WebAssembly dengan kelas pengganti. Uji pemasangan/rollback pada struktur direktori contoh, termasuk penolakan konflik dan berkas berubah |

Angka berasal dari satu kali pengukuran per pengaturan, bukan jaminan kecepatan. Untuk melihat data mentah hasil Nia, buka hasil-uji-nia.json. Perintah reproduksi dijalankan dari direktori utama paket.

```bash
bin/studio render contoh/nia.json --wav contoh/nia.wav --profile final --threads 6 --out hasil-baru
cat hasil-baru/status.json
ffprobe -v error -show_entries stream=codec_name,width,height,r_frame_rate,duration,nb_frames -of compact hasil-baru/video.mp4
```

## Batas pengujian

Instalasi APT bersih di Ubuntu 22.04 dan 24.04, proses worker systemd, database, Laravel 11 serta Blade Livewire aktif, model Ollama, Piper, dan CLI espeak-ng harus diuji pada sistem target. Demo menggunakan WAV yang dibuat melalui pustaka eSpeak NG dan disertakan agar tidak perlu memasang TTS untuk uji. Pengujian PHP terisolasi belum menjalankan aplikasi Laravel. Penghubung V6 tidak menebak pemetaan kolom aplikasi.

## Pemeriksaan sebelum diaktifkan

1. Pastikan hasil V6 lama masih dapat diputar.
2. Jalankan tes mandiri tanpa akses publik. Ukur pemakaian RAM, disk dan waktu sesuai profil pilihan.
3. Gunakan staging dengan versi aplikasi yang benar. Periksa diff, izin Gate, akses hasil dan satu job per worker.
4. Uji audio terlalu panjang, permintaan yang tidak berizin, cerita tak valid dan antrean gagal. Hasil sebelumnya harus tetap tersedia.
5. Coba rollback pada staging sebelum produksi. Hindari pemindahan atau penghapusan data V6.

## Dokumentasi resmi

- [Blender, render lewat terminal](https://docs.blender.org/manual/en/3.6/advanced/command_line/render.html)
- [Ubuntu Jammy, paket Blender](https://packages.ubuntu.com/jammy/blender)
- [Ubuntu Noble, paket Blender](https://packages.ubuntu.com/noble/blender)
- [FFmpeg, filter video dan audio](https://ffmpeg.org/ffmpeg-filters.html)
- [Laravel 11, antrean](https://laravel.com/docs/11.x/queues)
- [Laravel 11, Artisan](https://laravel.com/docs/11.x/artisan)
- [Livewire 3, properti Locked](https://livewire.laravel.com/docs/3.x/locked)
- [Livewire 3, unduhan](https://livewire.laravel.com/docs/3.x/downloads)
- [Symfony Process](https://symfony.com/doc/current/components/process.html)
- [Ollama, API generate](https://docs.ollama.com/api/generate)
- [Piper, CLI](https://github.com/OHF-Voice/piper1-gpl/blob/main/docs/CLI.md)
