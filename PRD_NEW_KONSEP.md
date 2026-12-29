# PRD NEW KONSEP — KRIUKARTA: Serial Animasi Komedi Kehidupan Sehari-hari

| Field | Nilai |
|---|---|
| Status | **Konsep disimpan — belum diimplementasikan** (menunggu persetujuan tahapan) |
| Tanggal | 29 Desember 2026 |
| Produk | KRIUKARTA Auto Studio — pengembangan dari generator video pendek menjadi **serial animasi** |
| Tagline | **“Kotanya kecil, dramanya nggak selesai-selesai.”** |
| Pitch dunia | *Di kota ini, masalah kecil bisa menjadi urusan satu kampung. Sementara masalah besar biasanya diselesaikan sambil makan gorengan.* |
| Basis teknis saat ini | Laravel 13 + Inertia React TS + PostgreSQL + Redis + Ollama Qwen lokal + ElevenLabs multi-key + FFmpeg + renderer Node/Canvas rig 2D |
| Dokumen terkait | `README.md`, `docs/TEST_REPORT.md`, `docs/PRODUCTION_CHECKLIST.md`, `PRD.md` (rebuild v2) |

> **Catatan tahap:** Dokumen ini adalah **PRD konsep baru** yang disusun dari pemahaman konsep pemilik proyek. Belum ada perubahan data produksi, penghapusan aset, atau implementasi fitur serial baru yang dilakukan berdasarkan dokumen ini. Implementasi teknis yang sudah berjalan tetap mengikuti PRD v2 + perbaikan visual V2; pengembangan konsep serial menjadi **V3 / Season 1**.

---

## 1. Ringkasan Konsep yang Dipahami

KRIUKARTA bukan sekadar kumpulan video pendek lepas, melainkan **serial animasi komedi kehidupan sehari-hari khas Indonesia** dengan sedikit unsur **absurd, sindiran sosial, persahabatan, dan kejadian yang akrab di lingkungan sekitar**. Kekuatannya ada pada **dunia yang hidup**: penonton mengenal setiap warga Gang Celetuk, tempat mereka berkumpul, kebiasaan mereka, dan lelucon berulang yang berkembang dari episode ke episode.

**Sinopsis utama.** Di sebuah kota kecil bernama Kriukarta, ada sebuah gang bernama **Gang Celetuk**. Di sana tinggal **Jebri Kilat**, pemuda dengan impian sederhana: menjadi orang paling bisa diandalkan di kotanya. Sayangnya Jebri punya satu kelemahan: **selalu berkata “BERES!” sebelum mendengarkan penjelasan sampai selesai.** Bersama **Nala Nalar** yang terlalu logis, **Cak Murdi** yang gemar menciptakan alat aneh, **Bu Taktik** yang punya strategi bisnis di setiap kekacauan, dan kucing oren **Kasbon**, kehidupan mereka hampir tidak pernah berjalan sesuai rencana.

**Season 1 — Jasa Kilat Jebri.** Cerita besar dimulai saat Jebri tidak punya uang untuk membeli dua bakwan di Warung Bu Taktik. Malu berutang terus-menerus, ia membuka usaha **JASA KILAT JEBRI** — *“Segala masalah kami selesaikan. Harga bisa dibicarakan. Hasil tergantung keadaan.”* Warga mulai meminta bantuan: mengantar paket, menjaga warung, mencari barang hilang, memperbaiki peralatan, fotografer, menjaga parkiran, panitia acara, membantu jualan, sampai menyelesaikan perselisihan tetangga. Setiap pekerjaan melahirkan masalah baru yang lebih besar. Nala ikut membantu mengatur pekerjaan; Cak Murdi menjadi bagian teknis yang sering memperburuk keadaan; Kasbon selalu terlibat entah bagaimana.

**Jiwa serial.** Penonton datang karena **kelucuan**, lalu bertahan karena **menyayangi karakter-karakternya**. Sisi emosional harus ada: alas an mereka saling peduli. Setiap episode selesai dengan rasa penasaran: *“Besok Jebri bikin masalah apa lagi, ya?”*

---

## 2. Positioning, Genre, dan Target

