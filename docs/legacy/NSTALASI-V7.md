Instalasi Studio V7 CPU
01 · Mulai dari paket lengkap
Untuk menonton hasil tanpa memasang apa pun, buka contoh-hasil/Nia-V7.mp4 di dalam paket. Untuk merender ulang, gunakan perintah berikut di VPS. Jika Anda memakai agen coding, beri agen akses ke folder hasil ekstraksi dan repositori V6 di lingkungan yang memang boleh diubah.

Kirim instruksi awal ini ke agen.
Baca MASTER-PROMPT-V7.md dan INSTALASI-V7.md sampai selesai. Periksa repositori V6 beserta instruksinya dan catat alur yang benar. Gunakan paket Studio-V7-CPU yang disertakan. Kerjakan instalasi lokal, adapter, integrasi staging, tes dan dokumentasi sesuai akses yang tersedia. Pertahankan V6 sebagai pilihan awal. Anggaran layanan tambahan Rp0, tanpa GPU dan tanpa layanan AI eksternal. Tunjukkan bukti hasil dan laporkan hal yang belum teruji. Jangan deploy ke produksi.

Jalur cepat di VPS. Unggah Studio-V7-Master.zip ke direktori privat baru di luar folder web publik. Gunakan akun deploy biasa, bukan root. Jika unzip belum tersedia, jalankan sudo apt-get update dan sudo apt-get install -y unzip terlebih dahulu. Mulai dari direktori yang memuat ZIP.
unzip Studio-V7-Master.zip
cd Studio-V7-Master
bash pasang-v7.sh demo
Mode	Tindakan
bash pasang-v7.sh cek	Memeriksa checksum, RAM, disk, aplikasi dan codec tanpa menginstal
bash pasang-v7.sh install	Memasang mesin mandiri, membuat video uji pada instalasi baru dan menjalankan tes
bash pasang-v7.sh demo	Menjalankan mode install, merender Nia dan memverifikasi hasil dengan FFprobe
Tanda berhasil. Terminal menampilkan 16 tes lulus, pesan “Demo CPU terverifikasi” dan jalur MP4. Mode demo menggunakan pratinjau 360 × 640, 8 detik, 24 fps dan 4 thread. Jika Anda sudah memasang rilis identik, skrip menguji ulang tanpa menimpa mesin. Folder yang berbeda isinya ditolak.

Batas pemasangan. Pemasang mandiri tidak memasang Laravel, worker permanen, model Qwen, Piper, Nginx atau database. Modul memerlukan CPU, ruang disk dan VPS yang sudah dimiliki. Internet hanya diperlukan bila dependensi sistem belum siap. APT dapat meminta sudo. Tidak ada biaya API, langganan, GPU sewaan atau kredit video.
02 · Lingkungan Ubuntu dan render final
Sasaran awal Ubuntu Server 22.04 atau 24.04, 8 vCPU dan RAM 8 GB. Mulai dari satu render dengan 2–4 thread dan ruang kosong sekitar 5 GB. Jalankan nproc, free -h dan df -h "$HOME" /tmp. Pastikan server tidak sedang kehabisan memori. Dokumen ini mengasumsikan direktori HOME akun deploy dapat mengeksekusi berkas.

Pemasangan dependensi manual. Lewati bila mode demo sudah berhasil. Jika komponen belum ada atau akun deploy tidak dapat memakai sudo, administrator dapat menjalankan perintah berikut.
sudo apt-get update
sudo apt-get install -y --no-install-recommends python3 blender ffmpeg unzip
Periksa apt-cache policy blender jika Blender tidak ditemukan. Di Ubuntu, gunakan komponen resmi universe bila diperlukan. Lihat Studio-V7-CPU/panduan/INSTALASI.md. Dibutuhkan Python 3.10+, Blender dengan Cycles CPU, FFmpeg dan FFprobe. Uji render satu detik membuktikan kemampuan render. Pengecekan versi saja belum cukup.

Berkas hasil. Direktori mesin berada di $HOME/.local/opt/studio-v7. Video uji berada di uji-pertama/video.mp4 pada instalasi baru. Demo menulis folder unik di $HOME/studio-v7-hasil. Lihat status.json untuk fase, waktu dan jumlah frame. Unduh melalui SFTP atau jalur privat yang sudah dimiliki.

Ekspor final setelah pratinjau sesuai. Jalankan sebagai akun yang memasang mesin. Jangan gunakan nama keluaran yang sudah ada.
V7="$HOME/.local/opt/studio-v7"
OUT="$HOME/studio-v7-hasil/nia-final-$(date +%s)"
"$V7/bin/studio" render "$V7/contoh/nia.json" \
  --wav "$V7/contoh/nia.wav" --profile final --threads 4 --out "$OUT"
cat "$OUT/status.json"
ffprobe -v error \
  -show_entries stream=codec_name,width,height,nb_frames,duration \
  -of compact "$OUT/video.mp4"
