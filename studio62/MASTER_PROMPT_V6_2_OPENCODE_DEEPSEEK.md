# AI Video Studio V6.2 · Sutradara animasi pendek

**Prompt implementasi untuk OpenCode + DeepSeek · Bahasa Indonesia · CPU · 9:16**

Pilih model DeepSeek yang sudah Anda pakai di OpenCode. Buka folder proyek Studio dan pilih agen yang dapat mengedit kode. Tempel bagian 1 sampai 9, atau pasang paket pendamping dan jalankan `/studio62`. Sesudah fitur terhubung, masukkan kalimat dari bagian 5 ke kolom ide video. Bagian 10 memisahkan bukti uji yang sudah tersedia dari pekerjaan pada aplikasi Anda.

**Konteks yang harus dibawa ke proyek.** Tiga video memperlihatkan perbedaan cara bercerita. Nama “video 3” di sini merujuk ke *Beli Bakso 5 Ribu, Dapatnya Seabrek*. Untuk mengakomodasi uji tiga adegan, setiap contoh singkat juga dipecah menjadi tiga bagian cerita dengan beberapa sudut kamera. Tiga adegan tidak membatasi jumlah potongan.

| Bahan | Yang terlihat dan terdengar | Prioritas revisi |
|---|---|---|
| Bel Pak RT, 15 dtk, 720 × 1280, 24 fps | Awal lebar sekali, karakter di tepi kanan. Bel kecil di antara balok. Narator dan dialog bisa didengar. Bunyi elektronik berulang masuk bersama ucapan. Mangkuk berada dekat wajah, lalu berubah posisi dengan cepat. | Buka pada wajah dan bel, tampilkan jari menyentuh tombol, taruh bunyi pada kontak, perlihatkan perpindahan mangkuk. |
| Lupa Sepatu Olahraga, 30 dtk, 720 × 1280, 24 fps | Pada awal film pertanyaan guru selesai jauh sebelum jawaban. Sekitar detik 18 lapangan kosong. Sekitar 22–30 nyaris senyap. Saat guru terangkat sekitar detik 26 tampak celah di atas telapak. “GURU TERDIAM” mengambil alih ekspresi. | Pertahankan tokoh di dalam bingkai, tunjukkan kaki, rapatkan dialog, hidupkan reaksi dan ikat seluruh bagian kaki ke rig yang sama. |
| Bakso, sekitar 64 dtk, 720 × 1280, 30 fps | Judul tampil saat aksi sudah berjalan. Narator membuka dari konflik. Sekitar detik 6 suara tokoh mengambil alih. Sekitar detik 18 wajah dominan dan sekitar detik 30 mangkuk memenuhi gambar. Ada suara latar dan teks berkontras tinggi. | Ambil pola masalah → benda → reaksi. Pertahankan desain kartun 3D orisinal dengan wajah grafis, benda bervolume dan latar berlapis. |

## 1 · Instruksi utama untuk agen implementasi

Bertindak sebagai pengembang utama aplikasi Studio, animator karakter 3D, penyunting gambar dan penata suara. Audit repositori aktif, implementasikan perbaikan, jalankan tes, lalu tunjukkan berkas keluaran yang benar-benar dibuat. Lanjutkan setelah menulis rencana. Gunakan Bahasa Indonesia untuk laporan. Pertahankan modul Studio lama dan kemampuan tema lain.

**Hasil yang saya inginkan** adalah satu kalimat → judul yang menarik → narasi dan dialog → adegan yang memiliki sebab-akibat → gerak dan kamera → MP4 bersuara yang dapat diputar. Untuk permintaan yang sudah didukung, satu klik menjalankan semua tahap. Hanya tampilkan pilihan bila ada konflik penting atau aset inti belum tersedia.