| Aspek | Konsep |
|---|---|
| Genre utama | Komedi kehidupan sehari-hari |
| Subgenre | Komedi absurd, keluarga, persahabatan, satire sosial |
| Nuansa | Hangat, ceria, lokal, ekspresif |
| Target penonton | Anak-anak, remaja, hingga dewasa |
| Bahasa | Indonesia santai dengan sentuhan Jawa Timur ringan |
| Ciri khas | Kesalahpahaman, ekspresi wajah, plot twist kecil, lelucon berulang tiap karakter |
| Identitas visual | Kartun 2D stickman berwarna, berkembang menuju 3D stylized |
| Format | Serial episodik dengan cerita mandiri + kesinambungan dunia/karakter |
| Durasi | **Short 45–60 detik (9:16)** sebagai pintu masuk; **menengah 2–3 menit**; **long 5–10 menit (16:9)** sebagai pendalaman |
| Platform utama | YouTube Shorts & TikTok; lanjutan Instagram Reels & Facebook Reels; long-form YouTube |

---

## 3. Karakter & Ciri Khas Komedi

15 karakter tetap KRIUKARTA (identitas & suara terkunci di Master Bible) dengan **lelucon berulang** yang harus dipertahankan lintas episode:

| Karakter | Ciri khas komedi |
|---|---|
| **Jebri Kilat** | Selalu bilang “BERES!” sebelum tahu masalahnya; penggerak utama masalah |
| **Nala Nalar** | Menghancurkan ide Jebri hanya dengan satu pertanyaan logis |
| **Bu Taktik** | Melihat peluang bisnis dalam setiap kekacauan; strategi selalu masuk akal versi dirinya |
| **Cak Murdi** | Berhasil membuat alat dengan fungsi yang salah |
| **Kasbon** | Kucing oren; selalu berada di tempat paling mencurigakan dan terlibat di setiap kekacauan |
| **Pak Rapatno** | Semua persoalan harus melalui rapat |
| **Mikra Warta** | Masalah receh menjadi berita besar |
| **Mbah Sepoi** | Sudah tahu jawabannya sejak awal tanpa harus keluar teras |
| **Mas Antarjo** | Selalu mendapatkan alamat yang membingungkan |
| **Dik Sidik** | Membuat teori konspirasi dari kejadian sederhana |
| **Pipit Poin** | Mengingat semua janji yang ingin dilupakan orang lain |
| **Gesa Detik** | Mengubah aktivitas biasa menjadi perlombaan |
| **Pak Rawito** | Nasihat sederhana yang terasa menyindir |
| **Bang Gongso** | Memasak seperti sedang tampil di panggung dunia |
| **Rana Klik** | Selalu merekam kejadian yang tidak seharusnya terekam |

Aturan karakter (dari PRD v2): **15 tokoh inti + identitas + suara terkunci**; nama/alias baru dapat dipetakan ke tokoh pendukung dengan menjaga nama yang dibaca; suara tidak diganti diam-diam; lokasi, ekspresi, gerak, dialog, kostum tetap dinamis per adegan.

---

## 4. Season 1 — “Jasa Kilat Jebri” (30 Episode)

Setiap episode berupa cerita mandiri yang selesai, tetapi membawa benang merah usaha **Jasa Kilat Jebri** dan hubungan antarkarakter. Fase 1 direncanakan **30 episode pendek 40–60 detik, 6–10 scene per episode**, langsung masuk ke kejadian lucu tanpa intro panjang, publikasi awal 3× seminggu lintas platform.

### Bagian 1 — Awal Mula Kekacauan
| EP | Judul | Cerita |
|---:|---|---|
| 01 | **Boleh Kasbon?** | Jebri ingin berutang gorengan, tetapi Bu Taktik malah menyerahkan kucing bernama Kasbon. |
| 02 | **Modal Dua Bakwan** | Jebri memutuskan membuka usaha agar bisa membeli sarapan sendiri. |
| 03 | **Pelanggan Pertama** | Pesanan pertama Jebri ternyata datang dari Bu Taktik yang memintanya menagih utang Jebri sendiri. |
| 04 | **Paket Salah Alamat** | Jebri membantu Mas Antarjo mencari rumah yang ternyata sudah mereka lewati sebelas kali. |
| 05 | **Jaga Warung Sebentar** | Bu Taktik meninggalkan warung sebentar. Saat kembali, semua barang sudah dijual dengan harga modal. |
| 06 | **Kucing Hilang** | Jebri menawarkan hadiah bagi penemu Kasbon yang ternyata tidur di dalam tasnya. |
| 07 | **Antrean Kilat** | Jebri membuka jalur antrean cepat. Semua orang memilih jalur tersebut. |
| 08 | **Alarm Satu Kampung** | Cak Murdi membuat alarm untuk membangunkan Jebri. Seluruh kampung bangun kecuali Jebri. |
| 09 | **Diskon 100 Persen** | Jebri salah memahami cara membuat promosi warung. |
| 10 | **Rapat Darurat** | Pak Rapatno mengadakan rapat untuk menentukan apakah rapat diperlukan. |

