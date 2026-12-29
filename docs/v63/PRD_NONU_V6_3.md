# PRD — AI Video Studio V6.3
## Character, Story & Illustration Based AI Video Generator (“NONU Studio”)

Status: **Dokumen konsep & rancangan — belum diimplementasikan** (sesuai instruksi: fokus dahulu pada pemahaman konsep,
PRD, flow bisnis, kebutuhan fitur, dan rancangan sistem; tidak ada perubahan kode aplikasi pada tahap ini).
Basis fakta: aplikasi yang berjalan saat ini adalah Studio V6.2 + modul **NONU Studio v2.0** (lihat `docs/v62/README.md`
dan `docs/v2/README.md`). Dokumen ini memisahkan dengan jelas **yang sudah ada**, **yang perlu dikembangkan**, dan
**keputusan yang harus diambil**.

---

## 1. Ringkasan Eksekutif & Tujuan

### 1.1 Visi produk
AI Video Studio V6.3 adalah **AI Production Studio** mandiri untuk video vertikal pendek yang menerima input kreatif
minimal — **Judul, Narasi, Ilustrasi, Karakter, Voice Over/Dialog, Tema, Gaya Visual, Durasi, Rasio, BGM, SFX,
Subtitle, Instruksi Tambahan** — lalu bertindak sebagai penulis naskah, sutradara, storyboard artist, animator,
pengatur kamera, pengisi suara, sound designer, dan editor dalam satu alur.

Pengguna tidak perlu memahami animasi, sinematografi, editing, atau menulis prompt teknis. Sistem harus:
1. memahami cerita dan hubungan karakter–ilustrasi–dialog–suasana;
2. menyusun storyboard dinamis (jumlah scene mengikuti kompleksitas cerita);
3. menganimasikan karakter secara hidup (bukan slideshow gambar + zoom);
4. menjaga **konsistensi identitas karakter** (visual, suara, kepribadian) antarshot dan lintas episode;
5. memproses lokal CPU tanpa API berbayar dan tetap dapat berjalan mandiri setelah pengembangan.

### 1.2 Tujuan terukur (outcome)
- Input 1 kalimat/cerita + karakter + opsional 1 ilustrasi → video MP4 9:16/16:9/1:1 siap tayang.
- Karakter dapat dipilih dari **Character Library**, dibuat dari deskripsi, diunggah dari referensi, atau diwarisi
  dari proyek sebelumnya; identitas terkunci (Character Lock) dan konsisten lintas scene/episode.
- Ilustrasi berfungsi sebagai **acuan visual multi-fungsi** (global/scene/karakter/lingkungan/pose/gaya/frame awal-akhir/
  storyboard), bukan sekadar tempelan.
- Semua keluaran PRD §16 dapat dihasilkan dan proyek dapat diedit ulang dengan **revisi parsial** (hanya scene terdampak
  yang dirender ulang).
- Kualitas teknis: H.264/yuv420p, AAC 48 kHz, loudness −16 LUFS ±2 dan true peak ≤ −1 dBTP, subtitle akurat,
  sinkronisasi bibir–audio yang terukur, tanpa watermark/label teknis.

### 1.3 Prinsip desain
1. **Local-first & CPU-only** untuk alur dasar; GPU/Kaggle hanya akselerator opsional (toggle `KAGGLE_ENABLED`).
2. **Additive & backward-compatible**: modul V6.1/V6.2/NONU v2.0 dan data proyek lama tidak diubah.
3. **Deterministik & dapat diulang**: input sama + seed sama → hasil sama; cache per scene/aset.
4. **Human-in-the-loop** melalui mode Full Automatic / Semi Automatic (setujui storyboard) / Manual Director.
5. **Transparan**: setiap hasil menyertakan status QA teknis yang dipisahkan dari penilaian kreatif manusia.
6. **Privasi**: semua aset & output di penyimpanan privat milik pengguna; tidak ada pengiriman ke layanan pihak ketiga.

---

## 2. Pemahaman Konsep Inti

V6.3 meningkatkan tiga lapisan sekaligus:

| Lapisan | V6.2 / NONU v2.0 saat ini | Target V6.3 |
|---|---|---|
| **Karakter** | 2 gaya (`3d_cartoon`, `human_realistic` prosedural), pustaka tersimpan/ad-hoc, alias, SVG sheet, voice mapping usia/gender | Multi-gaya (3D, 2D, manusia realistis/semi, hewan, fantasi, maskot, custom), referensi multi-sudut, Character Lock, atribut lengkap, variasi pakaian, relasi antar karakter, voice tersimpan |
| **Ilustrasi** | 1 gambar global atau per scene; analisis lokal palet/cahaya/horizon/sisi subjek/blocking/kamera | 8 mode referensi (Global, Scene, Character, Environment, Pose, Style, First/Last, Storyboard); pemahaman objek/karakter/lingkungan/komposisi/aktivitas; karakter pilihan tetap dipakai walau berbeda dari ilustrasi |
| **Cerita & Sutradara** | Parser narasi/dialog + template gerak/kamera terbatas + music bed | Analisis cerita end-to-end (20 langkah), scene dinamis, shot list sinematik bervariasi, ekspresi/gerak/properti/timing terukur, revisi bahasa alami dan render parsial |

**Yang membedakan V6.3 dari sekadar “image-to-video”**: identitas karakter dan hubungan sebab-akibat cerita adalah
sumber kebenaran; ilustrasi adalah referensi komposisi/gaya/aktivitas yang dipetakan ke aset 3D/2D yang dapat
dianimasikan, bukan menggantikan karakter.

---

## 3. Pengguna, Peran, dan Use Case

- **Kreator konten** (TikTok/Reels/Shorts): komedi pendek, slice-of-life, cerita kampung.
- **Pembuat serial/episode**: memakai ulang karakter & relasi, melanjutkan episode (`Continue Episode`).
- **Pembuat edukasi/promosi**: visual jelas, ritme berbeda, penekanan produk/konsep.
- **Operator studio internal**: mengelola Character Library, Asset Library, Audio Library, Render Manager.

Peran akses (minimum): `owner/admin` (semua), `creator` (proyek & karakter miliknya + pustaka global), `viewer`
(hanya lihat/unduh proyek yang dibagi). Autentikasi yang ada (owner, Sanctum) dipertahankan; multi-user disiapkan.

---

## 4. Flow Bisnis Utama

### 4.1 Input pengguna

