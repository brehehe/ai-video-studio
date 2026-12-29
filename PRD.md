# PRD — NONU Studio × KRIUKARTA (Rebuild v2)

| Field | Nilai |
|---|---|
| Status | **Draft — baseline rebuild dari awal** |
| Tanggal | 29 Desember 2026 |
| Produk | NONU Studio — Produksi Video Cerita & Ilustrasi |
| Serial utama | **KRIUKARTA** — “Kotanya kecil, dramanya nggak selesai-selesai.” |
| Repository | `https://github.com/brehehe/ai-video-studio` |
| Domain aplikasi | `/nonu` (panel produksi), engine lokal CPU-only |
| Prinsip kerja | JSON-first + Form Input, Saga → Episode → Scene, karakter & suara terkunci, lokasi/audio dinamis, preview per scene lalu render episode utuh |

> **Catatan tahap saat ini:** dokumen ini dibuat **sebelum pembersihan data**. Sesuai instruksi, seluruh data database dan file lama **belum dihapus**; pembersihan dilakukan setelah source code, dokumentasi, dan aset master tersimpan & ter-push ke GitHub.

---

## 1. Ringkasan Eksekutif

NONU Studio adalah studio produksi video pendek yang mengubah **JSON episode terstruktur** (atau formulir setara) menjadi episode animasi KRIUKARTA utuh:

- Karakter, identitas visual, dan **profil suara 15 tokoh terkunci** di **Master Bible**.
- Episode disusun bertahap per **scene**: isi → simpan otomatis → **preview scene** → revisi → kunci.
- Setelah semua scene disetujui, seluruh scene digabung berurutan menjadi **satu episode utuh**.
- **Lokasi/denah/SVG, backsound, ambience, SFX, ekspresi, dialog, dan gerak** boleh dibuat baru per scene/episode.
- Render utama memakai **Remotion** (React → video) di CPU lokal; **HyperFrames** menjadi fallback bila Remotion gagal.
- Struktur data mengikuti hierarki **Saga → Episode → Scene**; jumlah scene **boleh lebih dari 6** (maksimal teknis 20), durasi per scene 5–8 dtk, total episode fleksibel 5–120 dtk dengan target ideal 35–45 dtk.

Rebuild v2 bertujuan menyederhanakan UI/UX, memperbaiki bug alur data (scene saling menimpa, hapus tidak tersimpan, tab scene membingungkan), memisahkan state draft/publish dengan jelas, dan menyediakan fondasi kode yang bersih, teruji, serta terdokumentasi.

---

## 2. Latar Belakang & Pelajaran dari Versi Sebelumnya

### 2.1 Kondisi aplikasi saat PRD dibuat

- **Backend**: Laravel 13, PHP 8.4, Inertia + React 19, Vite, Tailwind 4, PostgreSQL 16, Redis (queue & cache), Sanctum/Reverb.
- **Engine**: Python di `backend/tools/v61/` (storyboard, ilustrasi, voice, mix audio, validasi, QA) + `backend/tools/canvas/` (render ilustrasi) + FFmpeg + Remotion 4 di `backend/remotion/`.
- **Karakter master**: 15 tokoh KRIUKARTA di `/var/www/html/Kriukarta/Tokoh/` (sumber aset yang dibaca aplikasi).
- **Fitur yang sudah berjalan**:
  - Panel `/nonu` dengan editor JSON episode + Form Input.
  - Master Bible 15 tokoh, profil suara terkunci (ElevenLabs + fallback lokal), 9 ekspresi baku (`smile`, `happy_joyful`, `sad`, `angry`, `curious`, `surprised`, `annoyed_teasing`, `focused_rushed`, `alert_watchful`).
  - `KriukartaLocationDesigner`: lokasi dinamis `create_new` (SVG berlapis + PNG latar) dan mode `existing`.
  - `KriukartaAudioDesigner`: backsound/ambience/SFX dinamis, cache by hash, pemetaan SFX ke pustaka lokal.
  - Preview per scene (`POST /nonu/kriukarta/episodes/{episode}/preview-scene`) dan render episode utuh.
  - Struktur tree **Saga → Episode → Scene** dengan info per item, pembuatan episode baru per saga, edit Saga, hapus episode.
  - Auto-save Form (±0,9 dtk) & auto-save langsung untuk aksi struktural (tambah/hapus/reset/lock scene).
  - Penggabungan JSON scene tunggal (`scene` + `episode_meta`) berdasarkan `scene_id` agar scene lain tidak tertimpa.

### 2.2 Masalah yang harus diselesaikan rebuild

1. **Kebingungan navigasi scene**: tab scene sebelumnya hanya muncul di mode Form; pengguna di mode JSON tidak tahu cara memilih Scene 2.
2. **Scene tertimpa saat tempel JSON**: format JSON berisi satu `scene` dulu mengganti seluruh daftar scene. (Sudah diperbaiki dengan merge by `scene_id`, namun arsitektur perlu dibuat eksplisit sejak awal.)
3. **Persistensi tidak konsisten**: hapus scene sempat hanya mengubah state browser sampai klik “Simpan Episode”.
4. **Aturan durasi kaku**: total 35–45 dtk & 5–6 scene memblokir render padahal pengguna butuh >6 scene dan preview per scene.
5. **Status lock membingungkan**: `locked` sebelumnya terasa seperti “scene tertutup/tidak bisa diedit”; perlu label & perilaku jelas.
6. **Data produksi bercampur**: data uji, preview, draft, dan proyek render bercampur; perlu pemisahan yang jelas dan reset bersih.
7. **Skalabilitas konten**: perlu dukungan banyak saga & episode, aset master yang dapat dilacak di git, dan alur backup sebelum pembersihan.

---

## 3. Sasaran, Non-Sasaran, dan Metrik Keberhasilan

### 3.1 Sasaran (Goals)

| ID | Sasaran |
|---|---|
| G1 | Menyediakan hierarki **Saga → Episode → Scene** yang persisten, mudah dinavigasi, dan menampilkan info ringkas tiap item. |
| G2 | Input ganda: **Form Input** (ramah pengguna) + **JSON** (kontrak penuh) untuk data yang sama, selalu sinkron. |
| G3 | Alur bertahap: buat/isi scene → simpan otomatis/eksplisit → **render preview per scene** → revisi → kunci → **render episode utuh**. |
| G4 | Menjaga identitas visual & suara 15 tokoh Kriukarta tetap konsisten lintas scene/episode. |
| G5 | Mendukung lokasi baru (`create_new`), backsound/ambience/SFX baru, ekspresi & gerak berlapis secara dinamis, tanpa teks tempelan aksi. |
| G6 | Render CPU-only lokal: denah → ilustrasi → suara → **Remotion** (fallback **HyperFrames**) → mux/subtitle → QA gate. |
| G7 | Kode & dokumentasi tersimpan rapi di GitHub dengan `.gitignore` aman; data dapat dibersihkan total lalu dibangun ulang dari migrasi + seed. |