### Bagian 2 — Kriukarta Mulai Viral
| EP | Judul | Cerita |
|---:|---|---|
| 11 | **Artis Dadakan** | Rana merekam aksi heroik Jebri, tetapi Kasbon yang viral. |
| 12 | **Berita Breaking Banget** | Mikra melaporkan hilangnya satu sandal seperti kasus nasional. |
| 13 | **WiFi Gratis** | Jebri menawarkan WiFi gratis dan mendapati seluruh warga duduk di depan rumahnya. |
| 14 | **Konten Sedekah** | Jebri sibuk mengatur kamera sampai lupa membawa barang yang akan diberikan. |
| 15 | **Sambal Level Terakhir** | Bang Gongso membuat tantangan sambal yang menguntungkan bisnis es teh Bu Taktik. |
| 16 | **Detektif Bakwan** | Dik Sidik menyelidiki hilangnya bakwan dengan bukti yang mengarah kepada dirinya sendiri. |
| 17 | **Foto Keluarga** | Semua warga bersiap berfoto, tetapi hasil terbaik justru terjadi ketika kamera terjatuh. |
| 18 | **Jebri Jadi Motivator** | Jebri memberi seminar cara sukses, lalu meminjam uang untuk ongkos pulang. |
| 19 | **Mesin Penghemat Waktu** | Cak Murdi menghabiskan tiga hari membuat alat yang menghemat dua detik. |
| 20 | **Kasbon Jadi Selebgram** | Kasbon mendapat tawaran promosi makanan kucing dan penghasilannya melebihi Jebri. |

### Bagian 3 — Drama Satu Kampung
| EP | Judul | Cerita |
|---:|---|---|
| 21 | **Lomba Kampung Bersih** | Semua sampah disembunyikan di satu rumah yang ternyata menjadi lokasi penilaian. |
| 22 | **Rahasia Mbah Sepoi** | Jebri penasaran bagaimana Mbah Sepoi mengetahui semua kejadian tanpa meninggalkan teras. |
| 23 | **Tanaman Instan** | Jebri ingin menanam cabai pagi hari dan memanennya sore hari. |
| 24 | **Parkir Profesional** | Jebri diminta mengatur parkiran, tetapi tidak menyisakan jalan keluar. |
| 25 | **Gagal Hemat** | Jebri membeli banyak barang diskon demi menghemat uang sampai uangnya habis. |
| 26 | **Misteri Suara Malam** | Warga mengira gang mereka berhantu. Ternyata mesin buatan Cak Murdi sedang bekerja otomatis. |
| 27 | **Nala Ikut Panik** | Untuk pertama kalinya Nala kehilangan kesabaran dan Jebri justru menjadi orang paling tenang. |
| 28 | **Warung Bu Taktik Tutup** | Warga panik karena warung tutup sehari. Mereka baru menyadari betapa pentingnya Bu Taktik. |
| 29 | **Jebri Menyerah** | Setelah terlalu banyak kegagalan, Jebri memutuskan menutup usaha Jasa Kilat. |
| 30 | **Beres, Jeb!** | Seluruh warga bergantian membantu Jebri karena selama ini ia selalu hadir ketika mereka membutuhkan bantuan. |

---

## 5. Contoh Episode 01 — “Boleh Kasbon?” (40 detik)

Format: komedi, 9:16, 6 scene, tokoh utama Jebri, Bu Taktik, Kasbon. Pembukaan mempertahankan adegan Jebri berlari di Gang Celetuk dan mendengar lonceng Kasbon.

