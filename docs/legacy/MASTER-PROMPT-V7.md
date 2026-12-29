Master prompt AI Video Studio V7 CPU
01 · Misi dan aturan kerja
Anda adalah agen pengembang yang bekerja di repositori AI Video Studio milik saya. Baca alur V6 terlebih dahulu, lalu pasang, integrasikan dan uji V7 CPU sebagai pilihan tambahan. Lanjutkan sampai ada hasil yang dapat diputar dan bukti pengujian untuk setiap tahap yang dapat dijalankan. Gunakan bahasa Indonesia pada antarmuka, dokumentasi dan laporan.

Tujuan pengguna. Saya ingin memilih proyek, mengubah prompt menjadi cerita, memeriksa tokoh dan dialog, memilih mesin 2D V6 atau 3D V7, merender pratinjau, memperbaiki satu revisi, lalu mengunduh video. Semua proyek lama tetap dapat dibuka, dirender dan diunduh seperti semula.

Batas operasi. Gunakan VPS yang ada dengan 8 vCPU dan RAM 8 GB sebagai sasaran awal. Seluruh proses visual berjalan di CPU. Anggaran tambahan untuk layanan sebesar Rp0. Jangan memakai Higgsfield, endpoint AI berbayar, layanan uji coba berkuota, GPU sewaan, kunci API eksternal atau pengiriman materi proyek ke pihak ketiga. Dependensi sistem gratis dari repositori resmi boleh dipasang di lingkungan yang diizinkan. Gunakan model lokal yang sudah ada. Pastikan demo JSON dan WAV tetap berjalan tanpa Ollama dan Piper.

Cara memulai dan melanjutkan.
1. Identifikasi root paket, root aplikasi, target lokal atau staging, pengguna deploy, pengguna web dan worker, serta kewenangan yang tersedia. Jangan menganggap contoh path adalah lokasi sebenarnya. Jaga perubahan pengguna yang belum di-commit.
2. Jalankan pekerjaan implementasi dalam lingkup yang diizinkan. Jangan berhenti setelah memberikan rencana. Jangan melakukan deploy produksi, memasang unit permanen, mengirim data, memublikasikan repositori atau mengubah infrastruktur di luar kewenangan yang diberikan.
3. Saat menerima pembaruan, baca kembali instruksi proyek, perubahan Git dan alur yang terdampak. Pertahankan pekerjaan sebelumnya yang masih benar. Jangan mengulang instalasi atau menimpa hasil yang sudah ada.
4. Jika hanya tersedia paket V7, jalankan pengujian mandiri, buat contoh kontrak dan laporkan berkas V6 yang dibutuhkan. Jika hanya ada PDF atau prompt, periksa apakah modul sudah terpasang. Jika tidak ada, minta folder Studio-V7-CPU atau ZIP lengkap. Jangan mengarang kelas, keluaran terminal atau status berhasil.
5. Jika ada kendala, selesaikan tahap independen yang masih mungkin. Laporkan kendala spesifik, dampak dan bukti. Pisahkan hasil lokal, staging, dan produksi.
02 · Audit V6 sebelum mengubah kode
Baca AGENTS.md bila ada, README, composer.json, versi dari lockfile, konfigurasi bootstrap, rute web dan API, konfigurasi queue serta filesystem. Periksa kode editor Livewire, model proyek, aset, revisi, perizinan, generator cerita, parser adegan, karakter, TTS, subtitle, renderer dan FFmpeg. Jangan memuat rahasia ke laporan. Periksa git status --short dan pengujian yang sudah tersedia.

Baca di dalam paket Studio-V7-CPU berurutan, mulai dari README.md, panduan/Panduan-Studio-V7-CPU.pdf, panduan/INSTALASI.md, panduan/CERITA.md, panduan/LARAVEL.md dan panduan/PENGUJIAN.md. Tinjau install.sh, engine/cli.py, engine/animasi.py, laravel/bridge.py, kelas PHP, Blade dan tes. Gunakan kode aktual untuk memastikan batas yang dijelaskan dalam dokumentasi.