### 3.2 Non-Sasaran

- Bukan editor video timeline manual (trim/split per frame).
- Bukan platform multi-tenant publik dengan langganan berbayar (minimal 1 owner + kesiapan multi-user).
- Tidak mewajibkan GPU; fitur full-motion AI GPU (Kaggle/Colab) bersifat opsional dan tidak menjadi syarat MVP.
- Tidak menjanjikan penggantian total ke 3D pada MVP; pipeline tetap `2D cartoon motion comic → 3D stylized cartoon` (style guide).

### 3.3 Metrik Keberhasilan (Success Metrics)

| Metrik | Target MVP |
|---|---|
| Waktu buat episode 6 scene dari template sampai video utuh | ≤ 10 menit operator (di luar waktu tunggu render) |
| Waktu preview 1 scene (7–8 dtk, 1080×1920) di server saat ini | ≤ 75 dtk/percobaan |
| Waktu render episode 40–55 dtk | ≤ 4 menit (CPU, tanpa antrean) |
| Persentase scene gagal render karena bug data | < 2% |
| QA teknis lolos (codec, resolusi, loudness −16 LUFS ±2, sinkron audio, caption) | 100% sebelum file dianggap selesai |
| Data hilang saat refresh setelah simpan | 0 |
| Scene tertimpa saat impor JSON scene tunggal | 0 (merge berdasarkan `scene_id`) |

---

## 4. Pengguna & Peran

| Peran | Kebutuhan utama |
|---|---|
| **Owner/Admin** | Semua akses: kelola saga/episode, aset karakter, template, render, hapus data, konfigurasi integrasi. |
| **Kreator/Sutradara** | Menyusun naskah per scene via Form/JSON, generate ide dengan Qwen, preview scene, revisi, render episode. |
| **Editor/Operator** | Mengecek hasil preview, mengunci scene, memantau antrean render, mengunduh output. |
| **Viewer** (opsional) | Hanya melihat/memutar proyek selesai. |

Untuk MVP: autentikasi owner sederhana (`owner@studio.local`) + struktur siap multi-user (`user_id` di semua entitas).

---

## 5. Information Architecture & Pengalaman Pengguna

### 5.1 Peta halaman `/nonu`

```
Header (NONU Studio · Kriukarta)
└─ Panel Produksi      : proyek selesai, video, poster, SRT, ZIP, status QA
└─ Studio Kriukarta
   ├─ Peta Saga → Episode → Scene (tree)
   │   ├─ Saga: KRIUKARTA         (info: jumlah episode, scene, durasi total)
   │   │   ├─ Episode 1 · judul  [status] (id, jumlah scene, durasi, locked, waktu update)
   │   │   │   ├─ Scene 1 · judul [locked/draft] (durasi, tokoh, dialog, SFX, lokasi)  [final?]
   │   │   │   ├─ Scene 2 · judul ...
   │   │   │   └─ + / hapus / buka
   │   │   ├─ Episode 2 ...
   │   │   └─ Episode Baru (pilih Saga + judul)
   │   └─ Saga 2 ... (+ Episode Baru)
   ├─ Tab bar scene (selalu terlihat di mode Form/JSON):
   │   [ Scene 1 🔒 ] [ Scene 2 draft ] [ + Tambah Scene ] [ ▶ Render Semua Scene ]
   │   Baris aktif: "Scene aktif: Scene N — judul" [Simpan Scene N] [Render Preview Scene N] [Kunci/Buka Kunci]
   ├─ Editor (toggle: Form Input | JSON)
   │   ├─ Form Input: Episode Meta, Beat & Rhythm, Location System, Layout/Kamera, Characters, Audio, Prompts
   │   └─ JSON: textarea JSON penuh + petunjuk aturan merge `scene` vs `scenes`
   └─ Ringkasan episode (panel kanan): kartu per scene + Preview ▶ / Lock / Duplikat / Hapus
```

### 5.2 Prinsip UX

1. **Satu scene aktif** diedit pada satu waktu, tetapi semua scene selalu terlihat di tab bar + tree + kartu ringkasan.
2. **Tab scene selalu ada** tanpa tergantung mode editor. Klik tab = pilih scene & buka Form Input scene tersebut.
3. **Aksi destruktif selalu eksplisit & persisten**:
   - Hapus/reset/tambah/lock scene langsung tersimpan ke server (auto-save segera) + notifikasi.
   - Hapus episode memakai konfirmasi dan menghapus semua scene-nya.
   - Hapus semua scene boleh; episode kosong (`scenes: []`) tetap valid sebagai draft.
4. **Auto-save Form** setelah jeda ±0,9 dtk; tombol **Simpan Scene N** tersedia untuk menyimpan segera.
5. **Preview per scene** tidak memerlukan scene lain selesai/locked dan tidak mengubah video episode utuh.
6. **Label status jelas**: `draft` = masih diedit; `locked` = siap/final untuk render utuh (masih bisa dibuka kuncinya atau dihapus). `locked` tidak mengunci field dari editing, hanya gerbang render episode utuh.
7. **Tanpa teks tempelan aksi**: emosi/aksi disampaikan lewat pose, ekspresi + `facial_cues`, gerak berlapis, SFX, VO. Judul hanya boleh di pembuka/penutup.

### 5.3 Alur Kerja Utama

#### A. Menyiapkan konten baru
1. Buat/pilih **Saga** (default `KRIUKARTA`; bisa menambah saga lain lewat kolom Saga + Episode Baru).
2. Buat **Episode Baru** (nomor & ID unik otomatis: `kriukarta-ep02`, `saga_lain-ep01`).
3. Isi scene pertama via **+ Tambah Scene** (default 7 dtk) atau **Muat template lengkap** (6 scene / 40 dtk, mengganti isi episode aktif tetapi mempertahankan identitas episode/saga).

#### B. Mengisi & mengirim per scene (Form atau JSON)
1. Pilih tab **Scene N** (atau klik judul scene di tree/kartu).
2. Lengkapi Form (atau tempel JSON).
3. Simpan:
   - Form: auto-save ±0,9 dtk / klik **Simpan Scene N** / **Simpan & Lanjut ke Scene Berikutnya →**.
   - JSON: klik **Rapikan & Validasi** → **Simpan Episode** (atau **Simpan Scene N** di bar tab).
4. Jika menempel JSON satu scene (`episode_meta` + `scene`):
   - scene digabung berdasarkan `scene_id` / `scene_number` (replace jika sama, append jika baru);
   - scene lain tidak terhapus;
   - format kanonik `scenes: [...]` tetap menggantikan seluruh daftar.