| Scene | Waktu | Visual & aksi | Dialog / SFX |
|---|---|---|---|
| **01 — Pagi di Gang Celetuk** | 00–07 dtk | Matahari pagi menyinari Gang Celetuk. Jebri berlari kecil sambil melihat HP. Kucing oren memperhatikannya dari pinggir gang. Jebri berhenti dan menoleh. Kasbon memiringkan kepala. | SFX: **Kring!** |
| **02 — Aroma Gorengan** | 07–13 dtk | Jebri mencium aroma bakwan baru digoreng; matanya berbinar. Ia merogoh saku kanan lalu saku kiri — kosong. | Jebri: **“Wah… bakwan anget!”** |
| **03 — Negosiasi** | 13–20 dtk | Jebri tersenyum canggung di depan Bu Taktik. Bu Taktik menghentikan aktivitasnya. Jebri langsung tersenyum lebar. | Jebri: **“Bu… dua bakwan. Boleh kasbon dulu nggak?”** • Bu Taktik: **“Boleh, Nak.”** |
| **04 — Ada Syaratnya** | 20–27 dtk | Bu Taktik menjawab. Jebri mengangkat satu bakwan. Bu Taktik mengerutkan dahi. | Bu Taktik: **“Tapi jam lima sore dibalikin, ya.”** • Jebri: **“Lho… kalau udah saya makan gimana, Bu?”** |
| **05 — Kesalahpahaman** | 27–34 dtk | Kasbon yang mengikuti Jebri sejak dari gang muncul dari bawah meja. Bu Taktik mengangkatnya. | Bu Taktik: **“Lha, siapa yang nyuruh kamu makan dia?”** • **“Ini Kasbon. Gorengannya tetap bayar!”** |
| **06 — Ending** | 34–40 dtk | Kasbon dan Jebri saling menatap. Jebri perlahan mengembalikan bakwan; perutnya berbunyi. Kasbon menepuk bahu Jebri dengan satu kaki seolah ikut prihatin. | Kasbon: **“Meong.”** • **CUT TO BLACK.** |

Catatan adaptasi: file referensi `Kriukarta-EP01-S01-Usulan.json` dan `Kriukarta-Panduan-15-Karakter.pdf` disebut pemilik proyek; jika tersedia, keduanya harus dijadikan acuan visual/struktur episode 01. Skrip di atas disimpan sebagai contoh resmi PRD New Konsep.

---

## 6. Contoh Nada Emosional — Penutup Season 1 (Episode 30)

Sisi emosional adalah pembeda KRIUKARTA: penonton tertawa, lalu peduli. Contoh adegan pamungkas:

> **Jebri:** “Aku kayaknya nggak pernah berhasil bantu siapa-siapa, Nal.”  
> **Nala:** “Jeb, kamu memang sering bikin masalah.”  
> *(Jebri menunduk.)*  
> **Nala:** “Tapi setiap ada orang punya masalah, kamu selalu jadi orang pertama yang datang.”  
> *(Jebri terdiam. Bu Taktik datang membawa sepiring bakwan.)*  
> **Bu Taktik:** “Nih, makan dulu. Gratis.”  
> **Jebri:** “Beneran, Bu?”  
> **Bu Taktik:** “Iya. Yang kemarin tetap bayar.”  
> *(Kasbon muncul.)* **Kasbon:** “Meong.”

Prinsip: humor tetap hadir, tetapi tidak mengorbankan momen tulus; setiap karakter punya alasan saling peduli.

---

## 7. Roadmap Antarmusim

| Season | Tema besar |
|---|---|
| **Season 1** | Jasa Kilat Jebri |
| **Season 2** | Kriukarta Mendadak Viral |
| **Season 3** | Festival Besar Kriukarta |
| **Season 4** | Perang Bisnis Satu Gang |
| **Season 5** | Misteri Kota Kriukarta |
| **Season 6** | Kriukarta Goes Digital |
| **Season 7** | Pemilihan Ketua RT |
| **Season 8** | Kriukarta Jadi Kota Wisata |

---

## 8. Strategi Format & Distribusi

### 8.1 Perbandingan konsep

| Aspek | Video pendek | Video panjang |
|---|---|---|
| Durasi ideal | 40–60 detik | 5–10 menit |
| Format | Vertikal 9:16 | Horizontal 16:9 |
| Karakter per episode | 2–4 karakter | 4–10 karakter |
| Cerita | Satu masalah sederhana | Beberapa konflik berkaitan |
| Komedi | Cepat dan langsung | Bertahap dan berkembang |
| Pengembangan karakter | Terbatas | Lebih mendalam |
| Beban produksi | Lebih ringan | Lebih besar |
| Tujuan | Mengenalkan Kriukarta | Membangun penggemar setia |

### 8.2 Tiga fase

1. **Fase 1 — Perkenalan KRIUKARTA:** 30 episode pendek 40–60 detik, 6–10 scene, cerita selesai, benang merah antarepisode, tanpa intro panjang, 3× seminggu. Distribusi YouTube Shorts & TikTok (utama), Instagram Reels & Facebook Reels.
2. **Fase 2 — Pengembangan cerita:** setelah ~30 episode pendek, produksi video panjang 5–8 menit untuk YouTube. Contoh: *Misteri Hilangnya Kasbon, Ketika Jebri Menjadi Ketua RT, Festival Kriukarta, Warung Bu Taktik Terancam Tutup, Cak Murdi dan Mesin Penghancur Kampung, Sehari Tanpa Jebri*. Masukkan persahabatan, konflik, kesedihan, pesan moral.
3. **Fase 3 — Serial reguler:** dua format berjalan bersamaan.

