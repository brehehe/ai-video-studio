# Menambah V7 ke Laravel 11 dan Livewire 3

## Batas integrasi

Ini penghubung opsional untuk proyek Laravel 11 standar dengan namespace App. Pemasangan menambah kelas baru, Blade dan alat CLI. Tidak mengubah skema database, .env, provider, rute, controller, queue default, editor, renderer lama maupun public/storage. Karena kode V6 asli belum tersedia, langkah memetakan struktur Cerita.json dan memasang panel pada halaman proyek dilakukan sesuai aplikasi Anda. V6 tetap dapat dipilih melalui alur lamanya.

## 1. Uji prasyarat

Pilih salinan aplikasi atau staging lebih dulu. Gunakan pengguna deploy non-root. Ganti /var/www/studio dan akun www-data pada contoh sesuai aplikasi. Pastikan kode yang akan diubah telah disimpan melalui version control atau cadangan. Gunakan PHP CLI yang sama dengan aplikasi, minimal 8.2, beserta ekstensi pcntl dan fungsi proc_open. Komponen symfony/process, Laravel dan opsional Livewire 3 harus sudah terpasang.

```bash
APP=/var/www/studio
V7="$HOME/.local/opt/studio-v7"
cd "$APP"
php -v
php artisan --version
php -r 'var_dump(extension_loaded("pcntl"), function_exists("proc_open"));'
composer show symfony/process
composer show livewire/livewire
git status --short
```

Gunakan koneksi database atau redis V6 yang sudah berfungsi untuk aplikasi. Mode sync tidak didukung agar render tidak memblokir permintaan web. Bila menggunakan database, pastikan tabel jobs dan failed_jobs yang diperlukan sudah tersedia. Tidak ada migrasi otomatis. Jangan menjalankan migrate:fresh atau mengganti koneksi queue produksi hanya untuk mencoba V7. Bila belum ada antrean, tetap gunakan CLI mandiri.

## 2. Tambah file penghubung

```bash
bash "$V7/install.sh" laravel "$APP"
cd "$APP"
php artisan list | grep 'studio:v7'
php artisan help studio:v7
git status --short
```

Pemasang menolak benturan nama, symlink pada lokasi tujuan yang ditulis, dan berkas PHP yang gagal lint. Untuk aplikasi dengan classmap otoritatif, lakukan composer dump-autoload -o --no-scripts sesuai prosedur deployment Anda bila perintah tidak terdeteksi. Jika penemuan perintah dinonaktifkan di proyek, daftarkan App\Console\Commands\StudioV7Command di konfigurasi konsol Laravel yang sudah ada. Jika server memakai deployment berbasis symlink, pasang dari root rilis yang sebenarnya dan simpan perubahan melalui alur deployment biasa.

| File baru | Fungsi |
|---|---|
| app/Services/StudioV7.php | Validasi input, staging, status dan proses |
| app/Jobs/RenderStudioV7.php | Job asinkron dengan satu percobaan |
| app/Console/Commands/StudioV7Command.php | Demo, submit, status dan worker |
| app/Livewire/StudioV7Panel.php | Panel Livewire opsional |
| resources/views/livewire/studio-v7-panel.blade.php | JSON, pengaturan, progres dan unduhan |
| tools/studio-v7 | Salinan mesin, contoh dan manifest rollback |
| storage/app/studio-v7/UUID | Cerita, audio dan hasil privat per pekerjaan |

## 3. Uji satu pekerjaan

Jalankan tiga perintah Artisan dengan akun worker yang sama. Untuk contoh, diasumsikan worker dan web berjalan sebagai www-data. Jika akun deploy berbeda, gunakan sudo -u seperti di bawah. Siapkan hanya direktori baru dengan izin tulis pengguna yang tepat. Jangan mengubah kepemilikan seluruh aplikasi. Pastikan tools, binary dan folder parent dapat dibaca oleh worker.

```bash
cd "$APP"
sudo install -d -m 0750 -o www-data -g www-data "$APP/storage/app/studio-v7"
sudo -u www-data tools/studio-v7/bin/studio doctor
sudo -u www-data php artisan studio:v7 demo --profile=draft
sudo -u www-data php artisan studio:v7 work --once
sudo -u www-data php artisan studio:v7 status UUID_DARI_DEMO
```

Ganti UUID_DARI_DEMO dengan keluaran perintah demo. Worker --once mengambil pekerjaan tertua yang tersedia pada antrean studio-v7. Jalankan uji dengan antrean kosong. Setelah status completed, perintah status mencetak jalur MP4. Untuk cerita lain, gunakan berkas JSON V7 dan WAV yang sah di storage/app.

```bash
sudo -u www-data php artisan studio:v7 submit /var/www/studio/storage/app/cerita-v7.json \
  --wav=/var/www/studio/storage/app/narasi.wav --profile=preview
```

Tanpa --wav, klip memiliki trek senyap. Dalam integrasi produksi, kirim WAV dari Piper V6. Proses pengecekan JSON CLI berlangsung singkat dalam submit. Jika proc_open pada PHP-FPM dinonaktifkan, gunakan CLI dan jangan membuka akses shell umum dari web.

## 4. Hubungkan editor lama tanpa mengubah pilihan awal

Tambahkan pilihan mesin pada revisi baru saja. Gunakan nilai v6 sebagai pilihan awal. Simpan UUID hasil V7 di metadata proyek milik pengguna yang berwenang. Contoh berikut merupakan pola pemanggilan setelah aplikasi memeriksa kepemilikan proyek. Bentuk data $plan mengikuti CERITA.md. Untuk cast kosong atributnya, gunakan (object) [] atau tetapkan warna eksplisit supaya json_encode menghasilkan objek.