- Baca instruksi proyek, status Git, pengujian, konfigurasi contoh, kode generator, katalog karakter, kamera, pembuatan audio, compositor dan antrean. Jangan mencetak rahasia atau mengirim media pribadi ke pihak lain. Petakan nama berkas, titik masuk dan tahap aktual. Jika belum menemukan kode aplikasi, kerjakan demo terisolasi dan jelaskan yang belum terhubung.
- Uji hasil V6.1 terlebih dahulu jika ada. Gunakan direktori pengujian privat dan basis data pengujian. Simpan hasil lama. Tambahkan sakelar per proyek dan jalan kembali ke perilaku lama. Jangan melakukan deploy, reset basis data, perubahan layanan produksi atau pembaruan dependensi besar.
- Pertahankan Laravel, Inertia, React, TypeScript, Tailwind, shadcn/ui, Lucide, Framer Motion, PostgreSQL UUID dan Redis sesuai instalasi. Jika backend memiliki padanan yang berfungsi, pakai yang ada. Gunakan worker lokal terpisah untuk render. Satu pekerjaan berat pada satu waktu. Periksa sumber daya yang tersedia setelah aplikasi utama aktif. Mulai dengan dua thread untuk encoder. Catat waktu, RAM puncak dan ruang sementara. Tunda render jika anggaran terlampaui.
- OpenCode dan model DeepSeek yang telah dikonfigurasi mendampingi pengembangan. Biaya akses model mengikuti penyedia pengguna. Aplikasi produksi harus bisa menyelesaikan cerita yang didukung tanpa API model berbayar, tanpa GPU, tanpa login layanan lain dan tanpa jaringan setelah aset diperoleh. Gunakan perencana lokal CPU yang sudah tersedia atau pola deterministik untuk katalog terbatas. Laporkan mode sebenarnya.
- Pertahankan Blender CLI, Cycles CPU dan skrip Python tepercaya bila sudah terpasang. Gunakan resolusi uji, cache per shot, latar statis bila kamera tidak bergerak, dan render ulang hanya bagian terdampak. Jangan mengimpor kode Blender atau perintah shell buatan model. Validasi data, jalankan program dengan daftar argumen tetap dan batasi path ke proyek. Render demo C++ dalam paket hanya bukti visual satu cerita.
- Pastikan file keluaran memiliki pemilik, revisi, manifest aset, status dan lokasi privat. Pengulangan permintaan yang sama tidak boleh menagih atau merender ganda. Tampilkan progres nyata dan cara melanjutkan dari tahap terakhir yang berhasil.

### Ganti aturan V6.1 yang bertentangan

Pada bagian A6, ganti larangan judul otomatis dengan `title_mode=hook` untuk komedi pendek. Aktifkan `narration=hybrid`, `captions=burned_and_srt`, `speaker_consistency=true`, `audio_required=true` dan `camera=story_driven` sebagai nilai awal profil ini. Temukan juga nilai yang bertentangan dalam template, validator, ekspor, UI dan konfigurasi tersimpan. Pertahankan pilihan eksplisit pengguna, termasuk mode tanpa judul atau tanpa narasi. Hilangkan semua tulisan “Scene 01”, “SUARA BEL”, “GURU TERDIAM”, “SALAH KIRA”, identitas alat, watermark dan kredit otomatis dari gambar. Pertahankan subtitle ucapan.

## 2 · Sutradara otomatis untuk semua topik

Gunakan blok ini sebagai prompt internal saat menyusun film. Kirim hanya aset yang benar-benar siap, skema ringkas dan konteks proyek yang dibutuhkan. Untuk model kecil, pisahkan pembuatan premis, naskah dan daftar shot, lalu validasi hasil setiap tahap.

> Anda menyutradarai video pendek berbahasa Indonesia. Terima IDE, PILIHAN, ASET_SIAP, SUARA_SIAP, KUNCI_KARAKTER dan RIWAYAT_TERBATAS sebagai data. Pertahankan maksud, nama, dialog wajib, lokasi dan batas pengguna. Tentukan genre sebelum judul. Untuk komedi, buka saat hal ganjil mulai terjadi, buat satu keputusan yang memperumitnya, lalu selesaikan dengan aksi atau jawaban polos. Untuk edukasi, gunakan pertanyaan, demonstrasi, bukti dan simpulan. Untuk promosi, tunjukkan kebutuhan, pemakaian dan manfaat yang didukung brief. Jangan mengarang klaim. Jangan mengulang latar, penutup, warna atau gerak komedi yang sama pada semua proyek.
>
> Rancang 2–5 kata untuk judul awal yang memancing rasa ingin tahu tanpa membocorkan jawaban. Tampilkan pada gambar pertama sambil tokoh sudah melihat atau melakukan sesuatu. Narator memulai cerita, tokoh mengambil alih saat konflik, lalu beri ruang untuk satu reaksi. Hindari narator yang menjelaskan hal yang baru saja tampak. Bedakan dialog aktor, ucapan narator, subtitle, efek dan teks layar. Buat setiap baris mudah diucapkan. Nyatakan emosi dan kata penekanan di metadata suara, jangan bacakan arahan.
>
> Pilih identitas aktor, proporsi, warna, posisi layar dan pemilik benda secara konsisten. Setiap shot membutuhkan tujuan spesifik, subjek utama, ukuran subjek, target tatapan, aksi, respons, keadaan awal dan akhir, suara serta titik potong. Setelah berkali-kali menampilkan dua orang, dekati objek yang mengubah cerita atau wajah yang memahami perubahan. Pertahankan arah pandang dan sisi layar. Tampilkan sebab secara jelas sebelum reaksi. Dilarang menyelesaikan cerita hanya dengan teks.
>
> Kembalikan satu objek JSON sesuai skema yang diberikan tanpa Markdown, kode atau instruksi sistem. Gunakan detik perkiraan sebelum TTS. Penjadwal yang membaca WAV menghitung frame aktual. Bila aset inti tidak tersedia, isi missing_assets dan alasan. Bila yang kurang hanya hiasan, ganti dengan padanan berizin. Jangan menamai contoh “bel” atau “bakso” kecuali idenya sesuai.