| Konten | Durasi | Frekuensi target awal |
|---|---|---|
| Kriukarta Shorts | 40–60 detik | 3× seminggu |
| Kriukarta Mini Series | 2–3 menit | 2× sebulan |
| Kriukarta Full Episode | 5–10 menit | 1–2× sebulan |
| Kriukarta Special | 15–25 menit | Momen tertentu |

Alokasi konten awal yang direkomendasikan pemilik konsep: **80% pendek, 15% menengah, 5% panjang**. Jika harus memilih satu untuk mulai: **KRIUKARTA Short Animated Series** — Season 1: 30 episode, 45–60 detik, vertikal 9:16, komedi kehidupan sehari-hari, cerita mandiri dengan kesinambungan dunia.

### 8.3 Contoh adaptasi Kasbon Hilang
- **Pendek (50 dtk):** Jebri panik mencari Kasbon → tanya Nala → pasang pengumuman + hadiah Rp50.000 → Nala menunjuk tas Jebri → Kasbon tertidur di dalamnya → Nala: *“Hadiahnya transfer aja, Jeb.”*
- **Panjang (8 menit):** Bu Taktik sadar Kasbon hilang (0:00–0:30) → tim pencarian (0:30–1:30) → petunjuk Dik Sidik (1:30–2:30) → berita Mikra (2:30–3:30) → alat pendeteksi Cak Murdi (3:30–4:30) → alat mendatangkan puluhan kucing (4:30–5:30) → Bu Taktik sedih & mengenang (5:30–6:30) → Nala menemukan sumber lonceng (6:30–7:30) → Kasbon keluar dari tas, semua menagih hadiah (7:30–8:00).

---

## 9. Konsep Produksi Aplikasi (Dual Format + Otomatisasi)

### 9.1 Spesifikasi render dua format

| Spesifikasi | Short Episode | Full Episode |
|---|---|---|
| Resolusi | **1080 × 1920** | **1920 × 1080** |
| Aspect ratio | 9:16 | 16:9 |
| FPS | 24 | 24 |
| Durasi scene | 4–8 detik | 5–15 detik |
| Karakter | Konsisten (2–4 target; aman 2 dulu) | Konsisten (4–10 target) |
| Voice over | Konsisten | Konsisten |
| Background | Aset bersama | Aset bersama |
| Kamera | Dinamis dan dekat | Lebih sinematik |

Aset karakter, lokasi, suara, ekspresi, dan animasi **dipakai ulang lintas format**. Renderer harus mendukung dua kanvas (bukan menduplikasi aset): komposisi 9:16 memakai staging vertikal; 16:9 memakai staging horizontal lebar dengan lebih banyak aktor dan latar lebih luas.

### 9.2 Alur harian yang diinginkan

Pengguna tetap cukup mengisi **Judul** dan **Narasi Cerita** (ide cerita, sinopsis, atau naskah), lalu sistem:
1. Menganalisis konteks cerita, karakter, tempat, benda, dan konflik;
2. **Membuat aset yang belum ada secara otomatis** (prosedural + ekstensi bervarian warna/kondisi yang konsisten, mis. payung tertutup/membuka/terbuka/berlubang/bocor/menutup), tanpa mengganti aset dengan benda acak;
3. Memilih/menyusun pemeran, ekspresi, gerak, kamera, audio, dan efek;
4. Untuk cerita panjang: menyusun **beat → scene → shot** dan merender per bagian lalu menggabungkan;
5. Menghasilkan video + takarir + sampul + storyboard + laporan QC.

### 9.3 Prinsip visual V2/V3 yang wajib dipertahankan

- Karakter tidak melayang: **ground detection** per lokasi (mis. halte → trotoar kanan, bukan di atas bangku), bayangan di kaki.
- **Object attachment**: properti menempel di tangan via rig/skeleton & IK; bukan melayang di samping karakter.
- **Object persistence & Scene Memory**: properti yang sama (payung, tas, dll.) mempertahankan warna, keluarga aset, pemilik, dan kondisinya lintas shot.
- **Multi-character interaction**: bila dua tokoh berdialog, keduanya tampil dalam frame, saling menghadap, pendengar bereaksi (turn-taking, menoleh, ekspresi).
- **Emotion engine** berbasis konteks dialog (bukan acak): wajah tidak tertidur saat lelucon; emosi sesuai niat.
- **Lip-sync & voice**: bentuk mulut mengikuti ucapan; suara karakter berbeda (nada/pace/karakter), narasi atribusi (“Nala bertanya”, “Bu Taktik tertawa”) dikurangi dan disampaikan lewat animasi/suara.
- **Camera director**: wide, medium, close-up, reaction shot, focus ke lubang payung saat inti lelucon.
- **Visual QC otomatis** sebelum ekspor (ground contact, prop attachment, prop consistency, emosi, subtitle, codec, loudness, sinkron audio).
- **Tanpa teks tempelan aksi/emosi**; cerita harus terbaca bahkan tanpa suara/subtitle.