#### C. Preview & revisi per scene
1. Klik **Render Preview Scene N** (bar tab / Form / ikon ▶ kartu / tree).
2. Sistem menyimpan perubahan scene terlebih dahulu, lalu membuat proyek preview 1 scene.
3. Panel produksi menampilkan progres & video hasil preview (`... — Preview SN ...`).
4. Perbaiki scene bila perlu; ulangi preview. Scene lain tidak terpengaruh. Scene `draft` boleh dipreview.

#### D. Render episode utuh
1. Setelah semua scene disetujui, klik **Kunci Semua** (atau kunci per scene).
2. Klik **Render Semua Scene** / **Render Episode Utuh**.
3. Semua scene digabung berurutan berdasarkan `scene_id`/urutan array menjadi 1 video dengan audio, subtitle, judul, poster, QA.
4. Jika ada scene `draft` atau total durasi di luar 5–120 dtk, tombol redup dengan petunjuk jelas.

#### E. Hapus & isi ulang
- **Hapus Scene Ini** (berlaku juga untuk `locked`) → scene hilang & tersimpan.
- **Kosongkan / Isi Ulang Scene** → reset isi scene aktif menjadi scene baru 7 dtk (status draft).
- **Hapus Semua Scene** → `scenes: []` tersimpan; bisa Tambah Scene lagi.
- **Hapus Episode** (ikon 🗑 pada kartu episode, dengan konfirmasi) → episode & scene-nya terhapus.

---

## 6. Spesifikasi Fungsional

### 6.1 Saga, Episode, Scene

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-01 | Daftar saga diturunkan dari episode (field `saga`), tiap saga menampilkan jumlah episode, scene, total durasi. | Wajib |
| FR-02 | Episode memiliki `episode_number`, `episode_id` unik, `saga`, `brand`, `title`, `tagline`, `genre`, `aspect_ratio`, `duration_plan_sec`, `visual_progression`, `cast_universe`, `locks_and_generation_rules`. | Wajib |
| FR-03 | Buat episode baru: pilih Saga + judul opsional → nomor & ID unik otomatis; episode kosong 0 scene valid. | Wajib |
| FR-04 | Hapus episode dengan konfirmasi; jika episode aktif terhapus, buka episode lain atau template. | Wajib |
| FR-05 | Halaman episode menampilkan tree scene dengan info: nomor, judul, status, durasi, jumlah tokoh, dialog, SFX, lokasi, label `final` untuk scene terakhir (jika >1 scene). | Wajib |
| FR-06 | Setiap scene punya `scene_id`, `scene_number`, `title`, `purpose`, `duration_sec` (5–8), `status` (`draft`/`locked`), `continuity`, `beat_and_rhythm`, `location_system`, `layout`, `environment`, `props`, `characters`, `audio`, `prompts`, `fx`. | Wajib |
| FR-07 | Tambah scene (maks 20), duplikat scene (draft), reset scene, hapus scene (termasuk locked), hapus semua scene; semua auto-save langsung. | Wajib |
| FR-08 | Auto-save Form (debounce ±0,9 dtk) + antrean simpan berurutan; perubahan tidak hilang saat refresh/pindah episode. | Wajib |
| FR-09 | Import JSON scene tunggal digabung by `scene_id`; `scenes[]` kanonik mengganti total; berlaku di validate/store/update. | Wajib |
| FR-10 | Pembukaan (scene pertama) wajib memiliki minimal 1 karakter; semua scene wajib minimal 1 karakter valid dari 15 tokoh. | Wajib |

### 6.2 Master Bible & Karakter

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-11 | Master Bible disimpan sekali per episode: saga, brand, tagline, genre, style, visual stage, 15 karakter (identitas, aset, warna, role, pose baku, `voice` terkunci), kamus 9 ekspresi + `expression_cues`, 3 lokasi dasar, `scene_plan`, `text_policy`, `motion_library`, `character_lock`, `dynamic_generation`. | Wajib |
| FR-12 | **Karakter terkunci**: `allow_new_characters=false`; id karakter hanya 15 slug (mis. `jebri_kilat`, `nala_nalar`, `bu_taktik`, `cak_murdi`, `kasbon`, dst). | Wajib |
| FR-13 | **Suara terkunci**: tiap karakter punya `voice_profile` fixed (`<slug>_vo_fixed`, `locked: true`, provider, Eleven voice ID/name/settings, local fallback). Perubahan per scene hanya dialog/emosi/gerak. | Wajib |
| FR-14 | Properti karakter per scene: `posture`, `anchor_start`, `anchor_end`, `expression`, `expression_transition {from,to,at_progress}`, `facial_cues`, `position{x,y}`, `keyframes{start,end}` (x,y,posture,facing,expression,scale,zone), `motion_path` waypoints `{t,x,y,scale,action}`, `motion{primary,secondary,prop_action}`, `secondary_motion[]`, `dialogue{enabled,line,lip_sync}`. | Wajib |
| FR-15 | Bila keyframe/path tidak diisi, engine menurunkan otomatis: walking/light_jog → jalur x ±16% dengan `step_bounce/arm_swing/body_sway/head_bob`; duduk/berdiri → breathe/blink/head_turn; Kasbon → `tail_flick/ear_twitch/bell_swing`. | Wajib |
| FR-16 | Dialog mendukung string, array, atau objek `{enabled,line,lip_sync}`; baris `null`/disabled berarti tanpa suara dialog (boleh ada VO terpisah). | Wajib |

### 6.3 Lokasi & Denah Dinamis

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-17 | `location_system.mode`: `existing` (pakai ulang latar dinamis yang ada / latar dasar gang-warung-halaman) atau `create_new` (generate SVG blueprint + raster PNG). | Wajib |
| FR-18 | `location_system` memuat `archetype`, `location_id`, `label`, `space_type`, `character_fit{featured_characters, design_adaptation}`, `svg_blueprint{svg_file, generate_svg_if_missing, viewBox, layout_style, layers[5–6 layer], denah{summary,zones,paths}}`, `fresh_design_twist{camera_angle, lighting_mood, new_visual_idea}`. | Wajib |
| FR-19 | Generator SVG deterministik (CPU): layer `bg-far`, `bg-mid`, `props-detail`, `fresh-design-twist`, `motion-paths`, `anchors`; dukungan archetype `gang`, `warung`, `halaman`, `dalam_rumah`, `dalam_warung`, `pos_ronda`, `gang_samping`, custom; variasi palet pagi/siang/sore/malam/mendung; properti mengikuti karakter (`cak_murdi` → bangku; `kasbon` → alas & mangkuk; `bu_taktik` → meja/toples; `jebri` → aksen petir; dll). | Wajib |
| FR-20 | Rasterisasi SVG → PNG 1920×1080 via ffmpeg; file disimpan di `storage/app/private/nonu/kriukarta/svg/...` dan `.../bg/dynamic/...`; mode `existing` reuse file dinamis bila ada. | Wajib |
| FR-21 | Editor Form zona/anchors (nama, x, y, type) + ringkasan paths; mengganti nama zona memperbarui `anchor_*` karakter. | Sebaiknya |

