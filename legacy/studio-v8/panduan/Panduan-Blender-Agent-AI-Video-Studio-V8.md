# AI Video Studio · Panduan Blender Agent V8

**Analisis dua video, arahan kreatif, dan spesifikasi pengembangan animasi 3D multikarakter**

Edisi usulan · 26 Desember 2026 · Bahasa Indonesia · Video vertikal 9:16

> **Keputusan produksi pertama**  
> Mulai dengan lima detik ketika sepatu satpam menghentikan bola dan murid-murid bereaksi. Dalam satu potongan ini kita bisa menguji identitas tokoh, gerak tubuh, kontak benda, kerumunan, kamera, bunyi, dan kualitas gambar. Setelah adegan itu terbaca di layar ponsel, lanjutkan ke episode lengkap.

Dokumen ini memakai **V8** sebagai nama rancangan lanjutan dari `MASTER-PROMPT-V7.md`. Bagian 1 berisi hasil pengamatan. Bagian 2–12 berisi usulan penyutradaraan dan pengembangan. Fitur V8 masih perlu dibuat dan diuji di mesin pengguna.

**Cara memakai panduan**

- **Kreator dan editor** dapat mulai dari [bedah video](#1-bedah-dua-video), [naskah revisi](#2-dua-versi-suntingan-yang-bisa-dicoba), dan [contoh episode sekolah](#6-contoh-episode-siapa-yang-jaga-gerbang).
- **Pembuat karakter dan animator** dapat menggunakan [lembar karakter](#4-membangun-karakter-langsung-di-blender) dan [aturan panggung](#5-lokasi-kamera-dan-gerak-yang-terbaca).
- **Pengembang dan agen AI** dapat membaca seluruh dokumen lalu menyalin [perintah kerja](#11-prompt-utama-untuk-blender-agent). Gunakan [uji penerimaan](#10-urutan-implementasi-dan-uji-penerimaan) untuk memeriksa hasil.

**Akses cepat** · [Alur produksi](#3-alur-produksi-dari-ide-sampai-tayang) · [Suara dan takarir](#7-dialog-pengisi-suara-musik-latar-dan-takarir) · [Render Full HD](#8-gambar-bersih-gerak-halus-dan-render-full-hd) · [Integrasi V8](#9-spesifikasi-integrasi-blender-agent)

## 1. Bedah dua video

### Kesimpulan untuk produksi berikutnya

Kedua video punya premis komedi yang mudah diceritakan kembali. Warna pakaian konsisten, mata dan alis ekspresif, serta produk mendapat gambar khusus. **Bagian yang paling perlu diperbaiki adalah hubungan antara tokoh, benda, dan akibat dari tindakannya.** Saat kamera berpindah, penonton harus tetap tahu apa yang dilihat tokoh, apa yang disentuhnya, dan mengapa ia berubah pikiran.

| Berkas acuan | Durasi | Gambar dan suara | Kekuatan yang bisa dipakai lagi |
|---|---:|---|---|
| `file (2).mp4` · Dikira Jadi Artis! | 48,93 dtk | 720 × 1280, 30 fps, bersuara | Warna relatif bersih, salah paham Bimo jelas, botol tampil sendiri dengan label terbaca |
| `Warung-Sebelah-Laris.mp4` | 34,00 dtk | 720 × 1280, 24 fps, bersuara | Perbandingan dua warung, antrean pembeli, aksi menyendok, gambar akhir bakso |
| `image(4).webp` | Gambar | 640 × 640 | Rambut bervolume, wajah hangat, jari menunjuk, pose asimetris dan detail perlengkapan |

Pengamatan menggunakan cuplikan gambar bertanda waktu dan audio kedua video. Waktu di bawah dibulatkan. FPS menunjukkan laju keluaran berkas. Jumlah pose unik, pengaturan Blender, penyebab pasti bintik halus, serta level LUFS sumber belum diukur. Diagnosis teknis perlu diuji pada berkas kerja dan hasil render sebelum kompresi.

### A. Dikira Jadi Artis!

| Detik | Yang terlihat atau terdengar | Arahan revisi |
|---|---|---|
| 0–11 | Di kantor, Bimo dan rekannya berdiri berdampingan. Kabar syuting, rasa bangga, dan instruksi datang pagi disampaikan lewat dialog. | Beri rekan Bimo lembar jadwal syuting. Bimo mendekat, membaca kata “IKLAN”, lalu membetulkan peci di pantulan monitor. Penonton langsung melihat salah pahamnya. |
| 11–22 | Di taman, Bimo menyapa penggemar. Banyak gambar kembali ke dua tokoh yang menghadap depan. | Perlihatkan sasaran lambaian. Ambil dari belakang bahu Bimo, lalu buka gambar ke bangku kosong. Seorang petugas kebersihan yang kebetulan lewat membalas lambaian dengan bingung. |
| 22–33 | Di pantai ada perahu dan pohon kelapa. Dialog menyebut kru sudah menunggu. Petunjuk lokasi syuting kurang kuat pada gambar ini. | Akhiri taman dengan papan arah “Lokasi syuting”. Di pantai, tunjukkan tripod, kru yang mengatur reflektor, dan tanda posisi di pasir. Pertahankan arah jalan Bimo. |
| 33,5–36 | Botol Fresh Lemon tampil besar di podium. Warna dan label terbaca. | Pertahankan gambar ini. Awali dengan tatapan Bimo ke podium agar penonton melihat objek yang membuatnya terkejut. |
| 37–45 | Rekan menjelaskan tugas Bimo. Saat Bimo mengeluh kalah terkenal, tangannya kosong dan botol keluar dari gambar. | Kembali ke sudut yang memuat podium. Bimo mengambil botol, memutar label ke kamera, lalu menatap botol seolah menunggu jawaban. Beri jeda sebelum rekannya tertawa. |
| 45,8–48,9 | Kedua tokoh dan tulisan merek menutup video. Tulisan “Segarnya Bikin Ketagihan!” bersamaan dengan sulih suara “Teman segar untuk setiap aktivitasmu”. | Tampilkan botol di depan dengan kedua tokoh sebagai pendukung. Pilih satu slogan untuk teks dan suara. Sisakan waktu membaca setelah kata terakhir. |

**Catatan suara.** Perbedaan suara Bimo, rekan, dan narator membantu. Pembacaan “Serius?” terasa terburu-buru. Tawa di bagian akhir terdengar seperti suku kata yang dibaca satu per satu. Rekam ulang dua potongan itu secara terpisah. Gunakan satu cara pelafalan merek untuk narator dan Bimo. Tambahkan bunyi langkah pasir, ombak jauh, dan tepuk papan adegan supaya perpindahan ruang terdengar.

### B. Warung Sebelah Laris!

| Detik | Yang terlihat atau terdengar | Arahan revisi |
|---|---|---|
| 0–4 | Bang Oji melihat ke samping. Sekitar detik 3 tampak beberapa pembeli membelakangi kamera di depan Mak Ijah. Harga Rp5.000 mendukung konflik. | Buka dengan dua gerobak dalam satu bidang atau sambung tatapan Oji ke antrean. Buat pembeli pertama menerima mangkuk, pembeli kedua menyiapkan uang, pembeli ketiga maju setengah langkah. |
| 5–10 | Oji memiringkan kepala. Sekitar detik 7 pangsit jatuh ke mangkuk. Hubungan mangkuk itu dengan pelanggan yang diintip masih bisa diperjelas. | Sisakan bahu Oji di tepi gambar dan tangan pembeli di sisi lain. Arahkan pupil Oji ke pangsit. Potong kembali ke alis terangkat saat ia mendapat ide. |
| 11–17,5 | Pangsit kuning menumpuk dengan bentuk cukup seragam. Sekitar detik 17, papan atas terpotong di kanan dan teks “beli?” mengenai papan bawah. | Bentuk kulit pangsit tipis terlipat dengan tepi tidak rata. Variasikan orientasi lima buah. Tahan gambar warung sepi setelah yang kelima. Geser kamera agar satu papan utuh dan pindahkan takarir ke ruang kosong. |
| 18–23 | Mak Ijah mengajak Oji mencoba kuah. Sekitar 21,5 detik sendok sudah menyentuh bibir. Genggaman tangan masih membulat. Saat berkedip mata tampak sangat pipih. | Pertahankan aksi mencicipi. Pisahkan ibu jari dan telunjuk pada gagang, tutup mata dengan kelopak, tahan napas sejenak, lalu buka mata dan kendurkan bahu. Tambahkan bunyi sendok dan seruput pendek. |
| 25–30 | Oji memesan dua. Sekitar detik 28 keduanya berada di belakang meja Mak Ijah dengan satu mangkuk di tengah. Posisi ini membuatnya tampak ikut berjualan. | Tempatkan Oji di sisi pembeli. Ia menunjukkan dua jari. Mak Ijah menggeser mangkuk kedua ke samping mangkuk pertama. Ini sudah menyampaikan perubahan dari pesaing menjadi pelanggan. |
| 31–34 | Mangkuk besar di latar hijau tua, merek dan slogan terpisah dengan baik. | Jadikan penutup ini acuan komposisi produk. Pertahankan kontras dan ruang untuk teks. Perhalus uap dan sorotan kuah. |

**Catatan gambar dan suara.** Bintik halus lebih jelas pada pipi Oji, dinding, kanopi, dan meja dibandingkan video Bimo. Periksa tiga gambar sumber yang sama sebelum dan sesudah ekspor dengan metode di bagian 8. Suara dialog cukup menonjol. Bunyi transisi dan denting terdengar lebih jelas daripada suasana warung. Utamakan suara yang berasal dari aksi, seperti pangsit jatuh dan sendok menyentuh mangkuk.

### Urutan perbaikan menurut dampak

| Prioritas | Perubahan pertama | Bukti berhasil |
|---|---|---|
| P0 · Cerita | Sambungkan tatapan, objek, sentuhan dan reaksi. Tegaskan siapa tokoh utama. | Tanpa suara dan takarir, penonton memahami Bimo kalah sorotan dari botol serta Oji menjadi pembeli. |
| P0 · Akting | Bedakan bentuk tangan, gerak kelopak, arah pupil, dan tumpuan kaki. | Pada tampilan dekat, jari benar-benar memegang benda, mata tetap bulat saat kelopak turun, kaki tertanam. |
| P1 · Pemeran | Bangun identitas orang per peran dan beri pemain latar kegiatan berbeda. | Tokoh utama tetap dapat ditunjuk saat gambar diperkecil dan warnanya dihilangkan. |
| P1 · Suara dan teks | Ubah subtitle menjadi frasa utuh, pisahkan suara tokoh dan bunyi lokasi. | Kalimat pertama terdengar jelas di ponsel dan papan warung terbaca. |
| P1 · Kebersihan gambar | Bandingkan render sumber, hasil denoise dan MP4. | Detail ujung rambut, jari, tulisan, dan permukaan pipi stabil saat diputar. |
| P2 · Skala | Uji jumlah aktor dan resolusi secara bertahap. | Ada catatan waktu, memori, ukuran berkas dan kualitas sebelum memilih profil final. |

## 2. Dua versi suntingan yang bisa dicoba

Berikut usulan naskah baru. Ucapan sengaja dipadatkan agar gerak dan ekspresi punya waktu. Pertahankan versi lama sebagai pembanding. Waktu dihitung dari awal masing-masing versi baru.

### A. Dikira Jadi Artis! · 36 detik

| Detik | Gambar dan gerakan | Dialog dan bunyi |
|---|---|---|
| 0–4 | Kertas syuting masuk dari kiri. Alis Bimo terangkat saat melihat namanya. | Rekan — “Bimo, besok ikut syuting iklan, ya.” Kertas berdesir. |
| 4–8 | Bimo membetulkan peci di monitor gelap, lalu melatih senyum. | Bimo — “Akhirnya… bakatku ketahuan!” |
| 8–13 | Di taman ia melambai lebar. Kamera berbalik ke bangku kosong. Petugas kebersihan membalas ragu. | Bimo — “Terima kasih, penggemarku!” Bunyi sapu berhenti. |
| 13–18 | Papan arah membawa kita ke pantai. Kru memanggil dari sisi tripod. Bimo berjalan melewati tanda lantai. | Rekan — “Bim, ditunggu!” Bimo — “Bintangnya baru datang.” |
| 18–22 | Kru menggeser reflektor dari wajah Bimo ke podium. Bimo mengikuti cahaya dengan mata. | Sutradara di luar gambar — “Geser dikit, Mas. Bintangnya di belakang.” |
| 22–25 | Potong ke botol, tahan label menghadap lensa. | Penyiar — “Fresh Lemon!” Musik berhenti sesaat setelah nama produk. |
| 25–30 | Bimo mengangkat botol setinggi mata. Ia melihat botol, lalu melirik kamera. | Bimo — “Lho… aku pemeran pendamping botol?” |
| 30–33 | Rekan mengangguk. Bimo segera berpose menjual produk. | Rekan, menahan tawa — “Nah, sekarang senyum!” Klik kamera. |
| 33–36 | Label mengisi tengah, Bimo mengacungkan ibu jari dari samping. | Penyiar dan teks — “Fresh Lemon. Segarnya bikin senyum.” |

**Kunci kontinuitas** — Satu botol dengan ID tetap. Statusnya berpindah dari podium ke tangan Bimo. Di penutup, kamera mendekati botol di tangannya. Jangan memunculkan salinan kedua di podium.

### B. Warung Sebelah Laris! · 34 detik

| Detik | Gambar dan gerakan | Dialog dan bunyi |
|---|---|---|
| 0–4 | Dua tanda Rp5.000. Di satu sisi antrean bergerak, di sisi Oji kursi kosong. | Oji — “Sama-sama lima ribu. Kok yang laris di sana?” |
| 4–8 | Dari balik bahu Oji terlihat Mak Ijah menaruh pangsit di mangkuk pelanggan. | Oji, pelan — “Oh… bonus pangsit!” Bunyi renyah. |
| 8–14 | Pagi berikutnya. Pangsit pertama sampai keempat masuk cepat, yang kelima nyaris jatuh. Oji menangkapnya. | Oji — “Kalau aku kasih lima?” Lima bunyi renyah dengan aksen terakhir. |
| 14–18 | Oji menanti dengan senyum lebar. Pelanggan lewat ke gerobak sebelah. Senyumnya turun. | Oji — “Kok masih sepi?” Suara langkah menjauh. |
| 18–21 | Mak Ijah memberi isyarat. Oji melepas celemek dan pindah ke sisi pembeli. | Mak Ijah — “Ji, coba kuahnya dulu.” |
| 21–24 | Sendok menyentuh bibir, mata terpejam, bahu turun. Oji menatap kembali kuahnya. | Bunyi sendok, seruput kecil, lalu hening sejenak. |
| 24–28 | Oji mengangkat dua jari. Mak Ijah menahan senyum. | Oji — “Wah, gurih! Mak, saya pesan dua.” |
| 28–31 | Mangkuk kedua bergeser masuk. Oji menarik kedua mangkuk ke arahnya. | Mak Ijah — “Buat siapa satunya?” Oji — “Saya juga.” |
| 31–34 | Mangkuk bakso memenuhi bagian tengah, uap tipis lewat di depan latar gelap. | Penyiar — “Bakso Mak Ijah. Kuah gurih, senyum hangat.” |

**Uji suntingan** — Matikan narasi penjelas di kedua versi. Jika hubungan sebab dan akibat hilang, perbaiki gambar yang menunjukkan penyebabnya. Tambahkan narasi hanya untuk informasi yang mahal atau sulit divisualkan, misalnya lompatan waktu panjang.

## 3. Alur produksi dari ide sampai tayang

**Prinsip utama** — Mulai dari satu kalimat yang bisa digambar. Contohnya, “Raka menendang bola terlalu jauh, satpam menghentikannya sambil tetap mencatat, lalu Raka ingin merekrutnya jadi kiper.” Semua karakter dan lokasi harus membantu penonton memahami salah satu bagian kalimat ini.

| Tahap | Pekerjaan agen | Hasil yang harus tersedia sebelum lanjut |
|---|---|---|
| 01 · Brief | Catat audiens, durasi, rasio, nada, tokoh utama, tujuan, hambatan, kejutan akhir dan hal wajib tampil. | `brief.md` dengan satu kalimat cerita dan batas produksi |
| 02 · Alur | Buat pembuka, masalah, usaha, perubahan dan penutup. Tentukan bukti visual tiap bagian. | `beats.json` dengan keadaan sebelum dan sesudah |
| 03 · Pemeran dan ruang | Pilih peran, ciri bentuk, suara, lokasi, properti, jalur jalan dan arah lihat. | `cast.json`, `sets.json`, `props.json` dan denah sederhana |
| 04 · Naskah | Tulis dialog per giliran, maksud tersembunyi, jeda, dan tindakan pendengar. | `script.md` dan daftar ucapan ber-ID |
| 05 · Suara awal | Buat atau impor WAV per ucapan. Dengarkan, perbaiki pelafalan dan ukur panjang sebenarnya. | `dialogue/` dan `cues.json` berisi awal, akhir dan pembicara |
| 06 · Storyboard | Tetapkan ukuran gambar, arah pandang, aksi, kontak, dan posisi takarir. Pakai model kasar untuk pratinjau bergerak atau *animatic*. | `shots.json` dan `animatic.mp4` yang lulus uji tanpa suara |
| 07 · Aset Blender | Bangun bentuk karakter, kerangka penggerak, ekspresi, pakaian, lokasi dan alat peraga. | Berkas `.blend`, tampak beberapa sudut dan pose uji |
| 08 · Animasi | Atur pose kunci, lintasan kaki dan tangan, tatapan, gerak bibir, reaksi, lalu pemain latar. | Pratinjau gerak dan catatan kontak per pengambilan gambar |
| 09 · Cahaya dan render | Bandingkan sampel gambar, uji potongan tersulit, lalu render per pengambilan gambar. | Urutan frame, laporan durasi render, memori dan masalah visual |
| 10 · Pascaproduksi | Campur dialog, suasana, efek dan musik. Susun takarir dari waktu suara final. | Master bersih, versi bertakarir, SRT, trek audio terpisah dan laporan pemeriksaan |

**Aturan revisi** — Jika ucapan berubah panjang, hitung ulang waktu ucapan berikutnya, gerak bibir, reaksi, efek, takarir dan batas gambar yang terdampak. Jika hanya musik berubah, cukup campur dan ekspor ulang audio. Jika tangan menembus botol, revisi pengambilan gambar itu beserta sambungan masuk dan keluarnya. Simpan versi sebelumnya.

### Formulir ide yang dapat diisi ulang

```text
Judul kerja       = ...
Penonton dan nada = ...
Durasi dan layar  = 30 detik, vertikal 9:16
Tokoh utama       = ... ingin ...
Hambatan          = ...
Pilihan tokoh     = ...
Akibat yang tampak = ...
Kejutan akhir     = ...
Tokoh pendukung   = nama, fungsi, ciri, aksi
Pemain latar      = jumlah awal, kegiatan, waktu reaksi
Lokasi dan waktu  = tempat utama, jalur masuk, tempat tujuan, jam
Benda penting     = pemilik awal, kontak, keadaan akhir
Suara dan musik   = pembicara, gaya, jeda, suasana, aksen
Penutup           = gambar terakhir dan kalimat yang diingat
Batas produksi    = perangkat, waktu render, aset yang disetujui
```

## 4. Membangun karakter langsung di Blender

### Terjemahkan gambar anak menjadi keputusan desain

Gunakan gambar sebagai acuan proporsi, bahan, ekspresi, dan arah cahaya. Buat karakter orisinal yang dapat diputar, dipose dan diterangi dari berbagai sudut. Kotak-kotak latar dan tulisan diagonal pada acuan tidak perlu masuk ke aset.

| Ciri yang menarik pada gambar | Cara menerapkannya pada karakter baru | Tes pemeriksaan |
|---|---|---|
| Kepala besar, pipi berisi, dagu kecil | Untuk anak, mulai sekitar 3–3,5 tinggi kepala per tubuh. Bentuk wajah dengan kontur pipi dan rahang. Untuk dewasa, coba 4–5 tinggi kepala dan bahu lebih lebar. | Anak dan dewasa dapat dibedakan saat berdiri berdampingan meski memakai warna serupa. |
| Iris cokelat, pantulan kecil, alis tebal | Bentuk bola mata, iris, pupil, alis dan kelopak terpisah. Arahkan ke satu sasaran di ruang 3D. | Saat melihat bola di tanah, kedua mata sepakat ke arah yang sama dan kelopak mengikuti. |
| Rambut cokelat dengan arah yang jelas | Bangun massa rambut utama lebih dulu. Tambah rumpun melengkung dengan ujung meruncing, satu jambul khas dan variasi kilap. | Siluet tetap khas dari samping. Tidak muncul garis berkelip pada jarak menengah. |
| Telunjuk terangkat dan bahu tidak sejajar | Bentuk ibu jari berlawanan dengan empat jari. Buat pose telapak terbuka, menunjuk, menggenggam, dan dua jari. | Gerakan “dua porsi” dan “tunggu” terbaca tanpa dialog. |
| Baju oranye, tali ransel biru, alas sepatu putih | Buat jahitan utama, ujung lengan, tali yang mengikuti bahu, panel dan sol sepatu. Bedakan kilap kain, karet, kulit dan mata. | Pakaian mengikuti siku dan bahu. Tali tetap menempel saat lari. |
| Pencahayaan lembut dan telapak berpijak | Arahkan cahaya utama lebar dari atas samping, beri pantulan lembut, dan bayangan kontak di bawah telapak. | Hidung dan pipi memiliki volume, tanpa bayangan pekat yang menutupi mata. |

Angka proporsi adalah titik awal artistik. Kunci desain melalui gambar tampak depan, tiga perempat, samping dan belakang, lalu bandingkan semua tokoh pada garis lantai yang sama.

### Perpustakaan peran yang bisa ditambah

| ID contoh | Bentuk dan penanda | Cara bergerak dan berbicara | Fungsi cerita |
|---|---|---|---|
| `raka` | Anak, jambul menyapu kiri, kaus olahraga jingga bergaris toska, sepatu putih-jingga | Cepat mencondongkan badan sebelum berlari, akhir kalimat naik | Tokoh utama yang mengambil keputusan |
| `sari` | Anak, bob sebahu dengan jepit kuning, rompi biru, tubuh sedikit lebih tinggi | Menilai arah bola dulu lalu menunjuk, suara singkat dan tegas | Teman yang memberi peringatan |
| `bu_ratna` | Guru olahraga, wajah oval panjang, kerudung nila, peluit dan papan catatan | Tumpuan mantap, telapak terbuka, pelafalan jelas | Mengatur latihan dan menenangkan murid |
| `pak_darto` | Satpam, bahu lebar, dagu persegi lembut, seragam biru tua, buku kecil | Gerak hemat, pandangan tenang, jeda sebelum menjawab | Menghentikan bola dan memberi jawaban lucu |
| `bu_lina` | Orang tua murid, rambut disanggul, kacamata bundar, tas kanvas hijau | Membungkuk sedikit saat mendengar anak, suara hangat | Membawa informasi dari rumah atau menjemput |
| `pak_rt` | Dewasa lebih tua, pipi tirus, rambut beruban, batik sederhana, map | Membuka map sebelum mengumumkan sesuatu, artikulasi teratur | Mengajak warga kerja bakti atau membuka lomba |
| `bu_tini` | Petani, topi lebar, lengan panjang hijau pudar, sepatu kebun | Menguji air dengan ujung alat, bicara sambil menunjuk pematang | Membantu anak memahami sawah |
| `murid_01…08` | Variasi tinggi, garis rambut, tas, kacamata dan panjang lengan dalam satu aturan seragam | Dua berlatih, dua menunggu giliran, tiga menonton, satu mengambil kerucut | Memberi ukuran lapangan dan mengarahkan perhatian |

Peran di atas dapat ditukar, diperluas, atau tidak digunakan. Untuk pemeran baru, tetapkan tujuan, ciri bentuk, kebiasaan bergerak, suara dan satu hubungan dengan pemeran lama. **Bimo dan Bang Oji** berbagi banyak ciri seperti peci, kumis dan bentuk mata. Jika mereka adalah dua tokoh berbeda, berikan Oji rahang lebih lebar, celemek berkantong dan tubuh condong ke meja. Pertahankan kebiasaan Bimo membetulkan peci dan membusungkan dada. Jika keduanya sengaja diperankan maskot yang sama, catat satu identitas pemeran dan dua kostum peran.

### Prosedur pembangunan aset oleh agen

1. **Kunci identitas.** Simpan `character_id`, `asset_version`, `seed`, ukuran tubuh, profil wajah, model rambut atau kerudung, palet, sisi aksesori, kebiasaan gerak dan `voice_id`. Pisahkan identitas tetap dari kostum serta ekspresi tiap adegan. Simpan versi aset yang telah disetujui.
2. **Bangun geometri.** Gunakan Blender Python melalui `bpy` dan pembuat mesh yang dikendalikan parameter. Mulai dari bentuk anak dan dewasa yang berbeda. Rapikan aliran tepi di sekitar mulut, mata, siku dan lutut. Tambahkan volume pipi, telinga, hidung, alis, kelopak dan bagian dalam mulut. Tetapkan geometri dasar sebelum membuat variasi ekspresi.
3. **Pasang rig atau kerangka penggerak.** Gunakan kontrol pusat tubuh, panggul, tulang belakang, dada, leher, kepala, bahu, siku, pergelangan, jari, lutut, tumit dan ujung kaki. Gunakan IK untuk mempertahankan kontak tangan atau kaki pada target, FK untuk ayunan bebas. Atur arah tekuk lutut dan siku. Uji perpindahan kontrol tanpa lompatan pose.
4. **Buat kendali wajah.** Gunakan bentuk perubahan wajah atau *shape keys* untuk alis kiri dan kanan, kelopak atas dan bawah, pipi, sudut bibir, rahang dan bentuk bunyi. Pertahankan bentuk bola mata saat berkedip. Buat enam ekspresi dasar, yaitu netral, senang, khawatir, bingung, terkejut, dan lega.
5. **Pasang pakaian dan benda.** Sesuaikan bobot deformasi pakaian. Siapkan titik `hand.R.grip`, `hand.L.grip`, `mouth.sip`, `foot.R.sole` dan `back.bag`. Simpan titik pasangan pada gagang sendok, leher botol dan permukaan bola. Untuk pakaian longgar, mulai dari tulang tambahan dan koreksi bentuk saat membungkuk.
6. **Buat uji gerak.** Putar karakter, beri pose berjalan, jongkok, menoleh, menunjuk, mengambil benda dan berbicara. Periksa dari depan serta samping. Perbaiki bahu terlipat, telapak melayang, bibir terbuka ketika diam dan rambut menembus kepala.
7. **Simpan aset yang dapat disunting.** Contoh `assets/characters/raka/v001/raka.blend` dengan koleksi geometri, rig, kontrol dan bahan yang jelas. Simpan gambar acuan pose, daftar kendali, ukuran dan lisensi aset pendukung bersama versi. Pastikan berkas dapat dibuka kembali dan dirender dari sudut lain tanpa gambar karakter tempelan.

### Mengelola lebih dari dua tokoh

Pisahkan **jumlah pemeran dalam cerita**, **jumlah yang terlihat**, dan **jumlah yang perlu akting rinci pada saat yang sama**. Mulai dari satu pemeran yang memandu perhatian. Pendengar tetap bereaksi. Jumlah berikut adalah skenario uji. Kapasitas aktual perlu diukur.

| Lapisan | Contoh pada gambar lebar berisi 12 orang | Cara menghemat beban |
|---|---|---|
| Depan | Raka dan Sari | Kerangka lengkap, kontrol wajah, mata, jari, suara dan kontak |
| Tengah | Bu Ratna dan Pak Darto | Kerangka tubuh mandiri, gerak terarah, kendali wajah aktif saat tampak dekat |
| Belakang | Delapan murid | Bentuk lebih ringan, beberapa variasi siklus dan jeda berbeda, tanpa simulasi kain penuh |

Gunakan data mesh dan bahan bersama untuk bagian yang identik. Pakai *collection instance* untuk benda berulang seperti bangku, rumpun padi dan kelompok statis. Untuk dua murid yang perlu menoleh pada waktu berbeda, berikan kontrol pose atau animasi terpisah. Pastikan perubahan ekspresi satu tokoh tidak mengubah semua pemakai data wajah yang sama. Pertahankan ID, pakaian dan posisi saat berpindah dari model ringan ke tampilan dekat.

**Tes penting** — Hentikan pemutaran pada gambar ramai, kecilkan hingga lebar 270 piksel, lalu tutup teks. Jika mata tertarik ke pemain latar lebih dulu, kurangi kontras, gerak atau ukuran mereka. Tambah jumlah orang hanya jika fungsi adegan masih terbaca.

### Contoh permintaan otomatis untuk satu gambar ramai

**Masukan kreator** — “Saat pelajaran olahraga di lapangan, Raka siap menendang. Sari menunggu di dekatnya, Bu Guru meniup peluit, satpam mencatat di pos dan delapan anak menunggu giliran.”

Agen menerjemahkan kata “Bu Guru” ke profil Bu Ratna untuk episode ini. Jika profil belum ada, agen membangun geometri dan rig dari peran guru olahraga, mencatat ciri pembeda, lalu menyimpan versi baru. “Delapan anak” menghasilkan delapan ID stabil yang berbeda. Setiap ID mempunyai tempat berdiri dan aksi. Contoh data untuk menguji tata letak S01 berikut perlu dihubungkan ke pembuat aset dan set.

```json
{
  "version": 8,
  "shot_id": "S01",
  "frames": [0, 72],
  "set_id": "school_field",
  "connected_sets": ["school_gate"],
  "story_lead": "raka",
  "visual_focus": "raka",
  "cast_placements": [
    {"id": "raka", "anchor": "kick_mark", "action": "place_ball"},
    {"id": "sari", "anchor": "waiting_mark", "action": "watch_raka"},
    {"id": "bu_ratna", "anchor": "sideline", "action": "signal_start"},
    {"id": "pak_darto", "anchor": "inside_gate", "action": "write"}
  ],
  "crowd": {
    "role": "murid",
    "seed": 428,
    "wardrobe": "school_sports",
    "groups": [
      {"ids": ["murid_01", "murid_02"], "zone": "warmup", "action": "stretch", "offset_frames": [0, 9]},
      {"ids": ["murid_03", "murid_04"], "zone": "queue", "action": "wait_turn", "offset_frames": [7, 2]},
      {"ids": ["murid_05", "murid_06", "murid_07"], "zone": "bench", "action": "watch_raka", "offset_frames": [1, 6, 13]},
      {"ids": ["murid_08"], "zone": "equipment", "action": "pick_cone", "offset_frames": [14]}
    ]
  }
}
```

**Rincian untuk pengembang** — Perluas setiap grup ke satu daftar aktor sebelum animasi. Gunakan nomor variasi tetap yang diturunkan dari identitas proyek dan ID pemain. Pilih kombinasi proporsi, rambut, aksesori dan kebiasaan yang belum terpakai di kelompok itu. Setiap zona menyediakan titik berdiri berbeda. Tentukan posisi awal saat aksi belum dimulai. Jeda dihitung dari awal S01 dan dipasangkan berurutan dengan tiap ID. Setelah diperluas, periksa 12 ID unik, jalur bola kosong, pemain terlihat di kamera, serta tidak ada tangan atau kaki berimpitan. Hasil perluasan disimpan agar render ulang mempertahankan orang yang sama.

## 5. Lokasi, kamera, dan gerak yang terbaca

### Bangun set sebagai ruang yang bisa dipakai berulang

| Set | Penanda tempat | Jalur aksi dan suasana |
|---|---|---|
| `classroom` | Papan tulis, meja berkelompok, tas, pintu ke koridor | Bu Guru berpindah dari papan ke meja Raka. Sari berbalik untuk melihat hasil kerja. Suara pensil, kipas dan bel jauh. |
| `school_field` | Garis kapur, gawang kecil, kerucut latihan, tiang bendera, pohon peneduh | Tentukan jalur lari, lintasan bola dan batas aman penonton. Bayangan pohon bergerak lembut. |
| `school_gate` | Pos satpam, bangku, meja pencatatan, gerbang dan papan nama | Letakkan pos menghadap lapangan. Sisakan ruang untuk gerakan kaki satpam dan siswa yang mendekat. |
| `home_terrace` | Sandal berpasangan, pagar, tanaman pot dan kursi teras | Orang tua menyerahkan bekal, anak menutup ransel dan berangkat. Suara resleting dan pintu. |
| `rice_field` | Petak padi, pematang, aliran irigasi, gubuk kecil dan garis pepohonan | Bangun jalur pematang yang benar-benar bisa diinjak. Variasikan tinggi rumpun dan gelombang angin per kelompok. Suara air mengikuti jarak kamera. |
| `rt_courtyard` | Balai, papan kegiatan, kursi dan meja pendaftaran | Pak RT mengarahkan warga ke kelompok kerja. Dua orang membawa alat, anak-anak memperhatikan. |
| `bakso_street` | Dua gerobak, papan harga, meja, kursi, tempat mangkuk | Tandai sisi penjual, sisi pelanggan dan jalur antre. Jaga agar orang dapat pindah gerobak tanpa menembus meja. |

Setiap lokasi menyimpan titik masuk dan keluar, permukaan lantai, arah matahari, batas pergerakan, titik kontak benda, lokasi mikrofon suasana dan posisi pemain. Tampilkan lokasi baru bila tujuan tokoh atau informasi penonton berubah. Untuk cerita sekolah, sawah dapat terlihat dari balik pagar. Perjalanan ke sawah layak mendapat adegan tersendiri jika cerita memang tentang irigasi.

### Tata kamera vertikal

- Mulai gambar lebar untuk menjelaskan ruang. Susun kerumunan dalam kedalaman dan diagonal. Sisakan pemisah antara kepala tokoh utama dan pemain di belakang.
- Gunakan gambar sedang tiga perempat untuk percakapan. Letakkan sebagian bahu lawan bicara di tepi saat perlu menegaskan arah lihat. Sisakan ruang di hadapan wajah.
- Gunakan tampilan dekat untuk keputusan dan reaksi, lalu sisipan detail untuk benda yang mengubah cerita. Kembalikan penonton ke gambar yang menunjukkan akibat.
- Pertahankan kamera pada sisi yang sama dari garis percakapan atau lintasan bola. Jika perlu berpindah sisi, gunakan gambar netral yang menunjukkan arah baru terlebih dahulu.
- Sebagai uji awal pada sensor dan pengaturan bingkai yang sama, coba lensa 28–35 mm untuk lokasi, 40–55 mm untuk dialog dan 65–85 mm untuk detail. Lihat hasil bingkai vertikal aktual. Mundurkan kamera jika wajah terdistorsi.
- Gerakkan kamera karena ada hal yang perlu diikuti atau ditunjukkan. Hentikan gerak sebelum lelucon visual. Hindari latar yang terlalu kabur saat posisi gerbang atau antrean menentukan cerita.

### Contoh menyutradarai gerakan pada 24 fps

| Aksi | Pose persiapan | Kontak atau perubahan | Gerak setelahnya |
|---|---|---|---|
| Melihat orang datang | Mata bergerak lebih dahulu sekitar 2–3 frame | Kepala menyusul, bahu berputar jika sudut besar | Beri jeda sebelum bicara. Pendengar tetap melihat sasaran. |
| Menunjuk | Berat bergeser ke satu kaki, siku mulai naik | Telunjuk memanjang, ibu jari terbuka, tiga jari lain melipat | Tahan arah cukup lama agar penonton menemukan objek, lalu rilekskan tangan. |
| Berjalan | Panggul berpindah ke kaki penopang | Kaki mendarat, menahan berat, lalu mendorong dari ujung | Tangan berayun berlawanan arah, tas tertinggal sedikit lalu mereda. |
| Mengangkat botol | Mata melihat leher botol, telapak membuka | Jari menutup. Alihkan pengendali botol dari podium ke tangan sambil mempertahankan transformasi dunia. | Siku mengangkat, pergelangan memutar label. Beri waktu untuk membaca. |
| Mencicipi kuah | Sendok masuk kuah lalu diangkat tetap mendatar | Kepala maju sedikit, bibir menyentuh tepi sendok, isi berkurang | Sendok turun, bahu rileks, mata terbuka. Baru setelah itu ucapan dimulai. |

Gunakan pose kunci yang punya tujuan, lalu haluskan jarak dan kecepatan di antaranya. Telusuri lintasan pergelangan dan ujung kaki. Hindari semua bagian tubuh mulai dan berhenti pada frame yang sama. Beri pendengar kegiatan kecil yang sesuai emosi. Saat tokoh sedang berpikir, diam sejenak dapat lebih kuat daripada terus mengangguk.

## 6. Contoh episode Siapa yang Jaga Gerbang

**Judul tayang — “Siapa yang Jaga Gerbang?”**  
Komedi sekolah · 30 detik · 24 fps · 720 frame · 1080 × 1920 sebagai target uji

**Raka ingin mencetak gol.** Tendangannya meleset, tetapi Pak Darto menghentikan bola dengan santai. Raka mendapat ide untuk merekrut penjaga gawang terbaik di sekolah. Jawaban Pak Darto mengembalikan kita ke tugasnya menjaga gerbang.

**Peta ruang.** Dalam gambar pembuka, Raka dan Sari di kiri, gawang latihan di tengah, Bu Ratna di tepi lapangan. Pos Pak Darto ada di kanan, beberapa meter di belakang sisi luar tiang gawang. Gerbang tertutup. Bola menggelinding ke kanan di dalam pagar. Delapan murid menunggu di luar jalur bola. Pohon dan sawah tampak jauh di balik pagar. Seragam jingga dan jambul Raka menjadi penanda fokus. Ranselnya ditinggal di bangku selama latihan.

### Daftar gambar, naskah, dan suara

| ID | Detik | Gambar dan tindakan | Ucapan serta suara |
|---|---:|---|---|
| S01 | 0–3 | Gambar lebar dari tepi lapangan. Raka meletakkan bola. Gawang dan pos terlihat bersamaan. Bu Ratna memberi isyarat mulai. | Bu Ratna — “Raka, giliranmu!” Suasana sekolah, satu peluit pendek setelah ucapan. |
| S02 | 3–6 | Sejajar mata Raka. Ia mengincar sudut gawang, mundur dua langkah lalu menyeringai ke Sari. | Raka — “Lihat, ya. Pojok kanan!” Musik ringan masuk. |
| S03 | 6–9 | Dari samping. Kaki kiri menumpu, kaki kanan menendang. Bola melewati sisi luar tiang. Sari menoleh. | Tendangan, lalu Sari — “Rak, kelewatan!” |
| S04 | 9–11 | Kamera rendah mengikuti bola yang menggelinding ke kanan. Sepatu Pak Darto muncul di tepi kanan. | Gesek rumput ke paving. Musik diputus sesaat sebelum kaki bergerak. |
| S05 | 11–14 | Gambar tiga perempat memperlihatkan wajah, buku dan kedua kaki Pak Darto. Ia menghentikan bola dengan telapak kanan sambil terus menulis. | Bunyi sepatu menahan bola, lalu gesekan pena. Tanpa dialog. |
| S06 | 14–16 | Kembali ke Raka. Mulut terbuka sedikit. Sari menatap Raka. Dua murid di belakang baru ikut menoleh. | Tarikan napas kecil. Tahan jeda agar penonton menangkap kelucuannya. |
| S07 | 16–20 | Raka berlari mendekat dan memperlambat langkah. Telunjuknya mengarah ke gawang, matanya ke Pak Darto. | Raka — “Pak! Mau jadi kiper tim kami?” |
| S08 | 20–22 | Dari balik bahu Raka. Pena berhenti. Pak Darto mengangkat alis, lalu melihat ke arah gawang. | Pak Darto — “Boleh…” Beri jeda sebelum syaratnya. |
| S09 | 22–27 | Kamera sedikit melebar. Pak Darto menunjuk gerbang dengan pena. Raka mengikuti arah pena. | Pak Darto — “Tapi kalau Bapak jaga gawang, siapa yang jaga gerbang?” |
| S10 | 27–30 | Raka mengangkat tangan setengah, sadar, lalu menurunkannya. Sari tertawa. Pak Darto menggulirkan bola kembali ke kiri. | Raka — “Eh… iya juga.” Tawa ringan, bola bergulir, musik selesai. |

**Mengapa 12 orang tetap terbaca** — Semua tokoh muncul bersama pada S01 untuk menjelaskan tempat. S02–S04 mengarahkan perhatian ke keputusan Raka dan lintasan bola. S05 memberi Pak Darto ruang untuk satu aksi penting. S06 mengembalikan cerita pada Raka. Bu Ratna dan murid lain tidak perlu ikut berbicara saat lelucon berlangsung.

### Uji lima detik pertama yang perlu dibuat · S05 dan S06

Uji memakai potongan detik 11–16. Tabel memakai nomor frame mulai dari nol dan mencantumkan frame pertama serta terakhir yang terlihat. Jadi, 264–383 berisi 120 frame. Dalam JSON rentang yang sama ditulis `[264, 384)` karena batas akhirnya eksklusif. Bila Blender dimulai dari frame 1, gunakan frame 265 sampai 384.

| Frame produksi | Tindakan | Bukti yang diperiksa |
|---|---|---|
| 264–271 | Bola masuk dari kiri. Pena bergerak. Pak Darto melirik singkat dari sudut mata. | Arah bola sama dengan akhir S04. Buku dan tangan tidak menutup wajah. |
| 272–283 | Berat tubuh bergeser ke kaki kiri. Kaki kanan naik sedikit di atas lintasan. | Telapak kiri tidak bergeser. Pinggul dan lutut menopang bobot. |
| 284–291 | Sol kanan menyentuh sisi atas bola, mengikuti sedikit jarak gelinding, lalu menghentikannya. | Bunyi kontak mulai di frame 284. Bola tidak menembus sol, memantul tiba-tiba atau terus berputar. |
| 292–335 | Kaki tetap di atas bola. Darto kembali fokus menulis. | Tangan terus bekerja, posisi buku konsisten. Jeda tenang terbaca. |
| 336–347 | Pindah ke Raka. Matanya membesar sebelum rahang turun. | Raka melihat ke kanan, menuju satpam di luar gambar. |
| 348–383 | Sari menoleh ke Raka. Dua teman bereaksi bergiliran. | Reaksi murid memperkuat ekspresi Raka. Perhatian tetap pada wajahnya. |

**Catatan gerak bola** — Gunakan satu lintasan untuk posisi dan putaran. Ketika menggelinding tanpa selip, sudut putar dalam radian mengikuti jarak tempuh dibagi jari-jari. Selama pengereman, kurangi laju translasi dan putaran bersama. Simpan posisi akhir untuk S07–S09. Pada S10 kaki melepaskan dan mendorong bola kembali, sehingga perubahan arah punya penyebab.

### Tiga cara menggunakan kembali aset

| Cerita tambahan | Tokoh dan tempat | Rangkaian bukti visual |
|---|---|---|
| Bekal yang tertukar | Raka, Sari, Bu Ratna dan Bu Lina di teras serta kelas | Dua kotak serupa masuk ke tas yang keliru. Saat dibuka, catatan kecil menyebut nama Sari. Mereka bertukar kembali di meja. |
| Airnya ke mana? | Sari, Bu Tini, Pak RT dan warga di sawah | Satu petak kering. Sari mengikuti arah aliran, menemukan tumpukan daun di saluran. Orang dewasa membersihkannya. Air mencapai petak terakhir. |
| Kursi Pak RT hilang | Pak RT, satpam, orang tua dan murid di balai | Ada celah selebar kursi di barisan depan. Jejak geser menuju meja pendaftaran. Di sana kursinya dipakai seorang nenek. Pak RT mengambil kursi tambahan untuk dirinya. |

## 7. Dialog, pengisi suara, musik latar dan takarir

### Pecah suara menjadi jalur yang dapat diperbaiki

| Jalur | Isi | Arahan praktis |
|---|---|---|
| `DX` | Ucapan satu berkas per giliran | Pertahankan suara tetap per karakter. Simpan WAV bersih tanpa musik dan efek. Contoh `S07_raka_01.wav`. |
| `VO` | Narator atau penyiar | Gunakan untuk perubahan waktu, informasi penting atau pesan penutup. Biarkan gambar menunjukkan reaksi. |
| `AMB` | Suasana per tempat | Pertahankan suara dasar antarpergantian kamera di tempat yang sama. Bedakan kelas, lapangan, pasar, pantai dan sawah. |
| `SFX` | Bunyi benda dan langkah | Pasang pada frame kontak. Pilih bahan yang sesuai, misalnya sol di paving, logam di mangkuk atau botol di meja. |
| `MX` | Musik instrumental orisinal atau berlisensi | Buat ruang bagi percakapan. Beri motif ringan untuk persiapan dan satu aksen untuk hasil tindakan. Simpan sumber dan izin penggunaan. |

**Contoh arahan suara untuk episode sekolah**

- **Raka** bersemangat saat membidik, lalu terengah sebentar setelah berlari. Beri penekanan khusus pada kata “kiper”. Ucapkan “Eh… iya juga” lebih pelan sambil menurunkan tangan.
- **Sari** memberi peringatan spontan. Masuk setelah bola melewati tiang sehingga penonton tahu apa yang ia komentari.
- **Bu Ratna** memanggil cukup keras untuk lapangan terbuka, artikulasi jelas dan bersahabat. Pisahkan peluit dari ucapan.
- **Pak Darto** berbicara tenang. Beri tekanan berbeda pada “gawang” dan “gerbang”. Tahan sejenak setelah “Boleh…” agar tatapannya punya arti.

### Sinkronkan audio dan gerak mulut

1. Simpan teks tayang dan teks pelafalan secara terpisah. Misalnya tulisan “Rp5.000” dibaca “lima ribu rupiah”, sedangkan “Pak RT” dibaca “Pak er te”. Cek ulang pengucapan “Fresh Lemon” dalam satu uji suara pendek.
2. Gunakan rekaman atau TTS lokal yang tersedia. Untuk tawa, napas dan seruput, siapkan pengambilan terpisah. Dengarkan tiap kalimat sebelum mengunci waktunya. Jika suara yang diinginkan belum ada, beri status suara sementara dan sediakan jalur impor WAV.
3. Ukur durasi setiap WAV. Sisihkan ruang gerak masuk dan reaksi setelah ucapan. Jika terlalu panjang, pendekkan kalimat atau geser batas gambar. Hindari memotong suku kata terakhir.
4. Jika tersedia waktu fonem, petakan ke bentuk bibir, misalnya bibir tertutup untuk M/B/P, gigi ke bibir untuk F/V, rahang terbuka untuk A, melebar untuk I, membulat untuk U/O. Campur perpindahannya. Jika hanya ada amplitudo, gunakan pendekatan buka-tutup dari WAV pembicara aktif, beri batas gerak dan tandai sebagai mode sederhana.
5. Pisahkan sasaran animasi untuk tiap ucapan. Narasi di luar gambar, musik, tawa pemain lain dan efek tidak boleh menggerakkan mulut tokoh yang diam. Saat dua tokoh saling menyela, masing-masing memakai waktu WAV sendiri.
6. Uji kesesuaian dari awal, tengah dan akhir video. Periksa satu konsonan tertutup dan satu kontak benda per adegan penting. Sasaran awal untuk bunyi kontak ialah selisih maksimal satu frame.

### Rencana musik episode sekolah

| Waktu | Arah musik dan suasana |
|---|---|
| 0–3 dtk | Angin, murid jauh dan peluit. Biarkan panggilan Bu Ratna menjadi suara pertama yang jelas. |
| 3–9 dtk | Musik komedi instrumental ringan dengan petikan pendek dan perkusi lembut. Sisakan ruang untuk tendangan. |
| 9–11 dtk | Kurangi instrumen saat bola mendekati pos. Hentikan musik sebelum kontak. |
| 11–16 dtk | Pertahankan suasana lapangan pelan. Bunyi sol, pena dan napas mengambil peran komedi. |
| 16–27 dtk | Petikan singkat saat Raka mendekat, turun saat meminta Pak Darto jadi kiper, lalu diam menjelang jawaban. |
| 27–30 dtk | Aksen pendek setelah kata “gerbang”, tawa kecil, lalu akhiri bersama bola yang kembali. |

**Titik awal pencampuran.** Samakan kenyaringan dialog terlebih dahulu. Turunkan musik sekitar 4–8 dB saat ada dialog, lalu dengarkan apakah awal kata tetap terbaca. Sebagai sasaran internal awal, coba −16 LUFS terintegrasi dan puncak maksimal −1 dBTP untuk master stereo. Ukur lagi sesudah enkode AAC. Angka ini dapat disesuaikan untuk tujuan tayang dan tidak mewakili pengukuran kedua video. Uji dengan pengeras suara ponsel, headphone dan penjumlahan mono.

### Takarir yang mengikuti makna

- Tulis satu frasa bermakna per kemunculan, maksimal dua baris. Coba 12–16 karakter per detik sebagai awal. Beri tambahan waktu untuk nama, harga dan penonton usia sekolah.
- Gunakan huruf tebal yang tetap jelas saat diperkecil, isi terang, tepi gelap dan satu warna aksen. Sorot kata penting saja agar penonton masih memperhatikan wajah.
- Untuk 1080 × 1920, coba sisakan 8% di kiri, 14% di kanan, 10% di atas dan 20% di bawah. Periksa pada tampilan aplikasi tujuan. Pindahkan teks bila menutupi dagu, tangan, sendok, bola, label atau papan harga.
- Pada video warung, gabungkan fragmen “pelanggan Mak” dan “Ijah.” menjadi “pelanggan Mak Ijah.” Untuk keluhan Oji, tampilkan “Belum ada yang beli?” sebagai satu unit jika diucapkan sebagai pertanyaan. Sesuaikan tanda baca dengan rekaman.
- Simpan `id.srt` terpisah serta versi video bersih. Untuk sorotan kata dan posisi khusus, gunakan ASS atau komposisi teks saat ekspor.

Contoh dua baris takarir untuk S09. Waktu akhir menunggu rekaman sebenarnya.

```srt
1
00:00:22,000 --> 00:00:24,500
Tapi kalau Bapak jaga gawang,

2
00:00:24,500 --> 00:00:27,000
siapa yang jaga gerbang?
```

## 8. Gambar bersih, gerak halus, dan render Full HD

### Pisahkan empat jenis masalah

| Gejala | Cara membuktikan | Tindakan |
|---|---|---|
| Bintik pada pipi atau bayangan | Bandingkan frame asli sebelum denoise, setelah denoise, dan frame hasil enkode yang sama pada ukuran 100%. | Bila sudah muncul di sumber, uji sampel dan pencahayaan. Bila baru muncul pada MP4, cek kompresi, ukuran dan ekspor berulang. Periksa juga tekstur atau filter grain yang sengaja aktif. |
| Detail rambut, pola batik atau tepi tulisan berkedip | Putar ulang 24–48 frame berurutan di area yang bermasalah. | Kurangi detail lebih kecil dari satu piksel, hindari dua permukaan berhimpitan, lalu periksa kestabilan denoise dan antialiasing. |
| Gerak kaku walau berkas 24/30 fps | Lihat frame berurutan ketika mulut, tangan atau bola bergerak. Periksa perubahan pose dan jarak perpindahan. | Buat pose antara, perbaiki kurva percepatan, dan evaluasi gerak setiap frame pada adegan cepat. Pertahankan jeda pose yang disengaja. |
| Karakter tampak seperti plastik atau melayang | Periksa siluet, arah bayangan, bahan, dan titik kaki menyentuh lantai. | Variasikan kekasaran kain, kulit, rambut dan karet. Gunakan pantulan lembut dan perbaiki kontak ke lantai sebelum menaikkan resolusi. |

### Profil uji bertahap untuk CPU

Asumsi perencanaan mengikuti V7, yaitu VPS 8 vCPU, RAM 8 GB, satu pekerjaan Blender aktif dan pemrosesan lokal. Alokasikan memori untuk sistem, Laravel dan database. Jalankan penyusunan cerita, sintesis suara dan render berat secara bergiliran. Mulai uji dengan 2–4 thread. Ukur ulang jika perangkatnya berbeda.

| Tahap | Gambar | Pengujian | Keputusan |
|---|---|---|---|
| Tata letak | 360 × 640, 12 gambar/dtk | Model sederhana, warna polos, semua pemain dan properti | Apakah penyebab dan akibat terbaca tanpa suara? |
| Gerak | 540 × 960, 24 gambar/dtk | S05–S06 selama 120 frame, gerak kaki, mata, respons dan efek | Apakah kontak bersih dan jeda komedi terasa? |
| Bahan dan cahaya | 720 × 1280 lalu 1080 × 1920 untuk beberapa frame | Uji Cycles CPU dengan batas sampel 8, 16, 32. Bandingkan satu perubahan per percobaan. | Pilih setelan termurah yang menjaga detail pada wajah, benda dan latar. |
| Validasi Full HD | 1080 × 1920 asli, 24 fps | Render satu detik gerak tersulit dan satu detik bagian paling ramai dengan setelan terpilih. | Hitung biaya per frame, puncak RAM dan kestabilan antarframe. |
| Final | 1080 × 1920, 24 fps jika lolos uji | Render per gambar kamera ke urutan frame, susun master sekali dari sumber berkualitas tinggi. | Beri label resolusi yang benar. Jika kapasitas belum cukup, simpan versi HD dan laporan hambatannya. |

**Metode A/B.** Pilih gambar wajah dekat, tangan dengan objek, dan lapangan penuh. Pertahankan kamera, cahaya dan warna. Bandingkan hasil dengan denoise mati dan aktif. Bila fitur tersedia di versi Blender lokal, uji *adaptive sampling* dan denoise CPU setelah mendapat pembanding tetap. Periksa bulu mata, tepi rambut, garis bibir, tulisan dan jari. Pilih pencahayaan yang memberi bentuk lembut di pipi, dengan pemisahan terang-gelap terhadap latar. Hindari menambah ketajaman berlebihan untuk menutupi detail yang hilang.

**Waktu render.** Full HD vertikal mempunyai 2,25 kali jumlah piksel 720 × 1280. Biaya aktual juga dipengaruhi jumlah sampel, geometri dan bahan. Untuk 30 detik pada 24 fps ada 720 frame. Contoh hitung jika rata-rata terukur 10 detik per frame, render membutuhkan sekitar 2 jam di luar pemuatan, audio dan ekspor. Untuk estimasi yang lebih baik, hitung terpisah jumlah frame dialog, aksi dan keramaian dikali waktu rata-rata masing-masing.

**Jika memori atau waktu tidak cukup**, sederhanakan objek jauh, kurangi tekstur yang tidak terlihat, gunakan bentuk rambut berkelompok, pakai ulang bangku dan vegetasi, lalu uji ulang. Simpan pekerjaan per pengambilan gambar agar kegagalan dapat dilanjutkan. Jangan menyembunyikan pemain penting atau menyebut hasil pembesaran 720p sebagai render Full HD asli.

### Pemeriksaan master

- Simpan urutan PNG sebagai pilihan awal yang mudah dipulihkan. Perkirakan ruang disk dari sampel nyata sebelum render panjang. Pertahankan pengaturan warna yang sama dari Blender ke ekspor.
- Target distribusi awal berupa MP4 H.264, `yuv420p`, 24 fps konstan dan audio AAC stereo 48 kHz. Uji kualitas kompresi pada adegan bergerak, termasuk teks kuning di atas warna gelap.
- Perintah berikut dipakai pada berkas hasil nanti. Sesuaikan nama masukan. Perintah pertama memeriksa metadata serta menghitung frame terbaca. Perintah kedua menampilkan hasil pengukuran audio ke log.

```bash
ffprobe -v error -count_frames \
  -show_entries stream=codec_type,codec_name,width,height,pix_fmt,avg_frame_rate,nb_read_frames,sample_rate,channels,duration \
  -show_entries format=duration,size -of json final.mp4

ffmpeg -hide_banner -i final.mp4 -map 0:a:0 \
  -af loudnorm=I=-16:TP=-1:LRA=9:print_format=json -f null -
```

Pada log audio, baca `input_i` dan `input_tp` untuk berkas masukan. Jika memakai normalisasi dua tahap, gunakan hasil ukur tahap pertama saat menyiapkan tahap kedua dan ukur ulang berkas distribusi. Metadata berkas saja tidak membuktikan bahwa semua pose telah dianimasikan dengan baik.

## 9. Spesifikasi integrasi Blender Agent

### Perbedaan kontrak lama dan usulan baru

Batas di bawah merujuk pada `MASTER-PROMPT-V7.md`, bagian 01 serta 03–06, khususnya baris 9, 63–70, 93–98 dan 108–111. Kedua video memakai lokasi dan tata adegan yang lebih beragam dari contoh kontrak tersebut. Versi mesin yang benar-benar merender kedua video belum diketahui. Periksa kode proyek saat implementasi.

| Area | Tercatat di V7 CPU 7.0.0 | Arah V8 yang diusulkan |
|---|---|---|
| Pemeran | 1–8 ID per proyek, 1–3 per adegan. Satu model dasar dengan variasi warna. | Registri aset berversi, proporsi anak dan dewasa, peran utama dan latar dinamis. Uji empat tokoh aktif dan delapan latar di gambar lebar. |
| Ruang dan aksi | `bedroom`, `garden`. Aksi `idle`, `nod`, `wave`, `walk`. | Pembuat lokasi modular, sasaran tatapan, titik kontak, aksi berurutan, ekspresi dan reaksi. |
| Waktu dan kamera | 1–24 adegan, maksimum 60 detik, kelipatan 0,25 detik. Kamera `static`, `push` dan `follow`. | Waktu berbasis frame, satu adegan dapat memiliki beberapa sudut gambar. Pisahkan durasi cerita dan durasi setiap gerak. |
| Suara | Satu pembicara terlihat per adegan, gerak mulut mengikuti amplitudo WAV. | Beberapa giliran per gambar, trek per tokoh, suara di luar gambar, narator terpisah dan bentuk bibir berbasis fonem jika tersedia. |
| Profil final | 720 × 1280, MP4 24 fps, 12 pose per detik, 8 sampel. | Evaluasi gerak setiap frame untuk aksi rinci. Jadikan Full HD profil tersendiri sesudah uji kapasitas. |

Mengubah batas jumlah aktor saja akan menggandakan pola gerakan lama. Perlu ada pembuat bentuk karakter, pengatur ruang, penjadwal aksi dan pelacak benda yang saling terhubung.

### Pembagian tugas di aplikasi

| Komponen usulan | Tanggung jawab | Jika ada masalah |
|---|---|---|
| Editor Laravel/Livewire | Form ide, daftar karakter, kunci identitas, lokasi, dialog per pembicara, urutan gambar dan perbandingan revisi | Tampilkan detail adegan dan kolom yang perlu diperbaiki. |
| Penyusun cerita lokal | Buat urutan peristiwa dan naskah terstruktur dari brief. Dukung input manual saat model lokal tidak tersedia. | Simpan usulan mentah untuk revisi. Jangan menjalankan teks model sebagai Python. |
| Validator dan pengatur waktu | Periksa ID, cakupan frame, file suara, anggaran pemeran, kontak, lokasi, konflik benda dan kemampuan mesin | Kembalikan alasan terstruktur, misalnya `S05 · foot.R.sole tidak tersedia pada pak_darto v001`. |
| Pembuat aset Blender | Buat dan simpan karakter, pakaian, properti, lokasi, kerangka, serta tampilan ringan | Jika aset hilang, bangun dari resep valid atau tandai masalah pada aset tersebut. |
| Penyusun gambar Blender | Susun posisi awal, kamera, pencahayaan, aksi, tatapan, reaksi, dan keadaan akhir | Catat frame serta objek bila ada kontak salah atau lompatan posisi. |
| Antrean dan ekspor | Satu render aktif, simpan kemajuan per gambar, lanjutkan frame tertunda, campur suara dan lakukan pemeriksaan | Lindungi hasil revisi lama. Produk lama tetap dapat diunduh saat revisi baru gagal. |

Gunakan bagian yang memang ada di proyek. Untuk V7, telusuri `engine/cli.py`, `engine/animasi.py` dan `laravel/bridge.py` bila tersedia. Pilih mesin melalui versi eksplisit. Tambahkan jalur V8 terpisah dan pertahankan jalur lama. Jika web, API dan Flutter sudah berbagi proyek, satu revisi dan status pekerjaan harus merujuk ke ID yang sama di semua klien.

### Contoh data untuk S05

Ini **potongan kontrak V8 yang diusulkan** untuk pengujian satu gambar kamera. Contoh S01 di bagian 4 menunjukkan tahap penempatan. Contoh S05 ini menunjukkan hasil setelah aksi diterjemahkan menjadi jalur animasi. JSON di bawah membutuhkan registri pemeran, benda, kamera dan set yang dijelaskan sebelumnya. Mesin V7 belum menerima format ini. Angka awal dan akhir menggunakan frame global dengan batas akhir eksklusif.

```json
{
  "version": 8,
  "project_id": "kiper_sekolah",
  "fps": 24,
  "shot_id": "S05",
  "frames": [264, 336],
  "set_id": "school_gate",
  "story_lead": "raka",
  "visual_focus": "pak_darto",
  "camera": {
    "anchor": "gate_three_quarter",
    "motion": "locked",
    "lens_mm": 42,
    "must_show": ["pak_darto.face", "pak_darto.foot.R.sole", "ball_01", "book_01"]
  },
  "actors": [
    {
      "id": "pak_darto",
      "asset_version": "v001",
      "anchor": "inside_gate",
      "tracks": [
        {"channel": "arms", "action": "write", "prop": "book_01", "tool": "pen_01", "frames": [264, 336]},
        {"channel": "eyes", "action": "look_at", "target": "ball_01", "frames": [264, 292]},
        {"channel": "eyes", "action": "look_at", "target": "book_01", "frames": [292, 336]},
        {"channel": "body", "action": "shift_weight_left", "frames": [272, 284]},
        {"channel": "foot.R", "action": "trap_ball", "target": "ball_01", "frames": [284, 292]},
        {"channel": "foot.R", "action": "hold_ball", "target": "ball_01", "frames": [292, 336]}
      ]
    }
  ],
  "props": [
    {"id": "ball_01", "in_state": "rolling_right_from_S04", "out_state": "stopped_under_right_sole"},
    {"id": "book_01", "in_state": "left_hand", "out_state": "left_hand"},
    {"id": "pen_01", "in_state": "right_hand", "out_state": "right_hand"}
  ],
  "contacts": [
    {"actor": "pak_darto", "socket": "foot.R.sole", "object": "ball_01", "start_frame": 284, "carry_to_next_shot": true}
  ],
  "dialogue": [],
  "audio_events": [
    {"track": "AMB", "cue": "field_air", "frames": [264, 336]},
    {"track": "SFX", "cue": "shoe_ball", "frame": 284},
    {"track": "SFX", "cue": "pen_scratch", "frames": [292, 324]}
  ],
  "exit_state": "darto_holds_ball_and_writes"
}
```

**Cara menyambung dialog.** Berikut satu giliran terkait S07. Durasi awal dialokasikan 72 frame atau tiga detik, dengan enam belas frame di awal untuk mendekat dan delapan frame di akhir untuk menunggu jawaban. Isi ulang waktu dari WAV final. Kolom `speaker` mengacu ke pemeran dan `voice_id` ke profil suara yang dipilih.

```json
{
  "shot_id": "S07",
  "frames": [384, 480],
  "dialogue": [
    {
      "id": "S07_raka_01",
      "speaker": "raka",
      "voice_id": "raka_id_01",
      "text": "Pak! Mau jadi kiper tim kami?",
      "delivery": "bersemangat, sedikit terengah",
      "frames": [400, 472],
      "audio_asset_id": "S07_raka_01",
      "lip_sync_target": "raka"
    }
  ]
}
```

### Pemeriksaan data sebelum Blender berjalan

- Validasi versi, tipe, rentang waktu, ID unik dan referensi aset melalui daftar yang diizinkan. Tolak perintah bebas, jalur di luar proyek dan isi JSON yang meminta eksekusi kode. Data pengguna hanya memilih parameter pembuat aset yang sudah disediakan aplikasi.
- Bedakan `story_lead` dengan `visual_focus`. Raka tetap tokoh utama saat kamera mengikuti aksi satpam. Pembicara di luar gambar perlu ditandai eksplisit dan tidak mendapat gerak mulut pada orang lain.
- Pastikan semua gerak ada di dalam rentang gambar. Dua gerak pada kanal yang sama tidak boleh bertabrakan tanpa aturan pencampuran. Aksi `shift_weight_left` menyertakan persiapan angkat kaki kanan. Definisikan pose masuk dan keluar untuk setiap aksi.
- Pastikan properti punya satu sumber gerak pada satu waktu. Untuk S05 catat posisi, orientasi, kecepatan, pemegang dan kontak bola. S06 tidak menampilkan bola, tetapi keadaan tadi tetap berlaku sampai dilepas di S10.
- Hitung jumlah aktor dekat, sedang, dan jauh serta perkiraan memori. Bila melampaui anggaran, usulkan pembagian sudut kamera atau aset lebih ringan. Jangan menghapus tokoh, dialog atau properti kunci tanpa menandai revisinya.

## 10. Urutan implementasi dan uji penerimaan

### Bangun dalam lima tahap

| Tahap | Yang dibuat | Syarat melanjutkan |
|---|---|---|
| A · Karakter | Raka dan Pak Darto, proporsi berbeda, wajah, kelopak, jari, kaki, satu kostum per tokoh | Keduanya terlihat berbeda dari siluet. Berkas Blender dapat dibuka ulang dan dipose. |
| B · Interaksi | Pos satpam, bola, buku, pena dan animasi S05. Tambahkan Sari dan dua murid untuk S06. | Potongan lima detik terbaca tanpa suara. Bola tetap berhenti setelah kontak dan arah pandang Raka benar. |
| C · Keramaian | Bu Ratna, delapan murid total, lapangan dan gerbang. Uji komposisi gambar lebar S01. | Uji bertahap 4, 8, lalu 12 orang. Catat puncak RAM, waktu render dan pemain yang tertutup. |
| D · Episode | Lengkapi S01–S10, dialog, takarir, suasana, efek, musik dan varian kamera | Adegan terakhir menjawab pembuka. Semua tokoh konsisten. Episode dapat dimengerti pada ponsel. |
| E · Produksi berulang | Tambah pembuat peran, kostum, lokasi dan aksi baru. Hubungkan revisi dan antrean ke aplikasi. | Buat cerita kedua dengan orang tua, Pak RT atau sawah tanpa mengubah identitas tokoh lama atau merusak proyek V6/V7. |

### Pemeriksaan sebelum ditandai selesai

- [ ] **Cerita** — Minta penonton baru melihat versi tanpa suara dan teks. Catat jawabannya atas tiga pertanyaan. Siapa yang ingin melakukan sesuatu? Apa yang menghalangi? Apa yang berubah di akhir?
- [ ] **Identitas** — Rambut, tinggi relatif, aksesori, pakaian, tangan dominan dan suara cocok dengan lembar tokoh. Ubah satu karakter dan pastikan tokoh lain tidak ikut berubah.
- [ ] **Ruang** — Pada gambar pembuka terlihat hubungan lapangan dan pos. Gerbang, tiang gawang, penjual dan pembeli berada di sisi yang dapat dipahami.
- [ ] **Aksi** — Putar lambat di sekitar kontak kaki–bola, tangan–botol dan bibir–sendok. Tidak ada selip, tembus, benda ganda atau perpindahan tanpa sebab.
- [ ] **Kerumunan** — Ada beragam kegiatan dan waktu respons. Wajah utama serta objek penting tetap terlihat. Gerak tidak serempak kecuali dituntut cerita.
- [ ] **Gambar** — Periksa ukuran penuh dan tampilan ponsel. Warna antarbidikan stabil, ujung rambut dan tulisan tidak berkelip, tangan tidak terpotong saat menunjuk.
- [ ] **Suara** — Dialog terdengar di atas musik, bibir pendengar tidak bergerak mengikuti narator, bunyi kontak tepat waktu dan tidak ada kata akhir terpotong.
- [ ] **Teks** — Nama, harga, slogan dan ejaan sudah cocok. Takarir tidak memisahkan nama tokoh, menutupi benda penting atau melampaui ucapan terakhir.
- [ ] **Berkas** — Episode contoh berisi 720 frame pada 24 fps dengan durasi gambar 30 detik. Video terbuka, audio sinkron, SRT sesuai, dan target resolusi cocok dengan hasil pengukuran.
- [ ] **Pemulihan** — Coba gagalkan satu pengambilan gambar pada proyek uji, lanjutkan render, dan pastikan revisi lama beserta unduhannya tetap bisa dibuka.

**Contoh format catatan pengujian**

| Versi dan gambar | Resolusi dan sampel | Aktor terlihat | Detik/frame | Puncak RAM | Temuan | Status |
|---|---|---:|---:|---:|---|---|
| S05–S06 · gerak | 540 × 960 | 1 lalu 4 | — | — | Uji telapak, bola, mata dan pena | Belum diuji |
| S01 · ramai | 720 × 1280 | 12 | — | — | Uji jarak pemain dan keterbacaan Raka | Belum diuji |
| S01 dan S05 · final | 1080 × 1920 | 12 dan 1 | — | — | Bandingkan tiga batas sampel dan biaya | Belum diuji |

## 11. Prompt utama untuk Blender Agent

Lampirkan Markdown ini ke agen yang memiliki akses ke proyek dan Blender. Salin perintah berikut. Bagian “Mode kerja” dapat diubah menjadi “produksi episode” setelah pembuat aset dan animasi tersedia.

```text
Baca seluruh Panduan-Blender-Agent-AI-Video-Studio-V8.md.
Gunakan bahasa Indonesia untuk rencana, pesan kesalahan dan laporan.

Mode kerja = pengembangan dan uji lima detik
Proyek contoh = Siapa yang Jaga Gerbang?
Prioritas = identitas Raka, gerak alami, interaksi, lalu kebersihan gambar
Perangkat awal = CPU lokal, 8 vCPU dan RAM 8 GB, satu render aktif
Tujuan akhir = video vertikal 9:16 dengan Full HD asli jika lulus uji

1. Audit dahulu.
   Temukan kode aktual, versi Blender, Python, FFmpeg, mesin cerita,
   penyimpanan aset, TTS, antrean dan tes. Cocokkan dengan spesifikasi V7
   bila tersedia. Catat kemampuan yang benar-benar ada dan yang perlu
   dibuat. Pertahankan proyek lama dan pekerjaan pengguna. Buat revisi baru.
   Gunakan aset legal dan layanan lokal yang tersedia tanpa API berbayar.

2. Buat rancangan cerita yang dapat dilihat.
   Tentukan satu tokoh utama, keinginan, hambatan, tindakan, perubahan
   dan penutup. Buat daftar gambar berisi waktu, sudut kamera, posisi,
   arah tatapan, aksi, reaksi, benda dan bunyi. Setiap kalimat penting
   harus ditopang gambar atau tindakan. Tetapkan keadaan keluar tiap benda.
   Jika brief baru diberikan, sesuaikan peran dan lokasi dengan ceritanya.

3. Bangun aset asli langsung di Blender.
   Buat mesh tiga dimensi, bahan, kerangka, ekspresi, kelopak, kontrol
   jari dan titik kontak. Simpan berkas .blend yang dapat disunting.
   Bangun beberapa proporsi anak dan dewasa, variasi rambut, wajah,
   pakaian, gerak dan suara. Jaga ID tetap antargambar dan antarepisode.
   Gunakan gambar anak sebagai arahan visual. Hindari potongan gambar
   datar sebagai pemeran. Jangan membawa latar kotak dan tanda air acuan.

4. Uji akting terlebih dahulu.
   Bangun pos, Darto, bola, buku, pena, Raka, Sari dan dua murid.
   Gunakan rentang global [264,384) pada 24 fps untuk S05–S06.
   Buat kaki tumpu, antisipasi, kontak pada frame 284, bola berhenti,
   pena tetap bergerak, lalu reaksi Raka dan Sari yang tidak serempak.
   Ekspor 120 frame pratinjau dan periksa tanpa suara.
   Perbaiki masalah kontak serta arah pandang sebelum memperluas adegan.

5. Uji banyak karakter.
   Gunakan pemeran sesuai cerita. Pisahkan registri tokoh dari batas
   pemain yang tampak dalam satu gambar. Uji S01 dengan Raka, Sari,
   Bu Ratna, Pak Darto dan delapan murid. Beri pemain latar kegiatan
   berbeda. Ukur RAM dan waktu untuk 4, 8 dan 12 orang. Sesuaikan
   detail menurut jarak kamera. Laporkan jika kapasitas belum cukup.

6. Dalam mode produksi episode, kerjakan S01–S10.
   Buat WAV masing-masing tokoh dan ukur durasinya. Kunci waktu final
   setelah suara siap. Gerakkan bibir dari trek tokoh aktif. Tambahkan
   jeda reaksi, langkah, suasana, efek kontak dan musik instrumental
   berizin. Pisahkan musik dari dialog, turunkan saat orang bicara.
   Buat SRT berdasarkan frasa serta versi bersih tanpa takarir.

7. Periksa dan serahkan hasil sesuai mode.
   Uji gambar kasar, gerak, bahan, cahaya dan sampel sebelum render final.
   Catat versi, jumlah frame, resolusi, waktu, memori dan pemeriksaan audio.
   Tunjukkan berkas yang benar-benar dihasilkan, daftar tes yang dijalankan,
   masalah yang tersisa, serta cara mengulang satu gambar yang gagal.
   Nyatakan dengan jelas bila yang tersedia baru pratinjau atau rancangan.
   Jangan mengklaim kapasitas, kualitas Full HD atau tes yang belum terbukti.
```

### Hasil yang diminta dari agen saat implementasi

| Mode | Berkas dan bukti |
|---|---|
| Pengembangan dan uji lima detik | Catatan audit, resep aset, karakter dan set `.blend`, pose acuan, data S05–S06, pratinjau 120 frame, gambar uji S01 dan catatan kapasitas |
| Produksi episode | Naskah, daftar pemain, set, properti, urutan gambar, revisi `.blend`, master suara terpisah, `clean.mp4`, `captioned.mp4`, `id.srt` dan `qa.md` |
| Revisi | Daftar bagian yang berubah, aset beserta versinya, gambar yang perlu dirender ulang, pratinjau perbandingan dan status pemeriksaan baru |

## 12. Bahan acuan dan rujukan teknis

**Materi proyek** — `file (2).mp4`, `Warung-Sebelah-Laris.mp4`, `image(4).webp` dan `MASTER-PROMPT-V7.md`. Penanda detik di bagian 1 merujuk ke video yang diunggah. Semua pembagian waktu mulai bagian 2 adalah rancangan baru.

**Dokumentasi teknis** — Cocokkan pilihan dan nama pengaturan dengan versi Blender serta FFmpeg yang terpasang. Nilai sampel, jumlah aktor, durasi, jarak kamera dan target audio dalam panduan ini adalah keputusan uji produksi.

- [Blender Manual · Shape Keys](https://docs.blender.org/manual/en/5.3/animation/shape_keys/introduction.html) untuk variasi bentuk wajah, mulut dan pose koreksi.
- [Blender Manual · Inverse Kinematics](https://docs.blender.org/manual/en/5.0/animation/constraints/tracking/ik_solver.html) untuk sasaran tangan, kaki dan arah tekuk.
- [Blender Manual · Collection Instances](https://docs.blender.org/manual/en/latest/scene_layout/object/properties/instancing/collection.html) untuk pengulangan elemen set.
- [Blender Manual · Cycles Sampling](https://docs.blender.org/manual/en/5.3/render/cycles/render_settings/sampling.html) untuk pengujian sampel, derau dan denoise.
- [FFmpeg · loudnorm](https://ffmpeg.org/ffmpeg-filters.html#loudnorm) dan [sidechaincompress](https://ffmpeg.org/ffmpeg-filters.html#sidechaincompress) untuk pengukuran kenyaringan dan pengaturan musik saat dialog berlangsung.

---

**Patokan saat menilai hasil** — Putar adegan tanpa teks dan suara. Jika penonton bisa menunjuk tokoh utama, mengikuti benda penting, dan memahami alasan tokoh berubah pikiran, gambar sudah menyampaikan cerita. Nyalakan kembali suara untuk menilai apakah dialog, bunyi dan musik memperkaya momen itu.

