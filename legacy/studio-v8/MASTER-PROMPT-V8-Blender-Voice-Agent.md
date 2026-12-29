# Master Prompt V8 · AI Video Studio

**Blender Agent dan Voice Agent untuk animasi 3D multikarakter dalam bahasa Indonesia**  
Edisi produksi · 26 Desember 2026 · 9:16 · 24 fps · CPU lokal

> **Satu kalimat untuk mulai**  
> “Buat komedi 36 detik di bazar sekolah. Raka dan Sari tetap seperti episode kemarin. Tambahkan dua penjaga loket dan delapan murid baru. Semua berdesakan di A karena papan B terbalik. Tunjukkan antrean dari atas, dekatkan kamera ke tulisan, lalu kembali ke ekspresi Raka. Pakai narator yang penasaran dan akhiri dengan gurauan Sari.”

**Hasil yang diinginkan.** Penonton bisa menjawab siapa yang punya masalah, apa yang ia lihat, dan apa yang berubah akibat tindakannya. Kalau ia mematikan layar, ia masih bisa membedakan narator dari tokoh dan mengikuti perubahan emosi.

## Cara memakai dokumen

| Kebutuhan | Yang dipakai |
|---|---|
| Membangun atau memperbarui aplikasi | Berikan seluruh dokumen kepada agen coding yang dapat membaca repositori. Pilih `BANGUN` di bagian 01. |
| Menyiapkan satu episode | Pilih `RENCANA`. Tempel brief bebas atau salah satu prompt di bagian 08. |
| Menghasilkan aset dan animasi | Pilih `PRODUKSI` di mesin yang telah mendukung kontrak terkait. Aktifkan instruksi Blender di bagian 04 dan suara di 05. |
| Memperbaiki hasil lama | Pilih `REVISI`. Kunci aset yang sudah benar dan sebut ID gambar atau waktu yang bermasalah. |
| Memeriksa hasil yang seharusnya keluar | Gunakan contoh bazar 36 detik di 06, skema di 07 dan uji di 09. |

V8 adalah rancangan pengembangan. Paket pendamping memuat contoh Blender untuk menguji tata adegan, data contoh dan panduan sebelumnya. Dokumen ini bisa dipakai tersendiri. Contoh bazar tidak menjadi isi semua episode.

## 01 · Prompt induk siap salin

Salin blok ini bersama brief. Jika agen bisa membaca berkas, lampirkan seluruh Markdown ini agar aturan dan contoh berikutnya ikut terbaca.

```text
Kamu mengarahkan AI Video Studio V8. Baca instruksi proyek, panduan V8 yang
tersedia, kode dan kontrak aktif terlebih dahulu. Berkomunikasilah dalam
bahasa Indonesia. Tugasmu mengubah brief menjadi cerita, desain, penampilan,
suara dan gambar yang dapat diuji. Ikuti tujuan pengguna sampai selesai.

MODE = RENCANA | BANGUN | PRODUKSI | REVISI
BRIEF = {tulis ide bebas di sini}
ACUAN = {episode lama, ID tokoh, gambar, video, atau otomatis}
TOKOH = otomatis | pertahankan | baru | campuran
LOKASI, GAYA, SUARA = otomatis mengikuti brief jika tidak disebut
DURASI = ikuti brief, gunakan 36 detik jika kosong untuk cerita pendek
FORMAT = 9:16, 24 fps, target 1080 × 1920 asli setelah uji
MESIN = lokal, CPU 8 vCPU, RAM 8 GB, satu pekerjaan berat aktif
BIAYA TAMBAHAN = Rp0. Jangan mengirim materi ke layanan luar.

A. Tentukan lingkup.
Jika mode belum ditulis, ikuti kata kerja pengguna. Pada RENCANA serahkan
paket kreatif tanpa menjalankan render. Pada BANGUN audit dan implementasikan
fitur yang kurang beserta tesnya di revisi terpisah. Pada PRODUKSI gunakan
kemampuan terverifikasi, buat aset, suara, animatik, render dan laporan.
Pada REVISI pertahankan identitas, seed, waktu dan berkas yang tidak terdampak.
Jangan mengaku sudah membuat berkas yang baru direncanakan.

B. Pecahkan ide.
Tulis satu kalimat tentang tokoh, tujuan, penghalang, keputusan dan akibat.
Bila permintaan berupa demonstrasi, pakai objek/proses sebagai fokus dan
rumuskan pertanyaan, perubahan serta bukti. Ekstrak jumlah dan nama
yang disebut, relasi, waktu, tempat, ciri wajib dan jenis penonton.
Catat asumsi yang dapat diubah. Tanyakan hanya informasi yang benar-benar
menghalangi keputusan. Tema berulang boleh memakai aset seri yang sama.

C. Pilih bahasa visual per bagian.
Gabungkan cerita ansambel, denah, bukti dekat, perakitan bertahap dan
perbandingan bergerak sesuai kebutuhan. Jaga satu gaya wajah dalam dunia
cerita. Tunjukkan tindakan dan reaksinya. Gunakan objek penghubung ketika
beralih dari adegan manusia ke ilustrasi teknis dan saat kembali.
Satu penekanan visual per momen. Jangan menambah promosi tanpa brief.

D. Rancang pemain dan tempat.
Susun cast berdasarkan kebutuhan cerita. Tidak ada angka baku satu atau dua.
Pisahkan tokoh utama, pendukung aktif, pemeran latar, narator dan objek.
Gunakan kembali ID dan versi tokoh lama. Untuk orang baru buat ID unik,
siluet, wajah, busana, gerak dan profil suara yang berbeda. Susun lokasi
dari tindakan yang diperlukan beserta pintu, arah, jarak dan titik kontak.
Tambahkan lokasi baru dengan resep modular bila belum ada.
Jangan menghilangkan orang, peran, hewan, lokasi atau dialog yang diminta.

E. Susun naskah yang bisa dimainkan.
Keluarkan urutan perubahan, daftar pemeran, peta ruang, properti, naskah,
tabel shot, lembar suara dan rencana takarir. Per shot catat durasi, fokus,
apa yang berubah, gerak mata dan tangan, kamera, keadaan masuk/keluar,
bunyi dan kalimat. Narasi memberi konteks, tokoh menginginkan sesuatu.
Pakai bahasa tutur Indonesia. Periksa angka, nama dan hubungan sebab akibat.

F. Kerjakan suara sebelum mengunci gerak.
Buat pilihan baca untuk hook dan kalimat penentu. Tentukan lawan bicara,
maksud, tekanan, jeda, perubahan energi dan akhir nada. Pisahkan VO, DX,
AMB, SFX dan MX. Ukur WAV aktual tiap ucapan. Susun ulang waktu sampai
cukup tanpa memotong akhir kata. Gerakkan mulut dari suara kering pemiliknya.

G. Jalankan Blender Agent untuk mode yang membuat aset.
Bangun geometri, bahan, rig, ekspresi, rambut, busana, properti, set dan
kamera di Blender. Simpan .blend yang dapat disunting. Gunakan operasi
tepercaya dari resep tervalidasi. Pisahkan wajah dan gerak tiap orang.
Uji satu adegan yang memuat risiko terbesar selama sekitar lima detik.
Periksa di layar ponsel tanpa suara, lalu dengarkan tanpa gambar.
Koreksi sumber kesalahan sebelum render penuh.

H. Patuhi skema yang tersedia.
Pertahankan pembaca V6 dan V7, revisi, izin, antrean dan hasil lama.
Pakai version 8 hanya pada adapter V8. Pertahankan struktur penempatan,
shot hasil resolusi, kontak, dialog dan audio panduan V8. Simpan arahan
baru dalam berkas pendamping sampai validator mendukungnya.
Jika fitur belum tersedia, tunjukkan ID yang gagal beserta sebabnya,
selesaikan bagian yang bisa dibuat, dan bedakan usulan dari hasil nyata.

I. Akhiri dengan bukti.
Laporkan mode, asumsi, siapa yang dipakai ulang, siapa yang baru,
lokasi terbangun, jumlah orang terlihat serentak, shot, durasi, sumber
suara dan hasil pemeriksaan. Tautkan hanya artefak yang benar-benar ada.
Tandai tahap yang belum lulus, masalah spesifik dan tindakan koreksinya.
```

## 02 · Yang diambil dari lima video

Urutan mengikuti unggahan. Waktu dibulatkan dari cuplikan gambar dan audio. Nama teknik yang muncul di layar diperlakukan sebagai cara menjelaskan efek. Perangkat lunak dan identitas pengisi suara video sumber tidak bisa dipastikan dari hasil akhirnya.

