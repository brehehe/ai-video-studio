// Small orthographic mesh renderer. Source UVs are the landmark locations in the illustration.
// Landmark indices follow the canonical MediaPipe face geometry.
import {createCanvas} from '@napi-rs/canvas'

const upper=[78,191,80,81,82,13,312,311,310,415,308]
const lower=[78,95,88,178,87,14,317,402,318,324,308]
const lids=[
    [[33,246,161,160,159,158,157,173,133],[33,7,163,144,145,153,154,155,133]],
    [[362,398,384,385,386,387,388,466,263],[362,382,381,380,374,373,390,249,263]]
]
const rim=[10,338,297,332,284,251,389,356,454,323,361,288,397,365,379,378,400,377,152,
    148,176,149,150,136,172,58,132,93,234,127,162,21,54,103,67,109]
const clamp=x=>Math.max(0,Math.min(1,x))
const delta=(a,b)=>a.map((v,k)=>v-b[k])
const dot=(a,b)=>a[0]*b[0]+a[1]*b[1]+a[2]*b[2]
const unit=a=>{const norm=Math.max(.0001,Math.hypot(...a));return a.map(v=>v/norm)}
const cross=(a,b)=>[a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]]
const bell=x=>Math.exp(-x*x)
const mouth=new Set([...lower,...upper])