Untuk Nia, cari status completed, video H.264 720 × 1280, 192 frame, trek AAC dan mov_text. Durasi 8 detik pada 24 fps berasal dari 96 pose 3D unik. Folder juga memuat poster PNG, WAV dan SRT. Jika subtitle tidak terlihat, aktifkan trek Indonesia di pemutar.
03 · Cerita sendiri, dialog dan model lokal
Tanpa model tambahan. Salin contoh ke direktori kerja privat baru. Ubah salinan dengan editor teks Anda, misalnya cukup mengganti caption atau warna lebih dulu. Jangan menyunting isi paket asli agar checksum dan rollback tetap valid.
V7="$HOME/.local/opt/studio-v7"
KERJA="$(mktemp -d "$HOME/cerita-v7-XXXXXXXX")"
cp "$V7/contoh/duo.json" "$KERJA/cerita.json"
"$V7/bin/studio" validate "$KERJA/cerita.json"
"$V7/bin/studio" render "$KERJA/cerita.json" \
  --profile draft --threads 2 --out "$KERJA/draf"
Draf duo memiliki trek audio senyap. Dialog yang ditulis sebagai caption tidak otomatis menghasilkan suara. Gunakan speaker untuk menandai pembicara per adegan. Satu sumber audio dipilih per render.
Pilihan	Persyaratan
--wav	WAV dari V6, PCM 16-bit, 8–48 kHz, mono atau stereo, maksimal 32 MiB. Durasi tidak melebihi klip
--piper-model	Perintah piper tersedia di PATH dan model lokal .onnx dengan .onnx.json pendamping
--espeak	Paket Ubuntu espeak-ng opsional dengan suara Indonesia
Tanpa opsi	Trek senyap. Tetap dapat membuat subtitle dari caption
Contoh suara Indonesia opsional. Gunakan setelah paket espeak-ng tersedia. Bila diperlukan, administrator dapat memasangnya lewat sudo apt-get install -y espeak-ng. Tambah durasi adegan bila teks terlalu panjang.
"$V7/bin/studio" render "$KERJA/cerita.json" --profile draft \
  --espeak --out "$KERJA/draf-suara"
Qwen 3 opsional. Jika ollama list menampilkan qwen3:1.7b lokal, jalankan langkah ini. Periksa hasil sebelum merender. Jika model belum ada, pertahankan generator V6 atau gunakan JSON contoh. Pemasang tidak mengunduh model.
"$V7/bin/studio" story --model qwen3:1.7b --out "$KERJA/pagi.json" \
  "Nia menyapa di kamar, lalu berjalan di taman dan mengangguk."
"$V7/bin/studio" validate "$KERJA/pagi.json"
04 · Tambahkan ke Laravel 11 di staging
Lanjutkan setelah uji mandiri berhasil. Gunakan salinan aplikasi dan akun deploy yang berwenang. APP dan RUN_AS di bawah adalah contoh, ganti dengan root fisik aplikasi dan akun yang benar. Gunakan shell Bash yang sama untuk perintah lanjutan. Pastikan konfigurasi staging tidak memakai database atau antrean produksi.
V7="$HOME/.local/opt/studio-v7"
APP=/var/www/studio-staging
RUN_AS=www-data
cd "$APP" || exit 1
test -f artisan && test -f vendor/autoload.php || exit 1
git status --short
php -v
php artisan --version
php -r 'var_dump(extension_loaded("pcntl"),function_exists("proc_open"));'
composer show symfony/process
composer show livewire/livewire
Periksa PHP CLI 8.2+, kedua nilai true, Laravel 11, Symfony Process serta Livewire 3 jika panel dipakai. Gunakan database queue atau Redis V6 yang sudah berfungsi. Jangan mengubah .env produksi. Jika mode saat ini sync, lanjutkan uji mandiri sampai koneksi asinkron siap.

Pasang penghubung satu kali. Simpan perubahan pengguna terlebih dahulu. Jika tools/studio-v7/installed.json sudah ada, periksa integrasi yang terpasang dan lewati pemasangan ulang.
bash "$V7/install.sh" laravel "$APP"
php artisan help studio:v7
git status --short
Penghubung menambah berkas layanan, job, Artisan, panel dan mesin lokal. Pemasang menolak nama yang berbenturan. Bila classmap aplikasi bersifat otoritatif, ikuti proses regenerasi autoload proyek. Jangan menimpa file V6 yang telah ada.

Penyimpanan privat. Contoh berikut mengasumsikan web dan worker menggunakan akun yang sama. Jalankan pembuatan direktori hanya bila belum ada. Bila akun berbeda, gunakan grup layanan yang sah sesuai konfigurasi server. Periksa izin setiap direktori induk.
STORE="$APP/storage/app/studio-v7"
if [ ! -e "$STORE" ]; then
  sudo install -d -m 0750 -o "$RUN_AS" -g "$(id -gn "$RUN_AS")" "$STORE"