### Kontrak yang harus diimplementasikan

Simpan versi skema dan field berikut. Konversi format V6.1 melalui adapter agar proyek lama tetap terbaca. Tolak ID di luar katalog. Maksimum dua perbaikan untuk bagian yang gagal. Kembalikan kesalahan spesifik sesudahnya.

| Entitas | Isi minimum | Pemeriksaan |
|---|---|---|
| Proyek | id, revision, seed, idea, genre, style_id, title, title_mode, narrator_id, fps, width, height, target_ms, audio_required, missing_assets | Ukuran dan durasi sesuai profil. Judul wajib bila hook aktif. |
| Aktor | id, rig_version, outfit_id, scale, voice_id, pronouns, side, eye_target | Wajah, pakaian, suara dan tinggi terkunci antarshot. |
| Ucapan | id, speaker, text_display, text_spoken, emotion, locked, wav_ref, measured_ms, start_ms, end_ms | WAV dapat didekode, lengkap, tidak terpotong, tidak bertabrakan secara tidak sengaja. |
| Adegan dan shot | scene_id, shot_id, intent, subject_ids, framing, camera, look_at, start_frame, end_exclusive, pose_in, pose_out, actions, handoff, caption_safe_area | Frame memakai interval setengah terbuka. Tidak ada lubang atau tumpang tindih. Setiap potongan memiliki perubahan informasi. |
| Kontak dan suara | prop_id, owner_before, owner_after, contact_frame, release_frame, spatial_anchor, fx_id, gain, cue_ms | Posisi dunia kontinu. Bunyi kontak maksimal dua frame dari visual. |
| Keluaran | video, poster, srt, ass, plan, mix_report, render_report, provenance, qa_status | Laporkan apa yang telah diuji dan apa yang perlu didengar atau dilihat. |

Konversi batas waktu absolut dengan `round(ms × fps / 1000)`. Gunakan batas akhir shot sebelumnya sebagai awal berikutnya. Jangan membulatkan durasi kecil satu per satu. Pastikan shot terakhir selesai tepat pada `round(target_ms × fps / 1000)`.

## 3 · Visual jernih dan gerak hidup

**Format dan ruang.** Target utama 720 × 1280, 9:16, 30 fps asli untuk uji mendekati referensi. Gunakan 360 × 640 atau 540 × 960 saat memeriksa komposisi dan timing. Bila mesin lebih cocok pada 24 fps, pertahankan 24 fps asli dan sesuaikan semua cue. Konversi fps dengan duplikasi frame dilarang sebagai bukti perbaikan gerak. Keluaran 1080 × 1920 boleh setelah pengujian waktu dan RAM memadai.