| Input | Wajib? | Keterangan |
|---|---|---|
| Judul | Ya | Judul cerita/video |
| Narasi | Ya* | Alur cerita utuh; *boleh kosong bila memilih `Character to Video`/`Audio to Video` dan meminta AI menulis cerita |
| Ilustrasi | Opsional | 1 atau beberapa gambar; peran referensi dapat diatur (default: Global Reference atau Scene Reference berurutan) |
| Karakter | Opsional/otomatis | Pilih dari Character Library, buat dari deskripsi, atau unggah referensi baru; AI dapat menyarankan karakter dari narasi |
| Voice Over | Opsional | Narator dan tiap karakter; auto-assign berdasarkan usia/gender/kepribadian bila kosong |
| Dialog | Opsional | Bisa ditulis di narasi (`Nama: "..."`) atau di editor dialog per scene |
| Tema | Opsional | Komedi, edukasi, promosi, horor ringan, keluarga, dll. + tag suasana (perkampungan Indonesia, sore hangat, family friendly) |
| Visual Style | Opsional | 3D cartoon cinematic, 2D kartun, manusia semi-realistis/realistis, hewan, fantasi, maskot, dsb. + catatan warna/cahaya/gerak |
| Durasi | Opsional | 15/20/30/45/60/90/120 detik atau target otomatis (min 5 dtk, maks 2 menit) |
| Rasio | Opsional | 9:16 (default), 16:9, 1:1 |
| Background Music | Opsional | Mode `auto/komedi/soft/misteri/off`; kategori suasana |
| Sound Effect | Opsional | `auto` berdasarkan aktivitas atau daftar efek |
| Subtitle | Opsional | `burned_and_srt` (default), `srt_only`, `none`; bahasa Indonesia |
| Instruksi Tambahan | Opsional | Arahan kreatif bebas (mis. “akhiri dengan reaksi bingung penjual bakso”, “hindari kamera goyang”) |

Bila field kosong, AI mengisi otomatis berdasarkan konteks; hasil pengisian ditampilkan di storyboard agar pengguna
dapat mengoreksi.

### 4.2 Contoh alur pengguna (studi kasus PRD)
Input “Beli Bakso Bawa Baskom Raksasa” (Sari 28, Jaka 32, Penjual Bakso 56; 6 ilustrasi; durasi 30 dtk; 9:16) →
parser & analisis → storyboard 6 scene (0–4, 4–8, 8–12, 12–16, 16–20, 20–25, 25–30 dtk) → TTS aktual → penyesuaian
durasi → preview storyboard (Semi Automatic) atau langsung render (Full Automatic) → QA → MP4 + paket keluaran.
Instruksi “Ulangi adegan ketiga saja” → hanya scene 3 (dan audio terkait) dirender ulang; scene lain memakai cache.

### 4.3 Pilihan proses produksi

| Mode | Perilaku |
|---|---|
| **Full Automatic** | Input lengkap/siap → seluruh tahap sampai MP4 tanpa intervensi; auto-fill data kosong |
| **Semi Automatic** | Setelah storyboard + analisis + estimasi durasi terbentuk, pengguna meninjau/menyetujui atau meminta revisi sebelum render |
| **Manual Director** | Pengguna mengedit tiap scene: karakter, aksi, ekspresi, dialog, kamera, durasi, referensi gambar, SFX, transisi; render per scene |

### 4.4 Tahapan sistem (20 langkah PRD §6)

| # | Tahap | Modul/Pelaksana (rancangan) | Keluaran |
|---|---|---|---|
| 1 | Analisis cerita | `StoryAnalyzer` (Qwen lokal + fallback deterministik) | genre, tema, struktur, konflik, mood, instruksi |
| 2 | Identifikasi karakter | `CharacterResolver` | daftar karakter + alias + relasi + suara |
| 3 | Analisis ilustrasi | `IllustrationAnalyzer` (lokal + model vision opsional) | objek, karakter, lingkungan, komposisi, warna, cahaya, aktivitas, depth |
| 4 | Identifikasi lokasi/lingkungan | `ScenePlanner` | set/lokasi per scene dari teks+gambar |
| 5 | Properti dibutuhkan | `PropPlanner` | daftar properti + pemilik + kontak |
| 6 | Hubungan antarkarakter | `RelationshipGraph` | siapa berbicara/menanggapi, posisi, dinamika |
| 7 | Struktur cerita | `StoryBeats` | pembuka–konflik–puncak–resolusi, jumlah beat dinamis |
| 8 | Pembagian adegan | `SceneSplitter` | `project_scenes` (urutan, teks, durasi estimasi) |
| 9 | Pembagian pengambilan gambar | `ShotPlanner` | 1–3 shot per scene: tipe shot, framing, sudut, gerak kamera |
| 10 | Penyusunan dialog | `DialogueWriter` | `speaker`, `text_display`, `text_spoken`, emosi, penekanan |
| 11 | Penentuan ekspresi | `EmotionDirector` | emosi primer/sekunder per ucapan/shot |
| 12 | Gerakan karakter | `MotionPlanner` | aksi tubuh, gestur, mikro-gerak, kontak properti |
| 13 | Posisi kamera | `CameraDirector` | posisi, lensa maya/ortho, pergerakan, transisi |
| 14 | Pencahayaan | `LightingDirector` | light preset / palet / arah cahaya |
| 15 | Suara & intonasi | `VoiceDirector` | profil suara, pitch/speed/emosi, jeda |
| 16 | Efek suara | `SoundDesigner` | cue SFX pada frame kontak |
| 17 | Penyesuaian durasi | `TimingScheduler` | durasi aktual per shot dari WAV + aksi |
| 18 | Storyboard | `StoryboardBuilder` | rencana shot lengkap + preview frame |
| 19 | Video | `RenderOrchestrator` + engine | frame 3D/2D + komposisi |
| 20 | Penggabungan & QA | `Mixer` + `QAGate` | MP4 + laporan QA + review manusia |

---

## 5. Kebutuhan Fungsional

Prioritas: **M** = MVP V6.3, **P1** = setelah MVP, **P2** = lanjutan/eksperimental.

### 5.1 FR-CHAR — Character Management System (Character Library) [M/P1]

**Sumber karakter**: pustaka global/bawaan, karakter tersimpan pengguna, unggah referensi baru, buat dari deskripsi,
warisi dari proyek sebelumnya, duplikasi + modifikasi, variasi pakaian/penampilan.

**Atribut profil minimum** (disimpan + dapat diedit):
- Identitas: `name`, `aliases[]`, `age`, `gender`, `species/archetype` (manusia, hewan, fantasi, maskot, objek),
  `style_type` (`3d_cartoon`, `2d_cartoon`, `human_realistic`, `human_semi_realistic`, `animal`, `fantasy`, `mascot`, `custom`),
  `role` (utama/pendukung/figuran), `relationships[]` (tipe + karakter target).
- Fisik: `height_cm`, `body_shape`, `skin_color`, `face_shape`, `hair_style`, `hair_color`, `eyes`, `distinctive_marks`,
  `outfit[]` (pakaian utama + variasi), `accessories[]`, `palette[]`.
- Perilaku: `personality_traits[]`, `movement_style` (energik/tenang/pincang), `speech_style` (cepat/lambat/intonasi),
  `default_emotion`, `expressions[]`.