### 6.4 Audio & Suara

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-22 | `audio` per scene: `allow_new_backsound`, `allow_new_sfx`, `backsound{mode: generate_new/reuse/off, prompt_hint, ducking_enabled, cache_key, resolved_music_mode}`, `ambience{mode, prompt_hint, cache_key, resolved_profile}`, `sfx[{id, description, sync_to, timing, resolved_sound}]`, `voiceover`, `lip_sync`, `voice_locks`. | Wajib |
| FR-23 | Pemilihan musik otomatis dari prompt (`komedi`/`soft`/`misteri`/`off`); cache key hash `bgm_…`/`amb_…`; ducking aktif saat dialog. | Wajib |
| FR-24 | Pemetaan SFX ke pustaka lokal: `langkah`, `kring`, `dering`, `getar`, `gigit`, `koin`, `ketuk`, `tepuk`, `motor`, `peluit`, `meong`. | Wajib |
| FR-25 | TTS: ElevenLabs untuk suara karakter (bila akun/voice tersedia), fallback TTS lokal; suara per karakter konsisten. | Wajib |
| FR-26 | Voiceover array `{character_id, line, timing_hint}` didukung sebagai sumber dialog tambahan bila `dialogue` karakter kosong. | Sebaiknya |

### 6.5 Prompt, Gerak, & Kebijakan Teks

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-27 | Prompt otomatis terisi bila kosong: `svg_generation_prompt`, `visual_render_prompt` (alias `visual_prompt`), `audio_generation_prompt`, `audio_motion_note`; tidak mengulang deskripsi fisik panjang karena identitas ada di Master Bible. | Wajib |
| FR-28 | `beat_and_rhythm`: `trigger`, `anticipation_sec`, `anticipation`, `main_action`, `follow_through_and_payoff`, `micro_pause_sec`, `pacing`, `camera_variety_note` (auto-default dari purpose). | Wajib |
| FR-29 | `continuity`: `from_prev_scene`, `to_next_scene`, `carry_over_state` (auto dari end keyframe/ekspresi/prop/zona); diisi otomatis antarsekun bila kosong. | Wajib |
| FR-30 | Tanpa overlay teks aksi/emosi (`HP bergetar`, `NYAM!`, `TING!`, `TUNJUK!`, dsb); judul hanya di pembuka/penutup; `fx` teks nonaktif default (`text_policy.allow_fx_text=false`). | Wajib |
| FR-31 | Gerak berlapis Remotion/HyperFrames: waypoint + scale kedalaman, `step_bounce`, `arm_swing`, `body_sway`, `breathe`, `blink`, `talk_bob`, `tail_flick`, `ear_twitch`, `bell_swing`, reaksi aksi (HP getar, makan, bayar, gestur), pulse transisi ekspresi, parallax latar, split-screen. | Wajib |

### 6.6 Preview Scene & Render Episode

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-32 | Preview scene: render 1 scene saja, tidak butuh scene lain locked/duration total; tidak mengubah `rendered_project_id`/status episode utuh; project berlabel `Preview SN ...` dengan metadata `options.preview {episode_id, scene_index, scene_id}`. | Wajib |
| FR-33 | Render episode utuh: wajib semua scene `locked`, total durasi 5–120 dtk, jumlah scene 1–20; tidak dibatasi 5–6 atau 35–45 (hanya target ideal). | Wajib |
| FR-34 | Output lengkap: MP4 final H.264/AAC faststart, poster PNG, SRT/ASS, ZIP bundle, `plan.json`, laporan QA (`LOLOS_TEKNIS`), laporan audio/loudness, provenance. | Wajib |
| FR-35 | Gate QA: codec/resolusi/fps, jumlah frame, loudness −16 LUFS ±2, true peak ≤ −1 dBTP, caption sesuai dialog, tidak ada teks terlarang, sinkron audio. | Wajib |
| FR-36 | Panel produksi memantau job aktif (polling), memutar video, tombol ekspor MP4/Poster/SRT/ZIP. | Wajib |

### 6.7 Generator AI (Qwen lokal)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-37 | Form Judul + Konsep + durasi target 35/40/45 + rasio → job async Qwen (Ollama lokal) menghasilkan JSON 5–6 scene sesuai skema standar; fallback deterministik bila Qwen gagal/lambat. | Sebaiknya |
| FR-38 | Hasil AI status `draft`; pengguna tetap mengedit via Form/JSON sebelum preview/render. | Wajib |

### 6.8 Manajemen Data & Reset

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-39 | Semua perubahan scene/episode persisten di PostgreSQL; tidak ada state penting hanya di memori browser. | Wajib |
| FR-40 | Backup/ekspor/impor JSON episode tersedia (unduh/impor). | Sebaiknya |

---

## 7. Kontrak JSON Episod v2

### 7.1 Bentuk kanonik (root)

```json
{
  "episode": {
    "episode_number": 1,
    "episode_id": "kriukarta-ep01",
    "saga": "KRIUKARTA",
    "brand": "NONU Studio",
    "title": "Pagi Kilat di Ujung Gang",
    "tagline": "Kotanya kecil, dramanya nggak selesai-selesai.",
    "genre": "komedi_kehidupan_sehari_hari",
    "aspect_ratio": "9:16",
    "duration_plan_sec": {"min_total": 35, "max_total": 45, "ideal_total": 40, "scene_range": [5, 8]},
    "ideal_duration_sec": 40,
    "visual_progression": {
      "initial_stage": "2D_cartoon_motion_comic",
      "target_stage": "3D_stylized_cartoon",
      "current_stage": "2D_cartoon_motion_comic_to_3D_stylized_cartoon",
      "anti_flat_style": true
    },
    "cast_universe": {"total_characters": 15, "core_characters": ["jebri_kilat", "nala_nalar", "bu_taktik", "cak_murdi", "kasbon"]},
    "locks_and_generation_rules": {
      "character_identity_locked": true, "character_voice_locked": true, "allow_new_characters": false,
      "allow_new_locations": true, "allow_character_fit_design": true,
      "allow_new_backsound": true, "allow_new_sfx": true,
      "text_overlays_for_action_or_emotion": false, "title_overlay_allowed": "opening_or_closing_only"
    }
  },
  "master_bible": { "...": "lihat PRD §6.2" },
  "scenes": [ { "...": "lihat PRD §7.2" } ],
  "episode_id": "kriukarta-ep01",
  "project": "KRIUKARTA",
  "title": "Pagi Kilat di Ujung Gang",
  "aspect_ratio": "9:16",
  "target_episode_duration_sec": 40,
  "visual_stage": "2D_cartoon_motion_comic_to_3D_stylized_cartoon"
}
```