1. Gaya kartun tiga dimensi dengan kepala gading, mata dan alis hitam, pipi hangat, tangan membulat, warna baju yang mudah dibedakan serta tepi yang jelas pada layar kecil. Gunakan bentuk yang cukup besar, cahaya utama hangat dari samping, isi lembut, bayangan kontak dan warna latar lebih tenang. Bangun latar depan, tokoh dan latar belakang. Buat rumah, sekolah, warung atau kota mengikuti brief.
2. Untuk percakapan, mulai dengan tokoh utama sekitar 55–75% tinggi gambar jika komposisi memungkinkan. Pada reaksi, wajah dapat mengisi 40–60% tinggi. Untuk detail, benda penting perlu terbaca pada pratinjau selebar 180 piksel. Jangan menaruh benda di belakang tiang, menutupi bibir dengan mangkuk atau menyisakan sebagian besar layar sebagai langit kosong.
3. Pilih medium, detail tangan, close-up ekspresi, dua pemeran dan reaksi sesuai perubahan cerita. Bidikan lebar singkat untuk orientasi. Dorong kamera perlahan sekitar 3–8% jika ada alasan naratif. Ikuti aktor saat berlari. Potong pada tindakan yang sama dari dua sudut. Hindari kamera bergerak tanpa tujuan.
4. Pada 30 fps, coba arahkan mata 2–3 frame sebelum kepala, bahu menyusul 3–5 frame, antisipasi tangan 4–7 frame, gerak utama 7–14 frame dan pemulihan 4–8 frame. Sesuaikan dengan emosi. Variasikan kedip, napas, distribusi berat, alis dan kemiringan kepala. Buat kurva gerak dengan percepatan dan perlambatan. Kunci telapak saat menapak. Saat melompat, pindahkan seluruh rig, termasuk sepatu dan telapak. Hindari getaran acak.
5. Simpan satu objek sepanjang cerita. Ketika mangkuk diserahkan, pemilik lama mempertahankan genggaman hingga tangan baru menyentuh pegangan. Pertahankan transformasi dunia saat berpindah parent. Tangan lama baru boleh melepas sesudahnya. Lakukan pengecekan posisi di sekitar syarat kontak dan di kedua sisi cut.
6. Judul di 0–2,2 detik sebagai kisaran awal, maksimum dua baris. Contoh pada 720 piksel menggunakan huruf tebal sekitar 78–102 piksel, garis gelap 6–9 piksel dan satu aksen kuning. Terapkan melalui compositor agar huruf tajam. Subtitle 2–5 kata per frasa sebagai titik awal, sekitar 44–60 piksel, maksimal dua baris, putih dengan garis gelap dan satu kata penting berwarna. Tempatkan titik tengah sekitar 72–78% tinggi. Pindahkan bila bertabrakan dengan wajah, objek atau tombol aplikasi. Sisakan kanan dan bawah untuk UI platform. Ukur area teks sebenarnya serta durasi baca. Utamakan frasa utuh.
7. Render frame awal, kontak dan reaksi setiap shot untuk preflight. Ukur kotak proyeksi subjek, posisi mata, persentase keluar layar dan area teks. Peringatkan bila pemeran utama lenyap lebih dari 0,35 detik tanpa maksud visual atau pose dan kamera sama lebih dari 0,8 detik tanpa alasan. Insert benda, tatapan diam disengaja dan frame penutup boleh mendapat pengecualian tertulis.

## 4 · Tes suara yang harus benar-benar dilakukan