fi
sudo -u "$RUN_AS" test -w "$STORE"
sudo -u "$RUN_AS" tools/studio-v7/bin/studio doctor
05 · Antrean, panel dan worker permanen
Uji satu pekerjaan. Pastikan antrean khusus staging kosong dan tidak sedang dikonsumsi worker lain. Jalankan dalam shell yang sama. Catat UUID dari demo dan masukkan saat diminta.
cd "$APP" || exit 1
sudo -u "$RUN_AS" php artisan studio:v7 demo --profile=draft
sudo -u "$RUN_AS" php artisan studio:v7 work --once
read -r -p "Masukkan UUID dari perintah demo " JOB
sudo -u "$RUN_AS" php artisan studio:v7 status "$JOB"
Jika sudah ada worker V7 aktif, lewati work --once. Perintah itu memproses job tertua. Periksa status completed dan lokasi storage/app/studio-v7/<UUID>/result/video.mp4. Untuk menguji cerita sendiri, gunakan php artisan studio:v7 submit /path/cerita.json --profile=draft dan opsi --wav=/path/privat/narasi.wav jika WAV sudah tersimpan di bawah storage/app dan diizinkan bagi proyek terkait.

Panel Livewire 3. Kaitkan Gate use-studio-v7 ke policy atau izin yang sudah berlaku. Di halaman internal berizin yang sudah memuat Livewire 3, tampilkan panel uji berikut. Nonaktifkan suara demo jika mengganti cerita. Integrasi penuh dengan riwayat dan hak pemilik proyek mengikuti master prompt.
@can('use-studio-v7')
    <livewire:studio-v7-panel />
@endcan
Worker permanen opsional. Gunakan hanya jika disetujui untuk server target. Bila proses sudah dikelola Supervisor atau ada unit dengan nama sama, jangan membuat worker kedua. Salin $V7/laravel/studio-v7.service.example ke $HOME/studio-v7.service. Sesuaikan User, Group, WorkingDirectory, jalur PHP CLI dan artisan di ExecStart. Template awal menggunakan 4 CPU dan batas maksimum RAM 4,5 GB untuk grup proses. Nilai ini perlu ditinjau terhadap beban server.
sudo systemd-analyze verify "$HOME/studio-v7.service"
sudo systemctl cat studio-v7.service
Jika unit belum ada, perintah terakhir akan melaporkan unit tidak ditemukan. Hanya dalam kondisi tersebut dan setelah template diverifikasi, pasang dengan sudo install -m 0644 "$HOME/studio-v7.service" /etc/systemd/system/studio-v7.service. Jalankan sudo systemctl daemon-reload dan sudo systemctl enable --now studio-v7.service. Periksa sudo systemctl status studio-v7.service --no-pager.
06 · Diagnosis, pengujian dan rollback
Periksa status.json untuk render mandiri. Pada Laravel gunakan php artisan studio:v7 status UUID, log aplikasi, serta sudo journalctl -u studio-v7.service -n 60 --no-pager bila unit tersebut dipasang. Hindari menyalin log yang memuat data pribadi atau kredensial.
Gejala	Tindakan pertama
Checksum berbeda	Pakai ekstraksi bersih. Jika target lama berubah, simpan modifikasi itu dulu
Blender atau codec tidak tersedia	Jalankan mode cek. Periksa paket APT resmi, Cycles CPU, libx264, AAC dan mov_text
Akses ditolak	Cek pemilik, akun proses dan izin induk dengan namei -l. Jangan mengubah izin seluruh aplikasi
Status queued lama	Pastikan worker studio:v7 mengakses backend queue yang sama dan akun worker bisa membaca CLI
Render dihentikan	Cek RAM dan disk. Turunkan ke draft dan dua thread. Hentikan render bersamaan
Audio terlalu panjang	Tambah durasi dalam kelipatan 0,25 detik atau sesuaikan dialog. Pakai folder hasil baru
Panel tidak terlihat	Periksa Livewire, Gate, otorisasi proyek dan penempatan komponen
Job gagal	Perbaiki penyebab terlebih dahulu. Kirim sebagai percobaan baru dengan UUID baru
Rollback penghubung. Nonaktifkan pengiriman V7. Tunggu pekerjaan yang sedang berjalan selesai. Hentikan hanya unit V7 yang memang Anda pasang dengan sudo systemctl disable --now studio-v7.service. Jika unit tersebut perlu dilepas, arsipkan file unit buatan Anda dan jalankan sudo systemctl daemon-reload. Lepas pemanggilan adapter, Gate dan potongan Blade tambahan melalui diff yang tercatat. Gunakan akun deploy, paket yang sama dan root aplikasi yang benar.
V7="$HOME/.local/opt/studio-v7"
test -n "$APP" && test -f "$APP/artisan" || exit 1
bash "$V7/install.sh" rollback-laravel "$APP"
git -C "$APP" status --short
Jika ada perubahan pada file yang tercatat di manifest, rollback akan berhenti. Simpan pekerjaan tersebut, tinjau perbedaan dan pulihkan hanya bagian modul yang memang ingin dilepas. Hasil video di storage tetap ada. Uji satu proyek V6 setelah rollback.

Modul mandiri. Setelah tidak ada render aktif dan penghubung sudah dilepas, pindahkan direktori instalasi ke arsip dengan mv "$V7" "$V7.nonaktif-$(date +%s)" bila ingin menonaktifkannya. Biarkan Python, Blender, FFmpeg, database dan aset lama tetap tersedia.