# Instruksi untuk pengembang atau agen coding di repositori V6

Gunakan paket yang disertakan sebagai modul opsional untuk animasi 3D lokal. Targetnya VPS Ubuntu dengan 8 vCPU dan RAM 8 GB tanpa GPU. Jangan membeli layanan, memasukkan pembayaran, menghubungkan API cloud, mengunduh model berbayar atau memindahkan aset ke layanan luar.

## Pahami aplikasi dahulu

1. Baca pedoman repositori, README, composer.json, konfigurasi antrean, rute, pengelolaan pengguna, proyek, aset privat, riwayat revisi dan status job. Jangan cetak rahasia. Ikuti perubahan lokal yang belum di-commit.
2. Temukan pemanggilan asli Qwen, parser scene, karakter, keluaran Piper, pembentuk subtitle, renderer 2D dan komposer FFmpeg. Baca contoh Cerita.json dan Hasil-render.json yang sebenarnya jika tersedia. Telusuri satu proyek dari prompt sampai unduhan.
3. Baca README.md, panduan/CERITA.md, panduan/LARAVEL.md dan pengujian paket ini. Petakan nama kolom yang benar berdasarkan kode. Jangan menganggap kontrak V7 identik dengan kontrak V6.

## Kerjakan secara aditif

- Pertahankan pilihan awal V6. Tambahkan pilihan V7 CPU untuk revisi baru, dengan alur validasi, status, pratinjau dan laporan kegagalan yang sesuai proyek. Gunakan mekanisme izin yang sudah ada dan pastikan pemilik proyek berhak membaca hasil.
- Sediakan adapter dari data asli ke version 7. Pertahankan ID tokoh dan waktu dialog. Bulatkan batas kumulatif ke seperempat detik. Gunakan maksimal tiga tokoh aktif, 24 adegan dan 60 detik per klip. Tampilkan pembatasan untuk adegan yang belum didukung. Pertahankan opsi lama untuk 13 lokasi, kendaraan dan karakter yang belum tersedia di V7.
- Gunakan jalur aset tepercaya untuk WAV. Hindari jalur dari input klien. Dialog lama, subtitle asli dan informasi revisi harus dapat digunakan kembali. Buat UUID terpisah per hasil dan kaitkan ke revisi. Gunakan job asinkron, satu worker dengan empat thread dan direktori privat. Tahan publikasi aset hingga pemeriksaan video berhasil.
- Sesuaikan nama kelas dan integrasi bila ada benturan. Jangan menimpa file lama, menjalankan migrate:fresh, menghapus data, menonaktifkan autentikasi atau memodifikasi server produksi ketika menguji pengembangan.

## Buktikan hasil

Uji di aplikasi lokal atau staging. Jalankan tes V6, 16 tes CLI, render uji, contoh dua tokoh, suara yang salah panjang, proses gagal, hak akses lintas pengguna, retry tanpa duplikasi dan pemulihan revisi. Uji paling sedikit satu cerita asli V6. Pisahkan hasil yang sudah terbukti dari hal yang masih memerlukan pengujian. Laporkan pemetaan kolom, file yang berubah, perintah deploy, hasil pemeriksaan dan prosedur rollback yang sesuai aplikasi.
