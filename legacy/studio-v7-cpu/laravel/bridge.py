"""Pemasangan aditif dengan daftar berkas yang dilindungi dari konflik."""

import sys, subprocess, os, shutil, hashlib, json
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TOOLS = Path("tools/studio-v7")
MAN = TOOLS / "installed.json"
BRIDGE = [
    "app/Services/StudioV7.php",
    "app/Console/Commands/StudioV7Command.php",
    "app/Jobs/RenderStudioV7.php",
    "app/Livewire/StudioV7Panel.php",
    "resources/views/livewire/studio-v7-panel.blade.php",
]


def content():
    files = {Path(k): ROOT / "laravel" / k for k in BRIDGE}
    for folder in ["bin", "engine", "contoh"]:
        for source in (ROOT / folder).iterdir():
            if source.is_file() and source.suffix not in (".pyc", ".pyo"):
                files[TOOLS / folder / source.name] = source
    return files


def require(ok, msg):
    if not ok:
        raise SystemExit(msg)


def digest(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()


def apply(app, mode):
    app = app.resolve()
    require(mode in ("add", "remove"), "Mode tidak valid")
    require(
        (app / "artisan").is_file()
        and (app / "composer.json").is_file()
        and (app / "app").is_dir(),
        "Gunakan root Laravel dengan artisan dan composer.json",
    )
    require(os.geteuid() != 0, "Jalankan sebagai pengguna deploy, tanpa sudo.")
    files = content()
    for rel in [*files, MAN]:
        p = app / rel
        require(p.resolve() == p, "Periksa symlink di tujuan " + str(rel))
    if mode == "remove":
        require((app / MAN).is_file(), "Tidak ada catatan instalasi.")
        known = json.loads((app / MAN).read_text())
        require(
            known == {str(k): digest(v) for k, v in files.items()},
            "Gunakan paket instalasi yang sama ketika rollback.",
        )
        for k in files:
            target = app / k
            require(
                target.is_file() and digest(target) == known[str(k)],
                "Rollback berhenti, isi berubah atau hilang di " + str(k),
            )
        for k in files:
            (app / k).unlink()
        (app / MAN).unlink()
        for sub in ["bin", "engine", "contoh", ""]:
            try:
                (app / TOOLS / sub).rmdir()
            except OSError:
                pass
        print("Berkas modul dilepas. Hasil di storage/app/studio-v7 tetap ada.")
        return
    require(not (app / TOOLS).exists(), "tools/studio-v7 sudah ada. Instalasi tidak menimpa.")
    for k in files:
        require(not (app / k).exists(), "Berkas sudah ada, tidak ditimpa: " + str(k))
    require(shutil.which("php"), "PHP CLI dibutuhkan untuk pemasangan Laravel.")
    require(
        (app / "vendor/autoload.php").is_file(), "Instal dependensi Laravel V6 terlebih dahulu."
    )
    for k, src in files.items():
        if k.suffix == ".php" and ".blade." not in k.name:
            subprocess.run(["php", "-l", str(src)], check=True)
    subprocess.run(["bash", str(ROOT / "bin/studio"), "doctor"], check=True)
    created = []
    try:
        for k, src in files.items():
            p = app / k
            p.parent.mkdir(parents=True, exist_ok=True)
            with p.open("xb") as f:
                created.append(p)
                f.write(src.read_bytes())
            p.chmod(0o755 if p.name == "studio" else 0o644)
        with (app / MAN).open("x") as f:
            created.append(app / MAN)
            json.dump({str(k): digest(v) for k, v in files.items()}, f, indent=2)
        subprocess.run(
            [str(app / TOOLS / "bin/studio"), "validate", str(app / TOOLS / "contoh/nia.json")],
            check=True,
        )
    except BaseException:
        for p in reversed(created):
            p.unlink(missing_ok=True)
        for sub in ["bin", "engine", "contoh", ""]:
            try:
                (app / TOOLS / sub).rmdir()
            except OSError:
                pass
        raise
    print("Penghubung ditambahkan. Periksa php artisan list dan siapkan satu worker studio:v7.")


if __name__ == "__main__":
    os.umask(0o022)
    apply(Path(sys.argv[2]), sys.argv[1])
