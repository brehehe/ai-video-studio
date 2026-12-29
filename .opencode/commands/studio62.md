---
description: Audit & lanjutkan implementasi Studio V6.2 (sutradara animasi pendek) di proyek ini
---
Baca `studio62/MASTER_PROMPT_V6_2_OPENCODE_DEEPSEEK.md` dan `studio62-progress.md`.
Ikuti instruksi bagian 1–9 master prompt: audit kondisi repo, jangan ubah data proyek lama, jangan deploy/reset DB,
jangan tambah dependensi berbayar. Fokus pada video pendek 15–30 detik, CPU-only, 9:16, 30 fps asli (atau 24 fps asli),
judul hook 0–2,2 dtk, subtitle per frasa + highlight, audio loudnorm dua tahap −16 LUFS ±2 dan ≤ −1 dBTP, QA otomatis.
Jalankan ulang uji Python (`/opt/studio-v6/voice-env/bin/python -m unittest discover -s backend/tools/v61/tests`),
PHP (`cd backend && php artisan test --filter="AnimationV61Test|AnimationV62Test"`), dan `npm run build` di backend.
Perbarui `studio62-progress.md` sesudah tiap tahap. Laporkan 5 butir dengan pemisahan status.