```php
use App\Services\StudioV7;
use Illuminate\Support\Facades\Gate;

Gate::authorize('update', $project);
Gate::authorize('use-studio-v7');

if ($engine === 'v7_cpu') {
    $json = json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $id = app(StudioV7::class)->submit($json, 'preview', $wavFromExistingAsset);
    // Simpan $id pada revisi sesuai model proyek Anda.
    // Setelah completed, daftarkan result/video.mp4 sebagai aset baru.
}
// Pertahankan pemanggilan renderer V6 pada cabang engine v6.
```

Panggil submit setelah transaksi penyimpanan revisi berhasil commit. Ambil $wavFromExistingAsset dari referensi aset tepercaya milik proyek, bukan nama file bebas dari klien. Status completed hanya diterbitkan sesudah FFprobe memeriksa video, audio, frame, dan subtitle bila tersedia. Jika V7 gagal, pertahankan hasil V6 terakhir. Hindari memulai render ulang tanpa keputusan pengguna.

## 5. Panel Livewire opsional

Gunakan hanya pada halaman internal yang sudah terautentikasi. Secara bawaan izin use-studio-v7 belum diberikan. Di boot() AppServiceProvider, arahkan Gate ke kebijakan yang benar di aplikasi Anda. Contoh ini mengandalkan Gate atau permission render-video yang sudah Anda terapkan. Jika nama izin berbeda, sesuaikan dengan kebijakan asli. Jangan gunakan pemberian akses menyeluruh untuk menguji.

```php
\Illuminate\Support\Facades\Gate::define(
    'use-studio-v7',
    fn (\App\Models\User $user) => $user->can('render-video')
);
```

Sisipkan potongan berikut di dalam halaman Blade yang sudah memuat Livewire 3. Panel berdiri sendiri dan tidak memodifikasi proyek V6.

```blade
@can('use-studio-v7')
    <livewire:studio-v7-panel />
@endcan
```

Panel mengirim JSON, menampilkan progres tiap lima detik selama aktif, dan menyediakan unduhan video. Hapus centang suara demo saat mengganti cerita. Panel tidak menyimpan daftar pekerjaan setelah halaman dimuat ulang. Catat UUID atau hubungkan ke riwayat revisi. Jangan membuat endpoint yang mengembalikan hasil berdasarkan UUID tanpa memeriksa pemilik proyek. File MP4 besar sebaiknya diunduh melalui controller berizin milik V6 agar tidak memakai memori unduhan Livewire yang besar. Terapkan pembatasan permintaan sesuai kebijakan pengguna sebelum membuka panel ke publik.

## 6. Worker systemd opsional

Template laravel/studio-v7.service.example disediakan. Uji manual dulu. Sesuaikan User, Group, WorkingDirectory dan kedua path di ExecStart. Pastikan nama unit belum dipakai. Jangan menambah worker lain di Supervisor untuk antrean yang sama. Jika memakai Supervisor V6, pertahankan worker V6 seperti sedia kala.

```bash
cp "$V7/laravel/studio-v7.service.example" "$HOME/studio-v7.service"
nano "$HOME/studio-v7.service"
sudo systemd-analyze verify "$HOME/studio-v7.service"
sudo test ! -e /etc/systemd/system/studio-v7.service && \
  sudo install -m 0644 "$HOME/studio-v7.service" /etc/systemd/system/studio-v7.service
sudo systemctl daemon-reload
sudo systemctl enable --now studio-v7.service
sudo systemctl status studio-v7.service --no-pager
sudo journalctl -u studio-v7.service -n 60 --no-pager
```

Batas awal unit adalah 4 CPU dan 4,5 GB RAM untuk worker beserta proses turunannya. Sesuaikan berdasarkan free -h dan pengamatan beban. Worker khusus menyalin pengaturan koneksi aktif saat proses dimulai dan memakai retry_after 7.500 detik. Batas proses Symfony 6.900 detik dan job 7.200 detik. Gunakan perintah studio:v7 work agar pengaturan ini berlaku. Jangan arahkan worker generik atau Horizon ke antrean studio-v7. Jika memakai Redis dengan kebijakan khusus untuk nama queue, pastikan nama ini diizinkan. Bila job gagal, baca status dan log, lalu buat job baru setelah penyebab diperbaiki. ID gagal tidak digunakan kembali.

## 7. Rollback Laravel

1. Matikan akses panel dan hentikan pengiriman job baru. Lepas potongan Blade, Gate dan pemanggilan tambahan Anda melalui version control. Tunggu antrean khusus kosong serta render aktif selesai.
2. Bila Anda memasang unit systemd ini, hentikan dan nonaktifkan hanya unit yang dibuat untuk V7.
3. Jalankan rollback dari paket versi yang sama. Pemeriksaan menolak jika satu file modul telah Anda ubah, agar perubahan Anda tidak terhapus. Simpan salinan perubahan dan tinjau perbedaan sebelum mengembalikan file modul.
4. Pastikan halaman lama dan renderer V6 tetap bekerja. Tidak ada perubahan database yang perlu dibatalkan.

```bash
sudo systemctl disable --now studio-v7.service
sudo mv /etc/systemd/system/studio-v7.service "$HOME/studio-v7.service.nonaktif"
sudo systemctl daemon-reload
bash "$V7/install.sh" rollback-laravel "$APP"
cd "$APP"
git status --short
```

Lewati ketiga baris systemd bila unit tidak pernah dipasang. Hasil privat dan data revisi tetap dipertahankan. Jika CLI memakai classmap otoritatif, bangun ulang classmap sesuai prosedur deploy Anda.
