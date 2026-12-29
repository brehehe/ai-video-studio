'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');
const { once } = require('node:events');
const { createCanvas, loadImage } = require('@napi-rs/canvas');

const jobPath = process.argv[2];
if (!jobPath) {
  console.error('ERROR JOB_PATH_REQUIRED');
  process.exit(1);
}
const job = JSON.parse(fs.readFileSync(jobPath, 'utf8'));
const assetRoot = fs.realpathSync(job.asset_root);
const privateRoot = fs.realpathSync(job.private_root);
const outputDir = path.resolve(job.output_dir);
const timeline = job.timeline;
const ffmpegBin = job.ffmpeg || '/usr/bin/ffmpeg';
const ffprobeBin = job.ffprobe || '/usr/bin/ffprobe';
const SR = timeline.sample_rate || 48000;
const FPS = timeline.fps || 24;
const W = timeline.width || 720;
const H = timeline.height || 1280;
const FRAMES = timeline.frames;
const TOTAL = timeline.total_samples;
const SAMPLES_PER_FRAME = SR / FPS;

fs.mkdirSync(outputDir, { recursive: true });

function logProgress(pct, stage) {
  process.stderr.write(`PROGRESS ${Math.max(0, Math.min(100, Math.round(pct)))} ${stage}\n`);
}
function fail(code, detail) {
  const err = new Error(code + (detail ? ': ' + detail : ''));
  err.code = code;
  throw err;
}
const mediaEnv = Object.fromEntries(
  ['PATH', 'LANG', 'LC_ALL', 'SystemRoot', 'WINDIR', 'TMP', 'TEMP', 'TMPDIR', 'HOME', 'FONTCONFIG_PATH', 'FONTCONFIG_FILE']
    .filter((k) => process.env[k]).map((k) => [k, process.env[k]])
);

function runSync(cmd, args, opts = {}) {
  const res = spawnSync(cmd, args, {
    cwd: opts.cwd || outputDir,
    env: mediaEnv,
    input: opts.input,
    maxBuffer: opts.maxBuffer || 512 * 1024 * 1024,
    timeout: opts.timeout || 300000,
    encoding: opts.encoding || 'utf8',
  });
  if (res.error) fail('PROCESS_' + path.basename(cmd), res.error.message);
  if (res.status !== 0) fail('PROCESS_' + path.basename(cmd), String(res.stderr || '').slice(0, 400));
  return res.stdout;
}

function asset(rel) {
  const p = fs.realpathSync(path.join(assetRoot, rel));
  if (!p.startsWith(assetRoot + path.sep)) fail('ASSET_OUTSIDE_ROOT', rel);
  return p;
}
function privatePath(rel) {
  const p = path.resolve(privateRoot, rel);
  if (!p.startsWith(privateRoot + path.sep) && p !== privateRoot) fail('PRIVATE_OUTSIDE_ROOT', rel);
  return p;
}

// ---------- Audio ----------
function decodePcm(filePath) {
  const res = spawnSync(ffmpegBin, ['-v', 'error', '-i', filePath, '-vn', '-ar', String(SR), '-ac', '1', '-f', 'f32le', 'pipe:1'], {
    env: mediaEnv, maxBuffer: 512 * 1024 * 1024, timeout: 180000,
  });
  if (res.status !== 0 || !res.stdout || res.stdout.length < 8) fail('AUDIO_DECODE', path.basename(filePath));
  const len = Math.floor(res.stdout.length / 4);
  const out = new Float32Array(len);
  const buf = res.stdout;
  for (let i = 0; i < len; i++) out[i] = buf.readFloatLE(i * 4);
  return out;
}
function writeWav(filePath, floats, channels = 1) {
  const frames = floats.length;
  const dataBytes = frames * channels * 2;
  const buf = Buffer.allocUnsafe(44 + dataBytes);
  buf.write('RIFF', 0); buf.writeUInt32LE(36 + dataBytes, 4); buf.write('WAVE', 8);
  buf.write('fmt ', 12); buf.writeUInt32LE(16, 16); buf.writeUInt16LE(1, 20);
  buf.writeUInt16LE(channels, 22); buf.writeUInt32LE(SR, 24); buf.writeUInt32LE(SR * channels * 2, 28);
  buf.writeUInt16LE(channels * 2, 32); buf.writeUInt16LE(16, 34);
  buf.write('data', 36); buf.writeUInt32LE(dataBytes, 40);
  let off = 44;
  for (let i = 0; i < frames; i++) {
    const v = Math.max(-1, Math.min(1, Number.isFinite(floats[i]) ? floats[i] : 0));
    const s = Math.round(v < 0 ? v * 32768 : v * 32767);
    for (let c = 0; c < channels; c++) { buf.writeInt16LE(s, off); off += 2; }
  }
  fs.writeFileSync(filePath, buf);
}
function dbToLinear(db) { return Math.pow(10, db / 20); }
function easeInOutCubic(x) { return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; }

