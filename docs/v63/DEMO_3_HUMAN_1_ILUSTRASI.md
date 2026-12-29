# Demo Awal V6.3 — 3 Karakter Manusia Semi-Realistis + 1 Ilustrasi (Global Reference)

Status: **dibuat memakai aplikasi NONU Studio v2.0 yang sudah ada — tanpa perubahan kode**
(sesuai instruksi tahap ini: fokus PRD/rancangan; demo hanya untuk melihat kemampuan dasar yang tersedia).

## Permintaan
> “coba generakan untuk hasil 3 Karakter manusia semi-realistis. dan nantinya juga untuk visual ilustrasi nya hanya 1 scene saja”

## Konfigurasi demo
| Item | Nilai |
|---|---|
| Judul | **Beli Bakso Bawa Baskom Raksasa** |
| Gaya visual proyek | `human_realistic` (manusia semi-realistis prosedural) |
| Karakter (3) | **Sari** (28, perempuan, suara F1) · **Jaka** (32, laki-laki, suara M2) · **Penjual Bakso** (56, laki-laki, suara M1) — semuanya dari Character Library global |
| Narator | F2 (suara ke-4, bus terpisah) |
| Ilustrasi | **1 gambar saja** (`v62-uji-a-kuahnya-mana-poster.png`, suasana gerobak bakso sore) dipakai sebagai **Global Reference** untuk seluruh 3 scene (palet, cahaya, horizon, sisi subjek) |
| Cerita | 3 scene: pembuka/pertanyaan Sari–Jaka (9 dtk) → reaksi kaget Sari “Itu baskom buat nyuci baju!” (5 dtk) → penjual bingung + jawaban polos Jaka (7,5 dtk). Total **21,5 dtk** |
| Pengaturan | 9:16, 720×1280, 30 fps, judul hook putih-kuning, subtitle per frasa + highlight, BGM komedi ringan (`soft`), SFX otomatis, narator + dialog |
| Proyek | `01a2baa4-beff-7326-aad3-bf3ad297275c` (status `completed`) |

## Hasil teknis (nyata)
- **645 frame** terdekode, 30 fps, 720×1280, 21,5 dtk, 0 frame identik berurutan tambahan.
- `qa_status`: **LOLOS_TEKNIS**; LUFS −16,1; true peak −4,6 dBTP; audio AAC 48 kHz stereo, tanpa hening < −45 dB ≥1,2 dtk.
- `cek.py`: **LOLOS_TEKNIS** (LUFS −16,15; dBTP −4,57; 645 frame; 0 duplikat).
- 6 ucapan (1 narator + 5 dialog) memakai 4 sumber suara berbeda (Supertonic F2, F1, M2, M1); 13 caption per frasa.
- Analisis ilustrasi tunggal: suasana **sore hangat**, horizon 67%, subjek tengah, palet `sky FFB45F / ground F4E08E` diterapkan ke ketiga scene
  (palet hangat + latar perkampungan `gang`, cahaya `sore`).
- Kamera: scene 1 **lebar** (3 karakter), scene 2 **dua_tokoh** (Sari + Jaka, blocking mengikuti ilustrasi), scene 3 **gerak_mendekat** (3 karakter).
- BGM `music_stem.wav` (mode `soft`) hadir di mix (−38 dBFS RMS), SFX `langkah`/`sendok`, ambience; stem terpisah tersedia.
- Waktu produksi: 298,1 dtk (storyboard 0,7 dtk; voicing 21,2 dtk; rendering 260,7 dtk; mixing 14,2 dtk).

## Berkas & tautan
- Video publik: `http://103.93.162.108:8000/demo/nonu-v63/v63-3-human-semi-1-ilustrasi.mp4`
- Poster: `.../v63-3-human-semi-1-ilustrasi-poster.jpg` / `-poster.png`; SRT; bundle ZIP di folder yang sama.
- Berkas lokal: `backend/public/demo/nonu-v63/` (mp4, poster png/jpg, srt, bundle).
- Laporan QA/analisis: `docs/v63/qa/v63-3-human-semi-1-ilustrasi-*`.
- Halaman aplikasi: `http://103.93.162.108:8000/nonu` (proyek di atas tersimpan & dapat diputar di panel hasil).

## Catatan jujur / batasan demo (karena memakai aplikasi yang ada tanpa perubahan kode)
1. **Bukan V6.3 penuh.** Ini demo kemampuan NONU v2.0: 3 karakter manusia semi-realistis prosedural + 1 ilustrasi
   Global Reference. Belum ada Character Lock formal, referensi multi-sudut, editor storyboard, atau 2D/realistis penuh.
2. **Satu ilustrasi** dipakai sebagai referensi global (palet, suasana, horizon, blocking) — bukan ilustrasi per scene;
   ilustrasi tidak digambar ulang menjadi latar persis, hanya memengaruhi warna/cahaya/komposisi sesuai kemampuan v2.0.
3. **Properti baskom** ada di daftar properti scene 2 tetapi belum tampak jelas sedang dibawa/dipertunjukkan Jaka
   (interaksi properti kompleks seperti “membawa baskom besar” adalah target V6.3 FR-ANIM).
4. Pakaian mengikuti profil pustaka (Sari blus biru, Jaka kaos hijau, Penjual kemeja krem tanpa celemek di mode manusia);
   belum ada variasi outfit/aksesoris V6.3.
5. Resolusi 720×1280 (bukan Full HD 1080×1920); 1080p perlu benchmark CPU sebelum diaktifkan di V6.3.
6. Audio belum dinilai manusia: status **menunggu tinjauan dengar**; lip-sync memakai pendekatan amplitudo RMS.
7. Karakter manusia memakai rig prosedural semi-realistis (bukan model fotorealistis/diffusion GPU).
