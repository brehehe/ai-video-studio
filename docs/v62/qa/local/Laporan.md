# Pengujian Studio lokal untuk video pendek

27 Desember 2026, WIB

## Lingkup dan hasil

Dua cerita keluarga masing-masing berdurasi 30 detik. Keduanya dapat diunduh sebagai MP4 vertikal H.264 720 × 1280, 30 fps asli dengan audio AAC stereo 48 kHz. SRT tersedia terpisah. Angka LUFS dan true peak pada tabel berasal dari pemeriksa terpisah `studio62/cek.py` sesudah kompresi.

| Uji | Detik | Frame | Frame identik berurutan | LUFS | dBTP | Waktu uji | Status |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| KOK MASIH BERBUNYI? | 30 | 900 | 0 | -16.51 | -3.72 | 05:20.685 | LOLOS_TEKNIS |
| POHON DUIT AYAH | 30 | 900 | 0 | -16.79 | -3.95 | 04:29.122 | LOLOS_TEKNIS |
| KUAHNYA MANA?! | 15 | 450 | 0 | -16.85 | -3.97 | 02:23.023 | LOLOS_TEKNIS |
| SEPATUNYA MANA?! | 15 | 450 | 0 | -16.12 | -5.66 | 02:27.721 | LOLOS_TEKNIS |
| BAYANGAN BERPINDAH? | 20 | 600 | 0 | -16.95 | -3.81 | 02:44.278 | LOLOS_TEKNIS |
| Raka dan Sari Berebut Buku | 30 | 900 | 0 | -16.15 | -3.69 | 07:20.997 | LOLOS_TEKNIS |

Setiap baris berasal dari POST terautentikasi pada rute aplikasi di salinan uji privat. Aplikasi menggunakan SQLite dalam memori dan antrean sinkron untuk mengisolasi data uji. Model, suara, pembangunan adegan dan pengodean benar-benar dijalankan di VPS. Pengujian mencakup pengambilan ekspor dengan sesi pemilik. Waktu tiap uji mencakup permintaan dan verifikasi. Kinerja antrean dapat berubah mengikuti beban server. Setiap subdirektori memuat rencana, daftar panggilan dan pengulangan Qwen, manifest, laporan render, laporan audio, hasil pemeriksa dan subtitle.

## Perubahan dan pemeriksaan

- Planner lokal memakai Qwen3 1.7B pada CPU dan membatasi URL serta model melalui daftar izin. Proyek menyimpan seed dan keputusan per shot. Studio tidak beralih ke video contoh saat model gagal. Dua ide pendek yang disediakan pengguna memilih variasi dialog dalam koreografi khusus. Tiga regresi memiliki gerak dan waktu yang telah ditentukan. Cerita bebas memakai naskah dari model beserta batasan aset.
- Rig Ibu, Ayah, dapur, kebun, wajan, sutil, beras, pot, uang, dan tanaman ditambahkan. Perender animasi CPU C++ mengolah pose dari Blender. Sampul tambahan memakai Cycles CPU pada jalur baru. Kedua contoh awal dirender sebelum fitur sampul tambahan selesai. Animasi mata dan lintasan uang kemudian diperbaiki untuk pembuatan baru.
- Sebelumnya perenderan ulang dapat memulai naskah baru dan mengabaikan revisi. Rencana terkunci sekarang dimuat ulang. Cache suara dan frame dipisahkan per proyek. Pengujian mencakup hak akses, revisi, batal dan lanjut, idempotensi, WAV hilang, senyap dan terlalu panjang, model tidak tersedia, serta kegagalan JSON.
- Pengujian browser Chromium pada 390 dan 1280 piksel meliputi masuk, menampilkan contoh, unduhan penuh, permintaan byte parsial, isi ide, pembacaan durasi 45 detik dari prompt, perubahan ke 60 detik dan penerimaan proyek oleh antrean uji. Layout riwayat diperbaiki sesudah uji menemukan halaman bergeser ke samping. Uji unit memeriksa alokasi waktu keluarga 30, 45, 60 detik.
- Saat cerita bebas diuji, model mengusulkan properti tambahan yang tidak diminta. Pemeriksa sekarang membandingkan dengan katalog dan prompt. Nama pembicara pada awal dialog dibersihkan, dua alternatif diperiksa, dan kalimat kejutan yang singkat dapat dikunci. Periksa storyboard untuk menghindari alur yang berulang atau melenceng.
- Pengujian Redis terpisah membuktikan hanya satu pekerjaan yang memegang lock, penyegaran oleh pemilik berhasil dan pelepasan oleh pekerjaan lain tidak mengambil alih lock. Batas pengiriman ulang Redis sebelumnya 90 detik. Nilai bawaan baru 7800 detik.
- Versi uji buku lulus teknis, tetapi model menulis beberapa arahan gerak dan kalimat terpotong sebagai dialog. Filter kutipan, pengenalan arahan dan peringatan tinjauan kemudian ditambah. Perubahan ini dicakup tes unit. Video buku versi awal bukan contoh siap unggah.
- Uji langsung ke port lokal yang tidak melayani Ollama menghasilkan planner_unavailable. Tag yang belum diinstal menghasilkan model_missing.
- Paket uji ringan memuat 50 tes Python dan 16 tes PHP dengan 139 asersi. Uji render berat dipanggil terpisah. Vite berhasil dibangun dan halaman utama diperiksa di browser.

## Aktivasi dan lampiran

Aplikasi aktif di port 8000 sejak 27 Desember 2026 pukul 09.53 WIB. Worker Supervisor ai-video-studio-hd30 kembali berjalan. Pemeriksaan kesiapan oleh www-data berhasil. Enam proyek lama tetap siap. Pengujian HTTP melalui alamat lokal dan IP publik memeriksa konten JS dan CSS, pengalihan tamu ke halaman masuk dan penolakan akses JSON tanpa sesi. Pengujian render penuh memakai salinan aplikasi privat. Tidak ada proyek baru yang ditambahkan ke riwayat produksi oleh pengujian.

Lampiran Ayah-Menanam-Uang.mp4 yang terpisah milik pengguna berdurasi 15 detik dan lulus pemeriksaan 450 frame. Alurnya memakai bunga matahari dan semut. Versi Studio 30 detik menceritakan Ayah dan Sari dengan tunas cabai. Berkas rujukan dipertahankan.

Konfigurasi Kaggle yang berubah di server selama pengujian tetap dipertahankan. Jalur pembuatan baru V6.2 mengabaikan offload Kaggle. Audit Composer atas lock produksi melaporkan dua peringatan pada nesbot/carbon. Dependensi produksi tidak diubah.

## Batas pengujian

Hasil teknis menunjukkan berkas dapat diproses, dengan audio dan video yang sesuai. Belum ada penilaian dengar oleh manusia. Wajah, kontak objek, irama komedi, kejelasan setiap kata dan pemenggalan subtitle perlu ditinjau sebelum unggah. Sinkronisasi mulut menggunakan amplitudo. Rancangan visual dibatasi katalog karakter dan set. Antarmuka menyediakan unduhan untuk unggahan manual. Tidak ada unggahan ke media sosial atau pengubahan DNS dan TLS. Tidak dilakukan simulasi seluruh gangguan jaringan, pemutusan paksa di setiap frame atau pengujian unggahan platform.
