# Spesifikasi Payload & API — NONU Studio v2.0 ↔ Kaggle GPU

Dokumen ini melengkapi `docs/v2/README.md`. Semua endpoint memakai autentikasi pengguna (session web atau
Sanctum `Authorization: Bearer <token>` untuk `/api/v1`).

## 1. Payload pembuatan proyek (`POST /nonu/projects` atau `POST /api/v1/nonu/projects`)

Mendukung `application/json` maupun `multipart/form-data`.

```json
{
  "title": "Bakso Sore di Kampung",
  "visual_style": "human_realistic",
  "narrative_raw": "Sore hari di kampung. Sari memesan bakso.",
  "narrator_voice": "M2",
  "bgm": true,
  "title_mode": "hook",
  "intro_text": "Selamat datang.",
  "outro_text": "Terima kasih sudah menonton.",
  "characters": [
    {"id": "UUID-karakter-library"},
    {"name": "Penjual Bakso Keliling", "age": 58, "gender": "laki-laki",
     "description": "kumis, celemek biru, ramah", "voice_profile_id": "M1", "save": false}
  ],
  "scenes": [
    {"narration_text": "Sari: \"Pak, satu bakso hangat ya.\"", "duration_sec": 5.0,
     "action_emotion": "memesan dengan ramah"},
    {"narration_text": "Penjual Bakso Keliling: \"Siap, sebentar ya.\"", "duration_sec": 4.5,
     "action_emotion": "tersenyum ramah"}
  ],
  "paste_text": "(alternatif: naskah terstruktur Judul/Gaya Visual/Narasi/Karakter/Voice Over)",
  "voice_over": {"narrator": "M2", "sari": "F2"}
}
```

- Multipart: kirim field array sebagai string JSON (`characters`, `scenes`, `voice_over`); unggah ilustrasi dengan
  `scene_images[0]`, `scene_images[1]`, … (satu file per scene), atau `illustrations[]` (dipetakan berurutan; satu
  gambar dipakai sebagai referensi latar semua scene). Format JPG/PNG/WEBP, maks 8 MB per berkas.
- Respons `201` (atau `200` bila idempotency key sama): `{ "data": { ...project payload... } }`.
- `Idempotency-Key` header atau field `idempotency_key` mencegah duplikasi proyek.

## 2. Payload keluaran engine (`nonu_input.json` → `plan.json`)

`NonuPipeline` menulis `nonu_input.json` ke work dir lalu memanggil
`run.py nonu-build <work>` → `plan.json`, `nonu_analysis.json`, lalu `voice`, `final --height=1280`, `mix --height=1280`.

```json
{
  "project": {"id": "uuid", "title": "...", "visual_style": "3d_cartoon", "narrative_raw": "...",
              "options": {"narrator_voice": "M2", "bgm": true, "title_mode": "hook", "fps": 30}},
  "characters": [{"id": "nc_0123456789", "character_id": "uuid", "label": "Sari", "name": "Sari",
                  "rig": "dewasa", "shirt": "4A6B8A", "pants": "2E3440", "hair": "kuncir",
                  "hair_color": "2A201D", "face": "", "apron": "", "skin": "E3B088",
                  "style_type": "human_realistic", "voice": "F2", "pitch": 1.02, "speed": 1.02,
                  "custom": true, "aliases": ["sari", "@sari"], "prompt_dna": "..."}],
  "scenes": [{"scene_order": 1, "narration_text": "...", "duration_sec": 5.0,
              "action_emotion": "memesan dengan ramah", "character_ids": ["nc_0123456789"],
              "illustration_path": "/abs/storage/app/private/nonu/{project}/illustrations/scene_01_xxx.png"}]
}
```

`plan.json` mengikuti kontrak V6.2 (`schema: "nonu_v2"`, `title_mode`, `captions`, `audio_required`, frame setengah
terbuka) ditambah `palette` + `blocking` per shot, dan `nonu.analyses` berisi hasil analisis ilustrasi.