- Suara: `voice_profile_id`, `pitch`, `speed`, `accent`, `volume`, `emotion_default`, `language`, optional `voice_sample_path`.
- Kunci: `style_type`, `prompt_dna` (deskripsi visual tetap), `appearance` JSON (parameter rig/warna), `asset_path`,
  `reference_images[]` (depan/belakang/samping kiri-kanan/3-4, full body, close-up, pose, ekspresi, outfit),
  `is_saved`, `is_locked`, `version`, `parent_character_id` (untuk duplikasi/variasi), `owner/user_id`.

**Fungsional**:
- `FR-CHAR-01`: CRUD karakter; daftar dapat dicari/difilter (gaya, jenis, tersimpan/draf, pemilik).
- `FR-CHAR-02`: unggah beberapa gambar referensi sekaligus; beri label peran (mis. `front`, `side`, `closeup`, `pose`).
- `FR-CHAR-03`: buat dari deskripsi singkat → AI menghasilkan draf profil lengkap + prompt DNA + voice suggestion.
- `FR-CHAR-04`: duplikasi & variasi (outfit/penampilan) tanpa mengubah karakter asal.
- `FR-CHAR-05`: promosi draf ad-hoc menjadi pustaka permanen.
- `FR-CHAR-06`: import karakter dari proyek sebelumnya / episode.
- `FR-CHAR-07`: alias & deduplikasi (`@sari`, `Sari`, nama dengan gelar) seragam di seluruh sistem.
- `FR-CHAR-08`: **Character Lock** per proyek: mengunci wajah, bentuk tubuh, usia visual, rambut, kulit, pakaian,
  aksesori, proporsi, suara, kepribadian. Perubahan hanya lewat override eksplisit pengguna atau kebutuhan cerita
  yang ditandai (mis. “Jaka berganti baju merah”) → tercatat sebagai `character_state_override` per scene, bukan mutasi permanen.
- `FR-CHAR-09`: setiap hasil render menyimpan `character_fingerprint` (hash dari prompt DNA + appearance + referensi)
  di provenance; bila berubah tanpa izin → QA gagal/ditandai.

**Acceptance**: memilih Sari dari Library di dua proyek berbeda menghasilkan warna rambut/kulit/pakaian/rig/suara yang sama;
mengunggah referensi baru dengan nama baru menghasilkan draf; “Simpan ke Library” membuatnya tersedia di proyek lain.

### 5.2 FR-REF — Illustration & Visual Reference System [M/P1]

**Tipe ilustrasi yang didukung**: karakter, suasana, lokasi, bangunan, kendaraan, properti, aktivitas, storyboard,
ekspresi, komposisi kamera, pencahayaan.

**Mode penggunaan** (minimal dapat dipilih per unggahan):

| Mode | Fungsi | Gambar dipakai untuk |
|---|---|---|
| Global Reference | Satu/beberapa gambar referensi seluruh video | palet, mood, gaya, konsistensi dunia |
| Scene Reference | Gambar khusus tiap adegan | komposisi, lokasi, properti, aktivitas scene |
| Character Reference | Identitas karakter | rasio wajah, warna kulit/rambut, pakaian, aksesori |
| Environment Reference | Lingkungan | set/latar, arsitektur, vegetasi, cuaca, waktu |
| Pose Reference | Pose & aktivitas | penempatan tubuh, gestur, arah pandang, interaksi |
| Style Reference | Gaya visual | palet, kontras, tekstur, gaya garis/shading |
| First & Last Frame | Frame awal/akhir shot | pose awal & akhir, arah gerak/transisi |
| Storyboard Reference | Urutan gambar = urutan cerita | jumlah scene, urutan shot, blocking |

**Analisis gambar**:
- MVP lokal CPU: palet dominan, kecerahan, kontras, saturasi, suhu warna, horizon, distribusi subjek kiri/tengah/kanan,
  orientasi rasio, tekstur/kerapatan tepi, klasifikasi ringan suasana/cuaca/waktu, deteksi wajah (bila model lokal tersedia),
  estimasi kedalaman ringan (mis. MiDaS/Depth Anything ONNX quantized — dievaluasi di Fase 2).
- P1: model vision lokal (captioning/grounding) untuk menghasilkan objek, karakter, lingkungan, komposisi, pencahayaan,
  dan aktivitas dalam format JSON terstruktur + confidence + bounding box; semua offline.
- **Aturan mismatch**: bila ilustrasi menampilkan karakter berbeda dari pilihan pengguna, analisis hanya mengambil
  komposisi/gerak/posisi/warna lingkungan; karakter yang dirender tetap karakter pilihan dengan DNA-nya (dinyatakan
  eksplisit di storyboard: `reference_character_replaced: true`).
- Setiap gambar disimpan privat + hash; metadata `status`: `reference_only`, `processing`, `ready_for_animation`.

**Acceptance**: 1 ilustrasi Global Reference dapat menghasilkan 3+ scene konsisten palet/suasana; 6 ilustrasi
Scene Reference dipetakan berurutan ke scene; mengganti karakter pilihan tidak mengubah komposisi acuan.

### 5.3 FR-STORY — AI Story & Scene Generator [M]

- Menerima narasi bebas, naskah berlabel, atau dialog; mengekstrak tokoh, latar, properti, konflik, mood, pesan moral,
  segmen waktu; fallback deterministik bila LLM lokal gagal/timeout.
- **Jumlah scene dinamis** (bukan template tetap): 1 scene per beat/aksi/lokasi/perubahan emosi utama; batas aman
  2–12 scene per video ≤2 menit; scene boleh dipecah menjadi beberapa shot.
- Output terstruktur per scene (masuk `project_scenes.parsed_scene_prompt`):
  `scene_order`, `beat`, `summary`, `location`, `time_of_day`, `weather`, `environment_refs[]`, `props[]`,
  `characters[]` (dengan `action`, `emotion`, `pose`, `gaze`, `blocking`), `dialog[]` (`speaker`, `text_display`,
  `text_spoken`, `emotion`, `emphasis[]`, `pause_ms`), `narration` (jika ada), `shots[]` (`shot_type`, `framing`,
  `camera_move`, `lighting`, `duration_estimate`), `sfx[]`, `music_mood`, `transition_in/out`, `caption_safe_area`,
  `reference_usage`, `warnings[]`.
- Bila teks tidak menyebut latar/properti, AI mengisi dari tema/ilustrasi lalu menandai `auto_filled: true`.
- Bila aset inti belum tersedia → `missing_assets[]` + alasan; tidak mengarang klaim/aset.
- Dialog: derivasi `text_display` vs `text_spoken` (`Pak RT`→`Pak er te`, `Rp5.000`→`lima ribu rupiah`, `06.30`→`pukul enam
  lewat tiga puluh menit`); jangan membacakan nama penutur, nomor adegan, atau arahan panggung.
- Acceptance: contoh “Beli Bakso Bawa Baskom Raksasa” menghasilkan ≥5 scene dengan dialog 4 karakter/suara dan
  durasi aktual mendekati 30 dtk; menghapus 1 paragraf mengurangi scene terkait.

### 5.4 FR-ANIM — Animation & Motion System [M/P1]