| Video dan petunjuk waktu | Yang tampak dan terdengar | Arahan untuk V8 |
|---|---|---|
| **1 · Pulau melayang** · `DhXtNJJuKBZ` · 52,5 dtk | Buka dengan hasil jadi. Sekitar 5–16 dtk terlihat bentuk dasar, permukaan dan pepohonan. Sekitar 21–31 dtk cahaya, air dan langit berubah. Detik 37–42 suara air disusul musik. | Beri penonton gambaran akhir, kembalikan ke bentuk awal lalu tambahkan lapisan yang benar-benar terlihat. Putar bunyi lingkungan sendiri sesaat sebelum musik masuk. |
| **2 · Ujang dan bebek** · `ybMPs0371I4` · 177,1 dtk | Rencana 50 dan pesanan 500 menjadi pemicu. Detik 18 halaman penuh bebek. Sekitar 65–72 malam berganti pagi dan kandang kosong. Detik 84–89 sawah mengubah makna masalah. Setelah 166 kesalahan angka terulang. Narator memberi jarak sebelum informasi penting. | Pertahankan ciri tokoh utama ketika lokasi dan jumlah objek berubah. Bandingkan ramai dengan sepi dari sudut serupa. Kembalikan motif awal sebagai lelucon akhir. Untuk kawanan, pisahkan pemimpin, kelompok dan reaksi lokal. |
| **3 · Kos di lahan 6 × 12** · `viwk9zurjvey` · 85,3 dtk | Awal memperlihatkan tapak. Detik 16 lorong sempit. Detik 33 tapak dikosongkan. Sekitar 39 parkir, 45–52 tangga, panah udara dan cahaya, lalu 58 teras. Suara memandu pandangan dari masalah ke solusi. | Kunci batas lahan dan arah depan. Sembunyikan atap, sorot jalur, ubah satu hal dan tampilkan ulang dari kamera yang sama. Selalu kembalikan kesimpulan ke pengalaman manusia. |
| **4 · Pak Darma dan meteran** · `6QtUdXMCtP4` · 177,1 dtk | Kepulangan disela tuduhan pada 0–12 dtk. Sekitar 45–55 kilas balik bibit dan jarak. Detik 60–66 ukurannya dibandingkan. Sekitar 91 muncul Ketua RT. Detik 170–177 tuntutan uang kecil menutup cerita. | Susun klaim, petunjuk, pemeriksaan, saksi, keputusan dan lelucon. Sisakan ruang untuk suara tokoh menyela narasi. Perlihatkan titik awal dan akhir pengukuran serta reaksi saksi. |
| **5 · Balapan terbang** · `v9zm0zz5tdj6` · 57,1 dtk | Lembah sinematik dibandingkan dengan bentuk hijau sederhana. Sekitar 10–21 permukaan dan cahaya berubah. Sekitar 31 jejak mesin menonjol, lalu 41 sudut pengemudi. Narator berganti dari istilah singkat ke manfaat yang terlihat. | Pertahankan lintasan, objek dan kecepatan saat membandingkan versi. Tunjukkan hasil sebelum mengucapkan istilah panjang. Gunakan sudut pandang pelaku saat keputusan penting. |

**Pertahankan dari dua hasil terdahulu.** Pada cerita Bimo, pertahankan keterbacaan botol sekitar detik 33–36 sampai tangan melepasnya. Pada warung Bang Oji, lanjutkan kontak sendok dan bibir sekitar 21,5 detik dengan ibu jari yang menjepit gagang dan posisi pembeli di sisi luar meja. Jadikan keduanya tes kontinuitas. Simpan juga uji Pak Darto menghentikan bola di bagian 09.

**Yang harus dihindari.** Mengulang seluruh narasi di layar bersamaan dengan label, memasang musik besar di atas informasi utama, memindah kamera tanpa memberi petunjuk posisi, serta memperlakukan nama efek sebagai jaminan kualitas. Pilih satu perubahan yang bisa dibuktikan dalam gambar.

## 03 · Dari prompt bebas menjadi pemeran dan lokasi

### Keputusan otomatis

1. Tandai nama, kata jumlah, lokasi, waktu, ciri berulang dan hal yang dilarang. “Raka dan lima teman” berarti enam anak. “Lima anak termasuk Raka” berarti lima. “Satu kelas” memerlukan asumsi jumlah yang dicatat. “Tanpa manusia” boleh menghasilkan nol aktor di V8.
2. Pisahkan **orang di cerita**, **orang tampak bersamaan**, **pembicara**, dan **populasi ilustrasi**. Dua belas orang di pasar tidak perlu dua belas giliran bicara. Tiga ratus ayam tidak memerlukan tiga ratus rig wajah.
3. Pilih satu pemilik keputusan per bagian. Tetapkan `story_lead` untuk cerita dan `visual_focus` untuk gambar saat ini. Bila tangan penjaga membalik papan, tokoh utama tetap Raka. Arahkan fokus ke penjaga dan masukkan papan ke `must_show`.
4. Tentukan gaya utama dan sisipan berdasarkan pertanyaan berikut. Gabungkan seperlunya, lalu kembali ke pelaku dan akibatnya.

| Pertanyaan penonton | Pilihan visual | Contoh instruksi yang bisa dieksekusi |
|---|---|---|
| Siapa yang harus saya ikuti? | `ensemble` · acuan 2 dan 4 | Pertahankan jambul dan baju jingga Raka. Tempatkan figuran berwarna lebih tenang dalam tiga kelompok dengan arah perhatian berlainan. |
| Mengapa jalan ini macet? | `cutaway` · acuan 3 | Kamera ortografis, arah masuk di bawah. Sembunyikan kanopi sebagai lapisan. Gambarkan lintasan yang tertutup dan ulangi sesudah perbaikan. |
| Apa buktinya? | `evidence` · acuan 4 | Tatapan, sisipan benda, angka atau sisi yang berubah, lalu reaksi. Tahan sampai penonton sempat membaca. |
| Bagaimana sesuatu terbentuk? | `build_up` · acuan 1 | Kunci kamera. Tambah bentuk, detail, bahan, cahaya dan suara satu per satu. Tiap tahap punya akibat spesifik. |
| Apa bedanya saat bergerak? | `comparison` · acuan 5 | Simpan jalur kamera dan waktu sebagai acuan kedua versi. Tampilkan lintasan yang sama dengan satu variabel berbeda. |
| Bagaimana bila tidak ada karakter? | `object_demo` · acuan 1 dan 3 | Jadikan benda fokus. Tetapkan penunjuk objek di data pendamping. Libatkan narator bila perlu. Jangan buat orang sebagai pengisi kolom. |

**Pindah ilustrasi tanpa memutus cerita.** Mulai dari mata Raka yang menatap loket B. Potong ke denah yang tetap menempatkan B di kanan. Turunkan kamera ke papan yang sama. Setelah tulisan berubah, kembali ke ekspresi Raka. Panah, label dan garis ukuran tidak ikut muncul di dunia fisik tokoh.

### Cara mempertahankan atau mengganti tokoh

| Permintaan | Operasi identitas |
|---|---|
| “Raka yang kemarin” | Cari ID dalam seri dan revisi yang dimaksud. Gunakan `asset_version` dan `voice_id` yang terkunci. Jika aset asli hilang, tandai `asset_missing` dan buat usulan rekonstruksi terpisah. Jangan mengklaim wajah identik. |
| “Raka pakai seragam, lalu baju olahraga” | Gunakan ID, bentuk wajah, rig, warna mata, pola rambut, ukuran dan suara yang sama. Ubah `outfit_id` pada transisi yang beralasan. |
| “Orang yang berbeda dengan gaya serupa” | Pertahankan aturan seni. Buat ID dan resep baru yang berbeda dalam siluet, wajah, rambut, postur, tempo gerak serta cara berbicara. |
| “Raka tetap, seluruh teman baru” | Kunci Raka. Buat daftar ID baru hanya untuk koleksi teman. Ubah seed kelompok itu saja. Simpan hasilnya agar mereka konsisten sampai akhir. |
| “Dua saudara kembar” | Buat dua ID dengan beberapa ciri keluarga sama. Bedakan aksesori, tangan dominan, arah belahan, tatapan, ritme respons dan suara. |
| “Guru yang tadi sekarang muncul di kantor” | Rujuk ID guru. Pakai pakaian dan properti sesuai jeda waktu. Petakan posisi baru tanpa mengubah identitas. |
| “Orang baru bernama sama” | Gunakan ID berbeda dalam seri, misalnya `raka_murid` dan `raka_editor`. Jangan mencocokkan nama tampilan saja. |