### 9.4 Target pengembangan aset V2/V3 (dari evaluasi pemilik)

| Kategori aset | Target awal | Prioritas |
|---|---:|---|
| Pose tubuh | 30 pose | 🔴 Sangat tinggi |
| Ekspresi wajah | 25 ekspresi | 🔴 Sangat tinggi |
| Bentuk tangan & genggaman | 15 variasi | 🔴 Sangat tinggi |
| Animasi aktivitas | 40 gerakan | 🔴 Sangat tinggi |
| Gerakan mulut / lip-sync | 10 bentuk | 🔴 Sangat tinggi |
| Interaksi antarkarakter | 20 gerakan | 🔴 Sangat tinggi |
| Properti interaktif | 100 benda (multi-kondisi) | 🔴 Sangat tinggi |
| Efek komedi | 30 efek | 🟡 Tinggi |
| Efek lingkungan | 20 efek | 🟡 Tinggi |
| Gerakan kamera | 15 preset | 🟡 Tinggi |
| Sound effect | 80 suara | 🟡 Tinggi |
| Background berlapis | 30 lokasi | 🟡 Tinggi |

Contoh keluarga aset interaktif: **payung** dengan kondisi `umbrella_closed`, `umbrella_opening`, `umbrella_open`, `umbrella_with_hole`, `umbrella_leaking`, `umbrella_broken`, `umbrella_closing` — semua mempertahankan desain/warna dasar. Generator ekstensi prosedural akan membuat varian ini otomatis berdasarkan naskah dan menyimpan laporan aset yang kurang (tidak mengganti dengan aset tak relevan).

### 9.5 Sistem otomatis yang harus dibangun/dilengkapi

| Modul | Fungsi | Status terhadap aplikasi saat ini |
|---|---|---|
| Character Rigging | kepala, tangan, siku, badan, kaki independen | **Dasar sudah ada** via `rig.js`; perlu animasi & pose tambahan |
| Inverse Kinematics (IK) | sendi menjangkau/memegang benda | Sebagian: anchor properti ke tangan via skeleton; IK dua ruas penuh belum |
| Ground Detection | kaki mengikuti permukaan lokasi | **Sudah ditambahkan** (`LocationStaging`); perlu kalibrasi lebih banyak lokasi |
| Object Attachment | properti menempel di tangan | **Sudah ditambahkan** untuk payung & properti; perlu 100 benda |
| Object Persistence | benda sama sepanjang adegan | **Sudah ditambahkan** untuk keluarga payung/perm en; perlu generalisasi |
| Scene Memory | posisi, kondisi, aktivitas sebelumnya | Sebagian: cast/location/prop persisten; ledger lintas episode belum |
| Multi Character Scene | beberapa karakter sekaligus | **2 aktor sudah berjalan**; target 4–10 untuk long-form butuh komposisi baru |
| Eye Tracking | pandangan ke lawan bicara/benda | Sebagian via arah hadap kanan/kiri; perlu arah mata penuh |
| Emotion Engine | ekspresi sesuai konteks | **Sudah berupa sutradara akting deterministik**; perlu lebih banyak ekspresi/konteks |
| Lip Sync Engine | mulut selaras ucapan | **Sudah ada** (alignment/estimasi + energi); perlu 10 bentuk + kalibrasi |
| Reaction Engine | reaksi pendengar | **Sudah ada** untuk 2 aktor + tail reaction 0,8 dtk; perlu generalisasi |
| Camera Director | sudut sesuai cerita | **Sudah ada** (diam/mendekat/detail/reaksi + fokus); perlu 15 preset |
| Asset Validation | cegah aset tidak relevan | **Sudah ada** (kandidat ketat, tanpa fallback acak, ekstensi, laporan aset kurang) |
| Visual Quality Control | periksa kesalahan sebelum ekspor | **Sudah ada** (ground, prop, konsistensi, emosi, subtitle + teknis) |