Wajib **animasi karakter**, bukan sekadar Ken Burns/zoom gambar statis.
- **Body movement**: berjalan, berlari, duduk, berdiri, melompat, membungkuk, mengangkat, membawa, menyerahkan,
  mengambil, berinteraksi/bersalaman/menepuk; arah hadap & lintasan.
- **Facial**: senang, sedih, marah, terkejut, bingung, takut, malu, tertawa, menangis, curiga, kecewa; kombinasi alis–mata–mulut.
- **Micro**: kedip, saccade mata, alis, kepala, napas, jari, shift berat badan, respons mendengarkan (mengangguk kecil).
- **Object interaction**: properti menempel pada tangan yang benar; kontak (angkat/taruh/serahkan/tuangkan) punya
  frame kontak; ukuran/posisi/bentuk konsisten; handoff mempertahankan transformasi dunia; properti tidak menembus tubuh.
- **Lip sync**: mulut mengikuti audio aktor aktif (RMS→viseme/fonem pada fase lanjut); mulut tokoh diam saat narator bicara.
- **Kamera**: pan/zoom halus beralasan, follow actor, cut on action; tidak kamera liar tanpa tujuan.
- **CPU budget**: target ≤ 10–15 menit video 30 dtk @720p; pratinjau 360/540p lebih cepat; animasi tidak boleh
  memerlukan GPU.
- Acceptance: pemeriksaan visual per shot: tidak ada karakter membeku >0,8 dtk tanpa alasan; gestur & ekspresi
  berbeda sesuai emosi; properti yang dibawa terlihat di tangan sepanjang lintasan.

### 5.5 FR-VOICE — Voice Over & Audio System [M/P1]

- **Sumber suara**: TTS lokal (Supertonic 3 utama; cadangan Piper/eSpeak), Voice Library tersimpan per karakter,
  unggah WAV/MP3 rekaman suara, rekaman langsung (browser MediaRecorder) [P1], suara karakter tersimpan, custom voice
  dengan izin (pernyataan hak/consent).
- **Pengaturan**: jenis/usia/bahasa/aksen, intonasi, kecepatan, volume, pitch, emosi, jeda, penekanan kata.
- **Mode**: Narrator Only, Dialogue Only, Hybrid, Custom Audio, Automatic.
- **Konsumsi audio**: jadwal ulang berdasarkan durasi WAV aktual; jeda antar dialog 120–300 ms; reaksi 350–900 ms;
  tidak ada kalimat terpotong; batas akhir shot; envelope/viseme; narator punya bus terpisah; ducking BGM/ambience 6–10 dB;
  normalisasi loudnorm 2 tahap −16 LUFS ±2, TP ≤ −1 dBTP, AAC 48 kHz.
- **Konsistensi suara**: `voice_profile_id` + pitch/speed/emosi tersimpan pada karakter; perubahan hanya eksplisit.
- Acceptance: 3 karakter dengan suara berbeda; BGM tidak menutupi dialog; tidak ada overlap tak sengaja;
  semua kalimat ada di stem masing-masing.

### 5.6 FR-DIR — AI Cinematic Director [M/P1]

- Shot types minimum: wide, medium, close-up, extreme close-up, over-the-shoulder, tracking, high angle, low angle,
  POV, reaction shot; camera: static, pan, tilt, dolly/push-in/pull-out, follow; depth of field/lens feel; pencahayaan sinematik.
- **Aturan variasi**: video komedi memakai ritme cut cepat, reaksi berlebihan, punchline timing; edukasi memakai wide jelas,
  diagram/tekstur visual; promosi menonjolkan produk/hero shot. Tidak boleh satu template kamera/latar/motion untuk semua video.
- `camera=story_driven`: setiap shot punya alasan naratif (establish, reaksi, detail, konflik, resolusi) yang tercatat di plan.
- Acceptance: dalam satu video ≥3 tipe shot berbeda dengan justifikasi; uji tiga tema (komedi, edukasi, promosi)
  menghasilkan pola shot/lighting/ritme berbeda.

### 5.7 FR-ASSET — Environment & Asset Library [P1]

- Kategori: Environment (desa/kota/hutan/pantai/pegunungan), Building, Transportation, Food, Furniture, Properties,
  Animals, Weather, Time, Motion, Audio. Termasuk satu set awal yang sudah ada di engine (`gang`, `kelas`, `lapangan`,
  `halaman`, `dapur`, `kebun`; 16+ properti; 10 SFX; musik; 10 suara) sebagai `ready`.
- Setiap aset: `id`, `name`, `category`, `tags[]`, `source` (bawaan/unggah/generated), `preview_path`, `asset_path`,
  `status` (`reference_only`, `processing`, `ready_for_animation`), `license`, `metadata JSONB` (skala, surface, varian), `owner`.
- Fitur: unggah, kelola, cari/filter, pakai ulang lintas proyek, duplikasi, status pemrosesan, hapus lunak.
- Acceptance: aset `reference_only` belum dapat dipakai sampai diproses; `ready` dapat dipilih di Scene Editor.

### 5.8 FR-MODE — Mode Pembuatan Video [M subset, P1 lengkap]

| Mode | Ringkasan kebutuhan | Prioritas |
|---|---|---|
| Text to Video | Dari deskripsi singkat → AI tulis cerita + scene | M |
| Story to Video | Dari narasi lengkap | M |
| Image to Video | Ilustrasi sebagai acuan utama | M |
| Character to Video | Karakter pilihan sebagai fokus; cerita disusun AI | P1 |
| Illustration to Video | Rangkaian ilustrasi sebagai urutan cerita | P1 |
| Storyboard to Video | Gambar storyboard berurutan | P1 |
| Audio to Video | Rekaman suara → storyboard/visual (Whisper alignment) | P2 |
| Script to Video | Naskah & dialog berlabel | M |
| Continue Episode | Lanjut dari proyek sebelumnya (karakter, relasi, dunia) | P1 |
| Hybrid Generator | Kombinasi semua input | M |

### 5.9 FR-BOARD — Storyboard & Scene Editor [M/P1]

- Tampilan per scene: preview visual, deskripsi, ilustrasi referensi, karakter, lokasi, properti, narasi, dialog,
  voice over, ekspresi, aktivitas, gerakan kamera, durasi, SFX, BGM, transisi.
- Edit langsung per field; **revisi bahasa alami** (contoh: “Ubah ekspresi Sari menjadi lebih terkejut”, “Buat Jaka
  berjalan lebih pelan sambil membawa baskom”, “Ganti suasana jadi sore menjelang matahari terbenam”, “Buat penjual
  tertawa setelah jawaban Jaka”, “Ganti pakaian Jaka jadi merah”, “Ulangi adegan ketiga saja”).
- **Diff-based partial rerender**: instruksi dipetakan ke scene/field terdampak (`edit_ops` JSON), validasi, lalu hanya
  scene terdampak yang invalidasi cache; scene lain memakai hasil sebelumnya. Riwayat revisi tersimpan.
