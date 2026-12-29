# Backend — Kriukarta Auto Studio

Laravel 13 + Inertia React TypeScript + PostgreSQL + Redis + Ollama + FFmpeg.

Lihat dokumentasi lengkap di [`../README.md`](../README.md), [`../docs/INSTALL.md`](../docs/INSTALL.md), dan [`../docs/TEST_REPORT.md`](../docs/TEST_REPORT.md).

```bash
composer install
cp .env.example .env && php artisan key:generate
npm install && npm run build
(cd worker && npm install --ignore-scripts)
php artisan migrate --force && php artisan db:seed --force
php artisan kriukarta:doctor
php artisan kriukarta:test --fixture
php artisan test
```
