# API & Arsitektur Ringkas

Semua route berada di bawah prefix `/studio/kriukarta` dan membutuhkan sesi login (middleware `auth`). Aksi admin memeriksa role `owner/admin` pada `team_members`.

## Halaman (Inertia React TS)

| Method | Path | Halaman |
|---|---|---|
| GET | `/login` | `Auth/Login` |
| GET | `/studio/kriukarta` | `Kriukarta/Create` — dua kolom Judul & Narasi, draf auto-save, perkiraan durasi/kredit, status suara, riwayat |
| GET | `/studio/kriukarta/projects` | `Kriukarta/Projects` — riwayat proyek & revisi |
| GET | `/studio/kriukarta/episodes/{project}?revision=` | `Kriukarta/Episode` — pemutar 9:16, progress, artefak, segmen/suara, biaya, timeline, revisi |
| GET | `/studio/kriukarta/admin/keys` | `Kriukarta/Admin/Keys` |
| GET | `/studio/kriukarta/admin/usage` | `Kriukarta/Admin/Usage` |
| GET | `/studio/kriukarta/admin/voices` | `Kriukarta/Admin/Voices` |
| GET | `/studio/kriukarta/admin/assets` | `Kriukarta/Admin/Assets` |
| GET | `/studio/kriukarta/admin/health` | `Kriukarta/Admin/Health` |

## Endpoint JSON

| Method | Path | Fungsi |
|---|---|---|
| POST | `/studio/kriukarta/episodes` | Body `{judul, narasi}` + header `Idempotency-Key` → `202 {project_id, revision_id, status_url, episode_url}`; replay key sama mengembalikan revisi sama |
| GET | `/studio/kriukarta/revisions/{revision}/progress` | Snapshot JSON: status, progress, event, segmen, shot, aset, biaya, artefak |
| POST | `/studio/kriukarta/revisions/{revision}/resume` | Lanjut dari `waiting_*/failed/retry_scheduled`; tidak mengulang POST ambigu |
| POST | `/studio/kriukarta/revisions/{revision}/cancel` | Batalkan (idempoten) |
| POST | `/studio/kriukarta/revisions/{revision}/revise` | Body `{judul, narasi}` + opsional `Idempotency-Key` → revisi immutable baru |
| GET | `/studio/kriukarta/artifacts/{artifact}` | Unduh/pratinjau privat; mendukung `Range` (206) |
| GET | `/studio/kriukarta/segments/{segment}/audio` | Pratinjau WAV 48 kHz segmen |
| GET | `/studio/kriukarta/asset-file?path=` | Menyajikan aset katalog terautentikasi (aman dari traversal) |
| GET/POST | `/studio/kriukarta/admin/keys` | Daftar tersensor / tambah key (token write-only; GET baca-saja) |
| PATCH | `/studio/kriukarta/admin/keys/{key}` | Label, prioritas, enabled, plafon lokal, cooldown |
| POST | `/studio/kriukarta/admin/keys/{key}/verify` | Verifikasi baca-saja GET |
| POST | `/studio/kriukarta/admin/keys/{key}/sync` | Sinkron metadata pool/key (GET) |
| POST | `/studio/kriukarta/admin/keys/{key}/disable` | Nonaktifkan key |
| POST | `/studio/kriukarta/admin/keys/{key}/rotate` | Verifikasi key baru baca-saja lalu ganti ciphertext |
| GET | `/studio/kriukarta/admin/usage` | Pool, batas key, reservasi, snapshot |
| POST | `/studio/kriukarta/admin/voices/sync` | Sinkron katalog suara per pool (GET) |
| GET | `/studio/kriukarta/admin/voices` | 26 peran + kandidat + casting |
| PUT | `/studio/kriukarta/admin/cast/{role}` | Kunci suara peran (versi casting baru) |
| POST | `/studio/kriukarta/admin/voices/{voice}/auditions` | Digerbang: butuh live + `confirm_cost`; eksekusi audisi live ditahan pada rilis ini |
| GET | `/studio/kriukarta/admin/assets` | Pencarian/filter aset + hasil audit katalog |
| POST | `/studio/kriukarta/admin/assets/reindex` | Impor ulang idempoten |
| GET | `/studio/kriukarta/admin/health` | Halaman operasi |
| GET | `/studio/kriukarta/admin/health/json` | Laporan doctor (JSON) |
| POST | `/studio/kriukarta/admin/health/settings` | Toggle `tts_live_enabled` (wajib env live true) & `local_fallback_enabled` |

## Status & transisi

```
draft → queued → validating → planning → casting → budgeting
      → synthesizing → timing → animating → mixing → encoding → verifying → ready
waiting_setup | waiting_planner | waiting_voice | waiting_quota
waiting_capacity | waiting_reconciliation | retry_scheduled | failed | cancelled
```

- `PlanRevisionJob` (`kk-heavy`): validasi, segmentasi, Qwen per batch ≤6, casting, gerbang kesiapan → dispatch `SynthesizeRevisionJob`.
- `SynthesizeRevisionJob` (`kk-control` → queue `kk-tts`): TTS per segmen (cache/reservasi), timeline & takarir → dispatch `RenderRevisionJob`.
- `RenderRevisionJob` (`kk-heavy`): cek kapasitas RAM/disk, lock Redis `kriukarta:render:{team}`, jalankan `worker/render.cjs`, daftarkan artefak + QC + laporan.
- Progress nyata berasal dari event server & baris progress Node (`PROGRESS <pct> <stage>`), bukan timer palsu.

## Modul layanan inti (`backend/app/Services/Kriukarta`)

| Modul | Tanggung jawab |
|---|---|
| `AssetCatalog` | Impor idempoten 6.979 file + 30 karakter, audit hash/ukuran/resolusi logis, kandidat properti |
| `ScriptInput`, `ScriptSegmenter`, `Pronunciation`, `CharacterResolver` | Validasi dua kolom, NFC, segmentasi offset-preserving, atribusi kutipan/penutur, kamus ucapan (Rp, Pak RT, angka), alias/warga |
| `OllamaClient`, `PlannerService`, `ShotSchema`, `ShotValidator` | Qwen terstruktur (`think=false`, `/no_think`, batch 6), retry sekali, validasi enum, enrichment cuaca/properti |
| `SecretVault`, `ElevenLabsClient`, `KeyManager` | Enkripsi AES-256-GCM + HMAC fingerprint, GET baca-saja, paginasi suara, klasifikasi galat, rotasi |
| `CastingService` | Ranking kandidat 3 teratas, penguncian berversi, fallback narator, mode lokal/elevenlabs |
| `BudgetLedger` | Estimasi konservatif, saldo pool/key/lokal, reservasi atomik (`FOR UPDATE`), transisi state, rekonsiliasi |
| `TtsSynthesisService`, `LocalTts`, `AudioTools` | Cache TTS per hash, Piper/Espeak lokal, ElevenLabs mock/live, WAV 48 kHz, alignment |
| `SubtitleBuilder`, `TimelineCompiler` | Kata/kartu takarir maks 2 baris, frame 24 fps, kamera/aktor/properti/efek/audio |
| `FixtureRenderService`, `DoctorService` | Fixture Jasa Antre tanpa akun, pemeriksaan kesehatan lengkap |
| `RevisionPayload` | Payload UI aman (tanpa path host/rahasia) |