- Acceptance: “Ulangi adegan ketiga saja” hanya merender scene 3; mengubah ekspresi tidak mengubah suara/teks scene lain.

### 5.10 FR-OUT — Output & Export [M/P1]

Setiap proyek dapat menghasilkan: MP4 final; versi tanpa subtitle; versi dengan subtitle; versi tanpa musik;
video per scene; voice over terpisah (narator/aktor/stem); audio per karakter; SRT (dan ASS); thumbnail/poster;
storyboard; naskah cerita (TXT/JSON); daftar karakter; daftar aset; riwayat revisi; project editable (plan.json + bundle).
Semua berkas diberi metadata durasi, fps, resolusi, hash, status QA. `LOLOS_TEKNIS` dipisahkan dari “perlu tinjauan
manusia”.

### 5.11 FR-SET — Pengaturan AI & Sistem [M/P1]

- AI Settings: provider lokal (Ollama Qwen), model, timeout, budget waktu, fallback deterministik, visi lokal on/off,
  TTS engine peran, Whisper on/off + model size, toggle Kaggle.
- System Settings: penyimpanan, batas ukuran, retensi, user/role, resource guard (CPU/RAM/disk), antrean, retry.

---

## 6. Rancangan Sistem & Arsitektur

### 6.1 Arsitektur logis

```
┌────────────────────────────── Browser (Inertia + React) ──────────────────────────────┐
│ Dashboard │ Generator Wizard │ Character/Illustration Studio │ Storyboard/Scene Editor │
│ Voice Studio │ Asset/Audio Library │ Render Manager │ Export Library │ Settings        │
└───────────────────────────────────┬────────────────────────────────────────────────────┘
                                    │ REST/Inertia (JSON)
┌───────────────────────────────────▼────────────────────────────────────────────────────┐
│ Laravel 13 (Router → Controller → FormRequest → Domain Services → Policies)              │
│  StoryAnalyzer · ScenePlanner · CharacterResolver · CharacterLockGuard                 │
│  ReferenceAnalyzer · DialogueWriter · DirectorService · EditIntentParser (NL → diff)    │
│  VoiceDirector · TimingScheduler · JobDispatcher · ExportBuilder · QAGate · AssetLibrary│
└───────┬──────────────────┬─────────────────────────┬────────────────────┬───────────────┘
        │ Eloquent         │ Cache/Queue (Redis)     │ Storage privat      │ HTTP internal
┌───────▼────────┐ ┌───────▼──────────────────┐ ┌────▼──────────────┐ ┌───▼─────────────────┐
│ PostgreSQL 16  │ │ Queue `animation` +      │ │ artifacts, aset,  │ │ Ollama (Qwen)       │
│ UUIDv7, JSONB  │ │ HeavySlot + retry/resume │ │ referensi, output │ │ opsional model visi │
└────────────────┘ └───────┬──────────────────┘ └───────────────────┘ └─────────────────────┘
                           │ Supervisor worker (CPU-only)
                 ┌─────────▼──────────────────────────────────────────────────────────────┐
                 │ Python Orchestrator (tools/v63 atau reuse v61 + modul baru)           │
                 │  1) PLANNER/STORY → plan.json (skema V6.3)                             │
                 │  2) VOICE/TTS (Supertonic; Piper/eSpeak) + upload/Whisper alignment    │
                 │  3) STAGE (Blender CPU / Canvas2D / raster C++) → frames per shot      │
                 │  4) OVERLAY (HyperFrames opsional / ASS/FFmpeg)                        │
                 │  5) MIX + ENCODE (FFmpeg, loudnorm, variants, SRT/ASS, poster)         │
                 │  6) QA (FFprobe, ebur128, silencedetect, konsistensi karakter/properti)│
                 └────────────────────────────────────────────────────────────────────────┘
```

### 6.2 Teknologi & status evaluasi referensi

| Komponen | Peran | Status |
|---|---|---|
| Laravel 13, Inertia, React 19, Tailwind 4, PostgreSQL 16, Redis, Supervisor | Aplikasi & antrean | Sudah berjalan |
| Blender CLI 4.3 (CPU) + raster C++ ortho + Python | Render karakter/set 3D, animasi | Sudah berjalan (procedural rig) |
| FFmpeg 6.1 + libass | Encode, mix, subtitle, loudnorm, variants, ekstraksi gambar | Sudah berjalan; inti V6.3 tetap |
| Ollama + Qwen lokal | Analisis cerita, naskah, dialog, arahan shot | Sudah ada (fallback pola) |
| TTS lokal Supertonic 3 / Piper / eSpeak | Voice over | Sudah berjalan |
| **HyperFrames** (`heygen-com/hyperframes`) | Lapisan motion graphics/HTML-native untuk judul, caption animatif, overlay 2D, transisi, komposisi berbasis HTML→MP4 deterministik via headless Chrome + FFmpeg; Apache 2.0 | **Evaluasi** — belum dipasang; butuh Node ≥22.19 (server Node 20.20.2) dan Chromium headless. Direkomendasikan sebagai *overlay/2D layer opsional* Fase 3, bukan pengganti engine karakter 3D. Wajib diuji konsumsi CPU/RAM sebelum diaktifkan. |
| **OpenAI Whisper / whisper.cpp** | Transkripsi & timestamp lokal: Audio-to-Video, subtitle dari audio unggahan, forced alignment/lip-sync timing untuk suara pengguna | **Evaluasi** — model kecil (tiny/base) CPU layak; lisensi MIT; dijalankan offline setelah model tersedia. Bukan mesin TTS. |
| Model vision lokal (opsional) | Caption/grounding objek & karakter pada ilustrasi | P1; perlu uji RAM/CPU dan lisensi model (mis. model ONNX quantized) |

**Catatan HyperFrames** (berdasarkan README resmi): proyek video didefinisikan sebagai HTML/CSS/JS dengan atribut timing,
animasi seekable (GSAP/CSS/Lottie/Three.js/WAAPI), dirender deterministik frame-by-frame di Chrome headless lalu di-encode
FFmpeg; cocok untuk overlay/title/caption/explainer 2D, bukan rig karakter 3D/realistis. Karena server produksi masih
Node 20, integrasi harus lewat container/CLI terisolasi atau upgrade Node yang direncanakan, dengan fallback ASS/FFmpeg
yang sudah ada. **OpenAI Whisper**: dapat dipakai untuk `Audio to Video` (rekaman pengguna → teks + timestamp → visual),
sinkronisasi subtitle, dan titik kontak dialog; pada CPU gunakan model tiny/base dengan batas durasi agar tidak memblokir worker.

### 6.3 Rancangan data (tambahan aditif di atas skema NONU v2.0)

Skema saat ini: `characters`, `video_projects`, `project_scenes`, `scene_characters` (lihat `docs/v2/README.md`).
Usulan V6.3 (semua tabel baru/aditif; kolom lama dipertahankan):