Root juga mencerminkan field lama (`episode_id`, `project`, `title`, `tagline`, `aspect_ratio`, `target_episode_duration_sec`, `visual_stage`) untuk kompatibilitas ke belakang. Input dapat berupa:
- `{"episode_meta": {...}, "scene": {...}}` (1 scene, digabung untuk import),
- `{"episode": {...}, "scenes": [...]}` (kanonik penuh),
- `{"scene": {...}}` atau scene mentah (dinormalkan menjadi 1 scene).

### 7.2 Bentuk scene kanonik

```json
{
  "scene_id": 1,
  "scene_number": 1,
  "title": "Pagi Kilat & Kasbon di Ujung Gang",
  "purpose": "Aksi utama scene...",
  "duration_sec": 7.0,
  "status": "draft",
  "continuity": {"from_prev_scene": null, "to_next_scene": "...", "carry_over_state": {}},
  "beat_and_rhythm": {
    "trigger": "...", "anticipation_sec": 0.6, "anticipation": "...", "main_action": "...",
    "follow_through_and_payoff": "...", "micro_pause_sec": 0.25, "pacing": "brisk_morning_flow",
    "camera_variety_note": "..."
  },
  "location_system": {
    "mode": "create_new",
    "archetype": "gang",
    "location_id": "gang_celetuk_ujung_pagi_ep01",
    "label": "Ujung Gang Celetuk Pagi Hari",
    "space_type": "outdoor_alley_to_warung_approach",
    "character_fit": {"featured_characters": ["jebri_kilat", "kasbon"], "design_adaptation": "..."},
    "svg_blueprint": {
      "svg_file": "nonu/kriukarta/svg/ep01/gang_celetuk_ujung_pagi_ep01.svg",
      "generate_svg_if_missing": true,
      "viewBox": "0 0 1080 1920",
      "layout_style": "layered_zone_and_route_map",
      "layers": [{"id": "bg-far", "desc": "...", "visible": true}],
      "denah": {
        "summary": "...",
        "zones": {"gang_start": {"x": 22, "y": 26, "type": "entry_walk_jog"}},
        "paths": [{"path_id": "path_jebri_ujung_gang", "curve": "smooth_ease_out", "points": [{"t": 0.0, "x": 22, "y": 26, "scale": 0.68, "action": "enter"}]}]
      }
    },
    "fresh_design_twist": {"camera_angle": "...", "lighting_mood": "...", "new_visual_idea": "..."}
  },
  "layout": {
    "type": "single_pov",
    "split_screen": {"enabled": false, "orientation": "left_right", "left_character": null, "right_character": null, "divider_style": "clean_vertical_line"},
    "camera": {"shot": "...", "motion": "...", "parallax_strength": "medium", "no_text_overlays": true, "parallax": true}
  },
  "environment": {"time_of_day": "morning_golden_light", "street_and_houses": ["..."], "secondary_motion": ["leaves_wind", "dust_motes"]},
  "props": [],
  "characters": [{
    "id": "jebri_kilat", "name": "Jebri Kilat", "role": "tokoh_utama",
    "locked_identity": true, "locked_voice": true,
    "voice_profile": {"voice_id": "jebri_kilat_vo_fixed", "locked": true, "style": "natural_indonesian_comedy", "provider": "elevenlabs", "eleven_voice_id": "...", "voice_name": "...", "model_id": "eleven_multilingual_v2", "settings": {}, "local_voice": "M4"},
    "posture": "light_jog", "anchor_start": "gang_start", "anchor_end": "gang_end",
    "expression": "focused_rushed",
    "expression_transition": {"from": "focused_rushed", "to": "curious", "at_progress": 0.75},
    "facial_cues": {"brows": "...", "eyes": "...", "mouth": "..."},
    "position": {"x": 36, "y": 49},
    "keyframes": {"start": {"x": 22, "y": 26, "posture": "light_jog", "facing": "right", "expression": "focused_rushed", "scale": 0.68, "zone": "gang_start"}, "end": {"x": 48, "y": 72, "posture": "light_jog", "facing": "right", "expression": "focused_rushed", "scale": 1.0, "zone": "gang_end"}},
    "motion_path": [{"t": 0.0, "x": 22, "y": 26, "scale": 0.68, "action": "enter_from_gang_light_jog"}, {"t": 0.5, "x": 36, "y": 49, "scale": 0.84}, {"t": 1.0, "x": 48, "y": 72, "scale": 1.0}],
    "motion": {"primary": "light_jog_forward_along_path", "secondary": ["arm_swing", "step_bounce", "head_bob", "body_sway", "breathe", "blink"], "prop_action": "hold_light_blue_smartphone_with_quick_glance"},
    "secondary_motion": ["step_bounce", "arm_swing", "head_bob", "body_sway", "breathe", "blink"],
    "dialogue": {"enabled": false, "line": null, "lip_sync": false}
  }],
  "audio": {
    "allow_new_generation": true, "allow_new_backsound": true, "allow_new_sfx": true,
    "voiceover": null, "lip_sync": false,
    "backsound": {"mode": "generate_new", "prompt_hint": "...", "ducking_enabled": true, "cache_key": "bgm_...", "resolved_music_mode": "komedi"},
    "ambience": {"mode": "generate_new", "prompt_hint": "...", "cache_key": "amb_...", "resolved_profile": "outdoor_kampung"},
    "sfx": [{"id": "brisk_steps_and_light_jog", "description": "...", "sync_to": "jebri_kilat_light_jog", "resolved_sound": "langkah"}],
    "voice_locks": [{"character_id": "jebri_kilat", "voice_id": "jebri_kilat_vo_fixed", "locked": true}]
  },
  "prompts": {
    "svg_generation_prompt": "...", "visual_render_prompt": "...", "visual_prompt": "...",
    "audio_generation_prompt": "...", "audio_motion_note": "..."
  },
  "fx": ""
}
```

### 7.3 Aturan validasi & normalisasi

