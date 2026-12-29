# Checklist Produksi ElevenLabs

> **Peringatan biaya:** Sintesis ElevenLabs memakai kredit. Jangan mengubah `KRIUKARTA_TTS_LIVE=true` atau menekan audisi/sintesis pada akun nyata tanpa izin pemilik kredit. Selama pengujian, kredit tidak dipakai.

## A. Sebelum mengaktifkan live

- [ ] Login owner bekerja, `/studio/kriukarta` menampilkan dua kolom.
- [ ] `php artisan kriukarta:doctor` menunjukkan PostgreSQL, Redis, FFmpeg, Node, Qwen, katalog, storage, heartbeat worker **OK**.
- [ ] `php artisan kriukarta:assets --check` LOLOS (6.979 file, 25 warga, 5 satwa, 350 properti, 50 efek, 324 latar, 200 klip non-episode).
- [ ] `php artisan kriukarta:test --fixture` selesai dan lolos QC (tanpa kredit).
- [ ] Kebijakan biaya diketahui: tarif kredit per karakter (`model_rates.character_cost_multiplier` dari `/v1/models`), margin estimasi (`KRIUKARTA_COST_MARGIN=0.10`), batas atas laju (`KRIUKARTA_RATE_CEILING`), plafon per episode (`KRIUKARTA_EPISODE_CREDIT_CEILING` > 0).
- [ ] Rencana backup `.env` + dump DB + vault key tersimpan aman di luar repo.

## B. Menambah key (satu per satu)

1. Buka **Kunci ElevenLabs** → **Tambah Key**.
2. Isi label, token write-only, lingkungan, prioritas, tujuan, plafon lokal (wajib bila limit provider tidak terbaca), opsional Service Account ID + Provider Key ID (hanya bila izin baca tersedia).
3. Sistem menjalankan **GET baca-saja** ke `/v1/user`, `/v1/user/subscription`, `/v1/models`, dan opsional `/v1/service-accounts/{sid}/api-keys`. Tidak ada POST sintesis.
4. Periksa status key:
   - `active`: identitas workspace, model `eleven_multilingual_v2` + bahasa `id`, dan limit paket terbaca.
   - `pending_verification`: mis. `MODEL_NOT_AVAILABLE`, `PLAN_UNKNOWN`, `SNAPSHOT_STALE` — jangan dipakai otomatis sampai jelas.
   - `auth_failed` / `disabled`: 401 atau key dinonaktifkan; tidak dipilih untuk permintaan baru.
5. Ulangi untuk key kedua di workspace yang sama. Saldo paket ditampilkan **sekali per pool/workspace** (bukan dijumlah antarkey).

## C. Sinkronisasi suara & casting

1. **Studio Suara** → **Sinkron Suara (baca-saja)**. Mengambil halaman `/v2/voices` (paginasi `next_page_token`, deduplikasi `voice_id`) dan menyimpan metadata akun + akses per key.
2. Tinjau tiga kandidat per peran (skor metadata 0–100: 35 bahasa Indonesia terverifikasi, 15 gender/register, 12 usia, 15 tag gaya, 4 preview, 12 kandidat contoh, 7 akun). Skor bukan hasil audisi.
3. **Putar Sampel** memakai `preview_url` tanpa header rahasia. **Buat Audisi (berbayar)** tetap digerbang: butuh mode live + konfirmasi biaya (eksekusi audisi live belum diaktifkan pada rilis ini; jangan aktifkan tanpa pengawasan).
4. Klik **Kunci Suara** untuk narator dan peran yang dibutuhkan. Setiap perubahan membuat versi casting baru; revisi lama tetap memakai versi lamanya.
5. Fallback ke narator yang disetujui hanya berlaku untuk peran tanpa suara terkunci; suara tidak diganti diam-diam saat key berpindah.

## D. Aktivasi live

1. Set `KRIUKARTA_TTS_LIVE=true` dan `KRIUKARTA_EPISODE_CREDIT_CEILING=<plafon>` di `backend/.env`.
2. `php artisan config:clear` (jangan biarkan config cache lama).
3. **Operasi** → toggle **Produksi ElevenLabs (live)** → status menjadi aktif.
4. Kirim cerita pendek uji dengan **izin biaya** dari pemilik kredit. Periksa:
   - tabel **Kuota** menampilkan pool, batas key, reservasi, actual vs estimasi, snapshot.
   - event/segmen menunjukkan provider `elevenlabs`, cache hit jika diulang.
   - jangan mengulang POST yang berstatus `ambiguous`; jalankan `php artisan kriukarta:reconcile --dry-run`.

## E. Pemantauan berkala

- Cron scheduler menjalankan `kriukarta:reconcile --dry-run` harian dan `kriukarta:sync-voices --read-only` tiap 15 menit (`/etc/cron.d/kriukarta`).
- Refresh snapshot pool sebelum pekerjaan berbayar bila umur > 60 detik (`KRIUKARTA_QUOTA_FRESH_SECONDS`). Snapshot kedaluwarsa memicu refresh otomatis; bila gagal → `waiting_setup`.
- Peringatan saldo 20% / 10% / 5% dan tindakan pemulihan dapat dipantau di halaman **Kuota** & **Operasi**.

## F. Pengamanan

- Jangan menaruh token di label, prompt, chat, tiket, screenshot, atau log.
- Rotasi key: **Putar Kunci** memverifikasi key baru baca-saja lebih dulu; ciphertext/fingerprint diganti; audit mencatat tanpa rahasia.
- Backup terenkripsi DB + `KRIUKARTA_VAULT_KEY` terpisah; kehilangan vault key membuat ciphertext tidak bisa didekripsi.
