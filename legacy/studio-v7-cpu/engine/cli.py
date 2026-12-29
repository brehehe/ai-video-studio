"""CLI Studio V7 CPU. Python 3.10+, standard library only."""

import argparse, array, fcntl, json, math, os, re, shutil, signal, subprocess as sp
import sys, tempfile, time, wave
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROFILES = {
    "uji": (144, 256, 4, 1),
    "draft": (270, 480, 8, 2),
    "preview": (360, 640, 12, 4),
    "final": (720, 1280, 12, 8),
}


def check(ok, why):
    if not ok:
        raise ValueError(why)


def obj(data, keys, msg):
    check(
        type(data) == dict and set(data) <= set(keys.split()),
        "Struktur atau kolom tidak dikenal di " + msg,
    )


def number(x, lo, hi):
    return type(x) in (float, int) and lo <= x <= hi


def label(x, n):
    return type(x) == str and len(x) <= n and all(ch.isprintable() for ch in x)


def parse(p):
    check(p.is_file() and p.stat().st_size <= 65536, "Berkas JSON harus ada dan maksimal 64 KiB")
    data = json.loads(p.read_text(encoding="utf-8-sig"))
    obj(data, "title version cast scenes", "proyek")
    check(
        data.get("version") == 7 and label(data.get("title"), 120),
        "Perlu version 7 dan title maks. 120 karakter",
    )
    cast = data.get("cast")
    check(type(cast) == dict and 1 <= len(cast) <= 8, "Cast berisi 1–8 ID")
    for k, v in cast.items():
        check(re.fullmatch("[a-z][a-z0-9_]{0,31}", k), "ID tidak valid")
        obj(v, "color hair skin", "cast")
        check(
            all(type(h) == str and re.fullmatch("[a-fA-F0-9]{6}", h) for h in v.values()),
            "Warna harus RRGGBB",
        )
    shots = data.get("scenes")
    check(type(shots) == list and 1 <= len(shots) <= 24, "Gunakan 1–24 adegan")
    total = 0
    for index, s in enumerate(shots, 1):
        msg = "Adegan " + str(index) + " — "
        obj(s, "location duration actors camera speaker caption", msg)
        check(s.get("location") in ("bedroom", "garden"), msg + "lokasi tidak valid")
        check(s.get("camera") in ("static", "follow", "push"), msg + "kamera tidak valid")
        dur = s.get("duration")
        check(
            number(dur, 0.25, 60) and dur * 4 == int(dur * 4),
            msg + "durasi harus kelipatan 0,25 detik",
        )
        total += dur
        check(label(s.get("caption", ""), 180), msg + "teks satu baris maks. 180 karakter")
        actors = s.get("actors")
        check(type(actors) == list and 1 <= len(actors) <= 3, msg + "1–3 tokoh per adegan")
        ids = set()
        for a in actors:
            obj(a, "id x action to", msg)
            ident = a.get("id")
            check(
                type(ident) == str and ident in cast and ident not in ids,
                msg + "ID ganda atau tidak ada di cast",
            )
            ids.add(ident)
            check(number(a.get("x"), -0.85, 0.85), msg + "posisi di luar batas")
            check(a.get("action") in ("idle", "nod", "wave", "walk"), msg + "gerakan tidak valid")
            if a["action"] == "walk":
                check(
                    number(a.get("to"), -0.85, 0.85) and a["to"] != a["x"],
                    msg + "walk perlu tujuan berbeda",
                )
            else:
                check("to" not in a, msg + "to hanya untuk walk")
        if "speaker" in s:
            check(
                type(s["speaker"]) == str and s["speaker"] in ids,
                msg + "speaker harus tampil di adegan",
            )
    check(total <= 60, "Total maksimum 60 detik per klip")
    return data, total