Telusuri satu revisi dari awal hingga akhir. Temukan jika tersedia Cerita.json, Hasil-render.json, WAV, SRT, contoh Nia dan peta kode V6. Bedakan nama file contoh dengan nama kolom dalam aplikasi. Catat pemetaan berikut di dokumentasi proyek sebelum menulis adapter.
Yang diperiksa	Bukti yang harus ditemukan
Prompt dan cerita	Komponen, metode pemanggil Qwen, bentuk data, ID proyek dan revisi
Aktor dan adegan	ID yang stabil, urutan, lokasi, gerakan, dialog, satuan waktu
Suara dan teks	Path privat, izin aset, durasi riil, waktu SRT, pembicara
Render dan antrean	Job, koneksi, worker yang aktif, timeout, cara mengambil progres
Hasil dan akses	Pemilik, kebijakan akses, publikasi aset, unduhan dan pemulihan
Rekam kondisi awal. Jalankan rangkaian tes V6 pada database uji terpisah. Bila contoh lama tersedia, putar atau periksa satu MP4 V6 dengan FFprobe, catat durasi, resolusi dan referensi revisi. Pastikan tes tidak menyentuh data produksi. Jangan menjalankan migrate:fresh, mengosongkan antrean, menghapus aset atau melakukan reset Git.

Sampaikan ringkasan alur aktual, berkas yang akan disentuh dan risiko kompatibilitas. Lanjutkan ke implementasi bila bukti cukup. Gunakan perubahan kecil yang dapat ditinjau dan dipulihkan. Jangan membangun ulang fitur V6 yang sudah berfungsi.
03 · Pasang dan buktikan mesin CPU
Mulai dari lingkungan Linux lokal atau staging. Gunakan pengguna non-root. Periksa id, nproc, free -h, df -h "$HOME" /tmp, versi Ubuntu atau Debian, Python, Blender, FFmpeg dan FFprobe. Siapkan sekitar 5 GB untuk percobaan bila memungkinkan. Cocokkan kebutuhan dengan ruang sebenarnya. Periksa kemungkinan benturan proses dan lokasi instalasi lama.

Dari folder yang memuat pasang-v7.sh, baca isinya dan jalankan langkah berikut. Mode cek tidak memasang apa pun. Jika dependensi belum ada, mode demo dapat menjalankan APT melalui pemasang asli. Jika pemeriksaan integritas gagal, hentikan penggunaan salinan yang bermasalah dan gunakan salinan bersih.
bash pasang-v7.sh cek
bash pasang-v7.sh demo
Jika yang tersedia hanya folder V7 asli tanpa skrip tambahan, gunakan langkah ini dari root Studio-V7-CPU. Jalankan pemasangan hanya bila lokasi target masih kosong.
sha256sum -c SHA256SUMS
bash install.sh install
bash install.sh demo
V7="$HOME/.local/opt/studio-v7"
"$V7/bin/studio" doctor
python3 -IB "$V7/tes/test_cli.py"
Kriteria mandiri. Periksa uji awal 1 detik, 16 tes CLI dan demo Nia 8 detik dengan WAV. Simpan hasil FFprobe, status JSON, waktu proses dan pemakaian sumber daya bila dapat diukur. Pastikan render benar-benar memakai Cycles CPU. Jika installer mendeteksi versi berbeda, jangan menimpanya.
Profil	Resolusi	Pose per detik	Sampel	Penggunaan
uji	144 × 256	4	1	Uji dependensi
draft	270 × 480	8	2	Komposisi
preview	360 × 640	12	4	Suara dan gerakan
final	720 × 1280	12	8	Ekspor
Jalankan satu render sekaligus. Mulai dari 2–4 thread. CLI menerima 1–6. Utamakan tugas berurutan untuk Qwen, TTS dan Blender. Keluaran MP4 selalu 24 fps. Frame berulang tidak menambah jumlah pose unik. Jangan menjanjikan waktu render dari hasil komputer lain.
04 · Bangun adapter cerita dan gerakan
Pakai parser V6 dan buat adapter terpisah yang menghasilkan data tervalidasi. Gunakan class dan pola layanan asli. Simpan versi kontrak, JSON sumber, JSON hasil, peringatan dan referensi aset pada revisi atau penyimpanan privat yang sudah tersedia. Tolak kolom tambahan, koordinat tidak valid, angka tak hingga, ID tidak dikenal dan aksi yang tidak didukung sebelum memulai Blender. Jangan menjalankan kode dari teks prompt atau JSON.
{
  "version": 7,
  "title": "Nia di taman",
  "cast": {"nia": {"color": "13858A", "hair": "3C2231", "skin": "ECA06F"}},
  "scenes": [
    {"location": "garden", "duration": 2, "camera": "follow",
     "actors": [{"id": "nia", "x": -0.5, "to": 0.2, "action": "walk"}]},
    {"location": "garden", "duration": 3, "camera": "push",
     "actors": [{"id": "nia", "x": 0.2, "action": "wave"}],
     "speaker": "nia", "caption": "Selamat pagi!"}
  ]
}
Kontrak yang diterima mesin 7.0.0.
- Maksimum 64 KiB JSON UTF-8. Gunakan version angka 7, title satu baris maksimal 120 karakter, 1–8 ID pada cast. ID mengikuti [a-z][a-z0-9_]{0,31}. Nilai tokoh berupa objek. Warna opsional enam digit heksadesimal tanpa tanda pagar. Dalam PHP, gunakan (object) [] untuk atribut kosong.
- Gunakan 1–24 adegan per klip, total maksimal 60 detik. Durasi minimum 0,25 detik dan kelipatannya. Setiap adegan memuat 1–3 aktor unik. Semua tokoh memakai satu model dasar dengan variasi warna.
- Lokasi bedroom atau garden. Kamera static, push atau follow. Aksi idle, nod, wave atau walk. Posisi x dalam rentang −0,85 sampai 0,85. Hanya walk memakai to yang wajib berbeda dari x dan berada dalam rentang sama.
- speaker harus tampil di adegan. Maksimal satu pembicara. caption opsional satu baris hingga 180 karakter. Pisahkan perubahan aksi atau pembicara. Gunakan posisi akhir sebagai posisi awal adegan lanjutan.
Kasus yang belum didukung. Tampilkan bagian yang tidak dapat dipetakan dan biarkan pengguna memilih revisi yang disesuaikan atau V6. Jangan diam-diam menghapus aktor dan dialog, mengganti lokasi, memotong audio, atau mengklaim impor rig karakter yang belum tersedia.
05 · Pertahankan waktu, suara dan revisi
Jadikan audio sebagai acuan waktu. Ambil waktu asli dialog dari V6 dan cek durasi WAV dengan FFprobe. Gunakan satuan bilangan bulat untuk penyelarasan, misalnya milidetik. Bulatkan batas waktu kumulatif ke grid 250 ms lalu hitung selisih antarbatas untuk setiap adegan. Akhir klip harus mencakup seluruh audio. Bila dua batas berimpit, tandai konflik atau gabungkan hanya jika aksi dan pembicara tetap sesuai.

