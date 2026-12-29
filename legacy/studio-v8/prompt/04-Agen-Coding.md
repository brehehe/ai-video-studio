# Pengembangan V8

```text
MODE = BANGUN
Baca dahulu aplikasi, AGENTS.md bila ada, README, kunci versi, migrasi,
rute, akses proyek, editor, pengolah cerita, suara, antrean dan uji.
Temukan StudioV7, StudioV7Command, RenderStudioV7 dan manifest jika ada.
Petakan revisi asli dari prompt sampai hasil. Periksa versi Blender, Python,
FFmpeg dan FFprobe, kapasitas CPU, RAM, ruang kosong dan TTS yang terpasang.
Jangan menginstal ulang komponen yang sudah sehat.

Tambahkan dukungan V8 bertahap di cabang atau revisi aman.
1. Pisahkan pembaca versi. Buat validator untuk ID, nomor frame, referensi
   aset, kemampuan, konflik kanal, kontak, sumber WAV dan anggaran render.
   Perlakukan prompt dan output model sebagai data. Jalankan hanya operasi
   yang terdaftar, dengan argumen tervalidasi dan jalur yang diizinkan.
2. Pertahankan antarmuka Laravel 11 dan Livewire 3 jika itulah versi aktif.
   Hubungkan Flutter lewat API aplikasi yang ada. Gunakan satu kontrak status
   dan hak akses per pemilik untuk web, API, render, unduh dan pembatalan.
   Jangan memberikan path lokal, kredensial atau prompt pribadi di log publik.
3. Tambahkan pilihan versi, tokoh lama/baru, pakaian, profil suara, lokasi,
   arahan per shot, preview, revisi dan peringatan yang menunjuk ID serta
   frame. Jangan mengubah tampilan atau default proyek lama tanpa kebutuhan.
4. Pertahankan Qwen/Ollama lokal bila tersedia. Sediakan input manual
   tervalidasi dan WAV lokal tanpa ketergantungan pada model bahasa.
   Jalankan satu tugas berat pada satu waktu. Gunakan worker terisolasi.
5. Simpan revisi immutable. Antrekan setelah transaksi tersimpan. Gunakan
   kunci deduplikasi per revisi, profil dan hash aset. Buat ID percobaan
   baru ketika mencoba lagi. Periksa job aktif sebelum mengulang.
6. Pertahankan queued, running, completed, failed dan fase lama yang relevan.
   Simpan alasan kegagalan dengan ID shot dan detail yang bisa diperbaiki.
   Jangan tandai selesai sampai file dan hasil tes bisa diperiksa.
7. Cache aset berdasarkan versi resep, seed dan dependensi. Jika suara
   berubah, hitung ulang waktu, mulut, subtitle dan shot terdampak.
   Jika warna sepatu berubah, render ulang hanya gambar yang memakainya.
8. Uji V6/V7, validasi negatif, dua belas orang, satu demo tanpa aktor,
   suara per tokoh, render lima detik, izin lintas proyek dan pemulihan.
   Serahkan daftar perubahan, cara menjalankan dan mematikan V8, hasil uji
   aktual, asumsi serta pekerjaan tersisa. Jangan menghapus hasil lama.
```