---

## 10. Penilaian Kelayakan (Feasibility)

### 10.1 Bisa diimplementasikan? **Ya — bertahap.**

- **Short episode 9:16 (45–60 dtk)** sudah sangat dekat dengan kemampuan aplikasi saat ini. Pipeline dua kolom → Qwen → TTS → renderer 2D → QC sudah berjalan. Perbaikan V2 (grounding, properti menempel, payung multi-kondisi berlubang, dua karakter, reaksi, kamera, QC visual, dukungan 1080×1920) sedang diselesaikan di repo.
- **Konsep serial & Season 1 (30 episode)** dapat diimplementasikan sebagai lapisan data + AI writer + UI produksi tanpa mengganti engine inti.
- **Long episode 5–10 menit 16:9 dengan 4–10 karakter** memungkinkan secara teknis, tetapi membutuhkan pekerjaan lebih besar: komposisi multi-aktor, render per-scene bertahap, buffer/merge, dan kapasitas CPU. Ini sebaiknya **Fase 2**, bukan rilis pertama.
- **Pembuatan aset baru otomatis** dapat dilakukan dengan pendekatan hybrid: ekstensi prosedural deterministik (SVG/PNG dari kanvas/warna aset asli) + katalog vektor; tidak wajib model gambar eksternal/GPU. Kualitas "100 properti interaktif, 30 pose, 25 ekspresi" realistis dicapai bertahap lewat katalog dan generator keluarga aset.

### 10.2 Yang perlu dibangun untuk V3 (di luar perbaikan V2)

1. **Series Bible & Season data model**: `kk_series`, `kk_seasons`, `kk_episodes` (nomor, judul, premise, status, arc), `kk_episode_beats`, `kk_continuity_ledger`, `kk_relations`, `kk_gags`, `kk_writing_rules`; karakter & lokasi terkait serie.
2. **AI Writers Room (Qwen lokal)**: judul + premise → outline Season/Episode → beat sheet → naskah dialog bernomor scene → validasi format → review/approve admin → baru render. Semua tetap bisa diedit lewat dua kolom + editor naskah.
3. **Dual format renderer**: 9:16 1080×1920 dan 16:9 1920×1080 dari aset yang sama; layout horizontal, staging multi-aktor, kamera sinematik.
4. **Long-form pipeline**: pecah episode menjadi scene/shot; render per segmen dengan checkpoint & resume; gabung audio/video/takarir; caching; antrean prioritas; batas CPU.
5. **Multi-actor scene (4–10)**: lapisan depth, blocking, interaksi kelompok, prioritas fokus pembicara, kerumunan; kompatibel mundur dengan 1–2 aktor.
6. **Katalog gerak/pose/ekspresi/tangan & properti interaktif** ditingkatkan ke target di §9.4; ekstensi otomatis + pelacakan aset kurang.
7. **Serial UI**: menu **Season & Episode** (papan Season 1 30 episode), status produksi (ide → naskah → preview → final), tampilan karakter & gags, editing naskah/beat, tombol "Buat Episode" dari ide judul.
8. **Kualitas suara**: profil pitch/pace/aksen tiap karakter; casting ElevenLabs per peran (sudah ada untuk single episode); rekomendasi dialog lebih hidup dan pengurangan narasi aksi.
9. **QC & pelaporan serial**: kontinuitas lintas episode, gaya bahasa, durasi, emosi, interaksi properti, kepatuhan karakter.
10. **30 episode seed**: Season 1 data (judul, sinopsis, tokoh, lokasi, gag) tersimpan di database/seeder dan siap diproduksi satu per satu.

### 10.3 Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| Qwen lokal lambat (6 segmen ±2 menit di CPU) | Short dulu; batch/prompt efisien; antrean worker; cache; opsional GPU nanti |
| Long-form 8 menit terlalu berat CPU | Render per scene terpisah, resume, tidak satu job raksasa; proxy preview |
| 4–10 aktor menumpuk/saling menutupi | Blocking template per lokasi, depth layer, collision check, batasi 2–4 dulu untuk short |
| Aset baru AI tidak konsisten | Keluarga aset berbasis warna/desain asli, generator prosedural, review admin, larangan subtitusi acak |
| Naskah AI melenceng dari karakter | Writer rules + gags per karakter + validator + harus ada approval manusia |
| Biaya ElevenLabs | Mode lokal untuk pengujian; live hanya dengan izin & plafon kredit; cache suara |
| Ekspektasi 10 menit langsung jadi | Roadmap bertahap: Shorts → Mini Series → Full Episode; ukur benchmark nyata |