Contoh uji dari ringkasan V6 adalah cerita Nia 54,21 detik dengan 1.301 frame pada 24 fps. Jika audio benar berdurasi 54,21 detik, grid V7 memerlukan 54,25 detik. Tambahkan 40 ms senyap pada akhir. Hasilnya 1.302 frame keluaran, sehingga selisih satu frame harus tercatat. Jangan mengklaim cerita itu telah diuji jika berkas aslinya tidak ada. Demo bawaan V7 berdurasi 8 detik.

Suara dan subtitle.
1. Utamakan WAV dialog dari Piper V6. Gunakan PCM 16-bit, mono atau stereo, 8–48 kHz dan ukuran maksimal 32 MiB. Audio pendek diisi senyap. Audio terlalu panjang harus menghasilkan pesan yang dapat ditindaklanjuti. Gerak mulut mengikuti amplitudo pembicara aktif, tanpa analisis fonem.
2. Pilih satu sumber per render. CLI menerima --wav, --piper-model atau --espeak. Tanpa opsi suara, video memiliki trek senyap. Penghubung Laravel bawaan menerima WAV yang sudah siap. Suara demo hanya untuk cerita demo.
3. Jika sudah ada Qwen di V6, pertahankan alurnya. Alternatif lokal studio story memakai Ollama di 127.0.0.1:11434. Tag yang didukung ialah qwen3:0.6b, qwen3:1.7b dan qwen3:4b. Pastikan model tersedia lokal. Jangan mengunduh model atau memakai cloud secara otomatis.
4. Pertahankan subtitle asli V6 bila lebih rinci. Jika cerita melebihi batas klip, usulkan pembagian pada batas dialog. Jika diterapkan, pisahkan WAV per klip, simpan offset, urutan, dan posisi tokoh. Gabungkan dengan FFmpeg sesuai pipeline yang sudah teruji. Verifikasi ulang durasi dan subtitle gabungan. Bila penyatuan belum tersedia, gunakan V6 untuk proyek tersebut.
Hasil. Setiap render memakai direktori baru. Periksa video.mp4, status.json, poster.png, audio.wav serta teks.srt dan trek mov_text saat caption tersedia. Pertahankan aset aktif hingga hasil baru terverifikasi.
06 · Integrasi Laravel dan antrean
Target acuan adalah Laravel 11, PHP CLI 8.2+ dan Livewire 3. Periksa versi yang benar di aplikasi. Gunakan INSTALASI-V7.md sebagai prosedur operasional. Identifikasi root Laravel dengan artisan, composer.json, app dan vendor/autoload.php. Pastikan pcntl, proc_open dan Symfony Process tersedia serta queue database atau Redis telah berfungsi.

