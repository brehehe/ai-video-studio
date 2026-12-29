import { createHash } from 'node:crypto'
import { readFileSync, existsSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
const src = fileURLToPath(new URL('../public/Ibu-Menanam-Sayur.mp4', import.meta.url))
const dest = fileURLToPath(new URL('../hasil/Ibu-Menanam-Sayur.mp4', import.meta.url))
const digest = (p) => createHash('sha256').update(readFileSync(p)).digest('hex')
if (!existsSync(dest)) throw new Error('Jalankan npm run render lebih dahulu.')
const meta = JSON.parse(execFileSync('ffprobe', ['-v', 'error', '-of', 'json', '-show_streams', dest]))
const v = meta.streams.find((s) => s.codec_type === 'video'),
  a = meta.streams.find((s) => s.codec_type === 'audio')
if (
  v?.width !== 720 ||
  v.height !== 1280 ||
  v.r_frame_rate !== '30/1' ||
  Number(v.nb_frames) !== 450 ||
  v.codec_name !== 'h264' ||
  a?.codec_name !== 'aac' ||
  a.sample_rate !== '48000' ||
  a.channels !== 2 ||
  Math.abs(Number(a.duration) - 15) > 0.03
)
  throw new Error('Format keluaran berbeda dari acuan.')
console.log('720 × 1280, 30 fps, 450 frame, AAC stereo 48 kHz.')
const reference = digest(src),
  render = digest(dest)
console.log('Acuan  ' + reference + '\nRender ' + render)
if (reference === render) console.log('MP4 identik hingga setiap byte.')
else {
  const decoded = (file, stream) =>
    execFileSync(
      'ffmpeg',
      ['-v', 'error', '-i', file, '-map', '0:' + stream + ':0', '-f', 'hash', '-hash', 'sha256', '-'],
      { encoding: 'utf8' },
    ).trim()
  const frames = decoded(src, 'v') === decoded(dest, 'v'),
    sound = decoded(src, 'a') === decoded(dest, 'a')
  console.log(
    'Berkas berbeda. Setelah decoding, gambar ' +
      (frames ? 'identik' : 'berbeda') +
      ' dan audio ' +
      (sound ? 'identik' : 'berbeda') +
      '.',
  )
  console.log('Perubahan isi, versi FFmpeg, dan platform dapat memengaruhi hasil.')
  if (!frames || !sound) process.exitCode = 1
}
