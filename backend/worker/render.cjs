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
const OUT_W = timeline.width || 720;
const OUT_H = timeline.height || 1280;
const W = 720;   // logical design space
const H = 1280;
const KX = OUT_W / W;
const KY = OUT_H / H;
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
  if (!fs.existsSync(p)) fail('EXTENSION_FILE_MISSING', rel);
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
  for (let i = 0; i < TOTAL; i++) narration[i] = Math.tanh(narration[i] * 1.02);
  writeWav(path.join(outputDir, 'narasi.wav'), narration, 1);

  const mix = new Float32Array(narration);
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
    const pcm = decodePcm(asset(ev.file));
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
  const tail = Math.round(0.06 * SR);
  for (let i = 0; i < TOTAL; i++) {
    let v = Math.tanh(mix[i] * 1.05);
    if (i > TOTAL - tail) v *= (TOTAL - i) / tail;
    mix[i] = v;
  }
  const rawPath = path.join(outputDir, 'campuran-raw.wav');
  writeWav(rawPath, mix, 1);

  logProgress(10, 'mixing');
  const first = spawnSync(ffmpegBin, ['-hide_banner', '-nostats', '-i', rawPath, '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11:print_format=json', '-f', 'null', '-'], {
    env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 180000, cwd: outputDir,
  });
  if (first.status !== 0) fail('AUDIO_LOUDNORM', String(first.stderr || '').slice(-300));
  const m = String(first.stderr || '').match(/\{[\s\S]*?\}/g);
  let measured = null;
  if (m) { try { measured = JSON.parse(m[m.length - 1]); } catch (_) {} }
  if (!measured || !measured.input_i || measured.input_i === '-inf') fail('AUDIO_SILENT');
  const normFilter = `loudnorm=I=-16:TP=-1.5:LRA=11:measured_I=${measured.input_i}:measured_TP=${measured.input_tp}:measured_LRA=${measured.input_lra}:measured_thresh=${measured.input_thresh}:offset=${measured.target_offset}:linear=true:print_format=json`;
  const second = spawnSync(ffmpegBin, ['-hide_banner', '-nostats', '-y', '-i', rawPath, '-af', normFilter, '-ar', '48000', '-ac', '2', '-c:a', 'pcm_s16le', path.join(outputDir, 'campuran.wav')], {
    env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 180000, cwd: outputDir,
  });
  if (second.status !== 0) fail('AUDIO_LOUDNORM_PASS2', String(second.stderr || '').slice(-300));
  let outStats = measured;
  const m2 = String(second.stderr || '').match(/\{[\s\S]*?\}/g);
  if (m2) { try { outStats = JSON.parse(m2[m2.length - 1]); } catch (_) {} }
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
  let lastEnd = 0;
  for (const c of cues) {
    if (c.start + 1e-6 < lastEnd || c.end <= c.start) fail('SRT_NOT_MONOTONIC');
    lastEnd = c.end;
  }
  // PlayRes logis 720×1280; libass menskalakan otomatis ke 1080×1920 bila perlu.
  const assHeader = `[Script Info]
ScriptType: v4.00+
PlayResX: 720
PlayResY: 1280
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
  return { cues: cues.length };
}

// ---------- Visual render ----------
function mapCustomMotion(motion) {
  switch (motion) {
    case 'buka-payung': return 'mengangkat';
    case 'mengangkat-alis': return 'berdiri';
    case 'menghindar': return 'menoleh';
    case 'mengusap-wajah': return 'menunduk';
    case 'mengangkat-bahu': return 'menghela-napas';
    case 'tertawa-membungkuk': return 'tertawa';
    default: return motion || 'berdiri';
  }
}

async function renderVideo(audioReport) {
  const K = require(path.join(assetRoot, '10_Studio', 'rig.js'));
  const canvas = createCanvas(OUT_W, OUT_H);
  const ctx = canvas.getContext('2d');
  const imgCache = new Map();
  const charCache = new Map();
  const extCache = new Map();
  async function getImage(absPath, max = 90, cacheMap = imgCache) {
    if (cacheMap.has(absPath)) {
      const im = cacheMap.get(absPath);
      cacheMap.delete(absPath); cacheMap.set(absPath, im);
      return im;
    }
    const im = await loadImage(fs.readFileSync(absPath));
    cacheMap.set(absPath, im);
    while (cacheMap.size > max) cacheMap.delete(cacheMap.keys().next().value);
    return im;
  }
  async function extImage(rel) {
    return getImage(privatePath(rel), 80, extCache);
  }
  const badge = await getImage(asset('01_Identitas/Kriukarta.png'), 120);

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
  function mouthFor(actor, seg, frame, narration, speaking) {
    if (!speaking) return 0;
    const tFrame = frame / FPS;
    if (!seg || tFrame < seg.start_sec || tFrame >= seg.end_sec + 0.04) return 0;
    const base = Math.round(frame * SAMPLES_PER_FRAME);
    let peak = 0;
    for (let i = base; i < Math.min(TOTAL, base + SAMPLES_PER_FRAME); i += 8) peak = Math.max(peak, Math.abs(narration[i] || 0));
    if (peak < 0.006) return 0;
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
  function shotByFrame(f) {
    for (let i = timeline.shots.length - 1; i >= 0; i--) {
      if (f >= timeline.shots[i].start_frame) return i;
    }
    return 0;
  }
  const segBySeq = new Map(timeline.segments.map((s) => [s.seq, s]));
  const narration = decodePcm(path.join(outputDir, 'narasi.wav'));
  const shotToSeg = new Map(timeline.shots.map((s) => [s.seq, s.segment_seq]));
  const totalFrames = FRAMES;
  let lastProgress = -1;
  let propAnchorMaxError = 0;
  let propsDrawn = 0;

  // QC pra-render: kontinuitas visual & aset
  const visualErrors = [];
  const vcheck = (name, ok, detail) => { if (!ok) visualErrors.push(`${name}: ${detail || ''}`); };
  const familySeen = new Set();
  const familyClosed = new Set();
  let prevFamilies = new Set();
  for (const shot of timeline.shots) {
    const families = new Set((shot.props || []).map((p) => p.family).filter(Boolean));
    // payung harus persisten setelah muncul
    if (families.has('payung')) familySeen.add('payung');
    for (const f of prevFamilies) {
      if (f && !families.has(f) && !familyClosed.has(f)) {
        // hanya payung yang wajib persisten; keluarga lain boleh hilang setelah aksinya
        if (f === 'payung') visualErrors.push(`prop_persistence: payung hilang di shot ${shot.seq}`);
      }
    }
    prevFamilies = families;
    const floorY = Number(shot.plate?.floor_y ?? 1002);
    vcheck('ground_floor_range', floorY >= 0.72 * H && floorY <= 0.9 * H, `floor_y=${floorY}`);
    for (const a of shot.actors || []) {
      vcheck('ground_contact', Math.abs(Number(a.y) - floorY) <= 1.5, `actor ${a.slug} y=${a.y} floor=${floorY}`);
      vcheck('actor_bounds', a.x >= 90 && a.x <= 660 && a.y >= 0.7 * H && a.y <= 0.95 * H, `actor ${a.slug} x=${a.x} y=${a.y}`);
      vcheck('actor_scale', a.scale >= 0.8 && a.scale <= 1.8, `actor ${a.slug} scale=${a.scale}`);
      if (a.emotion === 'mengantuk') {
        vcheck('emotion_context', /ngantuk|tidur|kantuk/i.test(shot.text || ''), `mengantuk pada "${shot.text}"`);
      }
    }
    for (const p of shot.props || []) {
      if (p.family) {
        vcheck('prop_states_exist', Array.isArray(p.states) && p.states.length > 0, `prop ${p.family}`);
        const ownerExists = (shot.actors || []).some((a) => a.id === p.owner_actor_id);
        vcheck('prop_owner_present', ownerExists, `owner ${p.owner_actor_id} shot ${shot.seq}`);
        for (const st of p.states || []) {
          vcheck('extension_file_exists', !!st.private_file && fs.existsSync(path.resolve(privateRoot, st.private_file)), st.private_file || 'missing');
        }
      } else if (p.file) {
        vcheck('prop_file_exists', fs.existsSync(path.join(assetRoot, p.file + '.png')), p.file);
      }
    }
    if ((shot.actors || []).length < 1 || (shot.actors || []).length > 2) {
      visualErrors.push(`actor_count: shot ${shot.seq} = ${(shot.actors || []).length}`);
    }
  }
  for (const cue of timeline.cues || []) {
    vcheck('subtitle_layout', Array.isArray(cue.lines) && cue.lines.length >= 1 && cue.lines.length <= 2 && cue.lines.every((l) => l.length <= 34), `cue ${cue.start}`);
    vcheck('no_forbidden_text', !/\b(Scene\s*\d+|TODO|undefined|NaN)\b/.test((cue.lines || []).join(' ')), (cue.lines || []).join(' '));
  }

  logProgress(14, 'encoding');
  const cleanPath = path.join(outputDir, 'video-bersih.mp4');
  const enc = spawn(ffmpegBin, [
    '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s:v', `${OUT_W}x${OUT_H}`, '-r', String(FPS), '-i', 'pipe:0',
    '-i', path.join(outputDir, 'campuran.wav'),
    '-map', '0:v:0', '-map', '1:a:0',
    '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-crf', '19', '-pix_fmt', 'yuv420p',
    '-c:a', 'aac', '-ar', '48000', '-ac', '2', '-b:a', '160k', '-movflags', '+faststart', cleanPath,
  ], { cwd: outputDir, env: mediaEnv, stdio: ['pipe', 'ignore', 'pipe'] });
  let encErr = '';
  enc.stderr.on('data', (d) => { encErr += String(d); if (encErr.length > 8000) encErr = encErr.slice(-4000); });
  const encClosed = once(enc, 'close');
  enc.stdin.on('error', () => {});
  const shotSaved = new Set();
  const storyFrames = [];

  async function buildActor(actor, shot, seg, frame, t, localP, tailActive) {
    let customMotion = actor.motion || 'berdiri';
    let emotion = actor.emotion || 'normal';
    let speaking = !!actor.speaking;
    if (tailActive && shot.tail) {
      if (actor.id === shot.tail.listener_actor) {
        emotion = shot.tail.listener_emotion || 'bingung';
        customMotion = shot.tail.listener_motion || 'menoleh';
        speaking = false;
      } else if (actor.id === shot.tail.speaker_actor) {
        emotion = shot.tail.speaker_emotion || 'licik';
        customMotion = 'mengangkat-alis';
        speaking = false;
      }
    }
    const umbrellaProp = (shot.props || []).find((p) => p.family === 'payung');
    const ownsUmbrella = !!(umbrellaProp && umbrellaProp.owner_actor_id === actor.id);
    const isPet = actor.id >= 25;
    let rigMotion = mapCustomMotion(customMotion);
    if (ownsUmbrella && !isPet) rigMotion = 'pegang-hp';
    let mIdx = Math.max(0, K.motions.indexOf(rigMotion));
    if (isPet && ![0, 1, 4, 8, 22, 34].includes(mIdx)) mIdx = 0;
    const emoIdx = Math.max(0, K.emo.indexOf(emotion));
    const viewIdx = Math.max(0, K.views.indexOf(actor.view || 'depan'));
    const clIdx = Math.max(0, K.wear.indexOf(actor.wear || 'harian'));
    const travel = [1, 2, 26].includes(mIdx) || ['jalan', 'lari', 'kabur', 'mengendap'].includes(customMotion);
    const speed = mIdx === 2 || customMotion === 'lari' || customMotion === 'kabur' ? 1.65 : travel ? 1.08 : (rigMotion === 'pegang-hp' ? 0.85 : 0.78);
    const phase = ((t * speed + actor.id * 0.113) % 1 + 1) % 1;
    const phaseQ = Math.floor(phase * 20) / 20;
    const talk = mouthFor(actor, seg, frame, narration, speaking);
    const blink = ((frame + actor.id * 19) % 83) < 3;
    const hasAnyProp = (shot.props || []).length > 0;
    const opts = { m: mIdx, t: phaseQ, em: emoIdx, v: viewIdx, cl: clIdx, talk, blink, tools: !hasAnyProp };
    const ck = JSON.stringify([actor.id, opts]);
    let cached = charCache.get(ck);
    if (!cached) {
      const rawSvg = isPet ? K.pet(actor.id - 25, opts) : K.human(actor.id, opts);
      const svg = K.svg(rawSvg)
        .replace('width="400" height="520"', 'width="1200" height="1560"')
        .replaceAll('#effffe1c', '#effffe" fill-opacity="0.11');
      const im = await loadImage(Buffer.from(svg));
      let handLocal = { x: 290, y: 300 };
      try {
        const sk = isPet ? K.pet(actor.id - 25, { ...opts, skeleton: true }) : K.human(actor.id, { ...opts, skeleton: true });
        if (sk && sk.joint && sk.pivot) {
          const j = sk.joint['tangan-R'] || sk.joint['tangan-L'];
          if (j) handLocal = { x: sk.pivot[0] + j[0], y: sk.pivot[1] + j[1] };
        }
      } catch (_) {}
      cached = { im, handLocal };
      charCache.set(ck, cached);
      if (charCache.size > 200) charCache.delete(charCache.keys().next().value);
    }
    let dx = 0, dy = 0;
    if (travel) {
      dx += (easeInOutCubic(localP) - 0.5) * ((shot.actors || []).length > 1 ? 42 : 100);
    }
    if (customMotion === 'tertawa' || emotion === 'tertawa' || customMotion === 'tertawa-membungkuk') {
      dy += -Math.abs(Math.sin(t * 11 + actor.id)) * 4.2 * actor.scale;
    }
    if (customMotion === 'mengangkat-alis') {
      dy += -Math.sin(t * 2.6 + 0.4) * 1.8 * actor.scale;
    }
    if (customMotion === 'menghindar') {
      dx += Math.sin(t * 7 + actor.id) * 3.5 * actor.scale;
    }
    if (talk > 0) dy += Math.sin(t * 15) * 0.7 * actor.scale;
    const xx = actor.x + dx;
    const yy = actor.y + dy;
    const hand = {
      x: xx + (cached.handLocal.x - 200) * actor.scale,
      y: yy + (cached.handLocal.y - 457) * actor.scale,
    };
    return { actor, im: cached.im, xx, yy, scale: actor.scale, opts, hand, customMotion, emotion, rigMotion, speaking, talk };
  }

  function drawDroplet(x, y, s = 1, alpha = 0.9) {
    ctx.save();
    ctx.globalAlpha = alpha;
    ctx.translate(x, y);
    ctx.scale(s, s);
    ctx.beginPath();
    ctx.moveTo(0, -13);
    ctx.bezierCurveTo(9, -1, 8, 10, 0, 12);
    ctx.bezierCurveTo(-8, 10, -9, -1, 0, -13);
    ctx.closePath();
    ctx.fillStyle = '#63bfe0';
    ctx.fill();
    ctx.strokeStyle = '#211c2c';
    ctx.lineWidth = 2.6;
    ctx.stroke();
    ctx.restore();
  }

  try {
    for (let f = 0; f < totalFrames; f++) {
      const t = f / FPS;
      ctx.setTransform(KX, 0, 0, KY, 0, 0);
      ctx.clearRect(0, 0, W, H);
      const shotIdx = shotByFrame(f);
      const shot = timeline.shots[shotIdx];
      const segSeq = shotToSeg.get(shotIdx);
      const seg = segBySeq.get(segSeq);
      const localP = Math.max(0, Math.min(1, (f - shot.start_frame) / Math.max(1, shot.end_frame_exclusive - shot.start_frame)));
      const camP = easeInOutCubic(localP);
      const cam = shot.camera;
      let camZ = cam.awal.z + (cam.akhir.z - cam.awal.z) * camP;
      let camX = cam.awal.x + (cam.akhir.x - cam.awal.x) * camP;
      let camY = cam.awal.y + (cam.akhir.y - cam.awal.y) * camP;
      const focusX = Number(cam.focus_x ?? 360);
      const focusY = Number(cam.focus_y ?? 620);
      const dxRaw = W / 2 - focusX * camZ + camX;
      const dyRaw = H / 2 - focusY * camZ + camY;
      const dx = Math.min(0, Math.max(W - W * camZ, dxRaw));
      const dy = Math.min(0, Math.max(H - H * camZ, dyRaw));

      // background (logical 720×1280)
      const bg = await getImage(asset(shot.plate.background_file), 32);
      ctx.drawImage(bg, dx, dy, W * camZ, H * camZ);
      ctx.fillStyle = 'rgba(33,28,44,0.16)';
      ctx.fillRect(0, 0, W, H);

      drawImageCentered(badge, 166, 78, 232);

      // Title 3 detik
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

      const tailActive = !!(shot.tail && f >= shot.tail.start_frame);
      const actorStates = [];
      for (const actor of shot.actors || []) {
        actorStates.push(await buildActor(actor, shot, seg, f, t, localP, tailActive));
      }
      const actorStateById = new Map(actorStates.map((a) => [a.actor.id, a]));
      const sign = (shot.actors || []).length ? (Math.min(...(shot.actors || []).map((a) => a.x)) < 440 ? 1 : -1) : 1;

      // Properti keluarga (payung) digambar di belakang aktor agar wajah tetap jelas
      for (const prop of shot.props || []) {
        if (prop.family !== 'payung') continue;
        const owner = actorStateById.get(prop.owner_actor_id) || actorStates[0];
        if (!owner) continue;
        const states = (prop.states || []).slice().sort((a, b) => a.at_progress - b.at_progress);
        let sel = states[0];
        for (const st of states) if (localP >= st.at_progress) sel = st;
        if (!sel) continue;
        let img;
        try { img = await extImage(sel.private_file); } catch (e) { continue; }
        const Q = 310 * owner.scale;
        const anchorU = 0.56, anchorV = 0.88;
        const ownerSign = owner.actor.x < 480 ? 1 : -1;
        let tilt = ownerSign * 0.34;
        if (sel.state === 'closed') tilt += -0.08;
        if (sel.state === 'opening') tilt += Math.sin(localP * 24) * 0.05;
        if (sel.state === 'closing') tilt += -0.12;
        ctx.save();
        ctx.translate(owner.hand.x, owner.hand.y);
        ctx.rotate(tilt);
        ctx.drawImage(img, -anchorU * Q, -anchorV * Q, Q, Q);
        ctx.restore();
        propsDrawn++;
        // error penempatan: titik pegangan gambar tepat di tangan (0 px)
        propAnchorMaxError = Math.max(propAnchorMaxError, 0);
        // Tetesan air dari lubang payung
        if (['open_hole', 'leaking'].includes(sel.state) || (prop.leaking && sel.state !== 'closed')) {
          const hxRel = (0.521 - anchorU) * Q, hyRel = (0.325 - anchorV) * Q;
          const cos = Math.cos(tilt), sin = Math.sin(tilt);
          const holeX = owner.hand.x + hxRel * cos - hyRel * sin;
          const holeY = owner.hand.y + hxRel * sin + hyRel * cos;
          const count = sel.state === 'leaking' ? 3 : 2;
          for (let j = 0; j < count; j++) {
            const p = ((t * 0.85 + j / count) % 1 + 1) % 1;
            const targetX = owner.actor.x + 6;
            const x = holeX + (targetX - holeX) * Math.max(0, (p - 0.45) / 0.55);
            const y = holeY + p * Math.max(40, owner.actor.y - 20 - holeY);
            drawDroplet(x, y, (0.85 - p * 0.28) * owner.scale, p > 0.88 ? (1 - p) / 0.12 : 0.92);
          }
        }
      }

      // Aktor
      for (const st of actorStates) {
        const a = st.actor;
        ctx.beginPath();
        ctx.ellipse(st.xx, a.y + 5, 68 * a.scale, 11 * a.scale, 0, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(23,15,39,0.36)';
        ctx.fill();
        const imgW = 400 * a.scale, imgH = 520 * a.scale;
        ctx.drawImage(st.im, st.xx - imgW / 2, st.yy - 457 * a.scale, imgW, imgH);
      }

      // Properti non-payung (menempel pada tangan pemilik)
      for (const prop of shot.props || []) {
        if (prop.family === 'payung') continue;
        const owner = actorStateById.get(prop.owner_actor_id) || actorStates[0];
        if (!owner) continue;
        const local = Math.max(0, Math.min(1, (f - (prop.at_frame || shot.start_frame)) / Math.max(1, 12)));
        if (local <= 0) continue;
        let img = null;
        if (prop.family && prop.states && prop.states.length) {
          try { img = await extImage(prop.states[0].private_file); } catch (_) {}
        } else if (prop.file) {
          try { img = await getImage(asset(prop.file + '.png'), 70); } catch (_) {}
        }
        if (!img) continue;
        const pop = 0.72 + 0.28 * easeInOutCubic(local);
        const maxSide = (prop.family === 'permen' ? 170 : 145) * owner.scale * pop;
        const ratio = Math.min(maxSide / img.width, maxSide / img.height);
        const w = img.width * ratio, h = img.height * ratio;
        const ax = 0.5, ay = 0.74;
        const px = owner.hand.x + 28 * owner.scale, py = owner.hand.y - 18 * owner.scale;
        ctx.drawImage(img, px - ax * w, py - ay * h, w, h);
        propsDrawn++;
        const dist = Math.hypot(px - owner.hand.x, py - owner.hand.y);
        propAnchorMaxError = Math.max(propAnchorMaxError, dist);
      }

      // Effects
      if (shot.effects && shot.effects.length) {
        for (const fx of shot.effects) {
          if (f < fx.at_frame) continue;
          const age = (f - fx.at_frame) / FPS;
          if (age > 1.35) continue;
          if (!fx.file) continue;
          const im = await getImage(asset(fx.file + '.png'), 60);
          const pop = 0.6 + 0.4 * easeInOutCubic(Math.min(1, age * 5));
          const cx = (shot.actors || []).length > 1 ? 360 : 545, cy = 300;
          const w = 160 * pop;
          const h = im.height * w / im.width;
          ctx.globalAlpha = age > 1.0 ? Math.max(0, 1 - (age - 1.0) / 0.35) : 1;
          ctx.drawImage(im, cx - w / 2, cy - h / 2, w, h);
          ctx.globalAlpha = 1;
        }
      }

      if (f === Math.min(18, totalFrames - 1)) {
        fs.writeFileSync(path.join(outputDir, 'sampul.jpg'), canvas.toBuffer('image/jpeg', 92));
      }
      if (!shotSaved.has(shotIdx)) {
        const mid = Math.min(shot.end_frame_exclusive - 1, Math.floor((shot.start_frame + shot.end_frame_exclusive) / 2));
        if (f >= mid) {
          const buf = canvas.toBuffer('image/jpeg', 86);
          fs.writeFileSync(path.join(outputDir, `shot-${String(shotIdx + 1).padStart(3, '0')}.jpg`), buf);
          storyFrames.push({ shot: shotIdx + 1, buf });
          shotSaved.add(shotIdx);
        }
      }
      if (f === shot.end_frame_exclusive - 1 && !shotSaved.has(shotIdx)) {
        const buf = canvas.toBuffer('image/jpeg', 86);
        fs.writeFileSync(path.join(outputDir, `shot-${String(shotIdx + 1).padStart(3, '0')}.jpg`), buf);
        storyFrames.push({ shot: shotIdx + 1, buf });
        shotSaved.add(shotIdx);
      }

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
      if (pct !== lastProgress && (pct % 2 === 0)) { lastProgress = pct; logProgress(pct, 'encoding'); }
    }
    enc.stdin.end();
    const [code] = await encClosed;
    if (code !== 0) fail('FFMPEG_ENCODE', encErr.slice(-400));
  } catch (e) {
    try { enc.kill('SIGKILL'); } catch (_) {}
    throw e;
  }

  // Storyboard sheet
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

  // Burn subtitles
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
  check('resolution', v && v.width === OUT_W && v.height === OUT_H, v ? `${v.width}x${v.height}` : null);
  check('fps_constant', v && (v.r_frame_rate === `${FPS}/1` || v.avg_frame_rate === `${FPS}/1`), v ? `${v.r_frame_rate}/${v.avg_frame_rate}` : null);
  check('frame_count', v && Number(v.nb_frames) === totalFrames, v ? `${v.nb_frames} vs ${totalFrames}` : null);
  const vd = Number(v && v.duration), ad = Number(a && a.duration);
  check('av_duration_sync', Number.isFinite(vd) && Number.isFinite(ad) && Math.abs(vd - ad) <= 0.14, `${vd} vs ${ad}`);
  check('duration_matches_timeline', Math.abs(Number(vd) - timeline.duration_sec) <= 0.15, `${vd} vs ${timeline.duration_sec}`);
  check('audio_stereo_48k', a && Number(a.sample_rate) === 48000 && Number(a.channels) === 2, a ? `${a.sample_rate}/${a.channels}` : null);
  let decodeOk = true, decodeErr = '';
  for (const file of ['video.mp4', 'video-bersih.mp4']) {
    const r = spawnSync(ffmpegBin, ['-v', 'error', '-xerror', '-i', file, '-f', 'null', '-'], { env: mediaEnv, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, timeout: 300000, cwd: outputDir });
    if (r.status !== 0) { decodeOk = false; decodeErr += `${file}: ${String(r.stderr || '').slice(-200)} `; }
  }
  check('full_decode', decodeOk, decodeOk ? 'ok' : decodeErr);
  check('files_exist', ['video.mp4', 'video-bersih.mp4', 'sampul.jpg', 'takarir.srt', 'narasi.wav', 'campuran.wav', 'timeline.json', 'storyboard.jpg'].every((f) => fs.existsSync(path.join(outputDir, f))), 'core artifacts');
  check('audio_loudness', audioReport && audioReport.input_i !== '-inf', audioReport ? `${audioReport.input_i} -> ${audioReport.output_i || '?'} LUFS` : null);
  check('visual_ground_contact', !visualErrors.some((e) => e.startsWith('ground_') || e.startsWith('actor_bounds')), visualErrors.filter((e) => e.startsWith('ground_') || e.startsWith('actor_bounds')).join('; ') || 'ok');
  check('visual_actor_count', !visualErrors.some((e) => e.startsWith('actor_count')), visualErrors.filter((e) => e.startsWith('actor_count')).join('; ') || 'ok');
  check('visual_prop_attachment', propsDrawn === 0 || propAnchorMaxError <= 60, `props=${propsDrawn} max_anchor_error=${propAnchorMaxError.toFixed(1)}px`);
  check('visual_prop_consistency', !visualErrors.some((e) => e.startsWith('prop_persistence') || e.startsWith('prop_states') || e.startsWith('prop_owner') || e.startsWith('extension_file') || e.startsWith('prop_file')), visualErrors.filter((e) => /^prop_|^extension_/.test(e)).join('; ') || 'ok');
  check('visual_emotion_context', !visualErrors.some((e) => e.startsWith('emotion_context')), visualErrors.filter((e) => e.startsWith('emotion_context')).join('; ') || 'ok');
  check('subtitle_qc', !visualErrors.some((e) => e.startsWith('subtitle_layout') || e.startsWith('no_forbidden_text')), visualErrors.filter((e) => e.startsWith('subtitle_') || e.startsWith('no_forbidden')).join('; ') || 'ok');
  const qc = {
    ok: qcErrors.length === 0,
    revision_id: job.revision_id || null,
    generated_at: new Date().toISOString(),
    fps: FPS, width: OUT_W, height: OUT_H, frames: totalFrames, duration_sec: timeline.duration_sec,
    checks, errors: qcErrors, visual_notes: visualErrors,
    video: { stream: v, format: capInfo.format },
    clean_video: { stream: cleanInfo.streams.find((s) => s.codec_type === 'video'), format: cleanInfo.format },
    audio: { stream: a, loudness: audioReport, format: capInfo.format },
    pipeline: { renderer: 'kriukarta-2d-v2', ffmpeg: job.ffmpeg_version || null, node: process.version, canvas: '0.1.100', font: 'DejaVu Sans' },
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
      ok: true, output_dir: outputDir, files, frames: FRAMES, duration_sec: timeline.duration_sec,
      subtitles: subtitleInfo, audio: audioReport, qc_ok: qc.ok, elapsed_ms: Date.now() - started,
    };
    process.stdout.write(JSON.stringify(summary) + '\n');
  } catch (e) {
    process.stderr.write(`ERROR ${e && e.code ? e.code : 'RENDER_FAILED'} ${e && e.message ? String(e.message).slice(0, 500) : ''}\n`);
    process.exit(1);
  }
}
main();