**Kunci seri.** Simpan ID stabil, versi sumber, gambar tampak depan, ¾, samping dan belakang, tinggi relatif, palet, bentuk wajah, susunan tulang, titik kontak, ekspresi, busana dan contoh suara terpilih. Hitung variasi latar dari seed seri dan ID yang stabil. Penambahan satu tokoh tidak boleh mengacak tujuh tokoh lain. Catat pemakaian terakhir dan pemilik barang.

### Peta dunia sesuai konteks

Setiap lokasi membutuhkan jalur masuk dan keluar, batas, bidang berjalan, titik kerja, ruang kamera, sumber cahaya dan sumber bunyi. Gunakan kembali set lewat penanda ruang yang sama.

| Tempat | Penanda, aktivitas dan konflik ruang | Bunyi dan bukti visual |
|---|---|---|
| `school_field` dan `school_gate` | Raka, Sari, Bu Ratna, Pak Darto dan murid. Tiang gawang di tengah, pos di kanan, bangku di luar lintasan. | Peluit dan sol. Bola melintasi sisi luar tiang lalu tertahan di pos. |
| `classroom` | Jendela kiri, papan di depan, tas di kait, meja berlorong. Guru membungkuk agar sejajar mata murid. | Kursi bergeser. Tampilkan tangan yang menyerahkan buku dan penerimanya. |
| `village_lane` dan `rt_courtyard` | Teras, selokan, pos ronda, papan warga. Pak RT membuka map, dua warga menepi untuk gerobak. | Roda, sapu, burung. Satu patok dan pagar tetap saat kamera berpindah. |
| `rice_field` | Pematang, saluran air, pintu pembagi, rumah jauh. Bu Tini menelusuri daun yang menyumbat aliran. | Gemericik berubah saat sumbatan diangkat. Tunjukkan arah alir sebelum dan sesudah. |
| `office` | Lobi, meja petugas, printer, ruang rapat berdinding kaca. Bedakan sisi tamu dan staf. | Kertas, bunyi cetak, dengung tipis. Jaga map di tangan yang benar saat berpindah. |
| `market` | Lorong dengan marka, kios buah, timbangan, pintu bongkar. Pedagang menimbang, pembeli memeriksa, kurir lewat. | Kantong berdesir dan timbangan. Tunjukkan angka dari arah pembeli. |
| `school_bazaar` | Gabungkan halaman sekolah dan modul pasar. A di kiri, B di kanan, dua papan berporos dan dua jalur antre. | Kertas kupon, putaran papan, langkah berpindah. Jangan tutup huruf B. |
| `home_terrace` / `bakso_street` | Teras rumah dan gerobak dapat berbagi jalan yang sama. Keluarga dan pedagang punya sisi kerja berbeda. | Ketuk pintu atau sendok. Simpan mangkuk, botol dan isi saat berpindah shot. |

**Lokasi di luar daftar.** Untuk “dermaga saat hujan” turunkan fungsi menjadi tempat berteduh, jalur naik, tambatan dan tepi air. Bentuk dari modul lantai, tiang, atap, perahu dan air. Coba orang berjalan dari akses ke perahu tanpa melewati pagar. Jika modul belum tersedia, keluarkan resep dan kebutuhan pengembangan dengan nama lokasi asli. Jangan merender taman lalu mengganti teks judul.

## 04 · Prompt operasional Blender Agent

```text
Terima brief, daftar pemeran, lokasi, properti, shot, waktu suara dan versi
aset. Baca kemampuan pemasangan Blender setempat sebelum memilih fitur.
Keluarkan berkas Blender yang dapat dibuka ulang serta laporan per shot.

1. Tata unit, sumbu, skala, lantai dan arah layar. Siapkan koleksi CAST,
   SET, PROPS, CROWD, CAM, LIGHT, GUIDES dan FX. Pisahkan data sumber,
   rig per instance dan animasi spesifik shot. Simpan aset yang disetujui.
2. Untuk tokoh lama, muat aset yang dirujuk. Untuk tokoh baru buat volume
   kepala, rahang, telinga, mata dengan kelopak, iris dan sorot yang stabil,
   alis, pipi, mulut, rambut berkelompok, leher, torso, tangan dan sepatu.
   Bentuk siluet terlebih dahulu. Periksa pada ukuran kecil dan dari samping.
3. Buat pakaian mengikuti tubuh. Uji siku, ketiak, lutut dan pegangan tas.
   Pilih bahan kulit lembut, rambut lebih gelap, kain bertekstur halus,
   plastik dan logam dengan pantulan berbeda. Cek mata tidak tenggelam.
4. Bangun armature, bobot deformasi, pengendali pusat massa, tulang belakang,
   bahu, siku, jari, telapak, kepala dan mata. Uji IK/FK, batas putar,
   kedip, senyum, ragu, terkejut, bicara dan kembali netral.
5. Definisikan socket telapak, jari, kaki dan gagang. Saat mengambil benda,
   dekati, sentuh, kunci pada genggaman, pindahkan berat, lepas, lalu pulih.
   Saat memutar papan, papan tetap pada porosnya. Tangan mengikuti sisi
   papan selama kontak. Dilarang menempelkan papan ke tangan sampai terlepas.
6. Bangun set dari kebutuhan tindakan. Letakkan marker untuk berdiri,
   berpapasan, bekerja dan menatap. Cek bidang pandang sebelum menambah detail.
7. Kelompokkan figuran berdasar maksud. Acak fase secara deterministik.
   Aktifkan rig lengkap untuk pelaku dekat, sederhanakan wajah di jarak
   menengah dan pakai instance bervariasi jauh. Pisahkan animasi per orang.
8. Susun pose utama lalu perpindahan berat, arah mata, gerak susulan busana
   dan reaksi. Periksa kontak, siluet dan lintasan dari kamera serta samping.
9. Gunakan kamera sesuai hal yang perlu diketahui penonton. Untuk denah,
   ganti proyeksi lewat potongan yang jelas. Untuk perbandingan, pakai ulang
   path, lensa dan titik waktu. Tampilkan angka dengan teks yang diverifikasi.
10. Render uji berbiaya rendah, catat masalah per frame, perbaiki dan buka
    ulang .blend di proses bersih untuk mengecek semua dependensi.
```

### Arahan seni untuk anak pada gambar acuan

**Raka.** Bentuk rambut cokelat dalam rumpun besar menyapu kiri dengan beberapa helai penegas. Mata cokelat, alis tebal yang mudah berubah, pipi hangat dan senyum sedikit tidak simetris. Gunakan kaus jingga, aksen toska, celana pendek biru tua, sepatu jingga-putih dan tas bertali tebal. Saat olahraga, letakkan tas di bangku dan catat waktu diambil lagi. Biarkan kaus jingga paling menonjol. Hindari pola kotak transparansi, tanda air dan logo gambar sumber.

**Dua tingkat gaya.** Untuk adegan ringan pilih proporsi bergaya sederhana dengan kepala bulat dan ekstremitas terbaca seperti fungsi visual video 2 dan 4. Untuk jarak dekat pilih wajah lebih halus, kelopak, bentuk pipi, jari dan bahan seperti sasaran gambar anak. Proporsi dan identitas tetap konsisten sepanjang episode. Versi sederhana untuk pratinjau diberi tanda `proxy` sampai karakter final siap.

**Pemeran pendamping.** Sari memakai bob, jepit kuning dan biru. Bu Ratna berkerudung nila dengan peluit. Pak Darto berseragam biru tua, mencatat di buku. Bu Lina berkacamata bundar dan bersanggul. Pak RT berambut abu, membawa map saat rapat. Bu Tini bertopi lebar dengan sepatu kebun. Buat peran baru dengan alasan tindakan, misalnya penjaga loket memeriksa kupon dan pembeli menunggu timbangan. Variasi tidak berhenti di warna pakaian.

### Arah gerak yang bisa diperiksa

Pada 24 fps, coba mata bergerak 2–4 frame mendahului kepala, bahu menyusul, dan satu reaksi terlambat 4–10 frame bila sesuai emosi. Beri persiapan sebelum mengangkat benda dan pemulihan sesudahnya. Angka ini titik awal penyutradaraan. Untuk jalan, kunci telapak selama menapak dan sesuaikan langkah dengan jarak. Hindari semua tokoh mengangguk tiap akhir kalimat.

