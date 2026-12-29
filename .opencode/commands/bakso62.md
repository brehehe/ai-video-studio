---
description: Uji aplikasi asli V6.2 dengan cerita bakso (Uji A) lewat antrean aplikasi
---
Gunakan prompt Uji A pada `studio62/MASTER_PROMPT_V6_2_OPENCODE_DEEPSEEK.md` bagian 5:
animasi kartun 3D vertikal 15 detik berjudul "KUAHNYA MANA?!", Dika (jaket kuning) dan Bang Udin (celemek biru),
gerobak bakso sore, tetes kuah di 8,10 dtk, "Bang, itu kuah apa obat mata?", 720×1280 30 fps asli.
Buat proyek lewat `AnimationManager::createProject()` atau UI/API dengan opsi
`duration_seconds=15, ratio=9:16, quality=final, fps=30, title_mode=hook, mode=auto`, tunggu worker `animation`,
lalu periksa `storage/app/private/animation/{project}/{job}/qa_status.json`, `mix_report.json`, `provenance.json`.
Jalankan `python3 studio62/cek.py {video.mp4} --lebar 720 --fps 30 --detik 15` dan laporkan status apa adanya.
Audio hanya boleh disebut "menunggu tinjauan dengar" bila belum didengarkan manusia.