function buildLooped(tracks, totalSamples, fadeSec = 0.18) {
  const out = new Float32Array(totalSamples);
  if (!tracks.length) return out;
  const decoded = tracks.map((t) => decodePcm(asset(t.file)));
  const fade = Math.max(1, Math.round(fadeSec * SR));
  let pos = 0, idx = 0, guard = 0;
  while (pos < totalSamples && guard++ < 2000) {
    const pcm = decoded[idx % decoded.length];
    const n = Math.min(pcm.length, totalSamples - pos);
    for (let i = 0; i < n; i++) {
      let env = 1;
      if (i < fade) env = Math.min(env, i / fade);
      if (i >= n - fade) env = Math.min(env, (n - i) / fade);
      out[pos + i] += pcm[i] * env;
    }
    pos += Math.max(1, pcm.length - fade);
    idx++;
  }
  return out;
}

function mixAudio() {
  logProgress(4, 'mixing');
  const narration = new Float32Array(TOTAL);
  for (const seg of timeline.audio.voice_events) {
    const p = privatePath(seg.wav);
    if (!fs.existsSync(p)) fail('SEGMENT_AUDIO_MISSING', seg.wav);
    const pcm = decodePcm(p);
    const off = seg.start_sample;
    const n = Math.min(pcm.length, TOTAL - off);
    for (let i = 0; i < n; i++) narration[off + i] += pcm[i];
  }
  // bound narration peak a little
  for (let i = 0; i < TOTAL; i++) narration[i] = Math.tanh(narration[i] * 1.02);
  writeWav(path.join(outputDir, 'narasi.wav'), narration, 1);

  const mix = new Float32Array(narration);
  // voice activity per 50ms block for ducking
  const block = Math.round(0.05 * SR);
  const blocks = Math.ceil(TOTAL / block);
  const active = new Uint8Array(blocks);
  for (let b = 0; b < blocks; b++) {
    let peak = 0;
    const start = b * block, end = Math.min(TOTAL, start + block);
    for (let i = start; i < end; i++) { const a = Math.abs(narration[i]); if (a > peak) peak = a; }
    active[b] = peak > 0.018 ? 1 : 0;
  }
  const musicCfg = timeline.audio.music;
  if (musicCfg && musicCfg.tracks && musicCfg.tracks.length) {
    const music = buildLooped(musicCfg.tracks, TOTAL, 0.18);
    const base = dbToLinear(musicCfg.gain_db ?? -20.5);
    const ducked = base * dbToLinear(musicCfg.duck_db ?? -8.0);
    // smooth ducking gain 80ms
    let gain = base;
    const coeff = 1 - Math.exp(-1 / (0.08 * SR));
    for (let i = 0; i < TOTAL; i++) {
      const target = active[Math.min(blocks - 1, Math.floor(i / block))] ? ducked : base;
      gain += (target - gain) * coeff;
      mix[i] += music[i] * gain;
    }
  }
  const amb = timeline.audio.ambience;
  if (amb && amb.file) {
    const ambPcm = buildLooped([amb], TOTAL, 0.22);
    const g = dbToLinear(amb.gain_db ?? -24);
    for (let i = 0; i < TOTAL; i++) mix[i] += ambPcm[i] * g;
  }
  for (const ev of timeline.audio.sfx || []) {
    if (!ev.file) continue;
    const p = asset(ev.file);
    const pcm = decodePcm(p);
    const off = Math.max(0, Math.round((ev.at_frame || 0) * SAMPLES_PER_FRAME));
    const g = dbToLinear(ev.gain_db ?? -14);
    const fade = Math.max(1, Math.round((ev.fade_sec ?? 0.04) * SR));
    for (let i = 0; i < pcm.length && off + i < TOTAL; i++) {
      let env = 1;
      if (i < fade) env = i / fade;
      if (i >= pcm.length - fade) env = Math.min(env, (pcm.length - i) / fade);
      mix[off + i] += pcm[i] * g * env;
    }
  }
  // gentle soft limiter + end fade
  const tail = Math.round(0.06 * SR);
  for (let i = 0; i < TOTAL; i++) {
    let v = Math.tanh(mix[i] * 1.05);
    if (i > TOTAL - tail) v *= (TOTAL - i) / tail;
    mix[i] = v;
  }
  const rawPath = path.join(outputDir, 'campuran-raw.wav');
  writeWav(rawPath, mix, 1);

  // two-pass loudnorm -16 LUFS, TP -1.5 dBTP
  logProgress(10, 'mixing');
  const first = spawnSync(ffmpegBin, ['-hide_banner', '-nostats', '-i', rawPath, '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11:print_format=json', '-f', 'null', '-'], {
    env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 180000, cwd: outputDir,
  });
  if (first.status !== 0) fail('AUDIO_LOUDNORM', String(first.stderr || '').slice(-300));
  const m = String(first.stderr || '').match(/\{[\s\S]*?\}/g);
  let measured = null;
  if (m) {
    try { measured = JSON.parse(m[m.length - 1]); } catch (_) {}
  }
  if (!measured || !measured.input_i || measured.input_i === '-inf') fail('AUDIO_SILENT');
  const normFilter = `loudnorm=I=-16:TP=-1.5:LRA=11:measured_I=${measured.input_i}:measured_TP=${measured.input_tp}:measured_LRA=${measured.input_lra}:measured_thresh=${measured.input_thresh}:offset=${measured.target_offset}:linear=true:print_format=json`;
  const second = spawnSync(ffmpegBin, ['-hide_banner', '-nostats', '-y', '-i', rawPath, '-af', normFilter, '-ar', '48000', '-ac', '2', '-c:a', 'pcm_s16le', path.join(outputDir, 'campuran.wav')], {
    env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 180000, cwd: outputDir,
  });
  if (second.status !== 0) fail('AUDIO_LOUDNORM_PASS2', String(second.stderr || '').slice(-300));
  let outStats = measured;
  const m2 = String(second.stderr || '').match(/\{[\s\S]*?\}/g);
  if (m2) {
    try { outStats = JSON.parse(m2[m2.length - 1]); } catch (_) {}
  }
  try { fs.unlinkSync(rawPath); } catch (_) {}
  if (outStats.output_i !== undefined && Number(outStats.output_i) < -18.5) fail('AUDIO_TOO_QUIET', String(outStats.output_i));
  return { input_i: measured.input_i, input_tp: measured.input_tp, output_i: outStats.output_i ?? null, output_tp: outStats.output_tp ?? null, target: '-16 LUFS / -1.5 dBTP' };
}