| Tabel | Isi utama |
|---|---|
| `characters` (perluas kolom) | + `archetype`, `height_cm`, `body_shape`, `skin_color`, `face_shape`, `hair_style`, `hair_color`, `outfit` JSONB, `accessories` JSONB, `personality` JSONB, `movement_style`, `speech_style`, `expressions` JSONB, `is_locked`, `version`, `parent_character_id`, `character_fingerprint` |
| `character_references` | `id`, `character_id`, `image_path`, `view_type` (front/back/side_l/side_r/three_quarter/full_body/closeup/pose/expression/outfit), `label`, `status`, `meta JSONB` |
| `character_versions` | riwayat perubahan DNA/outfit/voice + alasan (audit Character Lock) |
| `character_relationships` | `from_character_id`, `to_character_id`, `type`, `description` (untuk serial) |
| `video_projects` (perluas) | + `generation_mode` (text/story/image/character/illustration/storyboard/audio/script/continue/hybrid), `production_mode` (full/semi/manual), `theme`, `tags`, `ratio`, `target_duration_ms`, `resolution`, `language`, `episode_of_project_id`, `subtitle_mode`, `music_mode`, `sfx_mode`, `extra_instruction`, `character_lock` bool |
| `project_references` | `project_id`, `image_path`, `reference_mode` (global/scene/character/environment/pose/style/first_last/storyboard), `scene_id` nullable, `character_id` nullable, `analysis JSONB`, `status`, `order` |
| `project_scenes` (perluas) | + `summary`, `beat`, `location`, `time_of_day`, `weather`, `transition`, `camera_plan JSONB`, `lighting`, `shots JSONB`, `music_mood`, `sfx JSONB`, `render_status`, `render_hash` |
| `scene_shots` (opsional) | `scene_id`, `shot_order`, `shot_type`, `framing`, `camera_move`, `duration_ms`, `action JSONB`, `expression JSONB`, `dialog JSONB`, `props JSONB`, `refs JSONB`, `render_status`, `render_hash` |
| `assets` / `asset_categories` | pustaka lingkungan/bangunan/kendaraan/makanan/furnitur/properti/hewan/cuaca/waktu/motion/audio; `status` (`reference_only`/`processing`/`ready_for_animation`), `source`, `license`, `metadata JSONB` |
| `voice_profiles` | profil suara tersimpan per karakter/global: engine, voice_id, pitch/speed, bahasa/aksen, emosi, sampel WAV, consent/izin, hash |
| `project_renders` | setiap eksekusi render: `project_id`, `revision_id`, `variant`, `status`, `stage`, `progress`, `outputs JSONB`, `qa JSONB`, `timings JSONB`, `cache_hits` |
| `project_revisions` | snapshot storyboard/naskah/pengaturan untuk riwayat revisi & partial rerender |
| `edit_operations` | hasil parsing instruksi bahasa alami: target scene/field, before/after, status; untuk audit & undo |

Kolom lama `project_scenes.parsed_scene_prompt` tetap menjadi tempat JSON hasil analisis+storyboard agar kompatibel.

### 6.4 Rancangan kontrak JSON (`plan.json` V6.3, aditif dari V6.2)

```json
{
  "version": "6.3",
  "schema": "nonu_v63",
  "project": {
    "id": "uuid", "title": "...", "theme": ["komedi", "perkampungan"], "genre": "komedi",
    "visual_style": {"archetype": "3d_cartoon", "descriptor": "cinematic hangat", "palette_bias": "warm"},
    "ratio": "9:16", "resolution": {"width": 1080, "height": 1920}, "fps": 30,
    "target_ms": 30000, "language": "id", "production_mode": "semi_automatic",
    "subtitle_mode": "burned_and_srt", "music_mode": "komedi", "sfx_mode": "auto",
    "extra_instruction": "..."
  },
  "characters": [
    {"id": "char_uuid", "engine_id": "nc_...", "name": "Sari", "age": 28, "gender": "perempuan",
     "style_type": "3d_cartoon", "voice_profile_id": "F1", "pitch": 1.02, "speed": 1.0,
     "locked": true, "character_fingerprint": "sha256...", "prompt_dna": "...", "appearance": {},
     "references": [{"view": "front", "path": "..."}], "relationships": [{"with": "char_jaka", "type": "teman"}]}
  ],
  "references": [
    {"id": "ref_uuid", "mode": "global|scene|character|environment|pose|style|first_last|storyboard",
     "image_path": "...", "scene_id": null, "analysis": {"objects": [], "characters": [], "environment": "gerobak bakso sore",
       "composition": {"subject_side": "center", "horizon_ratio": 0.67}, "mood": "sore hangat",
       "lighting": "sore", "palette": ["#FFB45F", "#F4E08E"], "activity": "berjualan bakso", "depth": "estimated"},
     "replaces_character": false}
  ],
  "scenes": [
    {"scene_id": "sc1", "order": 1, "beat": "setup", "summary": "...", "location": "gerobak bakso",
     "time_of_day": "sore", "characters": [{"id": "char_uuid", "action": "berjalan", "emotion": "ceria", "blocking": "left"}],
     "props": ["gerobak", "mangkok"], "reference_ids": ["ref_uuid"],
     "shots": [{"shot_id": "sh1", "shot_type": "wide", "camera_move": "slow_push_in",
                "start_ms": 0, "end_ms": 4200, "action": [], "sfx": [], "transition_out": "cut"}],
     "dialog": [{"id": "d1", "speaker": "char_sari", "text_display": "...", "text_spoken": "...",
                 "emotion": "kaget", "emphasis": ["baskom"], "start_ms": 500, "end_ms": 2300}],
     "render": {"status": "cached|pending|done", "hash": "..."}}
  ],
  "audio": {"bgm": {"mode": "komedi", "stem": "music_stem.wav"}, "narrator_voice": "M2",
            "dialogue_stems": ["actor_stem.wav"], "loudness": {"target_lufs": -16, "true_peak_max": -1}},
  "overlays": {"engine": "hyperframes|ass", "title": {}, "captions": {}, "transitions": []},
  "outputs": {"variants": ["final", "no_subtitle", "no_music"], "scene_videos": true, "audio_stems": true}
}
```

### 6.5 Antrean, cache, resume, partial rerender

- **Render key per shot** = hash(`plan scene/shot` + `character_fingerprint` + `reference analysis` + `engine_version` +
  `resolution` + `fps`). Menyimpan frame/shot video jadi di storage privat.
- **Revisi natural language** → `edit_operations[]` → perbarui hanya scene/shot terdampak → hash berubah hanya di situ →
  worker me-render scene itu saja lalu menyambung ulang; dampak audio dihitung ulang hanya untuk kalimat terkait.
- **Resume & retry**: tahap idempoten (plan, voice per baris, render per chunk/shot, mix, QA); choke point memakai
  `HeavySlot` (satu pekerjaan berat per mesin); heartbeat & recovery jika worker mati.
- **Resource guard**: cek RAM/disk sebelum render; batas durasi & resolusi; transcode/-scale untuk pratinjau;
  `Full HD 1080×1920` hanya diizinkan setelah benchmark waktu & RAM (atau via Kaggle GPU bila toggle aktif).