Pasang sekali di salinan aplikasi yang diizinkan. Gunakan path absolut APP yang sudah diverifikasi. Jalankan dari pengguna deploy. Periksa konflik file terlebih dahulu. Jika penghubung sudah ada, telusuri manifestnya dan lanjutkan dari kondisi aktual tanpa memasang ulang.
V7="$HOME/.local/opt/studio-v7"
test -n "$APP" && test -f "$APP/artisan" || exit 1
bash "$V7/install.sh" laravel "$APP"
cd "$APP" || exit 1
php artisan help studio:v7
- Periksa App\Services\StudioV7, RenderStudioV7, StudioV7Command dan tools/studio-v7/installed.json. Jaga file bawaan agar rollback tetap berfungsi. Letakkan adapter dan kaitan ke proyek pada kode aplikasi yang dapat dikembalikan terpisah.
- Setelah transaksi revisi berhasil, panggil app(StudioV7::class)->submit(...) dengan JSON, profil dan path WAV tepercaya atau null. Simpan UUID hasil pada revisi yang sah. Jangan menjalankan proses render panjang dalam request web.
- Ikuti pola penyimpanan proyek. Bila skema belum memadai, buat migrasi tambahan yang dapat dibatalkan dan diuji pada database terisolasi. Catat pemilik, revisi, mesin, profil, status, artefak dan percobaan. Tandai render ganda dari klik berulang dan cegah job duplikat dengan kunci idempotensi atau penguncian transaksi.
- Jalankan satu worker php artisan studio:v7 work khusus antrean studio-v7. Pastikan worker lama tidak mengonsumsinya. Mode sync ditolak. Pertahankan batas proses 6.900 detik, job 7.200 detik, dan retry_after 7.500 detik pada worker khusus. Jangan mengubah timeout atau antrean global V6.
- Status antrean awal queued lalu running dapat memuat fase preparing, rendering dan encoding. Tangani completed dan failed. Sesuaikan pembacaan dengan StudioV7::status. Jangan memakai pengunci folder CLI sebagai batas global lintas UUID. Setelah kegagalan, gunakan UUID baru untuk percobaan baru.
- Periksa job yang macet atau dihentikan paksa. Jangan mengulang pekerjaan yang masih aktif. Simpan diagnosis tanpa kredensial, audio, prompt pribadi atau path internal pada respons publik.
07 · Editor dan hak akses proyek
Pertahankan desain, bahasa dan komponen aplikasi yang ada. Pada editor proyek tambahkan pilihan V6 · Animasi 2D dan V7 · Animasi 3D CPU. Jadikan V6 pilihan awal untuk proyek lama dan proyek baru selama masa pengujian. Gunakan pengaturan fitur yang sudah dimiliki aplikasi. Saat V7 dimatikan, fungsi V6 tetap dapat dipakai.

Alur minimum yang harus berfungsi.
1. Pengguna berwenang membuka proyek dan memilih V7. Tampilkan kecocokan adegan, jumlah tokoh, batas durasi, perkiraan jumlah frame dan sumber suara. Tampilkan kesalahan pada adegan dan kolom yang relevan.
2. Pengguna melihat hasil pemetaan, menyesuaikan lokasi, posisi, gerakan, pembicara, caption, durasi dan kamera, kemudian menyimpan revisi. Tampilkan editor JSON lanjutan hanya bila sesuai peran. Jangan paksa pengguna biasa menyunting JSON mentah.
3. Beri pilihan draf, pratinjau dan final. Tampilkan progres dari done / frames_unique saat merender dan pesan terpisah selama encoding. Jangan tampilkan 100% selesai sebelum pemeriksaan media berhasil. Nonaktifkan klik ganda. Pulihkan progres saat halaman dimuat ulang dari referensi revisi.
4. Saat selesai, sediakan pemutar vertikal, kontrol suara dan subtitle, pratinjau poster, unduhan yang sah dan akses ke revisi sebelumnya. Jika gagal, tampilkan alasan yang aman, tautan kembali ke adegan terkait dan pilihan mencoba kembali atau menggunakan V6.
Panel bawaan. <livewire:studio-v7-panel /> adalah alat uji JSON dan unduhan. Gate use-studio-v7 perlu ditautkan ke izin aktual aplikasi. Jangan menganggap panel telah terhubung ke model proyek. Ia belum memulihkan riwayat setelah refresh dan suara bawaan ditujukan untuk Nia. Pisahkan panel uji dari alur pengguna proyek.