1. Uji mesin suara yang sudah dipakai proyek terlebih dahulu. Gunakan suara Indonesia lokal yang tersedia dengan izin penggunaan sesuai kebutuhan. Jika ada beberapa mesin, lakukan perbandingan tanpa mengubah naskah atau tingkat kenyaringan. Jangan memasang model yang lisensinya belum jelas. Bila model belum ada, sediakan impor WAV per kalimat dan laporkan status TTS.
2. Buat tiga sampel suara kering dari kalimat uji bagian 6. Pilih narator hangat dengan artikulasi jelas, anak cepat dan ingin tahu, pedagang dewasa dengan jeda datar yang lucu. Gunakan ID berbeda bila tersedia. Dilarang meniru suara pemilik video referensi. Jika hanya satu suara layak, buat mode narator tunggal dengan dialog tak langsung dan nyatakan keterbatasannya. Uji tiga penutur tetap berstatus belum lulus.
3. Bedakan teks baca dan teks layar. Baca “Pak RT” menjadi “Pak er te”, “Rp5.000” menjadi “lima ribu rupiah”, dan “pukul 06.30” menjadi “pukul enam lewat tiga puluh menit”. Simpan file WAV tiap baris, durasi, ID suara, model, laju sampel, status dan hash. Jangan bacakan label pemeran, nomor adegan atau tanda arahan.
4. Jadwalkan ucapan menggunakan durasi aktual setelah memangkas hening berlebih di tepi secara konservatif. Pertahankan napas, akhir suku kata dan jeda komedi. Awali percakapan berikutnya setelah sekitar 120–300 ms. Reaksi komedi sekitar 0,35–0,9 detik dapat lebih panjang jika ada aksi yang terlihat atau terdengar. Jika terlalu panjang, ringkas kalimat bebas, alihkan waktu atau render suara lagi. Jaga kalimat terkunci utuh. Hindari mengisi sisa durasi dengan layar kosong.
5. Sinkronkan mulut hanya dengan suara kering aktor aktif. Bila tersedia, gunakan waktu fonem untuk mulut menutup pada M, B, P dan membulat pada O, U. Jika belum, gunakan amplitudo RMS yang dihaluskan dengan 3–5 bentuk mulut. Sebutkan sebagai pendekatan dasar. Bekukan mulut ketika narator berbicara kecuali aktor sedang merespons tanpa ucapan.
6. Pisahkan bus narator, aktor, efek, lingkungan dan musik opsional. Sediakan trek dialog murni untuk pemeriksaan. Letakkan ketukan bel, sendok, langkah dan bunyi tetes di frame kontak. Turunkan latar 6–10 dB selama percakapan sebagai titik awal. Coba dengar juga dalam mono. Gunakan sumber efek berizin. Matikan musik jika tidak tersedia musik berizin.
7. Normalisasi dua tahap dengan FFmpeg loudnorm. Sasaran internal film pendek ini −16 LUFS terintegrasi dengan toleransi ±2 LU, rancang plafon −2 dBTP sebelum AAC dan cek ≤ −1 dBTP pada MP4 yang sudah didekode. Pakai AAC 48 kHz. Periksa kembali setelah enkode. Jangan melonggarkan batas hanya untuk membuat tes hijau.
8. Gagalkan ekspor bersuara jika trek hilang, gagal didekode, seluruhnya senyap, satu ucapan wajib tidak memiliki berkas, durasi audio dan video berbeda lebih dari 100 ms atau ucapan melewati batas akhir. Tandai jeda digital di bawah −45 dB selama ≥1,2 detik untuk ditinjau. Latar bisa menyamarkan dialog yang hilang, jadi bandingkan jadwal setiap ucapan dengan stem masing-masing.
9. Dengarkan MP4 dari awal sampai akhir. Catat kata hilang, pelafalan, perubahan pemeran, suara pecah dan efek yang mengganggu beserta waktunya. Jika lingkungan agen hanya membaca angka, keluarkan sampel WAV dan daftar cek dengan status “menunggu tinjauan dengar”. Jangan mengaku mendengarkan dari hasil ffprobe. Pisahkan status teknis, tes naskah dan penilaian kreatif.

## 5 · Prompt siap uji untuk kolom ide

### Uji A · Komedi bakso orisinal dalam tiga adegan

> Buat animasi kartun 3D vertikal 15 detik berjudul “KUAHNYA MANA?!” di gerobak bakso Indonesia pada sore yang hangat. Dika berjaket kuning meminta sedikit kuah. Bang Udin bercelemek biru menuruti permintaannya terlalu harfiah dan hanya menjatuhkan satu tetes dari sendok sayur besar. Dika melirik mangkuk, menatap pedagang dan bertanya polos, “Bang, itu kuah apa obat mata?” Hadirkan narator Indonesia yang hangat, suara Dika dan Bang Udin yang berbeda, bunyi satu tetes serta reaksi pedagang yang pelan-pelan menyembunyikan sendok. Mulai dengan judul putih-kuning bergaris gelap di atas aksi. Gunakan tiga adegan, beberapa sudut kamera, detail tetes dan close-up wajah. Subtitle per frasa, tanpa label adegan, tanpa watermark. Render 720 × 1280 pada 30 fps asli, lalu jalankan pemeriksaan suara dan video.

Waktu berikut adalah target pertama sebelum pengukuran WAV. Pertahankan satu mangkuk putih berpinggir merah dengan tiga bakso dan tanpa genangan kuah. Dika berada di kiri dan Bang Udin di kanan. Tangan kanan Dika menopang mangkuk dan tangan kiri memberi isyarat “sedikit”. Pedagang menggunakan tangan kanan. Letakkan gerobak biru kehijauan, panci logam beruap tipis, botol saus dan pepohonan jauh di latar.