- **Kaggle opsional**: payload `kaggle_payload.json` (sudah ada di NONU v2.0, diperluas dengan scene refs, character
  refs, overlay, varian) → notebook mengembalikan frame/scene; fallback lokal otomatis bila kredensial tidak ada.

### 6.6 Strategi multi-gaya & realisme bertahap (CPU VPS)

| Gaya | Pendekatan realistis di CPU | Catatan |
|---|---|---|
| 3D Cartoon | Rig prosedural Blender/raster (sudah ada) + pustaka pose/ekspresi | Siap |
| 2D Cartoon | Canvas 2D/vektor (sudah ada modul canvas) + HyperFrames opsional untuk overlay | Sebagian ada |
| Manusia semi-realistis | Rig manusia prosedural (sudah ada) + proporsi/kulit/pakaian/rambut lebih kaya, set ekspresi | Sudah ada versi awal; perlu peningkatan anatomi & ekspresi |
| Manusia realistis | Bertahap: (a) 2.5D layered puppet dari character sheet multi-sudut + rig wajah (P1); (b) mesh Blender generatif/rig Mixamo-style offline (P2); (c) image-to-video diffusion butuh GPU → di luar CPU baseline | Nyatakan batas kemampuan; jangan menjanjikan fotorealistis CPU tanpa model |
| Hewan/fantasi/maskot | Template rig prosedural per archetype (kepala/ekor/sayap/tanduk) + set gerak khusus | P1 |
| Custom/upload | Ekstraksi karakter sheet → profil DNA + referensi; animasi mengikuti archetype terdekat | P1 |

Prinsip: **ilustrasi tidak langsung dijadikan video penuh oleh model difusi** (butuh GPU); V6.3 memakai jalur
deterministik: pahami referensi → pilih/animasikan rig & aset → komposisi kamera/palet mengikuti referensi → overlay
HyperFrames/FFmpeg. Jalur AI generatif gambar-per-frame dapat ditambahkan sebagai opsi GPU/Kaggle di Fase 4.

---

## 7. Rancangan UI/UX (Information Architecture)

Struktur menu target (PRD §14): Dashboard, AI Video Generator (Automatic/Semi/Manual), My Projects (Draft/Processing/
Completed/Archived), Character Studio (Library/Upload/Create/Editor), Story Studio, Illustration Studio, Scene Studio,
Voice Studio, Asset Library, Audio Library, Video Editor, Render Manager, Export Library, AI Settings, System Settings.

**Roadmap UI MVP**:
1. **Generator Wizard** 5 langkah: Info & Tema → Narasi/Dialog → Karakter & Referensi → Ilustrasi & suara → Mode & Render.
   Menyatu dengan halaman `/nonu` yang ada; tambah pemilih mode, tema, durasi/rasio/resolusi, production mode.
2. **Character Studio**: grid pustaka + kartu profil lengkap + unggah referensi multi-sudut + editor atribut + variasi.
3. **Illustration Studio**: unggah multi-gambar, pilih mode referensi, pratinjau analisis (objek/komposisi/palet).
4. **Storyboard & Scene Editor**: timeline kartu scene/shot; edit field; kotak “instruksi bahasa alami”; riwayat revisi;
   tombol “Render scene ini saja”.
5. **Render Manager & Export Library**: antrean, progres, gagal/retry, varian unduhan.
6. **Voice Studio / Asset & Audio Library / Settings** (P1).

Prinsip UX: hanya tampilkan pilihan bila ada konflik/aset belum tersedia; default cerdas; preview 360/540p cepat
sebelum 720p/1080p; semua istilah teknis disembunyikan di panel lanjutan; bahasa Indonesia.

---

## 8. Kebutuhan Non-Fungsional

- **Performa**: target CPU 1 pekerjaan berat (HeavySlot); 15 dtk @720p 30fps saat ini ±3,5–4,5 menit (NONU v2.0),
  1080p harus diukur dulu; pratinjau ≤ 1 menit untuk 15 dtk @540p; revisi parsial idealnya < 1/3 waktu render penuh.
- **Keamanan/privasi**: file privat di storage, akses berbasis pemilik/policy untuk setiap export/asset/referensi;
  validasi unggahan (MIME, ukuran, dimensi); tidak mengeksekusi kode/command dari input pengguna; path dibatasi.
- **Konsistensi**: fingerprint karakter & referensi tersimpan di provenance; QA membandingkan antar-shot.
- **Ketersediaan**: worker dapat restart; job idempoten; cache tidak rusak; retry otomatis tahap gagal tertentu.
- **Kompatibilitas**: proyek V6.1/V6.2/NONU v2.0 tetap dapat dibuka dan dirender; adapter skema bila perlu.
- **Observabilitas**: log per tahap, waktu, RAM puncak, ukuran sementara, jumlah frame, cache hit.
- **Kepatuhan**: tidak ada watermark/label teknis atau kredit alat otomatis; hak suara unggahan wajib consent;
  lisensi aset/model dicatat.

---

## 9. Kriteria Penerimaan & Rencana Uji (V6.3)

1. **E2E studi kasus PRD** (“Beli Bakso Bawa Baskom Raksasa”, 30 dtk, 9:16, 3 karakter, 6 ilustrasi): storyboard ≥5 scene,
   3 suara karakter + narator, BGM komedi, SFX, subtitle per frasa, QA LOLOS_TEKNIS, video layak tonton.
2. **Character Lock**: dua proyek memakai Sari yang sama → fingerprint wajah/pakaian/suara identik; ubah outfit hanya
   pada scene yang diperintahkan dan tercatat sebagai override.
3. **Referensi**: uji 8 mode referensi; 1 ilustrasi Global menghasilkan ≥3 scene selaras; Storyboard Reference
   mempertahankan urutan; mismatch karakter pilihan vs ilustrasi tidak mengganti karakter pilihan.
4. **Revisi parsial**: ubah 1 scene → hanya scene itu yang dirender ulang (`cache_hits` & `render_report` membuktikan).
5. **Multi-gaya**: minimal 3D Cartoon, 2D, manusia semi-realistis, hewan/maskot masing-masing lolos uji 1 cerita pendek.
6. **Audio**: suara unggahan + TTS; Whisper alignment (bila diaktifkan) menghasilkan timestamp kata; loudness target;
   tidak ada kalimat terpotong.
7. **Mode pembuatan**: minimal Text/Story/Image/Script/Hybrid berfungsi end-to-end; Continue Episode melanjutkan karakter & relasi.
8. **Ekspor**: semua varian PRD §16 tersedia dan dapat diunduh; proyek dapat diedit kembali.
9. **Regresi**: seluruh tes V6.1/V6.2/NONU v2.0 tetap lulus; data lama tidak berubah.
10. **Status jujur**: QA teknis vs tinjauan manusia dipisahkan; kinerja CPU diukur dan dilaporkan apa adanya.

---

## 10. Gap Analysis terhadap Implementasi Saat Ini (NONU v2.0)