export function makeRig(img,track,face,triangles,seed){
    const V=face.vertices
    const size=Math.hypot(...delta(V[152],V[10]))
    const side=unit(delta(V[263],V[33]))
    const normal=unit(cross(side,delta(V[152],V[10])))
    const down=unit(cross(normal,side))
    const center=V[168]
    const dist=(p,q)=>Math.hypot(...delta(p,q))
    const rect=[0,1].map(k=>V.map(p=>p[k]))
    const ox=Math.floor(Math.min(...rect[0])-5),oy=Math.floor(Math.min(...rect[1])-5)
    const width=Math.ceil(Math.max(...rect[0])-ox+5),height=Math.ceil(Math.max(...rect[1])-oy+5)
    const surface=createCanvas(width,height),ctx=surface.getContext('2d')
    ctx.drawImage(img,-ox,-oy,track.width,track.height)
    const source=ctx.getImageData(0,0,width,height).data
    const output=ctx.createImageData(width,height),pixels=output.data
    const zbuffer=new Float32Array(width*height)
    const uv=V.map(p=>[p[0]-ox-.5,p[1]-oy-.5])
    const local=V.map(p=>[side,down,normal].map(axis=>dot(delta(p,center),axis)))
    const edge=V.map(p=>clamp(Math.min(...rim.map(j=>dist(p,V[j])))/(.13*size)))
    const holes=triangles.map(t=>t.every(i=>mouth.has(i)))
    const mouthGap=Math.max(0,dot(delta(V[14],V[13]),down))
    const lipWidth=dist(V[78],V[308])
    const profile=clamp((Math.abs(side[2])-.52)*3)
    const jawPivot=local[13][1]
    const jaw=local.map(([x,y,z])=>clamp((y-jawPivot+size*.025)/(.115*size))*bell(x/(lipWidth*.94)))
    const lift=local.map(([x,y])=>bell((y-local[105][1])/(size*.061))*clamp(Math.abs(x)/(.12*size)))
    const lidWeights=new Map()
    for(const [top,bottom] of lids) {
        for(let j=1;j<top.length-1;j++){
            const gap=Math.max(0,local[bottom[j]][1]-local[top[j]][1])
            lidWeights.set(top[j],gap*.76)
            lidWeights.set(bottom[j],-gap*.21)
        }
    }
    const offsets=local.map(([x,y,z],i)=>{
        const u=upper.indexOf(i),l=lower.indexOf(i)
        if(u>=0||l>=0)return (u>=0?-.20:.80)*Math.sin(Math.PI*Math.max(u,l)/10)
        const nearTop=y<=jawPivot+mouthGap*.35
        const weight=bell((y-jawPivot-(nearTop?0:mouthGap))/(size*(nearTop?.057:.13)))*bell(x/(lipWidth*.46))
        return nearTop?-.17*weight:.53*weight+.12*jaw[i]
    })
    const phase=(seed*1.76)%6.28
    const blinks=[]
    for(let t=.82+seed*.67;t<23;t+=3.36+.63*Math.sin(t+seed))blinks.push(t)
    const controls=face.motion
    const positions=V.map(()=>[0,0,0])
    const yTex=V.map((_,i)=>lower.includes(i)?1:0)
    const xTex=V.map((_,i)=>Math.max(lower.indexOf(i),upper.indexOf(i))/10)
    function draw(frame,fps) {
        const t=frame/fps
        const [level,active,nod]=controls[frame]||[0,0,0]
        const speech=([1,2,3].reduce((a,i)=>a+(controls[frame-i]?.[1]||0)+(controls[frame+i]?.[1]||0),active))/7
        const blink=Math.max(0,...blinks.map(v=>bell((t-v)/(t<v?.048:.083))))
        const open=size*(.005+.075*level)*(1-.27*profile)
        const amount=(open-mouthGap)*speech
        const pitch=.011*Math.sin(t*2.22+phase)+nod*.042+.022*level
        const yaw=.014*Math.sin(t*1.43+phase)+.009*Math.sin(4*t)*speech
        const roll=.008*Math.sin(t*1.8+phase)
        const cp=Math.cos(pitch),sp=Math.sin(pitch),cy=Math.cos(yaw),sy=Math.sin(yaw)
        for(let i=0;i<V.length;i++){
            const [x,y,z]=local[i]
            const dy=offsets[i]*amount+(lidWeights.get(i)||0)*blink-
                lift[i]*size*(.012*level+.008*Math.sin(t*2.9+phase))
            const dz=jaw[i]*amount*.24
            const inset=profile*clamp((z-local[13][2])/15+.4)*bell((y-jawPivot)/(.10*size))
            const x1=cy*x+sy*(z+dz)-roll*y+Math.sign(side[2])*inset*amount*.42
            const z1=cy*(z+dz)-sy*x
            const y1=cp*(y+dy)-sp*z1+roll*x
            const z2=sp*(y+dy)+cp*z1
            for(let k=0;k<3;k++){
                const d=(x1-x)*side[k]+(y1-y)*down[k]+(z2-z)*normal[k]
                positions[i][k]=V[i][k]+d*(.18+.82*edge[i])-(k===0?ox:k===1?oy:0)
            }
        }
        pixels.fill(0)
        zbuffer.fill(Infinity)
        for(let j=0;j<triangles.length;j++){
            const [ia,ib,ic]=triangles[j],a=positions[ia],b=positions[ib],c=positions[ic]
            const bx=b[0]-a[0],by=b[1]-a[1],cx=c[0]-a[0],cy=c[1]-a[1]
            const det=bx*cy-by*cx
            if(Math.abs(det)<.008)continue
            const minX=Math.max(0,Math.floor(Math.min(a[0],b[0],c[0])))
            const maxX=Math.min(width-1,Math.floor(Math.max(a[0],b[0],c[0])))
            const minY=Math.max(0,Math.floor(Math.min(a[1],b[1],c[1])))
            const maxY=Math.min(height-1,Math.floor(Math.max(a[1],b[1],c[1])))
            for(let y=minY;y<=maxY;y++)for(let x=minX;x<=maxX;x++){
                const dx=x+.5-a[0],dy=y+.5-a[1]
                const v=(dx*cy-dy*cx)/det, w=(dy*bx-dx*by)/det,u=1-v-w
                if(u<-.0001||v<-.0001||w<-.0001)continue
                const z=u*a[2]+v*b[2]+w*c[2],q=y*width+x
                if(z>=zbuffer[q])continue
                zbuffer[q]=z
                const at=q*4
                const alpha=clamp((u*edge[ia]+v*edge[ib]+w*edge[ic])*1.6)
                pixels[at+3]=alpha*255
                if(holes[j] && mouthGap<size*.024 && level>.04){
                    // Recessed oral cavity behind the moving lip rims, with shaded incisors.
                    const tx=u*xTex[ia]+v*xTex[ib]+w*xTex[ic]
                    const ty=u*yTex[ia]+v*yTex[ib]+w*yTex[ic]
                    const light=Math.sin(Math.PI*tx)
                    const teeth=clamp((.42-ty)*4.4)*clamp((light-.48)*2.8)*clamp(level*2.4)*(1-.40*profile)
                    const tongue=bell((ty-.82)*5)*light
                    pixels[at]=38+12*light+teeth*108+tongue*43
                    pixels[at+1]=15+8*light+teeth*106+tongue*19
                    pixels[at+2]=14+9*light+teeth*94+tongue*17
                    continue
                }
                const sx=u*uv[ia][0]+v*uv[ib][0]+w*uv[ic][0]
                const sy=u*uv[ia][1]+v*uv[ib][1]+w*uv[ic][1]
                const ix=Math.floor(sx),iy=Math.floor(sy),off=(iy*width+ix)*4
                const fx=sx-ix,fy=sy-iy
                for(let k=0;k<3;k++){
                    const r=off+k,s=r+width*4
                    pixels[at+k]=(source[r]*(1-fx)+source[r+4]*fx)*(1-fy)+(source[s]*(1-fx)+source[s+4]*fx)*fy
                }
            }
        }
        ctx.putImageData(output,0,0)
        return surface
    }
    return {draw,ox,oy,width,height,name:face.name}
}