// ---------- Subtitles ----------
function srtClock(t) {
  const ms = Math.max(0, Math.round(t * 1000));
  const h = Math.floor(ms / 3600000), m = Math.floor((ms % 3600000) / 60000), s = Math.floor((ms % 60000) / 1000), r = ms % 1000;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')},${String(r).padStart(3, '0')}`;
}
function assClock(t) {
  const cs = Math.max(0, Math.round(t * 100));
  const h = Math.floor(cs / 360000), m = Math.floor((cs % 360000) / 6000), s = Math.floor((cs % 6000) / 100), r = cs % 100;
  return `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}.${String(r).padStart(2, '0')}`;
}
function escapeAss(text) {
  return String(text).replace(/\\/g, '\\\\').replace(/\{/g, '\\{').replace(/\}/g, '\\}').replace(/\r?\n/g, '\\N');
}
function writeSubtitles() {
  const cues = timeline.cues || [];
  let srt = '';
  cues.forEach((c, i) => {
    srt += `${i + 1}\n${srtClock(c.start)} --> ${srtClock(c.end)}\n${c.lines.join('\n')}\n\n`;
  });
  fs.writeFileSync(path.join(outputDir, 'takarir.srt'), srt, 'utf8');
  const srtEnd = cues.length ? srtClock(cues[cues.length - 1].end) : '00:00:00,000';
  let lastEnd = 0;
  for (const c of cues) {
    if (c.start + 1e-6 < lastEnd || c.end <= c.start) fail('SRT_NOT_MONOTONIC');
    lastEnd = c.end;
  }
  const assHeader = `[Script Info]
ScriptType: v4.00+
PlayResX: ${W}
PlayResY: ${H}
WrapStyle: 0
ScaledBorderAndShadow: yes
YCbCr Matrix: TV.709

[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
Style: Kriukarta,DejaVu Sans,38,&H00EBF9FF,&H0034CBFF,&H002C1C21,&H002C1C21,-1,0,0,0,100,100,0,0,3,11,0,2,50,108,200,1

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
`;
  const events = cues.map((c) => {
    const lines = c.lines.map((line) => {
      const words = line.split(' ');
      if (words.length > 1) {
        const last = words.pop();
        return `${escapeAss(words.join(' '))} {\\c&H34CBFF&}${escapeAss(last)}{\\c&H00EBF9FF&}`;
      }
      return escapeAss(line);
    });
    return `Dialogue: 0,${assClock(c.start)},${assClock(c.end)},Kriukarta,,0,0,0,,${lines.join('\\N')}`;
  });
  fs.writeFileSync(path.join(outputDir, 'takarir.ass'), assHeader + events.join('\n') + '\n', 'utf8');
  return { cues: cues.length, srt_end: srtEnd };
}