## 3. Payload Laravel → Kaggle GPU (`kaggle_payload.json`)

Dibuat untuk setiap proyek di `work/kaggle_payload.json`. Tidak dikirim bila `KAGGLE_ENABLED=false` (default).
Bila toggle `true` dan kredensial/notebook di `.env` tersedia, payload ini adalah kontrak yang dikirim ke notebook:

```json
{
  "version": "nonu-v2.0",
  "project_id": "uuid",
  "visual_style": "human_realistic",
  "fps": 30, "width": 720, "height": 1280,
  "renderer": "vg61-blender-cpu-or-gpu",
  "storyboard": [
    {"scene_order": 1, "narration_text": "...", "duration_sec": 5.0,
     "action_emotion": "...", "character_ids": ["nc_0123456789"],
     "illustration_path": "/abs/.../scene_01_xxx.png"}
  ],
  "characters": ["(spesifikasi cast yang sama dengan nonu_input.json)"],
  "options": {"narrator_voice": "M2", "bgm": true, "title_mode": "hook", "fps": 30},
  "illustrations": ["scene_01_xxx.png"],
  "dataset_assets": "/kaggle/input/nonu-assets/tools/v61",
  "notebook": "nonu-render-v2",
  "notes": "Kontrak kirim. Jalur lokal CPU adalah default saat KAGGLE_ENABLED=false."
}
```

Rekomendasi integrasi notebook (Fase 2):

1. Notebook membaca `kaggle_payload.json` + folder `illustrations/` dari dataset/zip input; aset engine dibaca dari
   `/kaggle/input/nonu-assets/tools/v61` (read-only).
2. Jalankan `python run.py nonu-build /kaggle/working/work` (atau terima `plan.json` yang sudah jadi) lalu
   `voice`, `final --height=1280`, `mix --height=1280`.
3. Kembalikan `video.mp4`, `poster.png`, `teks.srt`, laporan JSON, dan stem audio dalam satu ZIP; pipeline lokal
   mengganti status `rendering_kaggle` → `completed` setelah verifikasi.
4. Hingga integrasi notebook diaktifkan, pipeline berjalan lokal (`status=processing`) dan tetap menulis
   `kaggle_payload.json` sebagai spesifikasi yang dapat diuji.

## 4. Payload status proyek (`GET /nonu/projects/{id}`)

```json
{
  "data": {
    "id": "uuid", "title": "...", "visual_style": "human_realistic",
    "status": "processing|completed|failed|draft",
    "stage": "storyboard|voicing|rendering|mixing|packaging|completed",
    "progress": 72, "message": "Merender frame 321/441",
    "video_url": "/nonu/projects/{id}/exports/mp4",
    "poster_url": "/nonu/projects/{id}/exports/poster",
    "scenes": [{"id": "uuid", "scene_order": 1, "narration_text": "...",
                "illustration_url": "/nonu/projects/{id}/scenes/{scene}/illustration",
                "parsed_scene_prompt": {"analysis": {"palette": {}, "light": "sore", "mood": "sore hangat",
                    "horizon_ratio": 0.672, "subject_side": "center", "camera_hint": "lebar",
                    "dominant_colors": ["..."]},
                  "set": "gang", "light": "sore", "camera": "lebar", "speech": [], "fallback_latar": false},
                "duration_sec": 5.0, "characters": [{"id": "uuid", "name": "Sari", "action_emotion": "..."}]}],
    "characters": [{"id": "uuid", "engine_id": "nc_...", "name": "Sari", "voice": "F2",
                    "is_saved": true, "owned": false, "asset_url": "/nonu/characters/{id}/asset"}],
    "exports": [{"kind": "mp4", "label": "Video MP4", "url": "/nonu/projects/{id}/exports/mp4"}],
    "verified": {"frames": 441, "fps": 30, "loudness": {"integrated_lufs": -16.0, "true_peak_dbtp": -4.0}}
  }
}
```