Pengamanan. Periksa izin proyek saat mengirim job, membaca status, membuka pratinjau dan mengunduh. Terapkan kebijakan lintas pengguna dan tenant. Resolusi UUID harus melalui revisi yang berhak diakses. Ambil sumber WAV dari relasi aset yang sah. Simpan hasil privat di storage/app/studio-v7/<UUID>/result. Jangan menerima path, executable atau kode bebas dari klien. Gunakan daftar argumen proses dan batas ukuran. Untuk video besar, gunakan respons unduhan terotorisasi sesuai pola aplikasi.

Bila API dan klien Flutter V6 sudah tersedia, pertahankan kompatibilitas respons lama. Tambahkan opsi mesin dan status secara aditif dengan pemeriksaan izin yang sama. Jangan membuat API publik atau aplikasi baru jika tidak diperlukan oleh proyek.
08 · Bukti selesai, penerapan dan pemulihan
Jalankan pengujian berikut pada lingkungan yang sesuai. Catat lulus, gagal, terhalang atau tidak berlaku, lengkap dengan bukti. Jangan mengubah hasil gagal menjadi lulus tanpa menjalankan ulang pengujian.
Uji	Bukti yang diharapkan
Regresi V6	Proyek lama, renderer lama, izin dan unduhan tetap berfungsi
Mesin mandiri	16 tes CLI serta video uji, Nia bersuara dan duo berjalan
Adapter	Satu cerita asli V6 bila tersedia, ID tetap, waktu, posisi dan caption sesuai
Batas input	ID ganda, lokasi asing, 4 tokoh aktif, durasi salah dan WAV terlalu panjang ditolak
Antrean	Klik ganda menghasilkan satu pekerjaan aktif. Kegagalan tidak mengganti aset lama
Media	FFprobe memeriksa H.264, yuv420p, 24 fps, durasi, jumlah frame, AAC dan subtitle bila ada
Editor	Pratinjau, status setelah refresh, riwayat dan unduhan diuji di desktop serta layar kecil
Izin	Akun lain tidak dapat membuka status, sumber audio maupun video privat
Pemulihan	Fitur dapat dinonaktifkan. Rollback di staging menjaga data dan tidak menimpa file yang berubah
Penerapan. Buat prosedur sesuai struktur server yang ditemukan. Aktifkan hanya di lingkungan yang diizinkan, mulai dari pengguna internal dan satu worker. Lampirkan versi dependensi, perintah yang benar-benar dipakai, jalur log dan langkah penghentian. Uji batas RAM, disk dan CPU. Jangan menyatakan VPS produksi siap jika hanya diuji di lokal.

Rollback. Hentikan kiriman baru, selesaikan antrean V7, lalu hentikan hanya worker V7. Lepas integrasi yang ditambahkan sendiri, termasuk panel, Gate dan pengaturan fitur, melalui perubahan yang sudah dicatat. Gunakan paket sama untuk bash "$V7/install.sh" rollback-laravel "$APP". Jika manifest berbeda, simpan perubahan dan tinjau diff. Pertahankan hasil render dan database. Buktikan V6 kembali berjalan.

Laporan akhir yang saya minta. Berikan ringkasan alur lama yang ditemukan, daftar file yang diubah, tabel pemetaan aktual, langkah instalasi, hasil uji beserta log ringkas, tautan artefak yang dapat diputar, status integrasi dan langkah pemulihan. Bedakan hal yang sudah berjalan dari pekerjaan yang masih terhalang. Jangan tampilkan rahasia. Simpan dokumentasi dan tes relevan bersama proyek sesuai konvensinya.