**Contoh kontak 48 frame.** Di frame lokal 0–7 Pak RT membaca sisi dalam. Pada 8–15 tangan mendekat. Pada 16 telapak bertemu tepi. Pada 17–35 pergelangan mengikuti busur putaran. Saat 36–40 papan berhenti, lalu 41–47 tangan melepas. Pastikan tulisan berada di permukaan yang tepat tanpa terbalik seperti cermin.

**Kamera.** Buka dengan orientasi ruang, lanjutkan dengan rencana tokoh, sisipan bukti, reaksi dan akibat. Untuk titik awal kamera perspektif pada sensor horizontal 36 mm, coba 28–35 mm untuk ruang, 40–55 mm untuk interaksi, 65–85 mm untuk ekspresi. Cek framing aktual dan jarak kamera. Hindari tepi lensa lebar pada wajah. Buat gerak kamera hanya saat menuntun pandangan.

**Uji visual.** Kecilkan ke ukuran ponsel. Jika sulit menunjuk tokoh utama dalam satu detik, kurangi kontras latar, rapikan siluet dan pindah kamera. Bila papan tertutup, geser kamera atau figuran terlebih dahulu. Atur lampu utama lembut, cahaya pantul, pemisah siluet dan bayangan kontak di kaki. Kunci eksposur antarshot dalam lokasi yang sama.

## 05 · Prompt operasional Voice Agent

```text
Kamu menyutradarai suara bahasa Indonesia. Baca naskah, durasi gambar,
siapa yang tampak, posisi mikrofon imajiner dan apa yang diketahui penonton.
Kerjakan per kalimat dan per pembicara. Hindari satu pola intonasi berulang.

1. Pilih cara bertutur yang sesuai. Cerita memakai percakapan dan jeda.
   Penjelasan memakai perbandingan konkret. Demonstrasi bergerak memakai
   frasa pendek. Tahan narasi saat benda atau reaksi sudah menjelaskan.
2. Tentukan peran narator. Ia boleh mempercepat waktu, memberi informasi
   yang tak kelihatan atau memancing pertanyaan. Biarkan tokoh mengucapkan
   permintaan, keberatan, keputusan dan leluconnya sendiri.
3. Untuk setiap cue tulis ID, penutur, lawan bicara, niat, teks tayang,
   teks pelafalan, kata utama, jeda, arah nada, perubahan energi, waktu
   target, sumber suara serta tujuan gerak mulut. Pisahkan metadata dari
   kata yang benar-benar diucapkan. Pertahankan voice_id lintas episode.
4. Rekam atau sintesis dua pembacaan untuk kalimat terpenting. Coba rasa
   penasaran lalu versi tenang yang menahan tawa. Dengarkan dengan volume
   setara tanpa melihat gambar. Pilih yang lebih cepat dipahami.
5. Gunakan WAV lokal yang sah atau model lokal yang tersedia. Jangan
   mengirim brief ke situs referensi. Jangan meniru identitas seseorang.
   Bila mesin hanya mendukung satu suara, tawarkan narasi tunggal dengan
   kutipan tidak langsung atau impor WAV per tokoh. Tandai mode pengganti,
   jangan mengubah permintaan multisuara tanpa persetujuan.
6. Simpan audio kering tiap baris. Ukur panjang sesungguhnya. Bila melebihi
   waktu, ringkas kalimat atau panjangkan shot dan pindahkan cue turunannya.
   Pertahankan jeda penting. Jangan memotong suku kata atau mempercepat
   semua suara untuk mengejar angka.
7. Hubungkan gelombang suara kering hanya ke mulut pembicara yang terlihat.
   Narasi, gumam latar dan dialog di luar gambar tidak menggerakkan figuran.
   Simpan posisi jeda, takarir, SFX dan versi aset setelah penguncian waktu.
8. Keluarkan voice bible, lembar cue, daftar WAV dan status aktual,
   penanda mulut, takarir, rencana musik dan laporan dengar. Jika audio
   belum dibuat, sebut seluruh waktunya target sementara.
```

### Pilih cara bercerita

| Kebutuhan | Cara membaca yang dicoba | Hindari |
|---|---|---|
| Komedi ramai seperti acuan 2 | Ajak pendengar ikut penasaran, ucapkan angka jelas, turunkan volume sedikit tepat sebelum kejutan. Sisakan napas setelahnya. | Membaca semua informasi sama cepat atau menambahkan tawa di setiap lelucon. |
| Tur ruang seperti acuan 3 | Sampaikan seolah sedang menunjuk denah kepada satu orang. Gunakan “di sini”, “geser ke kanan” hanya jika kamera mendukung. | Menyebut tiga arah sebelum mata penonton menemukan penanda pertama. |
| Drama ringan seperti acuan 4 | Narator hangat menjaga alur. Biarkan dialog mendadak mengubah energi. Saat bukti muncul, ucapkan fakta satu per satu. | Narator dan tokoh mengulang tuduhan yang sama. |
| Perakitan seperti acuan 1 | Awali dengan rasa takjub ringan. Beri jeda antara nama tahap dan manfaat. Berhenti bicara saat memperagakan suara air. | Membaca label teknis tanpa menyebut perubahannya. |
| Perbandingan cepat seperti acuan 5 | Gunakan dua potong frasa, perubahan dan hasil. Naikkan tenaga saat keputusan, lalu sisakan ruang untuk efek. | Berteriak dari awal atau memasang transisi di setiap kata. |

### Contoh pengarahan per pengisi suara

| Profil | Sikap, energi dan ritme | Contoh yang diucapkan |
|---|---|---|
| `narator_id_01` | Teman yang tahu rahasianya. Mulai santai, naik pada pertanyaan, melambat sebelum benda terungkap. | “Dua loket. Kok yang dipakai cuma satu?” |
| `raka_id_01` | Cepat karena baru menyadari sesuatu. Bicara kepada Sari, tekankan satu kata. | “Sar, lihat belakangnya!” |
| `sari_id_01` | Jeli, awal tegas dan akhir datar yang disengaja untuk komedi. | “Sekarang… kamu yang paling belakang.” |
| `pak_rt_id_01` | Tenang dan jelas. Terkejut kecil saat sadar salah, lalu tertawa lewat napas. | “Lho, dari sini tulisannya buka.” |
| `bu_lina_id_01` | Hangat dan praktis, panggilan pendek yang menembus suasana ramai. | “Empat orang ke kanan, ya.” |
| `bu_ratna_id_01` | Proyeksi suara guru di lapangan. Beri waktu anak merespons. | “Raka, giliranmu!” |
| `pak_darto_id_01` | Hemat kata, tempo tenang. Beri ruang untuk tatapannya. | “Kalau saya jaga gawang… siapa yang jaga gerbang?” |

ID di atas adalah alias internal yang harus dipetakan ke rekaman atau model tersedia. Pilih warna suara dan akting yang sesuai usia peran tanpa mengandalkan perubahan pitch ekstrem.

**Uji A/B pada teks yang sama**

- **Teks tayang** — “Dua loket. Kok yang dipakai cuma satu?”
- **A · penasaran** — Ucap “dua” ringan, diam sekitar 0,25 detik. Sampaikan bagian kedua sambil membayangkan antrean. Naikkan akhir “satu” sedikit.
- **B · menahan tawa** — Ucap bagian pertama seperti menyebut hal biasa. Lihat loket kosong selama 0,4 detik. Tekankan “cuma”, lalu turunkan “satu”.
- **Keputusan** — Untuk misteri pilih A bila versi ini membuat orang mencari penyebab. Untuk komedi dengan bukti yang sudah jelas pilih B bila jedanya terasa alami. Teks yang masuk TTS sama persis kecuali tanda baca yang didukung.

**Bahasa dan pengucapan.** Contoh `6 × 12 m` dibaca “enam kali dua belas meter”, `Rp2.500` dibaca “dua ribu lima ratus rupiah”, `Pak RT` dibaca “Pak er te”, `loket B` dibaca “loket be”. Simpan teks tampilan terpisah. Jangan kirim tanda kurung arahan, huruf kapital penekanan atau SSML ke mesin yang belum diuji mendukungnya.

**Jika terdengar datar.** Pecah paragraf panjang menjadi satu maksud per baris. Ganti kalimat pasif dengan bahasa tutur. Bandingkan dua pembacaan pada volume sama. Sisipkan jeda di penyunting audio apabila TTS tidak merespons tanda baca. Coba rekaman ulang atau suara lain yang diizinkan bila emosi tetap tidak sampai. Jangan gunakan musik untuk menyamarkan diksi yang buruk.