### 10.4 Rekomendasi urutan implementasi

- **Tahap 0 (sekarang):** simpan PRD New Konsep; selesaikan & uji perbaikan visual V2 yang sudah berjalan (grounding, hand-prop, payung berlubang, 2 aktor, reaksi, QC, 1080×1920) lalu push ke Git.
- **Tahap 1:** Seed Series Bible + Season 1 30 episode + Episode 01 script; halaman Season/Episode; AI writer Qwen untuk mengubah *Judul + ide* menjadi naskah episode pendek dengan review.
- **Tahap 2:** Produksi 3 episode pilot Shorts (mis. EP01, EP02, EP06) end-to-end + QC + benchmark; perbaiki berdasarkan hasil nyata.
- **Tahap 3:** Dukung format 16:9 & long-form 5–8 menit (scene chunking, merge, multi-actor 4+), Mini Series.
- **Tahap 4:** Perluas katalog pose/ekspresi/tangan/properti/efek/background ke target §9.4; otomatisasi aset keluarga baru; produksi reguler.

---

## 11. Pertanyaan Terbuka untuk Pemilik Konsep

1. Prioritas rilis: **30 Shorts dulu (45–60 dtk, 9:16)** lalu long-form, atau langsung dua format? Rekomendasi PRD: Shorts dulu.
2. Untuk auto-generation: apakah pengguna cukup mengetik **Judul episode** (mis. “Boleh Kasbon?”) lalu AI menulis naskah lengkap dari Season Bible, atau tetap memberi **Narasi/ide** sendiri? Rekomendasi: dua-duanya—tulis ide sendiri atau minta AI mengembangkan dari judul.
3. Apakah semua naskah hasil AI wajib melewati **review/approve** sebelum render, atau boleh langsung render? Rekomendasi: wajib approve untuk serial.
4. Target narasi: apakah **narasi orang ketiga tetap dipakai** atau dialog karakter lebih dominan? Rekomendasi: dialog dominan, narasi hanya transisi/aksi penting.
5. Suara produksi: tetap **ElevenLabs** (setelah key & izin kredit tersedia) dengan fallback lokal untuk pengujian, atau karakter memakai suara lokal yang disempurnakan?
6. Long-form: mulai dari **menit 2–3** dulu atau langsung 5–8 menit? Rekomendasi: 2–3 menit dulu setelah 10 Shorts stabil.
7. Apakah `Kriukarta-EP01-S01-Usulan.json` dan `Kriukarta-Panduan-15-Karakter.pdf` bisa diunggah/diletakkan di server agar dijadikan acuan resmi Episode 01 & Bible?
8. Apakah intro/outro branding 3 detik dipakai di Shorts, atau langsung masuk cerita? Rekomendasi: langsung cerita, branding ringan di judul/watermark.
9. Gaya penulisan episode: tetap “kesalahpahaman” sebagai mesin lelucon utama atau variasi ke satire sosial lebih tajam di episode tertentu?
10. Publikasi otomatis ke YouTube/TikTok/Reels: tetap di luar lingkup aplikasi (unduh manual) atau ingin diintegrasikan nanti?

---

## 12. Kriteria Keberhasilan Konsep Baru

- [ ] Season 1 (30 judul, sinopsis, tokoh, lokasi, gag) tersimpan di database dan tampil di UI.
- [ ] Pengguna dapat membuat episode short 45–60 dtk dari **Judul + Narasi/Ide** dengan satu alur otomatis; AI dapat mengekspansi ide menjadi naskah tervalidasi.
- [ ] Video short lolos **penilaian visual tanpa suara/subtitle**: posisi kaki di tanah, properti dipegang, payung berlubang terlihat, dua karakter berinteraksi, reaksi pendengar, ekspresi sesuai konteks, kamera tepat.
- [ ] Minimal 3 episode pilot short diproduksi & diuji aktual.
- [ ] Dukungan 16:9 1920×1080 dan long-form 2–3 menit berjalan dengan render bertahap/resume; jalur ke 5–8 menit teruji benchmark-nya.
- [ ] Aset tambahan otomatis tercatat di katalog/ekstensi; sistem melaporkan aset yang kurang tanpa memakai properti acak.
- [ ] Semua episode Season 1 mematuhi Master Bible: karakter & suara tetap konsisten, gags karakter terjaga, kontinuitas dunia Gang Celetuk.
- [ ] Semua tes otomatis (PHPUnit, browser, render fixture, live Qwen) lulus dan ter dokumentasi.
