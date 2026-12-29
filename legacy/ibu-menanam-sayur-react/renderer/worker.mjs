import { createCanvas, Path2D, GlobalFonts } from '@napi-rs/canvas'
import { readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createAnimation } from '../src/animation.js'

const json = (name) =>
  JSON.parse(readFileSync(new URL('../src/' + name + '.json', import.meta.url), 'utf8'))
for (const [file, alias] of [
  ['OpenSans-ExtraBold.ttf', 'Pekat'],
  ['OpenSans-ExtraBoldItalic.ttf', 'Laju'],
]) {
  const location = fileURLToPath(new URL('../public/fonts/' + file, import.meta.url))
  if (!GlobalFonts.registerFromPath(location, alias)) throw new Error('Gagal memuat font ' + file)
}
const { draw, canvas } = createAnimation({
  createCanvas,
  Path2D,
  episode: json('episode'),
  envelope: json('env'),
})
const [dest, start, stop] = process.argv.slice(2)
for (let i = Number(start); i < Number(stop); i++) {
  draw(i)
  writeFileSync(join(dest, String(i).padStart(4, '0') + '.png'), canvas.toBuffer('image/png'))
}
