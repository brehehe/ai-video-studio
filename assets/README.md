# Aset KRIUKARTA

Repo aplikasi ini **tidak menduplikasi** aset 317 MB. Aset master asli tetap dipertahankan di server:

- `/var/www/html/KRIUKARTA/` — paket aset versi 1.0 (6.979 file; manifest SHA-256 `1447e4ad…`, rig SHA-256 `8527e603…`). Dipakai aplikasi melalui `KRIUKARTA_ASSET_ROOT`.
- `/var/www/html/KRIUKARTA 2/` — salinan identik (hash manifest & rig sama), tidak dimodifikasi.
- `/var/www/html/auto/` — prototipe referensi Node (dipertahankan).
- `/var/www/html/MASTER_PROMPT_KRIUKARTA_OPENCODE_DEEPSEEK_ELEVENLABS.md` & `MULAI.md` — spesifikasi asli.

Jika memindahkan aplikasi ke host lain, salin folder `KRIUKARTA` ke path yang dikonfigurasi `KRIUKARTA_ASSET_ROOT`, lalu jalankan:

```bash
php artisan kriukarta:assets --check
php artisan kriukarta:assets --import
```
