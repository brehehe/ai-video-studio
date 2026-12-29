# Membuat cerita dan memasukkan suara

## Jalur tanpa instalasi model

Gunakan contoh/nia.json untuk satu tokoh, contoh/duo.json untuk dua tokoh dan contoh/uji.json untuk satu detik. Semua masukan di bawah diproses secara lokal. Aset dalam modul dibuat dari geometri 3D. Mesin ini tidak mengubah foto menjadi manusia fotorealistis, tidak mengimpor FBX atau rig Mixamo dan belum memiliki simulasi kain. Tidak memerlukan MCP.

```bash
V7="$HOME/.local/opt/studio-v7"
cp "$V7/contoh/duo.json" "$HOME/cerita-baru.json"
nano "$HOME/cerita-baru.json"
"$V7/bin/studio" validate "$HOME/cerita-baru.json"
"$V7/bin/studio" render "$HOME/cerita-baru.json" --profile draft \
  --out "$HOME/studio-v7-hasil/cerita-$(date +%s)"
```

## Kontrak masukan V7

```json
{
  "version": 7,
  "title": "Salam pagi",
  "cast": {"nia": {"color": "13858A", "hair": "3C2231", "skin": "ECA06F"}},
  "scenes": [{
    "location": "garden",
    "duration": 4,
    "camera": "push",
    "actors": [{"id":"nia","x":0,"action":"wave"}],
    "speaker": "nia",
    "caption": "Selamat pagi!"
  }]
}
```

| Properti | Aturan |
|---|---|
| version, title | Angka 7 dan judul maksimal 120 karakter |
| cast | Objek 1–8 ID tokoh. ID diawali huruf kecil, lalu huruf kecil, angka atau garis bawah, maksimum 32 karakter |
| color, hair, skin | Opsional. Kode warna RRGGBB tanpa tanda pagar. Semua tokoh memakai model dasar yang sama |
| scenes | Array 1–24 adegan, total paling lama 60 detik. Maksimum file 64 KiB |
| location | bedroom untuk kamar atau garden untuk taman |
| duration | Kelipatan 0,25 detik. Tambahkan waktu diam untuk gerakan penutup |
| camera | static, push atau follow. Push mendekat untuk satu tokoh. Follow mengikuti rata-rata posisi tokoh |
| actors | 1–3 tokoh aktif. ID harus dikenal dan unik dalam adegan |
| x | Posisi horizontal dari -0,85 sampai 0,85. Untuk satu tokoh mulai dari 0. Untuk dua tokoh coba -0,50 dan 0,50 |
| action | idle diam, nod mengangguk, wave melambaikan tangan, walk berjalan |
| to | Hanya untuk walk. Wajib berada dalam rentang x, berbeda dari posisi awal |
| speaker | Opsional. Harus sesuai aktor aktif. Hanya satu pembicara per adegan |
| caption | Opsional. Satu baris, maksimal 180 karakter. Durasi subtitle mengikuti adegan |

Setiap gerakan berlangsung satu adegan. Untuk menyusun rangkaian jalan lalu menyapa, buat dua adegan dengan x kedua sama dengan to pertama. Tidak ada deteksi tabrakan antaraktor. Lakukan pratinjau agar tokoh tidak bertumpuk atau terpotong oleh kamera. Jika perintah Qwen meminta gerakan yang belum tersedia, sesuaikan gerakan di JSON. Kode dinamis dari prompt tidak dijalankan.

## Pemetaan dari alur V6

| Data yang Anda miliki di V6 | Konversi untuk V7 |
|---|---|
| Daftar karakter dan atribut | Pilih ID tetap dan tiga warna per tokoh dalam cast |
| 13 lokasi | Pilih bedroom atau garden pada uji awal. Pertahankan lokasi lain di V6 |
| Dialog, durasi dan pergantian tokoh | Buat adegan baru setiap pergantian pembicara dan gerakan. Pecah beberapa klip bila lebih dari 24 |
| Waktu mulai dan berakhir | Bulatkan setiap batas waktu kumulatif ke seperempat detik, lalu kurangi batas berurutan. Periksa kembali akhir audio |
| Suara akhir Piper | Gunakan WAV campuran yang selaras dengan seluruh durasi. Untuk respons mulut terbaik, gunakan trek dialog tanpa musik |
| Subtitle V6 lebih rinci | Gunakan SRT V6 pada tahap komposisi akhir bila waktunya sesuai. Subtitle internal V7 memakai satu caption per adegan |
| Revision history | Simpan referensi UUID hasil terpisah. Jangan timpa revisi aktif sebelum hasil diterima |

## Pilihan suara lokal

Satu opsi suara per render. Berkas WAV harus PCM 16-bit, mono atau stereo, 8–48 kHz, maksimal 32 MiB. Jika lebih pendek, akhir diisi senyap. Jika lebih panjang, proses dihentikan. Gerakan mulut mengikuti energi tiap potongan audio. Ini belum berupa pemetaan fonem. Tanpa speaker, mulut tidak mengikuti suara walaupun WAV diputar.

```bash
ffmpeg -n -i narasi-asli.mp3 -ac 1 -ar 22050 -c:a pcm_s16le narasi.wav
"$V7/bin/studio" render cerita.json --wav narasi.wav --profile preview --out hasil-suara
```

Jika sudah memiliki executable piper di PATH beserta model ONNX lokal dan .onnx.json pendamping, gunakan pilihan berikut. CLI harus menerima teks di stdin dengan opsi -m dan -f. Jika versi Anda berbeda, ekspor WAV di V6 dan gunakan --wav.

```bash
"$V7/bin/studio" render cerita.json --piper-model /path/suara.onnx --out hasil-piper
```

Alternatif gratis untuk menguji teks Indonesia adalah eSpeak NG. Karakter suara sintetis. Periksa apakah id tersedia melalui espeak-ng --voices.

```bash
sudo apt-get install -y espeak-ng
"$V7/bin/studio" render "$V7/contoh/nia.json" --espeak --out hasil-espeak
```

Pilihan --espeak dan --piper-model membangkitkan suara hanya untuk adegan yang memiliki speaker dan caption. Setiap dialog dimulai pada awal adegan. Jika tidak cukup waktu, tambah duration. Instalasi utama tidak mengunduh suara atau model.

## Qwen lokal opsional

Jika Qwen 3 sudah berjalan melalui Ollama lokal, gunakan perintah story. Hanya server 127.0.0.1 port 11434 yang dihubungi. Perintah memeriksa model lokal yang sudah tersedia, meminta keluaran JSON dan meminta satu koreksi bila format salah. Tidak tersedia pengunduhan atau fallback cloud otomatis. Tag yang diterima qwen3:0.6b, qwen3:1.7b dan qwen3:4b. Pilih model kecil pada RAM 8 GB. Jika V6 menggunakan runtime lain, gunakan generator lama dan berikan kontrak JSON di atas.

```bash
ollama list
"$V7/bin/studio" story --model qwen3:1.7b --out pagi.json \
  "Nia menyapa di kamar lalu berjalan di taman dan mengangguk."
"$V7/bin/studio" validate pagi.json
cat pagi.json
"$V7/bin/studio" render pagi.json --profile draft --out pagi-draf
```

Contoh terakhir menghasilkan video senyap. Tambahkan salah satu opsi suara bila perlu. Proses story meminta Ollama melepas model setelah respons dengan keep_alive 0. Periksa isi dan kesesuaian cerita secara manual. Validasi format tidak menjamin isi cerita.
