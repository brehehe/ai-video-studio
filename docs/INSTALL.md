# Instalasi — Kriukarta Auto Studio

## Prasyarat host (terverifikasi di server ini)

| Komponen | Versi teruji |
|---|---|
| PHP | 8.4.29 (ekstensi `pdo_pgsql`, `pgsql`, `redis`, `intl`, `gd`, `zip`, `mbstring`, `sodium`) |
| Composer | 2.9.7 |
| PostgreSQL | 16 |
| Redis | phpiredis via phpredis |
| Node.js | v22.24.0 (`/opt/node22/bin/node`) + npm 10.9.9 |
| @napi-rs/canvas | 0.1.100 |
| FFmpeg / ffprobe | 6.1.1 (libx264, AAC, filter `ass`/`subtitles`) |
| Ollama | 0.40.26 dengan model `qwen3:4b` |
| Python | 3.12 + Piper TTS Indonesia (`omar.onnx`, `nina.onnx`, `/usr/local/bin/piper`) |
| Font | DejaVu Sans |

## Langkah instalasi

```bash
# 1. Backend Laravel
cd /var/www/html/ai-video-studio/backend
composer install
cp .env.example .env
php artisan key:generate
# isi DB_*, REDIS_*, KRIUKARTA_VAULT_KEY (base64 32 byte acak), password owner
php artisan storage:link 2>/dev/null || true

# 2. Database
sudo -u postgres psql -c "CREATE DATABASE kriukarta_studio OWNER studio"
sudo -u postgres psql -c "CREATE DATABASE kriukarta_test OWNER studio"

# 3. Frontend + renderer worker
export PATH=/opt/node22/bin:$PATH
npm install
npm run build
cd worker && npm install --ignore-scripts --no-audit --no-fund && cd ..

# 4. Migrasi, owner, katalog
php artisan migrate --force
php artisan db:seed --force          # owner + tim + impor katalog (6.979 file)
php artisan kriukarta:assets --check
php artisan kriukarta:doctor

# 5. Worker Supervisor
sudo cp deploy/supervisor/kriukarta-heavy.conf deploy/supervisor/kriukarta-control.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update

# 6. Scheduler
echo '* * * * * www-data cd /var/www/html/ai-video-studio/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1' | sudo tee /etc/cron.d/kriukarta
```

## Konfigurasi Nginx

Root dokumen mengarah ke `backend/public` (sudah terpasang di host ini):

```nginx
server {
    listen 8000;
    root /var/www/html/ai-video-studio/backend/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
}
```

## Izin direktori

- `storage/` dan `bootstrap/cache/` harus dapat ditulis PHP-FPM (`www-data`) dan worker.
- `.env` jangan di-commit; pastikan terbaca PHP-FPM (`640`, grup `www-data`).
- Direktori privat artefak: `storage/app/private/kriukarta` (di luar document root).

## Variabel lingkungan inti

Lihat `backend/.env.example` (44 variabel KRIUKARTA_*). Ringkasan wajib:

- `KRIUKARTA_ASSET_ROOT=/var/www/html/KRIUKARTA`
- `KRIUKARTA_VAULT_KEY=$(openssl rand -base64 32)` — jangan pernah diubah setelah key tersimpan, atau ciphertext tidak terbaca (gunakan prosedur rotasi).
- `KRIUKARTA_TTS_LIVE=false` selama instalasi.
- `KRIUKARTA_LOCAL_TTS_FALLBACK=true` untuk mode uji tanpa kredit.
- `KRIUKARTA_OLLAMA_NUM_THREAD=8`, `NUM_CTX=4096`, `NUM_PREDICT=900`, `TIMEOUT=300` untuk host 8 vCPU tanpa GPU.

## Uji cepat pasca-instalasi

```bash
php artisan kriukarta:doctor
php artisan kriukarta:test --fixture
php artisan test
```
