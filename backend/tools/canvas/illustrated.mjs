// Assemble an animatic from private, already validated scene stills and measured speech.
import {makeRig} from './facial-rig.mjs'
import {createCanvas, loadImage} from '@napi-rs/canvas'
import {readFileSync,writeFileSync} from 'node:fs'
import {spawn} from 'node:child_process'
import {once} from 'node:events'
const plan=JSON.parse(readFileSync('plan.json'))
const input=JSON.parse(readFileSync('nonu_input.json'))
const rigData=plan.artwork.motion ? JSON.parse(readFileSync('motion.json')) : null
const {fps,width:w,height:h}=plan
const names=new Map(plan.cast.map(c=>[c.id,c.name]))
const canvas=createCanvas(w,h), ctx=canvas.getContext('2d')
ctx.imageSmoothingQuality='high'
const clamp=(n,min,max)=>Math.max(min,Math.min(n,max))
const smooth=u=>u*u*(3-2*u)
const total=plan.shots.at(-1).end_exclusive
const encoder=spawn(process.env.ANIMATION_FFMPEG||'/usr/bin/ffmpeg',[
  '-v','error','-nostdin','-y','-f','rawvideo','-pix_fmt','rgba','-s',w+'x'+h,'-r',String(fps),
  '-i','pipe:0','-an','-c:v','libx264','-threads','3','-preset','veryfast','-crf','15','-pix_fmt','yuv420p','artwork.mp4'
],{stdio:['pipe','ignore','inherit']})
const finished=once(encoder,'close')
const cuts=[]
function steam(point,t,width,height) {
  // Translucent drifting wisps rise from the marked surface in scene space.
  ctx.save()
  for(let i=0;i<16;i++) {
    const u=(t*.38+i*.381966)%1
    const x=point.x*width+width*(.037*Math.sin(i*123)+.022*Math.sin(i+t*1.65)*u+.047*u*u)
    const y=point.y*height-height*.164*u
    const radius=width*(.018+.059*u)
    const puff=ctx.createRadialGradient(x,y,0,x,y,radius)
    puff.addColorStop(0,'rgba(254,248,236,'+(.105*Math.sin(Math.PI*u))+')')
    puff.addColorStop(1,'rgba(254,248,236,0)')
    ctx.fillStyle=puff
    ctx.fillRect(x-radius,y-radius,2*radius,2*radius)
  }
  ctx.restore()
}
function edit(shot) {
  const {art,speech,ms}=shot
  const view=[{time:0,point:art.detail||null,zoom:art.detail?2.14:1,label:art.detail?'detail':'wide'}]
  for(const [i,line] of speech.entries()) {
    const name=names.get(line.speaker)
    const point=art.cast?.[name]
    if(!point || i===0) continue
    let time=Math.max(0,line.start_ms-135)
    if(i===1 && art.detail) time=Math.min(time,Math.round(ms*.22))
    if(time-view.at(-1).time<750 || ms-time<700 || view.at(-1).label===name) continue
    view.push({time,point,zoom:i===speech.length-1?1.78:1.55,label:name})
  }
  const end=speech.at(-1).end_ms
  if(view.length>1 && end<ms-900) view.push({time:end+80,point:null,zoom:1,label:'reaction'})
  return view.map((cut,i)=>({...cut,end:view[i+1]?.time??ms}))
}
try {
  for(const [index,shot] of plan.shots.entries()){
    const path=input.scenes[index]?.illustration_path
    if(!path) throw Error('Gambar adegan '+(index+1)+' tidak tersedia.')
    const img=await loadImage(readFileSync(path))
    const W=img.width,H=img.height
    const track=rigData?.tracks[index]
    const rigs=track?.faces.map((face,i)=>makeRig(img,track,face,rigData.triangles,i))||[]
    const base=Math.min(w/W,h/H)
    const fitW=W*base,fitH=H*base
    const background=createCanvas(w,h),bg=background.getContext('2d')
    if(Math.abs(fitW-w)>1 || Math.abs(fitH-h)>1) {
      const cover=Math.max(w/W,h/H)*1.15
      bg.filter='blur(28px)'
      bg.drawImage(img,(w-W*cover)/2,(h-H*cover)/2,W*cover,H*cover)
      bg.fillStyle='rgba(0,0,0,.42)'
      bg.fillRect(0,0,w,h)
    }
    const sequence=edit(shot)
    cuts.push(sequence)
    for(let frame=shot.start_frame;frame<shot.end_exclusive;frame++) {
      const t=(frame-shot.start_frame)*1000/fps
      const cut=sequence.find(c=>t<c.end)||sequence.at(-1)
      const u=smooth(clamp((t-cut.time)/(cut.end-cut.time),0,1))
      const zoom=cut.zoom*(cut.label==='reaction' ? 1+.045*(1-u):1+.057*u)
      const fx=cut.point?.x??.5,fy=cut.point?.y??.48
      const dw=fitW*zoom,dh=fitH*zoom
      const x=dw<=w?(w-dw)/2:clamp(w*.5-fx*dw,w-dw,0)
      const anchor=cut.point && cut.label!=='detail' ? .395 : .48
      const y=dh<=h?(h-dh)/2:clamp(h*anchor-fy*dh,h-dh,0)
      ctx.fillStyle='#171716'
      ctx.fillRect(0,0,w,h)
      if(dw<w || dh<h) ctx.drawImage(background,0,0)
      ctx.save()
      ctx.translate(x,y)
      ctx.drawImage(img,0,0,dw,dh)
      for(const rig of rigs) {
        const sx=dw/track.width,sy=dh/track.height
        ctx.drawImage(rig.draw(frame-shot.start_frame,fps),sx*rig.ox,sy*rig.oy,sx*rig.width,sy*rig.height)
      }
      if(shot.art.steam) steam(shot.art.steam,t/1000,dw,dh)
      ctx.restore()
      if(frame===0) writeFileSync('poster.png',canvas.toBuffer('image/png'))
      if(!encoder.stdin.write(Buffer.from(canvas.data()))) await once(encoder.stdin,'drain')
      if(frame%30===0 || frame===total-1) console.log(JSON.stringify({stage:'rendering',done:frame+1,total}))
    }
  }
} finally { encoder.stdin.end() }
const [code]=await finished
if(code!==0) throw Error('Gagal mengodekan animatik')
writeFileSync('cuts.json',JSON.stringify(cuts,null,2))