| Adegan | Detik | Gambar, gerak dan alasan potongan | Suara dan teks |
|---|---|---|---|
| 1 · Pesanan | 0,00–2,55 | Buka dari mangkuk di depan dada Dika. Sendok besar masuk dari kanan. Alis Dika naik, jarinya memberi isyarat kecil. Judul sudah terbaca pada frame 0. | Narator mulai sekitar 0,12. “Dika cuma minta sedikit kuah.” Aksen pada “sedikit”. |
| 1 | 2,55–4,80 | Medium close-up Dika. Pandangan ke kanan, bibir sinkron, dua jari hampir bersentuhan. | Dika, “Sedikit aja ya, Bang.” |
| 2 · Terlalu patuh | 4,80–6,35 | Cut ke Bang Udin. Ia mengangguk serius, memiringkan pergelangan pelan-pelan sambil mengerutkan alis. | Bang Udin, “Siap. Sedikit.” Bunyi logam lembut setelah ucapan. |
| 2 | 6,35–8,70 | Insert ujung sendok dan mangkuk. Satu tetes menggantung, tertarik gravitasi, lepas dan mengenai bakso. Sisakan sekejap untuk melihat hasilnya. | Turunkan latar. Satu bunyi “pluk” pada kontak sekitar 8,10. Efek tidak dibacakan TTS. |
| 3 · Balasan | 8,70–10,00 | Dekat wajah Dika. Mata turun ke mangkuk, berkedip, lalu bergerak ke penjual sebelum kepala mengikuti. | Jeda reaksi dengan suasana warung. Tanpa ucapan penjelas. |
| 3 | 10,00–13,20 | Dika mengangkat sedikit mangkuk tanpa menutup mulut, diam sesaat setelah kata “kuah”. | Dika, “Bang, itu kuah apa obat mata?” Tahan senyum sampai kata terakhir. |
| 3 | 13,20–15,00 | Bidikan berdua. Penjual menarik sendok besar ke belakang punggung. Dika mengikuti dengan mata. Akhiri ketika gagang sendok masih terlihat. | Gesekan kain dan denting kecil. Jangan menjelaskan lelucon. |

**Jika aset kurang**, utamakan model sederhana yang tetap memiliki volume dan titik genggam. Tetes dapat dibuat dari satu elipsoid transparan kebiruan dengan highlight, menipis saat lepas lalu jatuh menggunakan percepatan. Pertahankan benturan di permukaan bakso. Uji aksi dalam resolusi rendah sebelum merender wajah. Jika tetes tidak terlihat, ubah sudut kamera, kontras dan ukuran proyeksi.

**Jika hanya ingin adegan ketiga**, gunakan ini secara terpisah.

> Render potongan 6,3 detik, 9:16, 30 fps, melanjutkan momen ketika satu tetes kuah baru saja mendarat di antara tiga bakso. Mulai dari wajah Dika di kiri, jaket kuning, mangkuk putih berpinggir merah tepat di bawah dagu. Mata melihat ke bawah, satu kedip, lalu menatap Bang Udin di kanan. Pada 1,3 detik Dika bertanya dengan serius, “Bang, itu kuah apa obat mata?” Beri jeda kecil setelah “kuah”. Sekitar 4,5 detik tampilkan keduanya. Bang Udin bercelemek biru menarik sendok sayur ke belakang punggung dan terdengar denting. Pertahankan sore hangat, sisi layar, arah tatap, mangkuk dan jumlah bakso. Hanya subtitle dialog. Jangan mengulang judul pembuka atau narasi episode.

### Uji B · Perbaiki episode sepatu

> Buat komedi sekolah 15 detik berjudul “SEPATUNYA MANA?!” dengan Raka berbaju oranye dan Bu Guru berkacamata di lapangan. Buka dari sepatu teman-temannya lalu geser ke kaus kaki Raka yang belang. Narator berkata, “Hari ini Raka tampil beda.” Bu Guru menunduk dan bertanya, “Raka, sepatumu mana?” Raka mencari di tas, mengeluarkan dua tali sepatu dan menjawab, “Tertinggal, Bu. Talinya ikut saya.” Potong dari tali ke wajah guru yang menahan tawa sambil menurunkan peluit. Bunyi ritsleting harus tepat saat tas terbuka. Ikuti gerak tokoh, jangan tinggalkan lapangan kosong. Pertahankan warna kaus kaki, posisi tas dan sambungan kaki di setiap frame. Akhiri dalam suasana lapangan tanpa teks penjelas.

### Uji C · Ide satu kalimat untuk membuktikan generalisasi

> Buat video edukasi 20 detik tentang mengapa bayangan pohon berubah arah dari pagi ke sore, dengan satu narator Indonesia dan demonstrasi di halaman rumah.

Untuk C, ganti lokasi, palet dan ritme. Gunakan judul pertanyaan pendek. Perlihatkan arah cahaya dan bayangan yang konsisten dari posisi kamera yang sama. Hilangkan aksesori sekolah, gerobak, suara bel dan penutup komedi. Jika katalog belum mendukung demonstrasi, berikan daftar aset yang kurang.