1. **Scene & durasi**: `duration_sec` di-clamp 5–8 dtk; max 20 scene; total 5–120 dtk (di atas 120 hanya peringatan; full render menolak >120); target ideal 35–45 dtk tidak memblokir.
2. **Status**: hanya `draft` atau `locked` (legacy `ready/approved/final` → `locked`).
3. **Karakter**: harus id valid dari 15 tokoh; minimal 1 karakter per scene; `locked_identity=true`, `locked_voice=true`, `voice_profile` selalu diambil dari Master Bible.
4. **Ekspresi**: kanonik 9 nilai; istilah lama dipetakan (`ceria→happy_joyful`, `waspada→alert_watchful`, `kaget/bingung→surprised`, `curiga/kesal→annoyed_teasing`, `fokus→focused_rushed`, `senyum/lega→smile`, `pasrah/sedih→sad`, `marah→angry`, `penasaran→curious`). `facial_cues` diisi default dari `expression_cues` bila kosong.
5. **Gerak**: `motion_path` minimal 2 waypoint; `t` 0..1; endpoint waypoint = keyframes start/end; default otomatis dari posture/aksi bila kosong. `blink_and_breathe` diekspansi menjadi `blink` + `breathe`.
6. **Lokasi**: `create_new` default SVG path `nonu/kriukarta/svg/dynamic/{location_id}.svg`; file harus di bawah `nonu/` dan berekstensi `.svg` (path traversal ditolak/di-fallback).
7. **Audio**: cache key dihitung dari `sha256(mode|prompt_hint)`; SFX dipetakan lewat kamus; `voice_locks` dibangkitkan dari karakter scene.
8. **Import JSON**: `scene` tunggal → merge by `scene_id`/`scene_number` (replace if exists, append if not; tanpa id → nomor terakhir+1); `scenes: []` → episode kosong valid; kanonik `scenes[]` → replace seluruh daftar.
9. **Kontinuitas**: `from_prev_scene` diisi otomatis dari scene sebelumnya; `to_next_scene` diisi otomatis dari purpose scene berikutnya; `carry_over_state` diisi dari end keyframe/ekspresi/zone karakter.
10. **Idempoten**: `normalize(template())` identik byte-per-byte; validasi ulang template menghasilkan 0 warning.

---

## 8. Arsitektur Rendering & Pipeline

```
[Editor / JSON / AI Qwen]
        │
        ▼
KriukartaEpisodeEngine (normalize, validasi, master_bible, plan)
        │
        ├── Preview Scene ──► startRenderPreview() ─┐
        └── Episode Utuh  ──► startRender()        │
                                                   ▼
                                     VideoProject placeholder + plan cache
                                                   │
                                     Queue: RunKriukartaConceptJob (Redis)
                                                   │
                         KriukartaConcept::materialize()
                         ├─ KriukartaLocationDesigner  (SVG+PNG lokasi create_new / reuse existing)
                         ├─ KriukartaChoreography      (detail aksi & SFX)
                         ├─ KriukartaStudio            (layout/posisi/layer, composite ilustrasi per scene)
                         ├─ KriukartaAudioDesigner     (backsound/ambience/SFX/music_mode)
                         └─ NonuProjectManager         (Project + ProjectScene + options)
                                                   │
                                     Queue: RunNonuProjectJob
                                                   │
                         NonuPipeline (CPU lokal, HeavySlot 1 job)
                         ├─ tools/v61/nonu.py (storyboard, validasi, skrip)
                         ├─ Voice: ElevenLabs / fallback TTS lokal
                         ├─ Render:
                         │   1) RemotionRenderer (React → MP4) — PRIMARY
                         │   2) HyperFramesRenderer (GSAP HTML → MP4) — FALLBACK
                         ├─ tools/v61/mix.py (mix audio, ducking, loudness -16 LUFS)
                         ├─ tools/v61/validate.py / QA gate
                         └─ Output: video.mp4, poster.png, SRT/ASS, ZIP, laporan QA
```

### 8.1 Ketentuan render

- **Remotion dulu**: selalu coba Remotion; jika gagal/tidak tersedia → fallback HyperFrames; kegagalan keduanya → project `failed` dengan pesan jelas.
- **Preview scene**: 1 scene = 1 shot; pipeline mengizinkan 1 shot pada mode artwork; durasi 5–8 dtk; subtitle/opsional.
- **Episode utuh**: semua scene `locked`; urutan scene berdasarkan `scene_id`; total durasi 5–120 dtk; durasi episode dihitung dari plan scene; caption/title mode mengikuti pilihan UI.
- **Output file** dilayani lewat route terautentikasi `/nonu/projects/{id}/exports/{mp4|poster|srt|zip|...}`; bukan file publik terbuka.

---

## 9. Arsitektur Teknis & Data

### 9.1 Stack

- **Backend**: PHP 8.4, Laravel 13, PostgreSQL 16, Redis (queue/cache), Laravel Queue worker via Supervisor (`ai-video-studio-hd30`), Sanctum, Inertia v3 + React 19 + Vite + Tailwind 4.
- **Engine**: Python 3.12 (`backend/tools/v61`, `backend/tools/canvas`), FFmpeg 6.x, Remotion 4 + Chrome Headless Shell (Node 22), HyperFrames GSAP fallback.
- **AI lokal opsional**: Ollama + Qwen3 for ConceptDirector; ElevenLabs untuk TTS (kredensial di `.env`, tidak di-commit), fallback TTS lokal.
- **Storage**: disk privat `storage/app/private/nonu`; aset master Kriukarta disimpan di repo `assets/kriukarta/` (15 PNG tokoh, JSON data, panduan) dan di-sync ke storage oleh installer.

### 9.2 Modul layanan inti

| Modul | Tanggung jawab |
|---|---|
| `KriukartaBible` | Master Bible: 15 tokoh + voice terkunci, ekspresi & cues, lokasi dasar, aturan teks, locks, dynamic generation. |
| `KriukartaEpisodeEngine` | Normalisasi JSON, merge aturan, plan, `fromPlan`, `startRender`, `startRenderPreview`, `payload`, `template`. |
| `KriukartaLocationDesigner` | Generator SVG+PNG lokasi dinamis (`create_new`) dan reuse (`existing`). |
| `KriukartaAudioDesigner` | Normalisasi backsound/ambience/SFX, cache hash, resolusi music mode & pemetaan SFX. |
| `KriukartaChoreography` | Deteksi aksi/emosi dari teks → detail koreografi & SFX (telepon, HP bergetar, makan, bayar, gestur). |
| `KriukartaConcept` | Materialisasi project dari plan: lokasi, komposisi ilustrasi, voice setup, opsi audio, queue pipeline. |
| `ConceptDirector` | Generator Qwen/Ollama + fallback deterministik. |
| `RemotionRenderer` | Render React Remotion (motion path, bounce, parallax, split-screen, aksi non-teks). |
| `HyperFramesRenderer` | Fallback render GSAP HTML. |
| `NonuPipeline` | Orkestrasi stage (storyboard, voice, render, mix, QA), HeavySlot, artefak, QA gate. |

### 9.3 Skema database (usulan rebuild)

