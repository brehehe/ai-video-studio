import {createCanvas, Path2D, GlobalFonts, loadImage} from '@napi-rs/canvas'
import {readFileSync, writeFileSync, mkdirSync, renameSync} from 'node:fs'
import {fileURLToPath} from 'node:url'
import {createAnimation} from './scene.mjs'

const [width,height,preview,range,timeline] = process.argv.slice(2)
const w = Number(width), h = Number(height)
const frames = JSON.parse(range), bounds = JSON.parse(timeline)
const plan = JSON.parse(readFileSync('plan.json'))
const {lines} = JSON.parse(readFileSync('voice.json'))
GlobalFonts.registerFromPath(fileURLToPath(new URL('./fonts/OpenSans-ExtraBold.ttf', import.meta.url)), 'Pekat')
// Vector markup only ever comes from the bundled catalog, never the prompt.
const art = new Map()
if (plan.illustration) {
  const vectors = JSON.parse(readFileSync(new URL('./vectors.json', import.meta.url)))
  for (const {icon,recipe} of plan.illustration.items) {
    if (recipe) continue
    if (!Object.hasOwn(vectors, icon)) throw new Error('Ilustrasi belum tersedia')
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="384" height="384" viewBox="0 0 128 128">'+vectors[icon]+'</svg>'
    art.set(icon, await loadImage(Buffer.from(svg)))
  }
}
const {canvas, draw} = createAnimation({createCanvas, Path2D, plan, lines, bounds, art, target:createCanvas(w,h)})
function save(file, buffer) {
  const tmp = file+'.'+process.pid+'.part'
  writeFileSync(tmp, buffer)
  renameSync(tmp, file)
}
if (preview !== '-') {
  mkdirSync('previews',{recursive:true})
  const strip = createCanvas(w*frames.length,h)
  frames.forEach((frame,i) => {
    draw(frame)
    strip.getContext('2d').drawImage(canvas,i*w,0)
  })
  save(preview,strip.toBuffer('image/jpeg',90))
} else {
  for (const frame of frames) {
    draw(frame)
    const data = canvas.toBuffer('image/png')
    save('frames/'+String(frame).padStart(5,'0')+'.png',data)
  }
}