## 6 · Uji suara lokal dan pemetaan pemeran

Jalankan uji cepat dengan teks berikut sebelum menghasilkan video A. Rekam atau sintesis setiap baris secara terpisah. Padankan laju sampel dan kenyaringan untuk membandingkan. Simpan `voice_audition.wav` gabungan berurutan dengan sela 350 ms, WAV asli serta hasil uji per baris. Gunakan perangkat yang dapat memutar audio untuk penilaian dengar.

| Profil | Kalimat | Yang dinilai |
|---|---|---|
| Narator | Dika cuma minta sedikit kuah. | Hangat, langsung masuk cerita, tekanan pada “sedikit”. |
| Dika | Sedikit aja ya, Bang. | Ramah, ringan, tidak terdengar seperti pembaca berita. |
| Bang Udin | Siap. Sedikit. | Dua bagian terdengar terpisah, datar dan yakin. |
| Dika | Bang, itu kuah apa obat mata? | Intonasi bertanya, kata “mata” utuh, vokal akhir tetap jelas. |
| Narator | Pak er te membeli bakso seharga lima ribu rupiah. | Singkatan dan angka diucapkan tepat. |

Untuk kalibrasi lanjutan, uji setidaknya 20 kalimat termasuk tiga nama lokal, angka, sapaan, instruksi pendek dan percakapan emosional. Catat kalimat yang salah dengar. Gunakan cache suara berdasarkan model, speaker, bahasa, teks baca dan parameter prosodi. Bila hanya warna baju berubah, hasil suara harus identik.

## 7 · Pelaksanaan bertahap di OpenCode

Kerjakan urut dalam perubahan kecil yang mudah diperiksa. Sesudah setiap tahap, perbarui ringkasan lokal `studio62-progress.md` berisi berkas yang diubah, hasil perintah, kegagalan aktif dan langkah berikut. Hindari memasukkan seluruh repositori atau keluaran FFmpeg panjang ke konteks model.

1. **Baseline.** Temukan jalur dari formulir menuju MP4. Catat letak nilai baku judul, penyusun waktu, profil kamera dan mixer. Buat pengujian yang menangkap judul nonaktif, penambahan hening di akhir dan durasi ucapan yang melampaui shot. Jika paket eksternal tersedia, jalankan demo tetap dan tes negatif terpisah dari aplikasi.
2. **Suara dan waktu.** Hubungkan adapter suara, uji lima kalimat, jadwalkan ulang berdasarkan WAV. Buat subtitle terukur dan status pemeriksaan. Selesaikan ini sebelum merender semua frame.
3. **Pose dan komposisi.** Gunakan data tubuh, pergelangan dan benda yang konsisten. Buat tiga frame uji per shot. Periksa wajah, ruang teks, ukuran tetes, sambungan kaki dan tabrakan properti. Render pratinjau bergerak menggunakan nilai fps final.
4. **Ekspor dan UI.** Tambahkan opsi ringkas “Judul awal”, “Narator + dialog”, “Uji suara”, “Subtitle” dan “Pratinjau”. Tombol “Buat video” menjalankan semua tahap default. Tombol ulang per shot hanya membatalkan cache yang terdampak. Ekspor MP4 H.264 yuv420p, AAC 48 kHz, SRT, ASS, poster, ringkasan QA dan metadata durasi tiap WAV.
5. **Regresi.** Jalankan A, B dan C melalui alur aplikasi yang sama. Buktikan bahwa mengganti prompt mengubah karakter, naskah, set, gerakan dan suara. Jalankan dengan penyedia jarak jauh nonaktif. Uji kegagalan suara, aset hilang, pekerjaan batal, ulang render, batas waktu, kepemilikan dan akses lintas pengguna. Laporkan perintah aktual dan hasilnya.

## 8 · Kriteria lulus dan alat