| Tabel | Kolom inti |
|---|---|
| `users` | id, name, email, password, role, timestamps |
| `sagas` (opsional bila ingin relasi eksplisit; MVP bisa derive dari `episodes.payload->episode->saga`) | id, slug, name, description, timestamps |
| `kriukarta_episodes` | id (uuid), user_id, episode_key, title, payload (jsonb), status (`draft/generating/ready/processing/completed/failed`), error, rendered_project_id, timestamps; unique(user_id, episode_key) |
| `characters` | id, user_id, name, style_type, asset_path, aliases (jsonb), appearance (jsonb: kriukarta code/role/voice_profile), prompt_dna, timestamps |
| `video_projects` | id, user_id, title, narrative_raw, visual_style, status, stage, progress, message, options (jsonb), settings (jsonb), idempotency_key, output paths, timestamps |
| `project_scenes` | id, project_id, scene_order, narration_text, duration_sec, parsed_scene_prompt, illustration_image_path, asset fields, timestamps |
| `studio_tasks` | id, user_id, kind, status, path, input/result jsonb, timestamps |
| `jobs` / `failed_jobs` / `cache` | standar Laravel/Redis |

Catatan: sumber kebenaran konten episode adalah `kriukarta_episodes.payload` (JSONB) agar kontrak JSON dan persistensi identik; kolom ringkas (`title`, `episode_key`, `status`) diindeks untuk daftar/tree. Bila diperlukan kolom `saga_slug`/`episode_number` dapat ditambahkan sebagai generated/index untuk query lintas episode.

### 9.4 Endpoint API (usulan)

| Method | Path | Fungsi |
|---|---|---|
| GET | `/nonu/kriukarta/episodes/template` | Template kanonik 6 scene / 40 dtk |
| POST | `/nonu/kriukarta/episodes/validate` | Normalisasi + warning (mendukung merge `scene` tunggal terhadap episode existing) |
| GET | `/nonu/kriukarta/episodes` | Daftar episode (tree Saga → Episode → Scene) |
| POST | `/nonu/kriukarta/episodes` | Simpan/buat episode (store/upsert; merge `scene` tunggal) |
| GET | `/nonu/kriukarta/episodes/{episode}` | Detail episode + payload |
| PATCH | `/nonu/kriukarta/episodes/{episode}` | Update episode (merge `scene` tunggal / replace `scenes[]`) |
| DELETE | `/nonu/kriukarta/episodes/{episode}` | Hapus episode |
| POST | `/nonu/kriukarta/episodes/{episode}/preview-scene` | Render preview 1 scene (`scene_index`, caption, title_mode, idempotency_key) |
| POST | `/nonu/kriukarta/episodes/{episode}/render` | Render episode utuh (semua scene locked) |
| POST | `/nonu/kriukarta/episodes/generate` | Generate JSON via Qwen (async) |
| GET | `/nonu/projects/{project}` | Status & hasil project |
| GET | `/nonu/projects/{project}/exports/{kind}` | Unduh MP4/poster/SRT/ZIP |
| GET/PATCH | `/nonu/bootstrap`, `/nonu/eleven`, `/nonu/tasks` | Konfigurasi & pustaka |

Semua endpoint wajib autentikasi & kepemilikan (`user_id`), validasi ukuran payload (`json` maks 200 KB), rate limit.

---

## 10. Non-Functional Requirements

| ID | Kategori | Ketentuan |
|---|---|---|
| NFR-01 | Platform | CPU-only secara default (tanpa wajib GPU); GPU/Kaggle/Colab opsional & tidak aktif default. |
| NFR-02 | Performa | Preview 1 scene ≤ 75 dtk; episode 40–55 dtk ≤ 4 menit; 1 pekerjaan berat (HeavySlot) dalam satu waktu; polling UI 2–3 dtk. |
| NFR-03 | Keandalan | Auto-save tidak boleh menimpa episode salah (target ID dikunci saat request dibuat); antrean request serial; idempotency key pada render; retry aman. |
| NFR-04 | Keamanan | `.env` & secret tidak pernah masuk git; path SVG/asset dibatasi di `nonu/` tanpa `..`; output privat via route auth; CSRF aktif; upload dibatasi tipe/ukuran. |
| NFR-05 | Privasi | Aset & output tersimpan lokal; integrasi eksternal hanya ElevenLabs (opsional) & GitHub untuk source. |
| NFR-06 | Observability | Log per stage/timing, pesan error yang bisa ditindaklanjuti di UI, `qa_status.json` & laporan audio per project. |
| NFR-07 | Kompatibilitas | Node 22 untuk Remotion; Python 3.12 tools; PHP 8.4; browser Chrome/Edge/Safari modern; data JSON lama tetap bisa dinormalkan. |
| NFR-08 | Pemeliharaan | Tes PHP (Feature/Unit), Python unittest, TypeScript `tsc --noEmit`, `npm run build`; Pint untuk format PHP; semua lulus sebelum commit/push. |
| NFR-09 | Backup | Source & dokumen di GitHub (dengan `.gitignore`), aset master Kriukarta di repo, dump DB & `.env` lokal saat pembersihan. |

---

## 11. Rencana Pembersihan Data & Rebuild (Clean Slate)

> **Prinsip:** JANGAN menghapus data sebelum source + dokumen + aset master ter-commit & ter-push ke GitHub dan diverifikasi. Tahap 1–2 baru dijalankan setelah konfirmasi pengguna.

### Tahap 0 — Simpan ke Git (dilakukan sekarang)
- Buat `PRD.md`, `README.md`, `.gitignore` root (kecualikan `.env*`, `vendor/`, `node_modules/`, `storage/`, `public/build`, cache, log, file media besar non-esensial).
- Salin aset master Kriukarta (15 PNG tokoh, `Data/Kriukarta.json`, `Panduan-Penulisan.md`) ke `assets/kriukarta/` agar repo cukup untuk rebuild.
- `git init`, commit awal, remote `origin https://github.com/brehehe/ai-video-studio.git`, push branch `main`, tag `pre-rebuild-2026-12-29`.
- Verifikasi GitHub (commit & file kunci ada; `.env`/secret tidak ada di repo).

### Tahap 1 — Backup lokal sebelum hapus (setelah konfirmasi)
- Backup `.env` & secret lain di luar repo (mis. `/root/backup-nonu-…`), dump PostgreSQL (`pg_dump`) ke file lokal.
- Catat kredensial/voice ID ElevenLabs, daftar 15 tokoh, path aset master.

