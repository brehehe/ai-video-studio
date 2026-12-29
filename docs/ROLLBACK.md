# Rollback & Pemulihan

## Kode aplikasi

1. Hentikan worker:
   ```bash
   sudo supervisorctl stop kriukarta-heavy kriukarta-control
   ```
2. Kembalikan commit/tag yang diinginkan pada repo `/var/www/html/ai-video-studio`:
   ```bash
   git checkout <commit-atau-tag>
   ```
3. Build ulang aset dan bersihkan cache:
   ```bash
   cd backend
   composer install --no-interaction
   npm ci && npm run build
   php artisan optimize:clear
   ```
4. Jalankan worker kembali dan verifikasi:
   ```bash
   sudo supervisorctl start kriukarta-heavy kriukarta-control
   php artisan kriukarta:doctor
   ```

Arsip baseline pra-rebuild sebelumnya tersimpan di repo GitHub `brehehe/ai-video-studio` pada tag `pre-rebuild-2026-12-29` dan dump PostgreSQL `/var/backups/nonu-pre-rebuild-2026-12-29/studio_v61.dump` (data lama versi NONU Studio lawas, bukan data Kriukarta Auto Studio baru).

## Database Kriukarta Auto Studio

- Database produksi: `kriukarta_studio`; database tes: `kriukarta_test`.
- Backup rutin:
  ```bash
  sudo -u postgres pg_dump -Fc kriukarta_studio > /var/backups/kriukarta-$(date +%F).dump
  ```
- Restore ke database kosong:
  ```bash
  sudo -u postgres createdb -O studio kriukarta_studio_restore
  sudo -u postgres pg_restore -d kriukarta_studio_restore --no-owner /var/backups/kriukarta-YYYY-MM-DD.dump
  ```
- Jangan menjalankan `migrate:fresh` pada database produksi yang berisi proyek pengguna.

## Artefak & cache

- Artefak privat: `backend/storage/app/private/kriukarta/teams/{team}/projects/{project}/revisions/{revision}/artifacts`.
- Cache TTS: `backend/storage/app/private/kriukarta/cache/tts/{team}/{hash}.wav|.json`.
- Menghapus cache TTS hanya menyebabkan sintesis ulang bila diperlukan; tidak menghapus aset master `/var/www/html/KRIUKARTA`.

## Kunci & vault

- `KRIUKARTA_VAULT_KEY` wajib dipulihkan dari cadangan rahasia terpisah agar `kk_keys.ciphertext` dapat didekripsi.
- Jika vault key hilang, key ElevenLabs harus ditambahkan ulang (data audit/ledger tetap ada).
- Untuk mencabut akses segera: nonaktifkan key di panel **Kunci ElevenLabs** (dan di dashboard ElevenLabs bila perlu).

## Antrean macet

```bash
cd /var/www/html/ai-video-studio/backend
php artisan queue:restart
sudo supervisorctl restart kriukarta-heavy kriukarta-control
php artisan kriukarta:reconcile --dry-run
```
Jangan mengulang POST TTS berbayar yang berstatus `sent`/`ambiguous` tanpa bukti rekonsiliasi.