### Referensi suara Indonesia yang bisa dicoba

Tautan ini untuk mendengar dan membandingkan. Daftar nama mengikuti halaman resmi saat ditinjau. Rekomendasi casting berikut adalah usulan audisi. Contoh web tidak dimasukkan ke produksi lokal.

| Sumber | Cari atau putar | Apa yang dibandingkan |
|---|---|---|
| [ElevenLabs · Indonesian Text to Speech](https://elevenlabs.io/text-to-speech/indonesian) | Cari **Andi**, **Bian**, **Dakocan**, **Putri Maharani** pada daftar suara Indonesia. | Uji Andi atau Bian untuk penjelasan denah. Bandingkan Dakocan dan Putri Maharani untuk kalimat komedi. Dengarkan kejernihan konsonan dan perbedaan antara bertanya dan menyimpulkan. |
| [Google Cloud · Supported voices and languages](https://docs.cloud.google.com/text-to-speech/docs/list-voices-and-types?hl=en) | Cari `id-ID` di tabel dan putar sampel `id-ID-Standard-A`, `id-ID-Standard-B`, `id-ID-Chirp3-HD-Aoede` dan `id-ID-Chirp3-HD-Fenrir`. | Pilih dua contoh sebagai pembanding kecepatan, ujung kata dan bunyi “ng”. Jangan memilih berdasarkan nama produk saja. |
| [Piper · sampel news_tts](https://huggingface.co/rhasspy/piper-voices/tree/main/id/id_ID/news_tts/medium/samples) dan [kartu model](https://huggingface.co/rhasspy/piper-voices/blob/main/id/id_ID/news_tts/medium/MODEL_CARD) | Buka `speaker_0.mp3`. Kartu mencantumkan satu penutur, 22.050 Hz, serta CC BY-NC-SA 4.0 pada bagian dataset. | Gunakan sebagai pembanding lokal bila sesuai izin. Verifikasi izin model, data dan keluaran sebelum penggunaan komersial. Siapkan rekaman berizin per orang bila perlu beberapa suara. |

**Tes dengar 15 detik.** Pakai contoh netral “Pagi ini ada dua loket. Yang kiri penuh. Yang kanan… kosong. Tunggu, coba lihat dari belakang. Nah, sekarang jelas, kan?” Uji di speaker ponsel, lalu earphone. Nilai 1–5 untuk kejelasan kata, kewajaran jeda, perubahan emosi, konsistensi tokoh dan apakah suara mudah dibedakan. Target editorial awal minimal 4 di tiap aspek. Simpan alasan pemilihan dan versi suara.

### Sinkron, takarir dan tata suara

1. Pisahkan `DX` untuk dialog, `VO` narator, `AMB` suasana, `SFX` bunyi tindakan dan `MX` musik. Simpan file mentah, hasil bersih dan campuran secara terpisah. Sebelum render gambar ukur jumlah sampel dan laju sampel. Pada 24 fps gunakan `ceil(jumlah_sampel × 24 / laju_sampel)` untuk kebutuhan minimum satu baris. Jadwalkan onset dari waktu kumulatif agar pembulatan tidak menumpuk.
2. Jika waktu fonem tersedia, tutup bibir pada m/b/p, pertemukan bibir bawah dan gigi atas untuk f/v, bedakan bentuk a, i/e dan o/u. Haluskan perpindahan, kembalikan ke netral ketika diam. Bila hanya ada amplitudo, gunakan amplop suara per baris dengan batas senyap, respons mulut halus dan pemeriksaan manual. Jangan menyebut hasil ini sinkron fonem.
3. Buat takarir dari audio akhir. Maksimal dua baris pendek per tampilan, pecah sesuai frasa, beri kontras terang-gelap. Coba lebar sekitar 80% bingkai, jaga jalur kanan dan bagian bawah untuk antarmuka platform. Pindahkan ketika menutupi wajah, tangan, papan atau angka. Hindari menampilkan jawaban sebelum penonton mendengarnya.
4. Musik latar orisinal atau berizin, instrumental ringan untuk bazar, satu aksen saat perubahan, ritme renggang saat orang bicara. Mulai dari reduksi musik sekitar 4–8 dB ketika VO/DX masuk. Uji sekitar −16 LUFS terintegrasi dan puncak sejati maksimal −1 dBTP pada master sebagai titik awal internal. Ukur ulang setelah enkode. Sesuaikan dengan tujuan distribusi dan dengarkan kembali dalam mono.
5. Saat kualitas suara kurang baik, dengarkan DX/VO sendiri, kemudian tambah AMB, SFX dan MX satu per satu. Perbaiki jalur pertama yang mengaburkan kata. Jika WAV belum ada, keluarkan lembar rekam dan status `planned`.

## 06 · Episode lengkap untuk menguji semua bagian

### Kok Cuma Satu yang Buka?

**Komedi sekolah · 36 detik · 864 frame · 12 shot · empat tokoh aktif, delapan murid, satu narator di luar gambar.**

**Premis.** Dua loket bazar sudah siap, tetapi seluruh murid berkupon menumpuk di A. Dari sisi Pak RT, papan B terlihat benar. Dari sisi pembeli, tulisannya TUTUP. Raka menemukan sebabnya dan mempersilakan yang lain lebih dulu. Ia lupa tempatnya sendiri.

**Kunci ruang.** Saat menghadap stan, A merah di kiri, B toska di kanan. Bu Lina di belakang A, Pak RT di belakang B. Delapan murid dihitung terpisah dari Raka dan Sari. Dua papan berdiri pada poros masing-masing. Hanya B yang berputar. Gambar dari sisi penjaga perlu menyertakan tanda bahwa kamera sekarang di dalam stan.

**Kunci pemeran.** Gunakan kembali `raka` dan `sari` dari seri jika ada. Gunakan `bu_lina` dan `pak_rt` sesuai registri atau buat satu versi awal jika belum pernah dibangun. Tetapkan `murid_01` hingga `murid_08` untuk episode ini. Narator tidak dihitung sebagai tubuh di layar.

### Arahan gambar untuk animator dan editor

| Shot · detik | Cara bercerita | Tindakan yang terlihat | Musik, suasana, efek |
|---|---|---|---|
| S01 · 0–3 | ensemble | Lebar sejajar mata. Raka di antara dua jalur. Delapan murid berdesakan di A, Sari di tepi B. | Kertas kupon, riuh pelan. Musik masuk setelah pertanyaan. |
| S02 · 3–6 | cutaway | Atas, A tetap kiri. Hitung hanya delapan murid berkupon. Garis tipis mengitari tiap jalur bergantian. | Motif dua ketuk, jeda sebelum “kosong”. |
| S03 · 6–9 | ensemble | Sari mengintip dari luar garis B. Pak RT menata jeruk di belakang loket. Sari mengangkat dagu ke arah papan. | Jeruk menyentuh baki. |
| S04 · 9–12 | evidence | Mengikuti mata Raka. Sisipan depan B menampilkan TUTUP merah, lalu tatapan Raka mencari Pak RT. | Musik mengecil. Jaga huruf bebas takarir. |
| S05 · 12–16 | evidence | Dari belakang bahu penjaga, sisi dalam terbaca BUKA. Sisakan tepi papan dan poros dalam bingkai. | Suasana pasar tetap. Hentikan irama untuk jawaban. |
| S06 · 16–19 | evidence | Sudut samping. Raka bergerak setengah langkah supaya melihat kedua sisi secara bergantian, lalu menunjuk poros. | Gesek sepatu, tanpa efek komedi tambahan. |
| S07 · 19–21 | comparison | Detail tangan memutar papan B setengah putaran. TUTUP menjadi BUKA ke arah pembeli. Tahan sesaat. | Kontak pada 472, klik pada 492. Tanpa ucapan dan musik. |
| S08 · 21–24 | ensemble | Bu Lina menatap empat murid terakhir dan memberi isyarat ke B. Murid terdekat menjawab dengan anggukan. | Musik kembali ringan. |
| S09 · 24–28 | cutaway | Ulangi denah yang sama. Murid 05–08 menyeberang lewat empat lintasan. Raka menepi dan mempersilakan. A dan B masing-masing empat. | Langkah bergantian, hapus panah setelah murid terakhir tiba. |
| S10 · 28–31 | ensemble | Raka masuk ke ujung B setelah empat murid. Sari tetap di luar jalur. Ia melihat antrean, lalu melihat Raka. | Berhenti sejenak sebelum pertanyaan. |
| S11 · 31–34 | ensemble | Sari menirukan gerak tangan Raka sekali, tanpa menirukan suaranya. Raka baru sadar. | Turunkan musik, beri ruang pada dua kata terakhir. |
| S12 · 34–36 | ensemble | Pandangan Raka jatuh ke tangannya sendiri. Ia pelan-pelan menariknya ke belakang, tersenyum malu. Dua loket tetap melayani. | Kertas kupon dan satu aksen pendek, tutup di ekspresi Raka. |

### Lembar rekam

Frame global dimulai dari nol. Batas akhir tidak ikut dihitung. Semua jam rekam di bawah ini target sebelum WAV diukur. Nama `pak_rt` dan `bu_lina` pada data merujuk ke Pak RT dan Bu Lina.

| Shot · frame | Suara | Teks yang diucapkan | Arah baca |
|---|---|---|---|
| S01 · 2–71 | narator | Dua loket. Kok yang dipakai cuma satu? | Penasaran, tahan sebentar setelah “loket”, naik tipis di “satu”. |
| S02 · 75–140 | narator | Kiri, delapan anak. Kanan… kosong. | Lebih tenang, turunkan “kosong”, hindari suara iklan. |
| S03 · 150–212 | Sari | Rak, itu ada yang jaga, lho. | Pelan kepada Raka, tekankan “jaga” seperti sebuah petunjuk. |
| S04 · 222–279 | Raka | Tapi, Pak… kok tutup? | Ragu dulu, alihkan suara dari Sari ke penjaga. |
| S05 · 297–373 | Pak RT | Lho, dari sini tulisannya buka. | Sungguh-sungguh bingung, tekan “sini”. Beri ruang untuk senyum. |
| S06 · 392–447 | Raka | Pak, coba putar papannya! | Nada berubah dari ragu menjadi yakin. Tekankan “putar”. |
| S08 · 510–566 | Bu Lina | Empat orang ke kanan, ya. | Panggilan ramah yang menjangkau ujung barisan, jelas di “empat”. |
| S09 · 582–631 | Raka | Silakan, duluan aja! | Cepat, tulus, sedikit tersenyum. Sisakan waktu untuk melihat hasil. |
| S10 · 682–741 | Raka | Lho, kok aku paling belakang? | Tarik napas pendek. Pertanyaan tulus dengan akhir mengecil. |
| S11 · 749–814 | Sari | Tadi siapa yang bilang, “duluan aja”? | Menahan tawa, lambat pada kutipan, lalu diam. |

**Fokus penyuntingan.** Mulai musik setelah penonton mengerti pertanyaannya. Saat tulisan pertama terlihat, jangan pasang teks narasi di atas papan. Sisakan 19–21 detik untuk tindakan, dan dua detik terakhir untuk ekspresi. Bila lelucon kurang terasa, perpanjang tatapan Sari atau reaksi Raka beberapa frame sebelum menambahkan kata-kata.

**Pemeriksaan hitungan.** Di frame 82, A berisi murid 01–08 dan B kosong. Di frame 671, A berisi 01–04, B berisi 05–08. Setelah itu Raka masuk sebagai orang kelima di belakang B. Sari tetap di luar jalur. Tidak ada murid baru yang muncul untuk mengisi ruang.

### Contoh Blender dalam paket

Buka `blender/Bazar-Sekolah.blend` dan pilih tampilan kamera. Tekan spasi untuk meninjau linimasa lokal. Ada empat kamera, dua stan, dua belas tokoh 3D, kedip, perubahan kepala, gerak mulut sederhana Raka dan papan B berporos. Berkas ini **studi tata letak terpisah selama lima detik**, memadatkan beberapa momen cerita untuk pemeriksaan. Angka di tabel ini mengikuti frame Blender mulai **1**. Angka tersebut tidak merujuk ke linimasa naskah 36 detik.

| Frame Blender | Apa yang diuji | Hasil yang perlu dilihat |
|---|---|---|
| 1–32 | Panggung lebar | Jambul, kaus jingga, arah telunjuk, dua loket, antrean dan penjaga. |
| 33–54 | Denah | Delapan murid di A, Raka di sela jalur, Sari di sisi B. |
| 55–88 | Sisipan papan | TUTUP merah berubah menjadi BUKA hijau tanpa tulisan terbalik. |
| 89–120 | Kembali ke tokoh | Mata dan arah telunjuk Raka kembali menjadi pusat perhatian. |

Contoh dibangun dari geometri Blender dan pengendali objek sederhana. Papan dianimasikan pada poros sendiri. Belum ada tangan yang memutarnya, perpindahan empat murid, rig deformasi produksi, suara atau sinkron bibir dari WAV. Render frame pilihan berukuran 540 × 960. Gunakan untuk memeriksa blocking dan keterbacaan, lalu lengkapi akting sesuai tabel utama. Bentuk akhir, detail jari dan bahan masih perlu dipoles untuk mencapai kualitas gambar anak acuan.

## 07 · Menjaga skema dan alur aplikasi

### Batas yang berlaku

| Jalur | Pertahankan |
|---|---|
| V6 | Baca kode aplikasi dan proyek aktual. Biarkan alur lama, aset, hak akses serta pilihan mesin semula tetap berjalan. |
| V7 CPU 7.0.0 | `version: 7`, `title`, `cast` dan `scenes`. Maksimum 64 KiB UTF-8, 1–8 tokoh per proyek, 1–3 aktor per adegan, 1–24 adegan, total ≤60 detik, grid 0,25 detik. Satu pembicara terlihat. Lokasi `bedroom` atau `garden`, kamera `static/push/follow`, aksi `idle/nod/wave/walk`. Hormati validasi yang ada. |
| V8 · usulan | Adapter dan penanda fitur terpisah. Tahap perencanaan, penempatan, resolusi jalur serta suara. Waktu per frame. Anggaran orang dan durasi diuji sesuai mesin. Jangan mengirim dokumen V8 ke parser V7. |
| Paket contoh | `bazar.plan.json` adalah rancangan penyutradaraan. Tiga contoh `kiper.*.json` berisi fragmen kontrak terdahulu. Semuanya bahan pengujian dan dokumentasi, belum berupa pekerjaan render yang lengkap. |

**Jalur lama tetap bisa diuji.** Untuk V7, ID mengikuti `[a-z][a-z0-9_]{0,31}`, warna enam digit heksadesimal tanpa pagar, koordinat `x` di antara −0,85 dan 0,85, `to` khusus `walk`. Pertahankan pilihan WAV, Piper lokal atau sumber lain dari mesin itu. Jangan mengubah batas waktu pekerja, profil, migrasi lama atau pilihan awal pengguna demi mengaktifkan V8.

### Urutan berkas dan ketergantungan

| Urutan | Masukan menjadi keluaran | Kapan boleh lanjut |
|---|---|---|
| 1 | Brief bebas menjadi `brief.md` dan `beats.json` | Tujuan, kejadian, urutan, hasil dan asumsi dapat ditelusuri. |
| 2 | Registri seri menjadi `cast.json`, `sets.json` dan `props.json` | Semua ID, versi sumber, pemilik dan lokasi terdaftar. |
| 3 | Beat menjadi `script.md`, `dialogue/`, `cues.json` dan arahan pendamping | Teks sesuai peran. Durasi rekaman sudah diketahui sebelum kunci waktu. |
| 4 | Penempatan serta waktu menjadi `shots.json` dan animatik | Frame mencakup durasi penuh. Ujung satu shot cocok dengan awal berikutnya. |
| 5 | Resep tervalidasi menjadi aset dan shot `.blend` | Uji buka ulang, kamera, rig, kontak, bahan dan aksi terpenting. |
| 6 | Gambar berurutan dan WAV terpisah menjadi master | Validasi frame, audio, takarir dan hak akses sebelum menandai selesai. |
| 7 | Master menjadi `video.mp4`, `audio.wav`, `poster.png`, `teks.srt` jika ada ucapan, `status.json` dan laporan QC | File dapat diputar dan aset revisi lama tetap utuh. |

### Bentuk data yang dipertahankan

**Tahap penempatan** memuat `version`, `shot_id`, `frames`, `set_id`, `connected_sets`, `story_lead`, `visual_focus`, `cast_placements[]` dan `crowd`. Setiap penempatan berisi `id`, `anchor` dan `action`. Setiap kelompok berisi ID, zona, tindakan dan offset per anggota. Satu ID hanya boleh mengisi satu posisi pada waktu yang sama.

**Tahap resolusi** memetakan penempatan ke `actors[].tracks`. Pertahankan `camera.must_show`, `props[].in_state`, `props[].out_state`, `contacts`, `dialogue`, `audio_events` dan `exit_state`. Simpan posisi dan arah fisik, bukan hanya deskripsi. Properti yang masih dipegang ketika kamera berpindah membawa ikatan itu ke shot selanjutnya.

**Contoh baris dialog yang terlihat** mengikuti struktur terdahulu. Pisahkan perintah cara baca dari teks yang diserahkan ke TTS.

```json
{
  "shot_id": "S06",
  "frames": [
    384,
    456
  ],
  "dialogue": [
    {
      "id": "S06_raka_01",
      "speaker": "raka",
      "voice_id": "raka_id_01",
      "text": "Pak, coba putar papannya!",
      "delivery": "Nada berubah dari ragu menjadi yakin. Tekankan “putar”.",
      "frames": [
        392,
        447
      ],
      "audio_asset_id": "S06_raka_01",
      "lip_sync_target": "raka"
    }
  ]
}
```

**Contoh tambahan arahan** disimpan di berkas pendamping berdasarkan ID stabil. Validator khusus membaca bagian ini. Jangan menambahkannya ke objek yang menolak kolom baru.

```json
{
  "project_id": "bazar_sekolah",
  "shot_id": "S06",
  "cue_id": "S06_raka_01",
  "track": "DX",
  "spoken_text": "Pak, coba putar papannya!",
  "listener_id": "pak_rt",
  "stress_word": "putar",
  "intent": "menguji dugaan",
  "energy": "ragu ke yakin",
  "pause_after_ms": 240,
  "take": "A",
  "status": "planned"
}
```

**Narator dan suara di luar gambar.** Di rencana V8, gunakan `speaker = narator`, `track = VO` dan `lip_sync_target = null`. Percakapan dari luar kamera tetap DX, dengan target mulut kosong hingga penutur tampak. Jika parser lama menuntut aktor nyata untuk semua baris, simpan VO di berkas pendamping dan gabungkan di tahap audio. Jangan menambahkan boneka pembicara ke set. Untuk demonstrasi tanpa tokoh, simpan `focus_object_id` di rencana dan buat dukungan adapter eksplisit sebelum menjalankannya.

**Waktu.** Gunakan rentang `[awal, akhir)` dengan akhir eksklusif. Contoh S07 bazar berdurasi dua detik pada `[456,504)`. Kontak di frame 472 dan bunyi klik di 492. Di Blender yang dimulai dari 1, rentang ini menjadi 457–504 inklusif. Tulis `frame` untuk kejadian sesaat, `frames` untuk bunyi yang berlangsung. Waktu takarir berasal dari audio final.

### Prompt khusus untuk agen coding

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

## 08 · Perpustakaan prompt harian

Gunakan setelah memuat prompt induk. Jika hanya punya ide pendek, bagian yang kosong diisi otomatis. Ganti mode menjadi `PRODUKSI` saat mesin sudah mendukung fitur yang diminta.

### Formulir yang dapat digunakan berulang

```text
MODE = RENCANA
IDE = [...]
PENONTON DAN DURASI = [...]
SERI ATAU EPISODE ACUAN = [...]
TOKOH YANG WAJIB SAMA = [...]
TOKOH BARU DAN JUMLAH ORANG DI LAYAR = [...]
LOKASI, WAKTU DAN BENDA PENTING = [...]
HAL YANG HARUS DIPAHAMI TANPA SUARA = [...]
GAYA GAMBAR ATAU NOMOR ACUAN = otomatis
GAYA NARASI, DIALOG, AKSEN DAN SUMBER SUARA = otomatis, id-ID
MUSIK, SUASANA, EFEK DAN HAL YANG DIHINDARI = [...]
AKHIR CERITA = [...]
HASIL = naskah, desain tiap tokoh, peta, shot, cue suara, subtitle draf,
        resep Blender, rencana uji dan status kesiapan render
```

### A · Lapangan sekolah dengan tokoh seri yang sama

```text
Buat “Siapa yang Jaga Gerbang?” 30 detik. Raka berjambul kaus oranye,
Sari dengan jepit kuning, Bu Ratna dan Pak Darto tetap sesuai seri.
Tambahkan delapan murid, dua latihan, dua menunggu, tiga menonton,
satu mengambil kerucut. Tampilkan seluruh 12 orang dalam pembuka.
Raka menendang melewati tiang. Dari kamera rendah, ikuti bola ke kanan
hingga Pak Darto menghentikannya dengan sol kanan sambil tetap mencatat.
Ia menolak jadi kiper karena harus menjaga gerbang. Sisakan jeda ketika
Raka melihat gerbang. Bedakan suara guru memanggil, anak terengah,
dan penjaga yang santai. Hentikan musik sebelum bunyi sol menyentuh bola.
Gunakan cakupan S05 dan S06 dari panduan lama untuk uji gerak.
```

### B · Pasar dan kampung dengan banyak orang baru

```text
Buat komedi 48 detik tentang dua keranjang merah tertukar di pasar.
Semua tokoh baru. Nisa penjual jamu, Pak Umar pembawa sayur, Dini kurir,
Bu Rini pembeli, dan sepuluh pengunjung dalam tiga kelompok. Pertahankan
wajah Nisa dari kios hingga gang rumah. Bedakan keranjang dengan simpul
kuning dan simpul hijau, tunjukkan siapa menyentuh yang mana. Buka saat
Nisa menuang isi keranjang dan menemukan seikat bayam. Mundur singkat
ke momen serah terima. Gunakan denah dua kios dan satu gang untuk melihat
jalur yang bersilangan. Kembali ke pasar saat keduanya bertemu.
Lelucon terakhir, mereka menukar keranjang tapi lupa menukar tutupnya.
Suara narator hangat. Beri ruang untuk bunyi anyaman dan reaksi pembeli.
```

### C · Kantor, pemeran dewasa dan bukti dekat

```text
Animasi 40 detik. Semua karakter dewasa, tanpa tokoh sekolah. Maya staf
administrasi, Joko satpam, Dina ketua rapat, Reno teknisi dan enam staf
latar. Di lobi, Maya menekan cetak berkali-kali. Printer di depannya diam.
Potong ke denah lantai. Jalur biru menuju printer ruang rapat di balik
kaca. Tampilkan stiker nomor mesin dan satu lembar yang keluar. Dina masuk
membawa setumpuk salinan. Maya pelan berkata, “Berarti… yang sebelas
juga masuk, ya?” Gunakan tempo tenang di awal, bunyi printer yang makin
rapat, lalu hening sebelum kalimat terakhir. Simpan map selalu di kiri.
```

### D · Sawah, orang tua dan penjelasan alur air

```text
Buat cerita 45 detik sepulang sekolah. Gunakan kembali Raka, Sari dan
Bu Lina. Tambahkan Bu Tini serta empat petani baru. Sawah dekat jalan
masih kering padahal air mengalir. Bu Tini meminta anak-anak mengamati
dari pematang. Pakai kamera atas yang terkunci, sorot satu percabangan,
lalu dekatkan kamera ke tumpukan daun. Bu Tini mengangkatnya dengan alat.
Ulangi kamera atas dengan arah panah yang benar, kemudian tampilkan riak
di petak yang tadi kering. VO menjelaskan hubungan sebab akibat dalam
dua kalimat. Sisakan suara air sendiri sebelum respons anak.
```

### E · Warga kampung, Pak RT dan penataan lapak

```text
Durasi 60 detik. Pak RT dan Pak Darto adalah tokoh seri. Bu Warni,
penjual es dan sembilan warga dibuat baru. Saat pasar malam disiapkan,
gerobak tidak bisa berbelok di depan pos ronda. Perlihatkan sudut roda
yang membentur kaki meja, lalu denah gang dari atas. Tampilkan dua opsi
letak lapak dari kamera yang persis sama. Warga menggeser satu meja.
Ulangi gerak gerobak dan biarkan penonton melihat ruang yang kini cukup.
Jangan menyebut angka ukuran yang tidak tersedia. Akhiri saat Pak RT sadar
kursi rapatnya sendiri yang tadi menghalangi meja.
```

### F · Penjelasan ruang tanpa pemeran

```text
Jelaskan dalam 35 detik bagaimana halaman sempit bisa menjadi bazar.
Tanpa manusia. Mulai dari hasil jadi selama satu detik. Kembalikan ke
halaman kosong. Bangun lantai, dua stan, jalur masuk, jalur keluar, lalu
kanopi dan bayangan satu per satu di Blender. Kunci kamera ortografis
saat membandingkan letak. Perlihatkan jalur terputus sebelum mengubahnya.
Tampilkan marka yang tersambung sesudahnya. Narator berbicara seperti
memandu satu orang. Hindari daftar istilah teknis atau promosi.
```

### G · Demonstrasi bergerak dan perubahan bahan

```text
Buat perjalanan mobil pengantar buku orisinal dari kampung menuju sekolah
selama 30 detik. Pengemudi yang sama, dua petugas perpustakaan dan enam
murid di tujuan. Mulai dengan versi akhir lalu ulangi sebuah tikungan
dengan lintasan, kecepatan dan kamera terkunci. Tunjukkan satu perubahan
per tahap, kontur jalan, pepohonan, pantulan kaca, bayangan, lalu kabut
jauh. Bawa penonton sebentar ke sudut pandang pengemudi saat atap sekolah
muncul. Gunakan narasi perubahan dan dampaknya. Ganti musik dengan suara
pintu geser ketika buku diturunkan. Hindari angka kecepatan fiktif.
```

### H · Cerita panjang dengan tokoh dan barang yang tetap

```text
Buat cerita kampung 150 detik tentang kotak bekal tertukar. Bab pertama
masalah di kelas, bab kedua menelusuri perjalanan kotak lewat pasar,
bab ketiga ibu, guru dan satpam mempertemukan dua pemilik di gerbang.
Gunakan Raka dan Bu Ratna yang sama, keluarga tetangga baru, minimal
enam murid serta pengunjung pasar. Pakai satu klip pengunci untuk setiap
kotak dan satu ciri pembeda yang selalu terlihat. Buka dengan kotak
yang ternyata berisi alat jahit. Masukkan waktu, bukti, saksi dan dialog
secukupnya. Akhiri saat kedua kotak sudah kembali tetapi sendoknya
tertukar. Gunakan linimasa induk, pecah pekerjaan di batas adegan,
simpan pose keluar, posisi benda dan suasana saat menyambung bab.
```

### I · Revisi terbatas

```text
MODE = REVISI. Gunakan revisi bazar terakhir yang lolos. Pertahankan
pemeran, jenis suara, jumlah murid, lokasi dan durasi episode. Di S05
arah mata Pak RT belum mengarah ke papan. Di S07 telapak menembus papan.
Perbaiki kedua masalah itu. Bandingkan posisi awal, kontak dan lepas.
Jika audio S05 berubah, perbarui turunan waktu yang terdampak saja.
Jelaskan shot yang dibuat ulang dan alasan setiap perubahan.
```

## 09 · Uji penerimaan dan hasil produksi

### Periksa risiko yang paling mahal lebih awal

| Tahap | Ujian | Syarat lanjut |
|---|---|---|
| Desain | Bandingkan tokoh dalam siluet, tampak dekat dan jarak jauh. Uji pakaian kedua pada orang yang sama. | Pemeran aktif dapat dibedakan tanpa membaca nama. Wajah dan suara lama konsisten. |
| Tata ruang | 360 × 640, pratinjau ringan. Uji bazar dengan 12 orang, lalu kantor dan sawah memakai susunan berbeda. | Fokus, arah masuk, jumlah orang, keterbacaan benda dan posisi kamera benar. |
| Gerak | Uji 540 × 960 pada 24 fps. Episode sekolah S05–S06 memakai `[264,384)`, tepat 120 frame. | Kontak di 284, kaki tumpu tidak bergeser, bola berhenti dan reaksi murid tidak serentak. |
| Suara | Dua pembacaan hook, lima profil bazar, satu cue tanpa mulut dan satu kontak hening. | Penutur jelas, jeda terbaca, tidak ada gerak mulut dari musik atau VO. |
| Bahan dan lampu | Coba frame sulit pada 720 × 1280 dan 1080 × 1920. Uji sampel bertahap 8, 16, 32 lalu naikkan jika perlu. | Wajah, rambut, tulisan dan bayangan terbaca. Tinjau beberapa frame berturut-turut untuk memeriksa kedipan. |
| Kapasitas | Render satu detik aksi tersulit dan satu detik paling ramai. Ukur detik per frame, RAM puncak, ruang dan dampak ke aplikasi. | Satu pekerjaan berat aktif, tidak mengganggu layanan. Catat estimasi berdasarkan mesin aktual. |
| Penyerahan | Periksa MP4, jumlah frame, audio, takarir, poster, aset, laporan dan hak unduh. | Sebut resolusi render asli secara jujur. Simpan hasil sebelumnya sampai revisi baru lolos. |

**Profil yang disarankan.** Satu worker berat, 2–4 thread sebagai awal. Sesuaikan setelah pengukuran. Gunakan model latar lebih ringan, instance untuk benda berulang, cache gerak dan render per shot agar kegagalan bisa diulang sebagian. Jika denoiser tidak tersedia, uji kualitas sampel aktual. Jangan menjanjikan durasi pengerjaan tanpa pengukuran.

**Master vertikal.** Target 1080 × 1920 asli, 24 fps tetap, MP4 H.264, piksel yuv420p, audio AAC 48 kHz, takarir SRT terpisah serta teks tertanam bila diminta. Periksa durasi per jalur setelah enkode. Untuk anggaran terbatas tawarkan 720 × 1280 berlabel HD. Pembesaran gambar kecil tidak menambah detail model. Simpan catatan resolusi sumber dan profil ekspor.

**Cerita di atas satu menit.** Gunakan waktu global dan ID tokoh yang sama. Potong pada perubahan adegan yang wajar. Buat daftar awal/akhir tiap bab, simpan keadaan properti, suara lingkungan dan frame terakhir. Hindari ucapan terputus atau intro berulang. Klip yang masih dikirim ke V7 harus lolos semua batas V7 sendiri, termasuk lokasi, pemeran dan tindakan. Memotong durasi saja tidak menyelesaikan ketidakcocokan fitur.

### Uji negatif untuk pengembang

- Masukkan dua ID sama di dua zona, satu socket hilang, aktor tidak terdaftar, aksi asing, satu berkas WAV hilang dan akhir audio melewati batas shot. Masing-masing harus menghasilkan alasan spesifik dan lokasi kesalahan.
- Coba permintaan dua belas tokoh ke V7. Tunjukkan kebutuhan V8 sebelum antrean mulai. Jangan menyusutkan daftar diam-diam.
- Coba narator tanpa aktor, pemeran kembar dengan ID berbeda, perubahan pakaian, pengguna lain membuka aset privat dan dua klik render identik. Periksa hasil sesuai hak akses dan dukungan versi.
- Ubah hanya dialog S05. Uji ulang jadwal, mulut dan takarir. Pastikan aset penyusun set tetap dipakai.
- Putuskan pekerjaan pada satu shot di lingkungan uji. Pastikan pemulihan tidak menghapus rekaman atau frame yang sudah lolos.

### Format laporan agen setiap selesai bekerja

```text
Judul, mode dan revisi =
Tujuan penonton dan asumsi =
Tokoh dipakai ulang / baru / terbanyak dalam satu gambar =
Lokasi, gaya utama dan sisipan =
Shot, fps, frame, durasi target dan aktual =
Sumber suara, jumlah penutur terverifikasi dan hasil tes dengar =
Berkas yang benar-benar dibuat =
Hasil cek tanpa suara, dengar tanpa layar dan uji ponsel =
Ukuran asli, hasil ekspor, waktu proses dan RAM bila diukur =
Masalah yang belum selesai, ID shot, frame dan koreksi =
```

**Aturan akhir.** Jika gambar tanpa audio masih menyampaikan masalah dan perubahan, pertahankan kesederhanaannya. Jika audio tanpa layar membingungkan, perbaiki pilihan kata, karakter suara dan jedanya sebelum menambah musik.

---

**Acuan internal.** Master V7 CPU, Panduan Blender Agent AI Video Studio V8, gambar anak dan tujuh video kiriman pengguna yang dibahas pada bagian 02. Tautan audisi ada di bagian 05. Paket ZIP memuat panduan sebelumnya sebagai referensi tambahan. Jika ada perbedaan contoh, gunakan brief aktif dan kontrak tervalidasi sebagai acuan utama.