### Tahap 2 — Hapus semua data (setelah perintah pengguna)
- **Database**: truncate/drop semua tabel domain aplikasi (users, characters, kriukarta_episodes, video_projects, project_scenes, studio_tasks, jobs, failed_jobs, cache, sessions, dll) atau `migrate:fresh` sesuai keputusan rebuild; reset sequence.
- **Storage**: hapus `backend/storage/app/private/nonu/*` (proyek, ilustrasi, preview, cache, bg, dynamic svg/png, assets, sound-library), `backend/public/demo/*`, `backend/storage/logs/*`, `backend/storage/framework/cache/*`, `backend/remotion/public/*`, cache Redis `kriukarta:*`, file sementara.
- **Yang dipertahankan/dapat dipulihkan**: source code & docs di GitHub, aset master Kriukarta di repo, referensi di luar repo bila diinginkan.
- Hentikan worker sebelum truncate; jalankan `migrate` + seeder owner + install aset master dari `assets/kriukarta/`; restart worker.

### Tahap 3 — Rebuild & verifikasi
- Implementasi ulang modul sesuai PRD; migrasi bersih; seed owner; smoke test 1 scene preview & episode 3–6 scene; pastikan UI tree Saga → Episode → Scene, tab bar, auto-save, merge JSON, preview per scene, render utuh berjalan.
- Verifikasi keamanan: tidak ada `.env`/secret ter-commit; storage privat; route auth.

### Rollback
- Source: checkout commit/tag `pre-rebuild-2026-12-29`.
- Data: restore dump PostgreSQL + folder private backup + `.env` lokal.

---

## 12. Acceptance Criteria (Definition of Done)

- [ ] Repo GitHub berisi source, docs, `PRD.md`, `README.md`, `.gitignore`, aset master; tidak ada `.env`/secret/`node_modules`/`vendor`.
- [ ] `/nonu` menampilkan tree **Saga → Episode → Scene** dengan info masing-masing; pembuatan episode baru, edit saga, hapus episode bekerja.
- [ ] Tab bar selalu terlihat: `Scene 1 | Scene 2 | … | Tambah Scene | Render Semua Scene`; tab memilih scene & membuka Form; scene aktif bisa disimpan/preview/dikunci.
- [ ] Menempel JSON scene 1 lalu scene 2 (format `episode_meta` + `scene`) menghasilkan 2 scene dalam satu episode; scene 1 tidak hilang; revisi scene 2 tidak menyentuh scene 1.
- [ ] Tambah/hapus/reset/hapus semua scene tersimpan ke server dan tetap setelah refresh.
- [ ] Episode dengan >6 scene (mis. 8 scene / 54 dtk) bisa dirender utuh setelah semua locked.
- [ ] Preview scene berjalan pada scene `draft` tanpa menunggu scene lain dan tanpa mengubah link episode utuh.
- [ ] Output episode utuh memenuhi QA teknis & dapat diunduh (MP4/poster/SRT/ZIP).
- [ ] Dokumentasi setup lokal (composer/npm/python/remotion/worker/PostgreSQL/Redis) tersedia di README.
- [ ] Semua tes lulus: PHPUnit, Python unittest, `tsc --noEmit`, `npm run build`.

---

## 13. Milestone Rebuild (Usulan)

| Fase | Deliverable | Estimasi |
|---|---|---|
| M0 | PRD, `.gitignore`, commit & push ke GitHub, backup lokal | Selesai pada tahap commit ini |
| M1 | Clean slate: truncate DB, bersihkan storage/cache, seed owner, install aset master dari repo | 0,5 hari |
| M2 | Fondasi backend: migrasi, model, API Saga/Episode/Scene/JSON merge/auto-save/preview/render, test | 1–2 hari |
| M3 | UI `/nonu` baru: tree Saga→Episode→Scene, tab bar, Form Input lengkap, JSON editor, auto-save, panel produksi | 2–3 hari |
| M4 | Engine: Master Bible, location designer, audio designer, Remotion/HyperFrames, preview & full render, QA | 2–4 hari (sebagian sudah ada, dirapikan) |
| M5 | Integrasi Qwen/Ollama opsional, template, ekspor/impor, dokumentasi & hardening | 1–2 hari |
| M6 | Uji end-to-end, QA, rilis internal | 1 hari |

---

## 14. Pertanyaan Terbuka untuk Pengguna

1. Rebuild maksudnya **mempertahankan stack Laravel + engine yang ada lalu dibangun ulang bersih** (DB/storage kosong + kode dirapikan), atau **menulis ulang aplikasi dari nol** di repo yang sama? PRD ini mengasumsikan opsi pertama (clean data + rebuild modul/UX) dan tetap kompatibel dengan engine yang sudah teruji.
2. Setelah `.gitignore` dibuat: apakah data besar seperti PDF panduan 10 MB / referensi gambar / file demo video lama perlu masuk git atau cukup yang esensial (kode, docs, 15 PNG tokoh, data JSON, panduan MD)? Rencana saat ini: **aset inti Kriukarta + source + docs masuk; video demo & file media besar tidak**.
3. Apakah pembersihan database juga menghapus akun owner lalu dibuat ulang dari seeder (`owner@studio.local`), atau akun owner dipertahankan? Rencana: **dibuat ulang dari seeder**.
4. Apakah perlu dukungan multi-bahasa untuk UI/dokumentasi (Indonesia default, Inggris opsional)?
5. Prioritas setelah clean slate: fokus dulu ke **Kriukarta (15 tokoh, 3 lokasi + dinamis)** atau langsung ke platform NONU Studio multi-serial?

---

## 15. Lampiran — Inventaris Aset & Data yang Harus Dipertahankan

- **15 tokoh KRIUKARTA** (PNG transparan): disalin ke `assets/kriukarta/Tokoh/` (Jebri Kilat, Nala Nalar, Bu Taktik, Cak Murdi, Kasbon, Pak Rapatno, Mikra Warta, Mas Antarjo, Mbah Sepoi, Dik Sidik, Gesa Detik, Pak Rawito, Pipit Poin, Bang Gongso, Rana Klik).
- **Data karakter**: `assets/kriukarta/Data/Kriukarta.json`.
- **Panduan penulisan**: `assets/kriukarta/Panduan-Penulisan.md`.
- **Latar SVG dasar**: `backend/resources/kriukarta/backgrounds/{gang,warung,halaman}.svg`.
- **Pustaka audio engine**: `backend/tools/v61/*.wav` (komedi, misteri, dapur, motor, bel, dll).
- **Konfigurasi voice mapping** 15 kode KR01–KR15: `backend/config/kriukarta.php` (tanpa API key; key di `.env` lokal).
- **Dokumen lama**: `docs/` (v2, v61, v62, v63), `nonu-v2-progress.md`, `studio62-progress.md`, `.opencode/commands/`.
- **Legacy V6.2**: folder `studio62/` (source, tanpa file media besar).
- Di luar repo: `/var/www/html/Kriukarta/` (master asli), `/var/www/html/ai-video-studio/backend/.env` (secret lokal), `gemini_generated_video_a5310476.mp4` (referensi pengguna).