def write_json(path, data):
    tmp = path.with_suffix(".new")
    tmp.write_text(json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf8")
    tmp.replace(path)


def probe(path):
    return json.loads(
        sp.check_output(
            ["ffprobe", "-v", "error", "-show_streams", "-show_format", "-of", "json", str(path)],
            timeout=30,
        )
    )


def validate_movie(path, width, height, total, has_caption):
    result = probe(path)
    streams = result["streams"]
    video = next((s for s in streams if s["codec_type"] == "video"), {})
    check(
        (video.get("width"), video.get("height"), video.get("codec_name"), video.get("pix_fmt"))
        == (width, height, "h264", "yuv420p"),
        "Video tidak sesuai profil",
    )
    check(
        video["avg_frame_rate"] == "24/1" and int(video["nb_frames"]) == round(total * 24),
        "Jumlah frame salah",
    )
    check(abs(float(result["format"]["duration"]) - total) < 0.10, "Durasi salah")
    check(
        any(
            s["codec_name"] == "aac" and abs(float(s["duration"]) - total) < 0.1 for s in streams
        ),
        "AAC rusak",
    )
    check(
        not has_caption or any(s["codec_name"] == "mov_text" for s in streams), "Subtitle hilang"
    )


def timecode(seconds):
    ms = round(seconds * 1000)
    return "00:%02d:%02d,%03d" % (ms // 60000, ms // 1000 % 60, ms % 1000)


def captions(shots):
    result = []
    t = 0
    for shot in shots:
        if shot.get("caption", "").strip():
            result.append(
                "%s\n%s --> %s\n%s\n"
                % (
                    len(result) + 1,
                    timecode(t),
                    timecode(t + shot["duration"]),
                    shot["caption"].replace("<", "‹").replace(">", "›"),
                )
            )
        t += shot["duration"]
    return "\n".join(result)


def sound(path):
    check(path.is_file() and path.stat().st_size <= 32 * 1024 * 1024, "WAV maksimal 32 MiB")
    with wave.open(str(path), "rb") as w:
        rate = w.getframerate()
        n = w.getnchannels()
        check(
            w.getsampwidth() == 2
            and n in (1, 2)
            and 8000 <= rate <= 48000
            and w.getcomptype() == "NONE",
            "Pakai PCM WAV 16-bit mono/stereo 8–48 kHz",
        )
        check(0 < w.getnframes() <= rate * 61, "Durasi WAV di luar batas")
        buf = w.readframes(w.getnframes())
        check(len(buf) == w.getnframes() * n * 2, "WAV terpotong")
        return buf, rate, n


def speak(shots, dest, model):
    if model:
        check(
            model.is_file() and Path(str(model) + ".json").is_file(),
            "Perlu model .onnx lokal dan .onnx.json",
        )
    rate = 22050
    result = bytearray()
    for i, s in enumerate(shots, 1):
        frames = round(rate * s["duration"])
        buf = b""
        if s.get("speaker") and s.get("caption", "").strip():
            wav = dest.parent / ("line-%02d.wav" % i)
            command = (
                ["piper", "-m", str(model.resolve()), "-f", str(wav)]
                if model
                else ["espeak-ng", "-v", "id+f3", "-s", "148", "-w", str(wav), "--stdin"]
            )
            sp.run(
                command,
                input=(s["caption"] + "\n").encode("utf8"),
                check=True,
                timeout=90,
                stdout=sp.DEVNULL,
            )
            sound(wav)
            buf = sp.check_output(
                [
                    "ffmpeg",
                    "-v",
                    "error",
                    "-nostdin",
                    "-i",
                    str(wav),
                    "-ar",
                    str(rate),
                    "-ac",
                    "1",
                    "-f",
                    "s16le",
                    "-",
                ],
                timeout=30,
            )
            check(
                len(buf) <= frames * 2, "Narasi terlalu panjang, tambah duration adegan " + str(i)
            )
        result += buf.ljust(frames * 2, b"\0")
    write_audio(dest, result, rate, 1)


def write_audio(path, buf, rate, n):
    with wave.open(str(path), "wb") as w:
        w.setparams((n, 2, rate, 0, "NONE", "PCM"))
        w.writeframes(buf)


def mouth(buf, rate, n, total, fps):
    samples = array.array("h", buf)
    if sys.byteorder != "little":
        samples.byteswap()
    values = []
    for i in range(round(fps * total)):
        part = samples[round(i * rate / fps) * n : round((i + 1) * rate / fps) * n : n]
        rms = math.sqrt(sum(x * x for x in part) / max(1, len(part)))
        values.append(round(min(1, rms / 3700), 3))
    return values


def doctor():
    check(sys.version_info >= (3, 10), "Perlu Python 3.10+")
    for name in ["blender", "ffmpeg", "ffprobe"]:
        check(shutil.which(name), name + " belum terpasang")
        version = sp.check_output(
            [name, "-v" if name == "blender" else "-version"], text=True, timeout=30
        ).splitlines()[0]
        print(version)
        if name == "blender":
            found = re.search(r"Blender (\d+)", version)
            check(found and int(found.group(1)) >= 3, "Perlu Blender 3.x atau lebih baru")
    enc = sp.check_output(["ffmpeg", "-hide_banner", "-encoders"], text=True, timeout=20)
    for codec in ["libx264", "aac", "mov_text"]:
        check(codec in enc, "FFmpeg tidak memiliki " + codec)
    print(
        "CPU terdeteksi:",
        os.cpu_count(),
        "| Opsional: piper",
        bool(shutil.which("piper")),
        "| espeak-ng",
        bool(shutil.which("espeak-ng")),
    )
    print("Dependensi tersedia. Uji render tetap diperlukan.")


def run_blender(cfg, temp, threads, report):
    p = temp / "plan.json"
    write_json(p, cfg)
    cmd = [
        "blender",
        "--background",
        "--factory-startup",
        "--disable-autoexec",
        "-noaudio",
        "-t",
        str(threads),
        "--python-exit-code",
        "7",
        "--python",
        str(HERE / "animasi.py"),
        "--",
        str(p),
    ]
    env = dict(
        os.environ,
        OMP_NUM_THREADS=str(threads),
        OPENBLAS_NUM_THREADS="1",
        BLENDER_USER_CONFIG=str(temp / "config"),
        BLENDER_USER_SCRIPTS=str(temp / "scripts"),
        XDG_CACHE_HOME=str(temp / "cache"),
        PYTHONNOUSERSITE="1",
    )
    from collections import deque

    tail = deque(maxlen=12)
    proc = sp.Popen(
        cmd, stdout=sp.PIPE, stderr=sp.STDOUT, text=True, errors="replace", env=env, cwd=temp
    )
    try:
        for line in proc.stdout:
            tail.append(line)
            if line.startswith("STUDIO_PROGRESS "):
                done = int(line.split()[1])
                if done == 1 or done % cfg["fps"] == 0 or done == len(cfg["levels"]):
                    report("rendering", done)
        if proc.wait() != 0:
            raise ValueError("Blender gagal. " + "".join(tail))
    finally:
        if proc.poll() is None:
            proc.terminate()
            try:
                proc.wait(6)
            except sp.TimeoutExpired:
                proc.kill()
                proc.wait()
        proc.stdout.close()
    check(
        len(list(Path(cfg["frames"]).glob("*.png"))) == len(cfg["levels"]), "Frame tidak lengkap"
    )


def render(args):
    start = time.monotonic()
    data, total = parse(args.json)
    width, height, fps, samples = PROFILES[args.profile]
    count = round(total * fps)
    threads = args.threads
    dest = args.out.resolve()
    dest.parent.mkdir(parents=True, exist_ok=True)
    lock = (dest.parent / ".studio-v7.lock").open("a")
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        raise ValueError("Masih ada render aktif di direktori induk ini")
    check(
        shutil.disk_usage(dest.parent).free > 100 * 1024**2 + width * height * count * 3.1,
        "Ruang disk kurang untuk PNG sementara",
    )
    check(not dest.exists(), "Pilih direktori hasil baru. Hasil lama tidak ditimpa.")
    dest.mkdir(mode=0o750)
    state = {
        "title": data["title"],
        "profile": args.profile,
        "renderer": "Cycles CPU",
        "threads": threads,
        "width": width,
        "height": height,
        "fps_out": 24,
        "fps_render": fps,
        "duration": total,
        "frames_unique": count,
        "frames_out": round(24 * total),
        "samples": samples,
    }

    def report(status, done):
        state.update(status=status, done=done, seconds=round(time.monotonic() - start, 2))
        write_json(dest / "status.json", state)
        print(status, done, "/", count, flush=True)

    report("preparing", 0)
    try:
        with tempfile.TemporaryDirectory(dir=dest, prefix=".work-") as td:
            tmp = Path(td)
            frames = tmp / "frames"
            frames.mkdir()
            wav = tmp / "audio.wav"
            if args.wav:
                buf, rate, n = sound(args.wav)
                check(
                    len(buf) <= round(total * rate) * n * 2 + 2 * n,
                    "Audio lebih panjang dari video",
                )
                write_audio(
                    wav,
                    buf[: round(total * rate) * 2 * n].ljust(round(total * rate) * 2 * n, b"\0"),
                    rate,
                    n,
                )
            elif args.espeak or args.piper_model:
                speak(data["scenes"], wav, args.piper_model)
            else:
                write_audio(wav, bytes(round(total * 22050) * 2), 22050, 1)
            subs = captions(data["scenes"])
            srt = tmp / "teks.srt"
            if subs:
                srt.write_text(subs, encoding="utf8")
            for shot in data["scenes"]:
                shot["frames"] = round(fps * shot["duration"])
            cfg = dict(
                data,
                width=width,
                height=height,
                samples=samples,
                fps=fps,
                frames=str(frames),
                levels=mouth(*sound(wav), total, fps),
            )
            run_blender(cfg, tmp, threads, report)
            report("encoding", count)
            video = tmp / "video.mp4"
            cmd = [
                "ffmpeg",
                "-hide_banner",
                "-loglevel",
                "error",
                "-nostdin",
                "-n",
                "-filter_threads",
                str(threads),
                "-threads",
                str(threads),
                "-framerate",
                str(fps),
                "-start_number",
                "0",
                "-i",
                str(frames / "%05d.png"),
                "-i",
                str(wav),
            ]
            if subs:
                cmd += ["-i", str(srt)]
            cmd += ["-map", "0:v:0", "-map", "1:a:0"]
            if subs:
                cmd += [
                    "-map",
                    "2:s:0",
                    "-c:s",
                    "mov_text",
                    "-metadata:s:s:0",
                    "language=ind",
                    "-disposition:s:0",
                    "default",
                ]
            cmd += [
                "-vf",
                "hqdn3d=3.5:2.5:2:2,fps=24",
                "-threads",
                str(threads),
                "-c:v",
                "libx264",
                "-preset",
                "veryfast",
                "-crf",
                "17",
                "-pix_fmt",
                "yuv420p",
                "-c:a",
                "aac",
                "-ar",
                "44100",
                "-b:a",
                "112k",
                "-movflags",
                "+faststart",
                "-t",
                str(total),
                str(video),
            ]
            sp.run(cmd, check=True, timeout=600)
            validate_movie(video, width, height, total, bool(subs))
            if subs:
                srt.replace(dest / "teks.srt")
            (frames / "00000.png").replace(dest / "poster.png")
            wav.replace(dest / "audio.wav")
            video.replace(dest / "video.mp4")
        report("completed", count)
    except BaseException as e:
        state["error"] = str(e)[:1200]
        report("failed", state["done"])
        raise
    finally:
        lock.close()


def local_api(path, payload=None):
    # Avoid proxy configuration and HTTP redirects. Only a local Ollama endpoint.
    from http.client import HTTPConnection

    con = HTTPConnection("127.0.0.1", 11434, timeout=420)
    try:
        con.request(
            "GET" if payload is None else "POST",
            path,
            body=json.dumps(payload).encode() if payload is not None else None,
            headers={"Content-Type": "application/json"},
        )
        res = con.getresponse()
        check(res.status == 200, "Ollama lokal gagal, HTTP " + str(res.status))
        return json.loads(res.read(1_048_576))
    finally:
        con.close()


def story(args):
    check(not args.out.exists(), "Pilih file JSON baru.")
    check(1 <= len(args.prompt.strip()) <= 2000, "Prompt harus 1–2.000 karakter.")
    check(re.fullmatch(r"qwen3:(0\.6b|1\.7b|4b)", args.model), "Pilih tag Qwen3 CPU lokal.")
    models = local_api("/api/tags")["models"]
    check(
        any(
            m.get("name") == args.model
            and not m.get("remote_host")
            and not m.get("remote_model")
            and m.get("size", 0) > 1_000_000
            for m in models
        ),
        "Model lokal belum tersedia. Cek ollama list atau gunakan contoh JSON.",
    )
    example = (HERE.parent / "contoh" / "nia.json").read_text(encoding="utf8")
    rules = (
        """Jawab hanya satu objek JSON version 7 seperti contoh. Cerita Indonesia, maksimal 6 adegan.
Jangan tambah properti baru. Pilih lokasi bedroom atau garden. Kamera static, push atau follow.
Hanya satu tokoh nia. Pilih action idle, wave, nod atau walk. x dari -0.5 sampai 0.5.
Hanya walk memakai to, berbeda dari x. Durasi 3 sampai 7 detik bilangan bulat per adegan.
Gunakan speaker nia untuk dialog. Caption maks 6 kata. Cast cukup {"nia":{}}.
Jangan buat kode, perintah sistem atau nama berkas. Contoh JSON valid:
"""
        + example
    )
    problem = ""
    for attempt in range(2):
        reply = local_api(
            "/api/generate",
            {
                "model": args.model,
                "system": rules,
                "prompt": args.prompt + problem,
                "think": False,
                "format": "json",
                "stream": False,
                "keep_alive": 0,
                "options": {
                    "num_ctx": 4096,
                    "num_predict": 1500,
                    "num_thread": 4,
                    "num_gpu": 0,
                    "temperature": 0.22,
                },
            },
        )
        try:
            data = json.loads(reply["response"])
            with tempfile.TemporaryDirectory() as td:
                tmp = Path(td) / "test.json"
                write_json(tmp, data)
                data, seconds = parse(tmp)
            break
        except (ValueError, TypeError, KeyError) as error:
            if attempt:
                raise ValueError(
                    "Cerita belum valid. Sederhanakan prompt. " + str(error)
                ) from error
            problem = "\nCoba lagi. Perbaiki kesalahan JSON berikut. " + str(error)[:160]
    with args.out.open("x", encoding="utf8") as f:
        json.dump(data, f, ensure_ascii=False, indent=2, allow_nan=False)
    print("Cerita tersimpan:", args.out, seconds, "detik. Periksa sebelum render.")


def cli():
    os.umask(0o027)
    ap = argparse.ArgumentParser(description="Studio V7 • Blender Cycles CPU")
    sub = ap.add_subparsers(dest="op", required=True)
    sub.add_parser("doctor")
    idea = sub.add_parser("story")
    idea.add_argument("--model", default="qwen3:1.7b")
    idea.add_argument("--out", type=Path, required=True)
    idea.add_argument("prompt")
    sub.add_parser("validate").add_argument("json", type=Path)
    p = sub.add_parser("render")
    p.add_argument("json", type=Path)
    p.add_argument("--out", type=Path, required=True)
    p.add_argument("--profile", choices=PROFILES, default="preview")
    p.add_argument("--threads", type=int, choices=range(1, 7), default=4)
    source = p.add_mutually_exclusive_group()
    source.add_argument("--wav", type=Path)
    source.add_argument("--espeak", action="store_true")
    source.add_argument("--piper-model", type=Path)
    a = ap.parse_args()
    if a.op == "doctor":
        doctor()
    elif a.op == "story":
        story(a)
    elif a.op == "validate":
        data, seconds = parse(a.json)
        print("Valid:", len(data["scenes"]), "adegan,", seconds, "detik")
    else:
        render(a)


def abort(*_):
    raise InterruptedError("Proses dihentikan")


if __name__ == "__main__":
    signal.signal(signal.SIGTERM, abort)
    try:
        cli()
    except (Exception, KeyboardInterrupt) as ex:
        print("Gagal:", str(ex), file=sys.stderr)
        sys.exit(1)