// ---------- Visual render ----------
async function renderVideo(audioReport) {
  const K = require(path.join(assetRoot, '10_Studio', 'rig.js'));
  const canvas = createCanvas(W, H);
  const ctx = canvas.getContext('2d');
  const imgCache = new Map();
  const charCache = new Map();
  async function getImage(absPath, max = 80) {
    if (imgCache.has(absPath)) {
      const im = imgCache.get(absPath);
      imgCache.delete(absPath); imgCache.set(absPath, im);
      return im;
    }
    const im = await loadImage(fs.readFileSync(absPath));
    imgCache.set(absPath, im);
    while (imgCache.size > max) imgCache.delete(imgCache.keys().next().value);
    return im;
  }
  function candyImage() {
    const key = '__ext_permen__';
    if (imgCache.has(key)) return imgCache.get(key);
    const c = createCanvas(420, 420), x = c.getContext('2d');
    const colors = ['#ef4937', '#ffcb34', '#18ada2', '#348ac0', '#9b5fc7', '#ff7337'];
    const centers = [[210, 150], [130, 220], [290, 215], [160, 305], [275, 305]];
    centers.forEach(([cx, cy], idx) => {
      const col = colors[idx % colors.length];
      x.save(); x.translate(cx, cy); x.rotate((idx - 2) * 0.18);
      x.fillStyle = col; x.strokeStyle = '#211c2c'; x.lineWidth = 6;
      // wrapper triangles
      x.beginPath(); x.moveTo(-44, 0); x.lineTo(-76, -26); x.lineTo(-70, 26); x.closePath(); x.fill(); x.stroke();
      x.beginPath(); x.moveTo(44, 0); x.lineTo(76, -26); x.lineTo(70, 26); x.closePath(); x.fill(); x.stroke();
      // candy body
      x.beginPath(); x.roundRect(-52, -34, 104, 68, 30); x.fillStyle = col; x.fill(); x.stroke();
      x.save(); x.beginPath(); x.roundRect(-52, -34, 104, 68, 30); x.clip();
      x.strokeStyle = 'rgba(255,249,235,0.85)'; x.lineWidth = 10;
      for (let k = -60; k <= 60; k += 30) { x.beginPath(); x.moveTo(k - 20, -40); x.lineTo(k + 20, 40); x.stroke(); }
      x.restore();
      x.restore();
    });
    imgCache.set(key, c);
    return c;
  }
  const badge = await getImage(asset('01_Identitas/Kriukarta.png'), 120);
  const W_ = W, H_ = H;
  const rounded = (cx, cy, w, h, r, color) => {
    ctx.beginPath(); ctx.roundRect(cx - w / 2, cy - h / 2, w, h, r); ctx.fillStyle = color; ctx.fill();
  };
  const label = (text, cx, cy, size, color, maxw) => {
    ctx.font = `bold ${size}px "DejaVu Sans", sans-serif`;
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillStyle = color;
    ctx.fillText(text, cx, cy, maxw);
  };
  const drawImageCentered = (im, cx, cy, w) => {
    const h = im.height * w / im.width;
    ctx.drawImage(im, cx - w / 2, cy - h / 2, w, h);
  };
  function mouthIndexFromChar(ch) {
    if (!ch) return 1;
    const c = ch.toLowerCase();
    if ('a'.includes(c)) return 1;
    if ('ei'.includes(c)) return 2;
    if (c === 'o') return 3;
    if (c === 'u') return 4;
    if ('mbp'.includes(c)) return 5;
    if ('fv'.includes(c)) return 6;
    if ('l'.includes(c)) return 7;
    if ('sz'.includes(c)) return 8;
    if ('td'.includes(c)) return 9;
    return 1;
  }
  function mouthFor(actor, shot, frame, seg, narration) {
    if (!actor.speaking) return 0;
    const tFrame = frame / FPS;
    if (!seg || tFrame < seg.start_sec || tFrame >= seg.end_sec + 0.04) return 0;
    // check energy around this frame
    const base = Math.round(frame * SAMPLES_PER_FRAME);
    let peak = 0;
    for (let i = base; i < Math.min(TOTAL, base + SAMPLES_PER_FRAME); i += 8) peak = Math.max(peak, Math.abs(narration[i]));
    if (peak < 0.008) return 0;
    const rel = Math.max(0, tFrame - seg.start_sec);
    const al = seg.alignment;
    if (al && Array.isArray(al.characters) && al.characters.length && Array.isArray(al.character_start_times_seconds)) {
      for (let i = 0; i < al.characters.length; i++) {
        const s = al.character_start_times_seconds[i], e = al.character_end_times_seconds?.[i] ?? s + 0.05;
        if (rel >= s && rel < e) return mouthIndexFromChar(al.characters[i]);
      }
      return 1;
    }
    const shapes = [1, 2, 3, 1, 5, 1, 2, 4];
    return shapes[Math.floor(tFrame * 9) % shapes.length];
  }
  const samples = new Map();
  const shotByFrame = (f) => {
    for (let i = timeline.shots.length - 1; i >= 0; i--) {
      if (f >= timeline.shots[i].start_frame) return i;
    }
    return 0;
  };
  const segBySeq = new Map(timeline.segments.map((s) => [s.seq, s]));
  const voiceByRel = timeline.audio.voice_events;
  // Preload frames? Use narration PCM copy for mouth check
  const narration = decodePcm(path.join(outputDir, 'narasi.wav'));
  const shotToSeg = new Map(timeline.shots.map((s) => [s.seq, s.segment_seq]));
  const totalFrames = FRAMES;
  let lastProgress = -1;

  // ffmpeg clean encode process
  logProgress(14, 'encoding');
  const cleanPath = path.join(outputDir, 'video-bersih.mp4');
  const enc = spawn(ffmpegBin, [
    '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s:v', `${W}x${H}`, '-r', String(FPS), '-i', 'pipe:0',
    '-i', path.join(outputDir, 'campuran.wav'),
    '-map', '0:v:0', '-map', '1:a:0',
    '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-crf', '19', '-pix_fmt', 'yuv420p',
    '-c:a', 'aac', '-ar', '48000', '-ac', '2', '-b:a', '160k', '-movflags', '+faststart', cleanPath,
  ], { cwd: outputDir, env: mediaEnv, stdio: ['pipe', 'ignore', 'pipe'] });
  let encErr = '';
  enc.stderr.on('data', (d) => { encErr += String(d); if (encErr.length > 8000) encErr = encErr.slice(-4000); });
  const encClosed = once(enc, 'close');
  enc.stdin.on('error', () => {});
  let shotSaved = new Set();
  const storyFrames = [];

  try {
    for (let f = 0; f < totalFrames; f++) {
      const t = f / FPS;
      const shotIdx = shotByFrame(f);
      if (shotIdx !== shotToSeg.get(0) || true) { /* noop */ }
      const shot = timeline.shots[shotIdx];
      const segSeq = shotToSeg.get(shotIdx);
      const seg = segBySeq.get(segSeq);
      const localP = Math.max(0, Math.min(1, (f - shot.start_frame) / Math.max(1, shot.end_frame_exclusive - shot.start_frame)));
      const camP = easeInOutCubic(localP);
      const cam = shot.camera;
      const camZ = cam.awal.z + (cam.akhir.z - cam.awal.z) * camP;
      const camX = cam.awal.x + (cam.akhir.x - cam.awal.x) * camP;
      const camY = cam.awal.y + (cam.akhir.y - cam.awal.y) * camP;

      // background
      const bg = await getImage(asset(shot.plate.background_file), 30);
      const dw = W * camZ, dh = H * camZ;
      ctx.drawImage(bg, W / 2 - dw / 2 + camX, H / 2 - dh / 2 + camY, dw, dh);
      ctx.fillStyle = 'rgba(33,28,44,0.17)';
      ctx.fillRect(0, 0, W, H);

      // logo top-left
      drawImageCentered(badge, 166, 78, 232);

      // title card first 3 seconds
      if (t < 3.0) {
        const title = timeline.title || '';
        let lines = [title];
        if (title.length > 26) {
          const words = title.split(/\s+/);
          let a = '', b = '';
          for (const w of words) {
            if (!a) a = w;
            else if ((a + ' ' + w).length <= 26) a += ' ' + w;
            else b += (b ? ' ' : '') + w;
          }
          lines = b ? [a, b.slice(0, 26)] : [a];
        }
        const pillH = lines.length > 1 ? 104 : 78;
        rounded(W / 2, 182, 600, pillH, 24, '#034E53');
        lines.forEach((line, i) => label(line, W / 2, 182 + (lines.length > 1 ? (i === 0 ? -21 : 21) : 0), lines.length > 1 ? 32 : 38, '#FFF9EB', 552));
      }

      // actors
      const together = shot.actors.length > 1;
      const hasProp = shot.props && shot.props.length > 0;
      for (const actor of shot.actors) {
        const isPet = actor.id >= 25;
        const motionIdx = Math.max(0, K.motions.indexOf(actor.motion));
        const emoIdx = Math.max(0, K.emo.indexOf(actor.emotion));
        const viewIdx = Math.max(0, K.views.indexOf(actor.view));
        const clIdx = Math.max(0, K.wear.indexOf(actor.wear || 'harian'));
        const mIdx = isPet && ![0, 1, 4, 8, 22, 34].includes(motionIdx) ? 0 : motionIdx;
        const travel = [1, 2, 26].includes(mIdx) || ['jalan', 'lari', 'kabur', 'mengendap'].includes(actor.motion);
        const speed = mIdx === 2 || actor.motion === 'lari' || actor.motion === 'kabur' ? 1.65 : travel ? 1.08 : 0.78;
        const phase = ((t * speed + actor.id * 0.113) % 1 + 1) % 1;
        const phaseQ = Math.floor(phase * 20) / 20;
        const talk = mouthFor(actor, shot, f, seg, narration);
        const blink = ((f + actor.id * 19) % 83) < 3;
        const opts = {
          m: mIdx, t: phaseQ, em: emoIdx, v: viewIdx, cl: clIdx,
          talk, blink, tools: !hasProp,
        };
        const ck = JSON.stringify([actor.id, opts]);
        let im = charCache.get(ck);
        if (!im) {
          const rawSvg = (isPet ? K.pet(actor.id - 25, opts) : K.human(actor.id, opts));
          let svg = K.svg(rawSvg)
            .replace('width="400" height="520"', 'width="800" height="1040"')
            .replaceAll('#effffe1c', '#effffe" fill-opacity="0.11');
          im = await loadImage(Buffer.from(svg));
          charCache.set(ck, im);
          if (charCache.size > 180) charCache.delete(charCache.keys().next().value);
        }
        // subtle horizontal travel while walking
        let xx = actor.x;
        if (travel) {
          const shift = (easeInOutCubic(localP) - 0.5) * (together ? 46 : 110);
          xx += shift;
        }
        // shadow
        ctx.beginPath();
        ctx.ellipse(xx, actor.y + 6, 70 * actor.scale, 11 * actor.scale, 0, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(23,15,39,0.34)';
        ctx.fill();
        const imgW = 400 * actor.scale, imgH = 520 * actor.scale;
        ctx.drawImage(im, xx - imgW / 2, actor.y - 457 * actor.scale, imgW, imgH);
      }

      // props
      if (hasProp) {
        for (const p of shot.props) {
          if (f < p.at_frame) continue;
          const age = (f - p.at_frame) / Math.max(1, 10);
          const pop = 0.65 + 0.35 * easeInOutCubic(Math.min(1, age));
          const cx = together ? 360 : 505;
          const cy = together ? 360 : 375;
          if (p.asset === 'ext/permen') {
            const c = candyImage();
            const s = (together ? 190 : 235) * pop;
            ctx.drawImage(c, cx - s / 2, cy - s / 2, s, s);
          } else if (p.file) {
            const im = await getImage(asset(p.file + '.png'), 60);
            const maxW = (together ? 158 : 205) * pop;
            const ratio = Math.min(maxW / im.width, (together ? 175 : 225) * pop / im.height, 1.8);
            const w = im.width * ratio, h = im.height * ratio;
            ctx.drawImage(im, cx - w / 2, cy - h / 2, w, h);
          }
        }
      }

      // effects
      if (shot.effects && shot.effects.length) {
        for (const fx of shot.effects) {
          if (f < fx.at_frame) continue;
          const age = (f - fx.at_frame) / FPS;
          if (age > 1.35) continue;
          if (!fx.file) continue;
          const im = await getImage(asset(fx.file + '.png'), 60);
          const pop = 0.6 + 0.4 * easeInOutCubic(Math.min(1, age * 5));
          const cx = together ? 515 : 545, cy = 315;
          const w = 160 * pop;
          const h = im.height * w / im.width;
          ctx.globalAlpha = age > 1.0 ? Math.max(0, 1 - (age - 1.0) / 0.35) : 1;
          ctx.drawImage(im, cx - w / 2, cy - h / 2, w, h);
          ctx.globalAlpha = 1;
        }
      }

      // poster, shot stills, storyboard sample
      if (f === Math.min(18, totalFrames - 1)) {
        fs.writeFileSync(path.join(outputDir, 'sampul.jpg'), canvas.toBuffer('image/jpeg', 92));
      }
      if (!shotSaved.has(shotIdx)) {
        shotSaved.add(shotIdx);
        const mid = Math.min(shot.end_frame_exclusive - 1, Math.floor((shot.start_frame + shot.end_frame_exclusive) / 2));
        if (f >= mid) {
          const buf = canvas.toBuffer('image/jpeg', 86);
          const name = `shot-${String(shotIdx + 1).padStart(3, '0')}.jpg`;
          fs.writeFileSync(path.join(outputDir, name), buf);
          storyFrames.push({ shot: shotIdx + 1, buf });
        }
      }
      // if a shot was never sampled because mid already passed? ensure sampling at last frame of shot
      if (f === shot.end_frame_exclusive - 1 && !shotSaved.has(shotIdx + 1000)) {
        const name = `shot-${String(shotIdx + 1).padStart(3, '0')}.jpg`;
        if (!fs.existsSync(path.join(outputDir, name))) {
          const buf = canvas.toBuffer('image/jpeg', 86);
          fs.writeFileSync(path.join(outputDir, name), buf);
          storyFrames.push({ shot: shotIdx + 1, buf });
        }
        shotSaved.add(shotIdx + 1000);
      }

      // write raw frame
      const frameBuf = Buffer.from(canvas.data());
      if (enc.stdin.destroyed) fail('FFMPEG_PIPE');
      if (!enc.stdin.write(frameBuf)) {
        await Promise.race([
          once(enc.stdin, 'drain'),
          new Promise((_, bad) => {
            const timer = setTimeout(() => bad(new Error('FFMPEG_TIMEOUT')), 30000);
            timer.unref();
            enc.stdin.once('drain', () => clearTimeout(timer));
          }),
        ]);
      }
      const pct = 14 + Math.floor((f / totalFrames) * 68);
      if (pct !== lastProgress && (pct % 2 === 0)) {
        lastProgress = pct;
        logProgress(pct, 'encoding');
      }
    }
    enc.stdin.end();
    const [code] = await encClosed;
    if (code !== 0) fail('FFMPEG_ENCODE', encErr.slice(-400));
  } catch (e) {
    try { enc.kill('SIGKILL'); } catch (_) {}
    throw e;
  }

  // storyboard contact sheet
  if (storyFrames.length) {
    const cols = 5, cellW = 180, cellH = 320, labelH = 22;
    const rows = Math.ceil(storyFrames.length / cols);
    const sheet = createCanvas(cols * cellW, rows * (cellH + labelH));
    const sx = sheet.getContext('2d');
    sx.fillStyle = '#FFF9EB'; sx.fillRect(0, 0, sheet.width, sheet.height);
    for (let i = 0; i < storyFrames.length; i++) {
      const im = await loadImage(storyFrames[i].buf);
      const cx = (i % cols) * cellW, cy = Math.floor(i / cols) * (cellH + labelH);
      sx.drawImage(im, cx, cy, cellW, cellH);
      sx.fillStyle = '#034E53'; sx.fillRect(cx, cy + cellH, cellW, labelH);
      sx.fillStyle = '#FFF9EB'; sx.font = 'bold 13px "DejaVu Sans", sans-serif'; sx.textAlign = 'center'; sx.textBaseline = 'middle';
      sx.fillText('Shot ' + storyFrames[i].shot, cx + cellW / 2, cy + cellH + labelH / 2);
    }
    fs.writeFileSync(path.join(outputDir, 'storyboard.jpg'), sheet.toBuffer('image/jpeg', 88));
  }

  // burn subtitles
  logProgress(84, 'encoding');
  runSync(ffmpegBin, [
    '-v', 'error', '-y', '-i', 'video-bersih.mp4', '-vf', 'ass=takarir.ass',
    '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-crf', '19', '-pix_fmt', 'yuv420p',
    '-c:a', 'copy', '-movflags', '+faststart', 'video.mp4',
  ], { cwd: outputDir, timeout: 300000 });

  // QC
  logProgress(92, 'verifying');
  const probe = (file) => {
    const out = runSync(ffprobeBin, ['-v', 'error', '-show_entries', 'format=duration,size,bit_rate:stream=index,codec_type,codec_name,width,height,r_frame_rate,avg_frame_rate,nb_frames,duration,sample_rate,channels', '-of', 'json', file], { cwd: outputDir });
    return JSON.parse(out);
  };
  const cleanInfo = probe('video-bersih.mp4');
  const capInfo = probe('video.mp4');
  const v = capInfo.streams.find((s) => s.codec_type === 'video');
  const a = capInfo.streams.find((s) => s.codec_type === 'audio');
  const checks = {};
  const qcErrors = [];
  const check = (name, ok, detail) => { checks[name] = { ok: !!ok, detail }; if (!ok) qcErrors.push(name); };
  check('video_h264', v && v.codec_name === 'h264', v && v.codec_name);
  check('audio_aac', a && a.codec_name === 'aac', a && a.codec_name);
  check('resolution', v && v.width === W && v.height === H, v ? `${v.width}x${v.height}` : null);
  check('fps_constant', v && (v.r_frame_rate === `${FPS}/1` || v.avg_frame_rate === `${FPS}/1`), v ? `${v.r_frame_rate}/${v.avg_frame_rate}` : null);
  check('frame_count', v && Number(v.nb_frames) === totalFrames, v ? `${v.nb_frames} vs ${totalFrames}` : null);
  const vd = Number(v && v.duration), ad = Number(a && a.duration);
  check('av_duration_sync', Number.isFinite(vd) && Number.isFinite(ad) && Math.abs(vd - ad) <= 0.12, `${vd} vs ${ad}`);
  check('duration_matches_timeline', Math.abs(Number(vd) - timeline.duration_sec) <= 0.15, `${vd} vs ${timeline.duration_sec}`);
  check('audio_stereo_48k', a && Number(a.sample_rate) === 48000 && Number(a.channels) === 2, a ? `${a.sample_rate}/${a.channels}` : null);
  // full decode
  let decodeOk = true, decodeErr = '';
  for (const file of ['video.mp4', 'video-bersih.mp4']) {
    const r = spawnSync(ffmpegBin, ['-v', 'error', '-xerror', '-i', file, '-f', 'null', '-'], { env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 300000, cwd: outputDir });
    if (r.status !== 0) { decodeOk = false; decodeErr += `${file}: ${String(r.stderr || '').slice(-200)} `; }
  }
  check('full_decode', decodeOk, decodeOk ? 'ok' : decodeErr);
  check('files_exist', ['video.mp4', 'video-bersih.mp4', 'sampul.jpg', 'takarir.srt', 'narasi.wav', 'campuran.wav', 'timeline.json', 'storyboard.jpg'].every((f) => fs.existsSync(path.join(outputDir, f))), 'core artifacts');
  check('audio_loudness', audioReport && audioReport.input_i !== '-inf', audioReport ? `${audioReport.input_i} -> ${audioReport.output_i || '?'} LUFS` : null);
  const qc = {
    ok: qcErrors.length === 0,
    revision_id: job.revision_id || null,
    generated_at: new Date().toISOString(),
    fps: FPS, width: W, height: H, frames: totalFrames, duration_sec: timeline.duration_sec,
    checks, errors: qcErrors,
    video: { stream: v, format: capInfo.format },
    clean_video: { stream: cleanInfo.streams.find((s) => s.codec_type === 'video'), format: cleanInfo.format },
    audio: { stream: a, loudness: audioReport, format: capInfo.format },
    pipeline: { ffmpeg: job.ffmpeg_version || null, node: process.version, canvas: '0.1.100', font: 'DejaVu Sans', engine: 'kriukarta-2d-v1' },
  };
  fs.writeFileSync(path.join(outputDir, 'qc.json'), JSON.stringify(qc, null, 2));
  if (!qc.ok) fail('QC_FAILED', qcErrors.join(','));
  logProgress(100, 'verifying');
  return { qc, cleanInfo, capInfo };
}

async function main() {
  const started = Date.now();
  try {
    fs.writeFileSync(path.join(outputDir, 'timeline.json'), JSON.stringify(timeline, null, 2));
    const audioReport = mixAudio();
    logProgress(12, 'mixing');
    const subtitleInfo = writeSubtitles();
    const { qc } = await renderVideo(audioReport);
    const files = fs.readdirSync(outputDir).sort();
    const summary = {
      ok: true,
      output_dir: outputDir,
      files,
      frames: FRAMES,
      duration_sec: timeline.duration_sec,
      subtitles: subtitleInfo,
      audio: audioReport,
      qc_ok: qc.ok,
      elapsed_ms: Date.now() - started,
    };
    process.stdout.write(JSON.stringify(summary) + '\n');
  } catch (e) {
    process.stderr.write(`ERROR ${e && e.code ? e.code : 'RENDER_FAILED'} ${e && e.message ? String(e.message).slice(0, 500) : ''}\n`);
    process.exit(1);
  }
}
main();
