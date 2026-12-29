# Legacy snapshots (pra-rebuild)

Folder ini menyimpan **source code, prompt, dokumen, dan contoh data** dari iterasi lama yang sebelumnya berada di `/var/www/html/` di luar repo `ai-video-studio`. Tujuannya agar seluruh pengetahuan proyek ikut tersimpan di Git sebelum rebuild.

| Folder | Asal | Isi |
|---|---|---|
| `studio-v7-cpu/` | `/var/www/html/Studio-V7-CPU` | Engine + bridge Laravel V7 CPU-only, contoh JSON, panduan, tes, PDF panduan. |
| `studio-v8/` | `/var/www/html/Studio-V8` | Prompt & panduan V8 (Blender + Voice Agent), skrip Blender, contoh JSON/CSV/SRT, storyboard PDF. |
| `ibu-menanam-sayur-react/` | `/var/www/html/Ibu-Menanam-Sayur-React` | Prototipe React player + renderer Node; source, font, ilustrasi contoh. |

## Yang sengaja tidak disalin ke Git

File media hasil render / audio besar yang bukan source (juga tidak diperlukan untuk rebuild):

- `Ibu-Menanam-Sayur-React/public/Ibu-Menanam-Sayur.mp4` (±12 MB) dan `assets/mix.wav` (±2,8 MB)
- Video-video demo di `/var/www/html/*.mp4` (mis. `Ayah-Menanam-Uang.mp4`, `Beli Bakso 5 Ribu...mp4`, `Warung-Sebelah-Laris*.mp4`, `tarik-ep01-v3-final.mp4`, `gemini_generated_video_a5310476.mp4`, dll.)
- File runtime `backend/storage/`, `node_modules`, `vendor`, build output, cache, log, `.env*` (kecuali `.env.example` yang sudah disanitasi)

Semua file asli tetap ada di server sampai tahap pembersihan data dilakukan setelah konfirmasi pengguna.