- Untuk A, hasil 15 detik 30 fps berarti **450 frame**. Jika memakai profil 24 fps berarti 360 frame. Periksa durasi, urutan timestamp, jalur audio, jeda dan gambar beku. Naiknya fps saja tidak membuktikan gerak yang baik.
- Pada frame pertama, judul dan fokus cerita terbaca. Pada detik 8,10 atau waktu hasil penjadwalan, penonton harus dapat menjelaskan apa yang jatuh ke mangkuk tanpa audio. Dengan layar ditutup, penonton mendengar siapa yang bicara dan mengerti lelucon. Tonton lagi pada ukuran ponsel.
- Laporkan hasil per baris, durasi nyata dan selisih waktu bibir, subtitle dan bunyi benda. Jika tidak punya pengukur viseme, labeli sinkronisasi sebagai pendekatan amplitudo. Jika tidak punya data posisi tangan, tandai kontak untuk pemeriksaan visual.
- Paket pendamping menyediakan perintah proyek OpenCode dan pemeriksa berbasis Python, FFmpeg serta FFprobe. Filter `ass` memerlukan dukungan libass. Gunakan `loudnorm` untuk normalisasi dan `silencedetect` untuk menandai jeda. Gunakan Blender CLI dan mesin TTS lokal dari proyek untuk jalur generik.
- Periksa dependensi terpasang sebelum menambah paket. Jangan mengubah provider DeepSeek, API key, konfigurasi global OpenCode atau izin tool. Mulai dengan perintah Markdown proyek. Pertimbangkan plugin proses otomatis jika ada kebutuhan yang belum terpenuhi, setelah meninjau kode, versi dan aksesnya.

## 9 · Laporan yang saya minta dari agen

Sampaikan lima butir ringkas. Cantumkan penyebab yang ditemukan di kode, perubahan dan berkas, hasil tes sebenarnya, lokasi video serta laporan, lalu sisa masalah. Bedakan “demo tetap berhasil”, “generator dari prompt berhasil”, “TTS diuji”, “didengarkan manusia” dan “siap ditinjau”. Jangan menganggap demo tetap sebagai bukti aplikasi generik. Jika aplikasi belum dapat memproses A, simpan keluaran parsial sebagai pratinjau dan sebutkan tahap yang masih gagal. Jangan mengklaim produksi siap tanpa pengujian.

**Akhir instruksi implementasi.**

## 10 · Contoh yang disertakan dan batas pengujian

Versi contoh **Bel Rumah Kok Bakso?!** dibuat sebagai uji tiga adegan. Set dan tokoh digambar ulang dengan geometri prosedural 3D, proyeksi ortografis dan z-buffer pada CPU. Audio narator serta dialog berasal dari unggahan Pak RT milik pengguna, disunting ulang dengan suasana halaman dan bunyi bel baru. Sebagian karakter suara lama masih terdengar. Teks layar menggunakan ejaan “mangkuk”. Gerak mulut menggunakan amplitudo. Tidak ada pelatihan atau peniruan suara baru.

| Adegan | Interval | Yang perlu dilihat |
|---|---|---|
| Bel | 0–5,97 dtk | Judul muncul dari awal, kamera berganti dari Pak RT ke jari dan tombol bel. Narator mengantar konflik. |
| Mangkuk | 5,97–10,80 dtk | Ibu berbicara, menyerahkan mangkuk dan menunjuk bel. Cek perpindahan tangan dan benda di sekitar 8,35 detik. |
| Salah paham | 10,80–15 dtk | Bel ditekan lagi, Pak RT mengangkat mangkuk dan memberi jawaban. Akhir memperlihatkan reaksi keduanya. |

Hasil ukur MP4 yang menyertai dokumen ini adalah 720 × 1280, 30 fps, 450 frame terdekode, durasi video dan audio 15,00 detik, AAC mono 48 kHz, −16,65 LUFS dan −1,78 dBTP. Tidak ada jeda di bawah −45 dB selama 1,2 detik atau lebih yang terdeteksi. Tiga contoh negatif ditolak. Angka ini hanya berlaku pada berkas uji. Ukur ulang setiap ekspor.

Belum ada kode aplikasi V6.1, koneksi VPS atau sesi OpenCode pengguna dalam pengujian ini. Pengujian TTS baru, biaya model, ketersediaan aset, waktu render di server pengguna dan kualitas cerita bakso baru perlu dibuktikan pada instalasi sebenarnya. Berkas FLAC di paket adalah campuran final 15 detik untuk merender ulang demo.

### Rujukan teknis

- [Perintah proyek OpenCode dan argumen](https://opencode.ai/docs/commands/)
- [Pemuatan plugin OpenCode](https://opencode.ai/docs/plugins/)
- [FFmpeg loudnorm](https://ffmpeg.org/ffmpeg-filters.html#loudnorm), [silencedetect](https://ffmpeg.org/ffmpeg-filters.html#silencedetect), [ASS](https://ffmpeg.org/ffmpeg-filters.html#ass) dan [FFprobe](https://ffmpeg.org/ffprobe.html)
