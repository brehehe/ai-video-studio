#!/usr/bin/env bash
# Jalankan sebagai pengguna biasa. Subperintah deps saja membutuhkan hak apt.
set -Eeuo pipefail
umask 027
root="$(cd -- "$(dirname -- "$0")" && pwd -P)"
cd "$root"
action=${1:-install}
case "$action" in
  deps)
    missing=()
    for p in python3 blender ffmpeg; do command -v "$p" >/dev/null || missing+=("$p"); done
    command -v ffprobe >/dev/null || missing+=(ffmpeg)
    if (( ${#missing[@]} == 0 )); then echo "Dependensi sudah tersedia."; exit 0; fi
    command -v apt-get >/dev/null || { echo "Gunakan Ubuntu/Debian dengan APT."; exit 1; }
    elevate=()
    if [[ $EUID != 0 ]]; then command -v sudo >/dev/null || { echo "Jalankan deps sebagai root"; exit 1; }; elevate=(sudo); fi
    "${elevate[@]}" apt-get update
    "${elevate[@]}" apt-get install --no-install-recommends -y "${missing[@]}"
    ;;
  install)
    if [[ $EUID == 0 ]]; then echo 'Jalankan instalasi sebagai pengguna biasa, tanpa sudo. Hanya deps yang memerlukan izin APT.'; exit 1; fi
    dir=${2:-"$HOME/.local/opt/studio-v7"}
    [[ "$dir" = /* && ! -e "$dir" && ! -L "$dir" ]] || { echo "Gunakan path absolut baru, belum ada: $dir"; exit 1; }
    if [[ -f SHA256SUMS ]]; then sha256sum --check --quiet SHA256SUMS; fi
    bash "$root/install.sh" deps
    bash "$root/bin/studio" doctor
    mkdir -p -- "$(dirname -- "$dir")"
    temp="$(mktemp -d "$(dirname -- "$dir")/.v7-XXXXXXXX")"
    trap 'if [[ -d "$temp" ]]; then rm -rf -- "$temp"; fi' EXIT
    cp -R bin engine contoh tes laravel panduan README.md install.sh "$temp/"
    chmod +x "$temp/bin/studio"
    chmod 750 "$temp"
    "$temp/bin/studio" validate "$temp/contoh/nia.json"
    "$temp/bin/studio" render "$temp/contoh/uji.json" --out "$temp/uji-pertama" --profile uji --threads 2
    mv -Tn -- "$temp" "$dir"
    [[ ! -e "$temp" ]] || { echo 'Lokasi instalasi sudah terisi'; exit 1; }
    trap - EXIT
    echo "Instalasi berhasil. Video uji: $dir/uji-pertama/video.mp4"
    echo "Demo lengkap: bash \"$dir/install.sh\" demo"
    ;;
  demo)
    out=${2:-"$HOME/studio-v7-hasil/nia-$(date +%Y%m%d-%H%M%S)"}
    bash "$root/bin/studio" render "$root/contoh/nia.json" --wav "$root/contoh/nia.wav" --out "$out" --profile preview
    echo "Buka $out/video.mp4"
    ;;
  laravel)
    [[ $# == 2 ]] || { echo 'Gunakan bash install.sh laravel /path/aplikasi'; exit 1; }
    if [[ -f SHA256SUMS ]]; then sha256sum --check --quiet SHA256SUMS; fi
    [[ -d "$2" ]] || { echo 'Direktori aplikasi tidak ditemukan'; exit 1; }
    exec python3 -IB "$root/laravel/bridge.py" add "$2"
    ;;
  rollback-laravel)
    [[ $# == 2 && -d "$2" ]] || { echo 'Gunakan bash install.sh rollback-laravel /path/aplikasi'; exit 1; }
    exec python3 -IB "$root/laravel/bridge.py" remove "$2"
    ;;
  *) echo 'Pilihan: install [path], deps, demo [hasil], laravel /path, rollback-laravel /path'; exit 2;;
esac
