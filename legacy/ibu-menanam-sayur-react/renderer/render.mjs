import { spawn, execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { join } from 'node:path'
import { existsSync, mkdirSync, mkdtempSync, renameSync, rmSync } from 'node:fs'
import { availableParallelism } from 'node:os'

const root = fileURLToPath(new URL('..', import.meta.url))
const out = join(root, 'hasil')
const final = join(out, 'Ibu-Menanam-Sayur.mp4')
const count = Number(process.env.WORKERS ?? Math.min(3, availableParallelism()))
if (!Number.isInteger(count) || count < 1 || count > 8) throw new Error('WORKERS harus 1 sampai 8.')
try {
  execFileSync('ffmpeg', ['-version'], { stdio: 'ignore' })
} catch {
  throw new Error('Pasang FFmpeg dan periksa PATH.')
}
if (!existsSync(join(root, 'assets/mix.wav'))) throw new Error('assets/mix.wav tidak ditemukan.')
mkdirSync(out, { recursive: true })
const tmp = mkdtempSync(join(out, '.render-'))
const scratch = join(tmp, 'video.mp4')
function launch(program, args) {
  return new Promise((resolve, reject) => {
    const job = spawn(program, args, { stdio: 'inherit', cwd: root })
    job.once('error', reject)
    job.once('close', (status) =>
      status === 0 ? resolve() : reject(new Error(program + ' berhenti dengan kode ' + status)),
    )
  })
}
try {
  console.log('Menggambar 450 frame dengan ' + count + ' proses…')
  const jobs = Array.from({ length: count }, (_, i) => {
    const from = Math.floor((i * 450) / count),
      to = Math.floor(((i + 1) * 450) / count)
    return launch(process.execPath, ['renderer/worker.mjs', tmp, String(from), String(to)])
  })
  const results = await Promise.allSettled(jobs)
  for (const r of results) if (r.status === 'rejected') throw r.reason
  console.log('Menggabungkan gambar dan audio…')
  await launch('ffmpeg', [
    '-v',
    'error',
    '-nostdin',
    '-framerate',
    '30',
    '-i',
    join(tmp, '%04d.png'),
    '-i',
    'assets/mix.wav',
    '-filter:v',
    'scale=out_color_matrix=bt709:in_range=pc:out_range=tv:flags=accurate_rnd+full_chroma_int,format=yuv420p,setsar=1',
    '-colorspace',
    'bt709',
    '-color_primaries',
    'bt709',
    '-color_trc',
    'bt709',
    '-c:v',
    'libx264',
    '-profile:v',
    'high',
    '-level:v',
    '4.0',
    '-preset',
    'fast',
    '-crf',
    '14',
    '-pix_fmt',
    'yuv420p',
    '-c:a',
    'aac',
    '-ar',
    '48000',
    '-b:a',
    '192k',
    '-metadata',
    'title=Ibu Menanam Sayur • Panen Sambal',
    '-metadata:s:a:0',
    'language=ind',
    '-movflags',
    '+faststart',
    '-t',
    '15',
    scratch,
  ])
  renameSync(scratch, final)
  console.log('Hasil tersimpan di ' + final)
} finally {
  rmSync(tmp, { recursive: true, force: true })
}