| Kebutuhan V6.3 | Status saat ini | Kesenjangan utama |
|---|---|---|
| Character Library (saved/ad-hoc/alias/sheet/voice) | **Ada** (v2.0) | Belum ada referensi multi-sudut, atribut lengkap, variasi outfit, duplikasi/versi, relasi, hewan/fantasi/2D |
| Character Lock | **Sebagian** (DNA + cast konsisten per proyek) | Belum ada lock eksplisit per scene/override teraudit, fingerprint QA |
| Multi-gaya | **Sebagian** (3D cartoon, manusia semi-realistis procedural) | 2D sudah ada modul Canvas engine; hewan/fantasi/maskot/manusia realistis belum |
| Ilustrasi | **Ada** (1 global/per scene, palet/cahaya/horizon/sisi/blocking/kamera) | 8 mode referensi, analisis objek/karakter/lingkungan semantik, first/last frame, storyboard ref |
| Story/Scene generator | **Ada** (parser + dialog + template + 3 scene dinamis via bobot) | Analisis cerita mendalam Qwen, shot planner per scene, tema/genre/cinematic grammar |
| Animasi/motion | **Ada** (rig, gesture, properti, kamera) | Aksi kompleks (membawa baskom, duduk, interaksi antar karakter), micro movement lebih kaya, lip-sync viseme |
| Voice over | **Ada** (TTS otomatis 3 suara, mapping, stems, BGM, SFX, subtitle) | Upload/rekaman suara, voice library permanen per karakter, pengaturan aksen/emosi/jeda detail, Custom Audio |
| Cinematic director | **Sebagian** (lebar/dekat/dua_tokoh/gerak/reaksi + palet) | Daftar shot lengkap (OTS, tracking, high/low angle, POV, ECUs), variasi per tema, DSLR/DOF feel |
| Asset library | **Sebagian** (katalog engine tetap 6 set/16 prop/10 SFX/10 suara) | CRUD aset pengguna, kategori lengkap, status kesiapan, pencarian |
| Mode pembuatan | Story/Image/Hybrid via NONU v2.0 | Text, Character, Illustration, Storyboard, Audio, Script, Continue Episode eksplisit |
| Storyboard & editor | **Ada** pratinjau/analisis; belum editor field per shot | Editor timeline/shot, instruksi bahasa alami, diff & partial rerender |
| Output varian | MP4, poster, SRT, ASS, bundle, stem | Tanpa subtitle, tanpa musik, video per scene, audio per karakter, storyboard/naskah/daftar aset, revisi |
| 1080×1920 | 720×1280 | Perlu benchmark CPU & opsi resolusi |
| HyperFrames | Belum ada | Evaluasi/isolasi Node ≥22 + Chromium; integrasi overlay Fase 3 |
| Whisper | Belum diintegrasikan (whisper.cpp terpasang di server) | Pipeline Audio-to-Video/alignment Fase 2–3 |
| Multi-user/role | Owner tunggal + Sanctum | Peran creator/viewer, policies per aset |

---

## 11. Roadmap & Estimasi Kasar

| Fase | Isi | Estimasi |
|---|---|---|
| **Fase 0** (sekarang) | PRD, flow, arsitektur, demo 3 karakter manusia semi-realistis + 1 ilustrasi (memakai aplikasi yang ada) | Selesai saat dokumen ini |
| **Fase 1 — Fondasi V6.3** | Perluasan skema karakter/referensi/proyek; Character Studio (atribut, referensi, lock, variasi); pemilih mode referensi; Story/Theme form V6.3; mode produksi Semi/Manual dasar; multi-user ringan | 2–3 sprint |
| **Fase 2 — Storyboard, Director, Editing** | Shot planner sinematik, scene/shot editor, instruksi bahasa alami + diff/partial rerender, cache per scene/shot, riwayat revisi, varian ekspor | 3–4 sprint |
| **Fase 3 — Audio & Overlay** | Voice upload/recording + consent, Whisper alignment/Audio-to-Video, HyperFrames overlay terisolasi, lip-sync viseme | 3–4 sprint |
| **Fase 4 — Gaya lanjutan & 1080p** | Hewan/fantasi/maskot, manusia realistis 2.5D, 1080×1920, Kaggle offload penuh, Continue Episode | 4+ sprint |

Setiap fase diuji dengan studi kasus yang sama + regresi V6.1/V6.2/NONU v2.0; tidak ada dependensi berbayar.

---

## 12. Risiko & Keputusan yang Perlu Diambil

| Risiko/Pertanyaan | Dampak | Rekomendasi |
|---|---|---|
| Render 1080p CPU terlalu lambat | UX buruk/timeout | Benchmark dulu; 1080p hanya setelah lolos batas; default 720×1280; pratinjau 360/540p |
| Manusia realistis fotorealistis di CPU | Ekspektasi tak terpenuhi | Nyatakan bertahap: semi-realistis dulu, 2.5D puppet, mesh offline; diffusion GPU hanya opsional |
| Model vision lokal berat (RAM/CPU) | Worker OOM | Pilih model kecil quantized; jalankan di luar HeavySlot atau opsional; fallback analisis warna/tepi yang sudah ada |
| HyperFrames perlu Node ≥22 & Chromium | Perubahan dependensi besar | Isolasi container/CLI terpisah; gunakan hanya untuk overlay/2D; fallback ASS/FFmpeg |
| Suara unggahan pengguna | Legal/privasi | Wajib consent, simpan privat, hash, hapus atas permintaan |
| Kualitas lip-sync | Terlihat palsu | Fase awal RMS envelope (transparan), lanjut phoneme/viseme + Whisper alignment |
| Ledakan jumlah scene/aset | Waktu & biaya | Batas scene, durasi, ukuran upload; rate limit; audit |
| Multi-user | Kebocoran data | Policies ketat sejak Fase 1; tes lintas pengguna untuk semua endpoint |

**Keputusan yang diminta dari pemilik produk**: (1) target resolusi & durasi default; (2) prioritas gaya setelah manusia
semi-realistis (2D/ hewan/maskot); (3) izin unggah suara & kebijakan retensi; (4) apakah HyperFrames diadopsi sebagai
lapisan overlay (dan kesiapan upgrade Node/Chromium); (5) batas jumlah karakter/scene per proyek.

---

## 13. Lampiran — Demo Awal 3 Karakter Manusia Semi-Realistis + 1 Ilustrasi

Sesuai permintaan, sebelum implementasi V6.3 dibuat **uji hasil memakai aplikasi NONU Studio v2.0 yang sudah ada**
(tanpa perubahan kode): 3 karakter manusia semi-realistis (Sari 28, Jaka 32, Penjual Bakso 56) dalam cerita
“Beli Bakso Bawa Baskom Raksasa”, dengan **1 ilustrasi referensi global** untuk seluruh video. Detail parameter,
hasil QA, dan lokasi berkas ada di `docs/v63/DEMO_3_HUMAN_1_ILUSTRASI.md`.
