import { useEffect, useRef, useState } from 'react';
import { Clapperboard, FileText, Play, Upload, X } from 'lucide-react';
import ElevenSettings from './ElevenSettings';
import { button, control } from './CreativeStudio';

const primary='inline-flex items-center justify-center gap-2 rounded-lg bg-amber-300 px-4 py-2.5 font-semibold text-slate-950 hover:bg-amber-200 disabled:opacity-50';
const url=id=>'/nonu/tasks/'+id+'/image';
const keyForRun=()=>globalThis.crypto.randomUUID?.()||Date.now().toString(36)+'-'+Math.random().toString(36).slice(2);
const sceneMotion=s=>[s.visual,s.ekspresi,...(s.notes||[]).map(n=>n.text),s.ending,s.kamera].filter(Boolean).join(' ').slice(0,1200)||'Natural movement, subtle gestures, steady camera. Preserve the original style.';
const empty={warung_audio:false,speech_model:"local",eleven_voices:[],motion:true,full_motion:false,motion_prompts:[],motion_takes:[],motion_ranges:[],images:[],portraits:[],focus:[],voices:[],resolution:'hd',caption:'burned_and_srt'};

function ImageSlot({id,label,items,change,disabled,children}){
    return <div className="space-y-2">
        {id && (children||<img className="max-h-44 w-full rounded-lg bg-black/40 object-contain" src={url(id)} alt={label}/>)}
        <div className="flex flex-wrap gap-1.5">
            <label className={button+' inline-flex cursor-pointer items-center gap-2'}><Upload size={14}/>{id?'Ganti':'Unggah'} gambar
                <input className="sr-only" type="file" disabled={disabled} accept="image/jpeg,image/png,image/webp"
                    onChange={e=>{const f=e.target.files?.[0];if(f) change(f);e.target.value='';}}/>
            </label>
            <select aria-label={'Pustaka untuk '+label} className={control+' flex-1 basis-24'} disabled={disabled} value="" onChange={e=>change(e.target.value)}>
                <option disabled value="">Pustaka</option>
                {items.map(t=><option key={t.id} value={t.id}>{t.input.prompt.slice(0,70)}</option>)}
            </select>
            {id && <button disabled={disabled} className={button} aria-label={'Lepas '+label} onClick={()=>change(null)}><X size={14}/></button>}
        </div>
    </div>;
}

export default function IllustratedScript({warungAudio,gpu,api,apiForm,active,voices,notify,onProject,editing,onEditDone,refresh}){
    const [accounts,setAccounts]=useState([]);
    const [sample,setSample]=useState(null);
    const remote=setup=>setup.speech_model!=='local';
    const catalog=Array.from(new Map(accounts.filter(a=>a.enabled).flatMap(a=>a.voices||[]).map(v=>[v.id,v])).values());
    const [open,setOpen]=useState(false);
    const [text,setText]=useState('');
    const [parsed,setParsed]=useState(null);
    const [setup,setSetup]=useState(empty);
    const [items,setItems]=useState([]);
    const [page,setPage]=useState(1);
    const [more,setMore]=useState(false);
    const [busy,setBusy]=useState('');
    const [error,setError]=useState('');
    const [tool,setTool]=useState('0');
    const section=useRef(null);
    const requestKey=useRef(null);
    const source=active?.options?.artwork && Array.isArray(active.options.artwork.images) ? active.options.artwork : null;
    useEffect(()=>{
        if(!open)return;
        let live=true;
        api('/nonu/tasks?page='+page+'&images=1').then(d=>{if(live){setItems(d.data.filter(t=>t.url));setMore(Boolean(d.next_page_url));}}).catch(e=>{if(live)setError(e.message);});
        return ()=>{live=false};
    },[open,page]);
    const update=patch=>{requestKey.current=null;setSetup(p=>({...p,...patch}));};
    const setAt=(key,i,v)=>{
        const list=[...setup[key]];
        list[i]=v;
        update({[key]:list});
    };
    const read=async(from=null)=>{
        setOpen(true);
        setBusy('Membaca naskah…');
        setError('');
        try{
            const script=from?.script??text;
            const {data}=await api('/nonu/scripts/preview','POST',{script});
            const keepCast=parsed && parsed.cast.map(c=>c.name).join('|')===data.cast.map(c=>c.name).join('|');
            const keepImages=keepCast && parsed.scenes.length===data.scenes.length;
            const saved=from||setup;
            requestKey.current=null;
            setSetup({
                warung_audio:Boolean(warungAudio && saved.warung_audio),
                speech_model:from?.speech_model==='studio_recording'?'local':from?.speech_model||setup.speech_model,
                eleven_voices:data.cast.map((c,i)=>from?from.eleven_voices?.[c.name]||'':keepCast?setup.eleven_voices[i]||'':''),
                images:data.scenes.map((_,i)=>(from||keepImages)?saved.images[i]||null:null),
                portraits:data.cast.map((_,i)=>(from||keepCast)?saved.portraits[i]||null:null),
                voices:data.cast.map((c,i)=>(from||keepCast)?saved.voices[i]||c.voice:c.voice),
                focus:data.scenes.map((_,i)=>(from||keepImages)?saved.focus[i]||{}:{}),
                resolution:from?active.options.resolution:setup.resolution,
                caption:from?active.options.caption:setup.caption,
                motion:from?Boolean(from.motion):setup.motion,
                full_motion:Boolean(saved.full_motion),
                motion_ranges:data.scenes.map((_,i)=>(from||keepImages)&&saved.motion_ranges?.[i]||{start:0,end:100}),
                motion_takes:data.scenes.map((s,i)=>from||keepImages&&parsed.scenes[i].duration_sec===s.duration_sec?saved.motion_takes?.[i]??null:null),
                motion_prompts:data.scenes.map((s,i)=>(from||keepImages&&parsed?.scenes[i]&&sceneMotion(parsed.scenes[i])===sceneMotion(s))&&saved.motion_prompts?.[i]||sceneMotion(s)),
                parent_id:from?active.id:setup.parent_id
            });
            setTool('0');setParsed({...data,script});setText(script);
        }catch(e){setError(e.message);}finally{setBusy('');}
    };
    useEffect(()=>{
        if(editing && source){read(source);section.current?.scrollIntoView({behavior:'smooth'});onEditDone();}
    },[editing]);
    const upload=async(file,kind,label)=>{
        const form=new FormData();
        form.append('file',file);form.append('label',label.slice(0,180));form.append('kind',kind);
        const {data}=await apiForm('/nonu/scripts/image',form);
        setItems(prev=>[data,...prev.filter(t=>t.id!==data.id)]);
        return data.id;
    };
    const savePackage=async()=>{
        setBusy('Menyiapkan proyek…');setError('');
        try{
            const encode=async id=>{
                if(!id)return null;
                const r=await fetch(url(id),{credentials:'same-origin'});
                if(!r.ok)throw Error('Gambar tidak tersedia.');
                const blob=await r.blob();
                return new Promise((resolve,reject)=>{
                    const reader=new FileReader();
                    reader.onerror=()=>reject(Error('Gambar gagal dibaca.'));
                    reader.onload=()=>resolve(reader.result);
                    reader.readAsDataURL(blob);
                });
            };
            const project={format:'nonu-1',warung_audio:setup.warung_audio,speech_model:setup.speech_model,eleven_voices:setup.eleven_voices,motion:setup.motion,full_motion:setup.full_motion,motion_prompts:setup.motion_prompts,motion_takes:setup.motion_takes,motion_ranges:setup.motion_ranges,script:text,voices:setup.voices,focus:setup.focus,resolution:setup.resolution,caption:setup.caption,portraits:[],images:[]};
            for(const key of ['portraits','images']) for(const id of setup[key])project[key].push(await encode(id));
            const link=document.createElement('a');
            link.href=URL.createObjectURL(new Blob([JSON.stringify(project)],{type:'application/json'}));
            link.download=parsed.title+'.nonu.json';
            link.click();setTimeout(()=>URL.revokeObjectURL(link.href),30000);
        }catch(e){setError(e.message);}finally{setBusy('');}
    };
    const loadPackage=async file=>{
        if(!file)return;
        setOpen(true);setBusy('Membaca paket…');setError('');
        try{
            if(file.size>150*1024*1024)throw Error('Paket melebihi 150 MB.');
            const doc=JSON.parse(await file.text());
            if(doc.format!=='nonu-1'||typeof doc.script!=='string')throw Error('Pilih berkas proyek .nonu.json.');
            const {data}=await api('/nonu/scripts/preview','POST',{script:doc.script});
            const refs={portraits:[],images:[]};
            const files=[];
            for(const key of ['portraits','images']){
                const chars=key==='portraits';
                const rows=chars?data.cast:data.scenes;
                if(!Array.isArray(doc[key])||doc[key].length!==rows.length)throw Error('Jumlah gambar tidak cocok dengan naskah.');
                for(const [index,uri] of doc[key].entries()){
                    if(chars&&uri===null){refs[key].push(null);continue;}
                    if(typeof uri!=='string'||!/^data:image\/(png|jpeg|webp);base64,/.test(uri)||uri.length>11200000)throw Error('Berkas gambar tidak valid.');
                    const mime=uri.slice(5,uri.indexOf(';'));
                    const raw=atob(uri.slice(uri.indexOf(',')+1));
                    const bytes=new Uint8Array(raw.length);
                    for(let j=0;j<raw.length;j++)bytes[j]=raw.charCodeAt(j);
                    const image=new File([bytes],'art.'+mime.split('/')[1],{type:mime});
                    files.push({key,index,image,kind:chars?'character':'illustration',label:chars?rows[index].name:data.title+' · Adegan '+(index+1)});
                }
            }
            for(const [i,part] of files.entries()){
                setBusy('Menyimpan gambar '+(i+1)+' dari '+files.length+'…');
                refs[part.key][part.index]=await upload(part.image,part.kind,part.label);
            }
            requestKey.current=null;
            const focus=data.scenes.map((_,i)=>Object.fromEntries(Object.entries(doc.focus?.[i]||{}).filter(([k,p])=>
                ['0','1','2','detail','steam'].includes(k)&&[p?.x,p?.y].every(v=>Number.isFinite(v)&&v>=0&&v<=1))));
            setSetup({...empty,...refs,focus,
                warung_audio:Boolean(warungAudio && doc.warung_audio===true),
                speech_model:['eleven_v3','eleven_multilingual_v2'].includes(doc.speech_model)?doc.speech_model:'local',
                eleven_voices:data.cast.map((_,i)=>typeof doc.eleven_voices?.[i]==='string'?doc.eleven_voices[i]:''),motion:doc.motion===true&&doc.full_motion!==true,full_motion:doc.full_motion===true,
                motion_ranges:data.scenes.map((_,i)=>{
                    const range=doc.motion_ranges?.[i];
                    return Number.isInteger(range?.start)&&Number.isInteger(range.end)&&range.start>=0&&range.end<=100&&range.end-range.start>=20?range:{start:0,end:100};
                }),
                motion_takes:data.scenes.map((_,i)=>{
                    const t=doc.motion_takes?.[i];
                    if(!Number.isInteger(t?.seed)||t.seed<1||t.seed>2147483647)return null;
                    const valid=Number.isInteger(t.frames)&&t.frames>=33&&t.frames<=161&&t.frames%8===1;
                    return valid?{seed:t.seed,frames:t.frames}:{seed:t.seed};
                }),
                motion_prompts:data.scenes.map((s,i)=>typeof doc.motion_prompts?.[i]==='string'?doc.motion_prompts[i].slice(0,1200):sceneMotion(s)),
                voices:data.cast.map((c,i)=>voices.some(v=>v.key===doc.voices?.[i])?doc.voices[i]:c.voice),
                resolution:doc.resolution==='fullhd'?'fullhd':'hd',
                caption:['none','srt_only'].includes(doc.caption)?doc.caption:'burned_and_srt'});
            setText(doc.script);setParsed({...data,script:doc.script});setTool('0');refresh();
            notify('Paket siap. Klik Jalankan video untuk memulai.');
        }catch(e){setError('Impor gagal. '+e.message);}finally{setBusy('');}
    };
    const assign=async(key,i,value,label)=>{
        setError('');
        try{
            let id=value;
            if(value instanceof File){
                setBusy('Menyimpan '+label+'…');
                id=await upload(value,key==='images'?'illustration':'character',label);refresh();
            }
            setAt(key,i,id);
            if(key==='images')setAt('focus',i,{});
        }catch(e){setError(e.message);}finally{setBusy('');}
    };
    const previewVoice=async(c,i)=>{
        setBusy('Menyiapkan contoh suara…');setError('');setSample(null);
        try{
            const text=parsed.scenes.flatMap(s=>s.lines).find(line=>line.speaker===c.name)?.words||'Selamat sore, sudah makan belum?';
            const {data}=await api('/nonu/eleven/preview','POST',{voice:setup.eleven_voices[i],model:setup.speech_model,text:text.slice(0,150)});
            setSample({i,data});
            const refreshed=await api('/nonu/eleven');
            if(Array.isArray(refreshed.data))setAccounts(refreshed.data);
        }catch(e){setError(e.message);}finally{setBusy('');}
    };
    const missingVoice=remote(setup)&&setup.eleven_voices.some(id=>!catalog.some(v=>v.id===id));
    const run=async()=>{
        setBusy('Mengirim ke antrean…');setError('');
        try{
            requestKey.current ||= keyForRun();
            const {data}=await api('/nonu/scripts/run','POST',{...setup,script:text,idempotency_key:requestKey.current});
            requestKey.current=null;
            onProject(data);notify('Proyek masuk antrean produksi.');
        }catch(e){setError(e.message);}finally{setBusy('');}
    };
    const ready=parsed && parsed.script===text;
    const labels=parsed?[...parsed.cast.map((c,i)=>[String(i),c.name]),['detail','Detail objek'],['steam','Uap panas']]:[];
    return <section ref={section} className="mb-5 scroll-mt-20 rounded-2xl border border-amber-400/30 bg-slate-900 p-4 sm:p-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 className="flex items-center gap-2 text-lg font-bold"><Clapperboard className="text-amber-300" size={21}/>Naskah bergambar</h2>
                <p className="mt-1 text-sm text-slate-300">Tempel naskah dan gunakan gambar asli untuk setiap adegan.</p>
            </div>
            <div className="flex flex-wrap gap-2">
                <label className={button+' inline-flex cursor-pointer items-center gap-2'}><Upload size={14}/>Impor paket
                    <input type="file" className="sr-only" accept=".json" aria-label="Impor paket" disabled={!!busy} onChange={e=>{loadPackage(e.target.files?.[0]);e.target.value='';}}/>
                </label>
                {source&&<button disabled={!!busy} className={button} onClick={()=>read(source)}>Buka naskah proyek</button>}
                <button className={primary} onClick={()=>setOpen(v=>!v)}>{open?'Tutup':'Tempel naskah'}</button>
            </div>
        </div>
        <ElevenSettings {...{api,accounts,setAccounts}}/>
        {source && !open && <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-slate-950 p-2.5">
            <div className="flex gap-1">{source.images.slice(0,3).map((id,i)=><img key={i} src={url(id)} className="h-16 rounded-md" alt={'Adegan '+(i+1)}/>)}</div>
            <span className="min-w-0 flex-1 text-sm">{active.title}<span className="block text-xs text-slate-400">{active.scenes_count} adegan · {source.style}{source.full_motion?' · Full Motion AI':source.motion?' · Gerak wajah':''}</span></span>
            <button className={button} onClick={()=>document.getElementById('production')?.scrollIntoView({behavior:'smooth'})}>{active.has_video?'Tonton hasil':'Lihat produksi'}</button>
        </div>}
        {open&&<div className="mt-4 space-y-4 border-t border-slate-700 pt-4">
            <p className="text-xs leading-5 text-slate-400">Pilih gerakan kamera, gerak wajah, atau Full Motion AI. Setiap adegan memakai gambar dan gaya visual yang Anda pilih. Suara dan subtitle mengikuti naskah.</p>
            <textarea rows={ready?4:10} value={text} onChange={e=>{setText(e.target.value);setError('');}} disabled={!!busy} className={control+' leading-6'} maxLength={30000} aria-label="Naskah bergambar" placeholder={'# Judul cerita\nDurasi: 8 detik\nRasio: 9:16\n## Karakter\n| Ayu, 25 tahun | Blus merah | Suara lembut |\n## Scene 01 — Pagi\nDurasi 00–08 detik\nVisual: Ayu di teras.\nDialog\nAyu: “Selamat pagi!”'}/>
            <div className="flex flex-wrap items-center gap-2">
                <button disabled={!!busy||!text.trim()} className={primary} onClick={()=>read()}><FileText size={16}/>Baca naskah</button>
                <label className={button+' cursor-pointer'}>Impor .txt atau .md<input type="file" className="sr-only" disabled={!!busy} accept=".txt,.md" onChange={async e=>{const f=e.target.files?.[0];e.target.value='';if(f)setText(await f.text());}}/></label>
                {parsed && <button className={button} disabled={!!busy} onClick={()=>{setText('');setParsed(null);setSetup(empty);setError('');}}>Naskah baru</button>}
                <span className="text-xs text-slate-400">1–3 pemeran · 1–10 adegan · 1–4 ucapan per adegan · 120 detik maksimal</span>
            </div>
            {ready&&<>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div><h3 className="font-bold text-amber-200">{parsed.title}</h3>
                    <p className="text-sm text-slate-300">{parsed.duration} detik · {parsed.ratio} · {parsed.style} · {parsed.scenes.reduce((n,s)=>n+s.lines.length,0)} dialog</p></div>
                    {(page>1||more)&&<div className="flex items-center gap-2 text-xs">Pustaka {page}<button className={button} disabled={page===1} onClick={()=>setPage(p=>p-1)}>←</button><button className={button} disabled={!more} onClick={()=>setPage(p=>p+1)}>→</button></div>}
                </div>
                {source?.speech_model==='studio_recording'&&setup.parent_id===active.id&&<p className="text-xs text-amber-200">Versi asli memakai rekaman khusus. Perubahan naskah memakai pengisi suara pilihan di bawah.</p>}
                <label className="block text-sm font-semibold">Pengisi suara
                    <select className={control+' mt-1'} value={setup.speech_model} disabled={!!busy} onChange={e=>{setSample(null);update({speech_model:e.target.value});}}>
                        <option value="local">Supertonic 3 · Lokal</option>
                        <option value="eleven_v3">ElevenLabs · Eleven v3 · Drama ekspresif</option>
                        <option value="eleven_multilingual_v2">ElevenLabs · Multilingual v2 · Percakapan stabil</option>
                    </select>
                </label>
                {remote(setup)&&<p className="text-xs leading-5 text-amber-200">Contoh dan render mengirim teks dialog ke ElevenLabs dan memakai kredit. Pilih suara beraksen Indonesia dari pustaka akun. {missingVoice?'Hubungkan akun dan pilih suara untuk setiap pemeran.':''}</p>}
                <p className="text-xs text-slate-400">Potret bersifat opsional. Potret yang dipasangkan disimpan bersama profil dan suara karakter. Gambar adegan menentukan siapa yang tampak dalam video.</p>
                <div className="grid gap-3 lg:grid-cols-3">{parsed.cast.map((c,i)=><div className="space-y-2 rounded-xl bg-slate-950 p-3" key={c.name}>
                    <b>{c.name} {c.age&&'· '+c.age+' th'}</b>
                    <p className="text-xs text-slate-400">{c.look}. {c.traits}</p>
                    <ImageSlot id={setup.portraits[i]} label={c.name} items={items} disabled={!!busy} change={v=>assign('portraits',i,v,c.name)}/>
                    {remote(setup)?<>
                        <select className={control} aria-label={'ElevenLabs '+c.name} value={setup.eleven_voices[i]} disabled={!!busy} onChange={e=>{setAt('eleven_voices',i,e.target.value);setSample(null);}}>
                            <option value="">Pilih suara · {c.gender}</option>
                            {catalog.map(v=><option key={v.id} value={v.id}>{[v.name,v.gender,v.age,v.language,v.accent].filter(Boolean).join(' · ')}</option>)}
                        </select>
                        <button className={button} disabled={!!busy||!setup.eleven_voices[i]} onClick={()=>previewVoice(c,i)}>Dengarkan contoh · pakai kredit</button>
                        {sample?.i===i&&<audio className="w-full" controls autoPlay src={sample.data}/>}
                    </>:<select className={control} aria-label={'Suara '+c.name} value={setup.voices[i]} onChange={e=>setAt('voices',i,e.target.value)}>{voices.map(v=><option key={v.key} value={v.key}>{v.key} · {v.label}</option>)}</select>}
                </div>)}</div>
                <div className="rounded-xl border border-slate-700 bg-slate-950 p-4">
                    <fieldset disabled={!!busy}>
                        <legend className="mb-2 font-semibold text-amber-200">Gerakan video</legend>
                        <div className="flex flex-wrap gap-2">
                            {[['camera','Kamera'],['face','Gerak wajah'],['gpu','Full Motion AI · Kaggle GPU']].map(([mode,label])=>{
                                const selected=mode===(setup.full_motion?'gpu':setup.motion?'face':'camera');
                                return <label key={mode} className={'flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm '+(selected?'border-amber-300 bg-amber-300/10 text-amber-100':'border-slate-700')}>
                                    <input type="radio" name="movement" className="accent-amber-300" checked={selected}
                                        onChange={()=>update({motion:mode==='face',full_motion:mode==='gpu'})}/>{label}
                                </label>;
                            })}
                        </div>
                    </fieldset>
                    {setup.full_motion?<div className="mt-3 space-y-1 text-sm leading-6 text-slate-300">
                        <p>Jelaskan gerakan tubuh, tangan, dan benda di setiap adegan. LTX-Video membuat klip dari ilustrasi lalu studio menyesuaikan durasinya dengan dialog.</p>
                        <p className="text-xs leading-5 text-slate-400">Saat dijalankan, gambar adegan dan arahan gerak disimpan di dataset privat Kaggle dan memakai kuota GPU. Audio tetap di studio. Video diperbesar ke resolusi ekspor. Periksa tangan, wajah, dan gerak bibir setelah render.</p>
                        {setup.parent_id&&source?.full_motion&&<p className="text-xs leading-5 text-sky-200">Studio memakai ulang klip yang sudah selesai jika gambar, arahan gerak, variasi, durasi, dan rasio tetap sama.</p>}
                        {gpu?.reason&&<p className="text-amber-200">{gpu.reason}</p>}
                    </div>:<p className="mt-2 text-sm leading-6 text-slate-300">{setup.motion
                        ? 'Pilih nama lalu klik tengah wajah di setiap adegan. Bibir mengikuti intensitas suara, mata berkedip dan kepala bergerak ringan. Wajah yang tidak terdeteksi akan tetap diam.'
                        : 'Pilih nama atau objek lalu klik posisinya pada gambar untuk mengatur kamera. Langkah ini opsional.'}</p>}
                </div>
                {!setup.full_motion&&<div className="sticky top-16 z-10 flex flex-wrap gap-2 rounded-xl bg-slate-900 py-2">
                    {labels.map(([id,label])=><button className={button+(tool===id?' border-amber-300 text-amber-200':'')} aria-pressed={tool===id} key={id} onClick={()=>setTool(id)}>{label}</button>)}
                </div>}
                <div className="grid gap-3 lg:grid-cols-3">{parsed.scenes.map((s,i)=><article key={i} className="min-w-0 space-y-3 rounded-xl bg-slate-950 p-3">
                    <div><span className="text-xs font-semibold text-amber-300">{s.start}–{s.start+s.duration_sec} detik</span><h4 className="font-bold">{i+1} · {s.title}</h4></div>
                    <ImageSlot id={setup.images[i]} label={s.title} items={items} disabled={!!busy} change={v=>assign('images',i,v,parsed.title+' · Adegan '+(i+1))}>
                        {!setup.full_motion&&<div className="relative mx-auto w-fit max-w-full cursor-crosshair" onClick={e=>{
                            const rect=e.currentTarget.getBoundingClientRect();
                            setAt('focus',i,{...setup.focus[i],[tool]:{x:(e.clientX-rect.left)/rect.width,y:(e.clientY-rect.top)/rect.height}});
                        }}>
                            <img className="block max-h-96 max-w-full rounded-md" draggable={false} src={url(setup.images[i])} alt={s.visual||s.title}/>
                            {Object.entries(setup.focus[i]||{}).map(([k,p])=><span key={k} className="pointer-events-none absolute h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-amber-400 shadow" style={{left:p.x*100+'%',top:p.y*100+'%'}}/>)}
                        </div>}
                    </ImageSlot>
                    {setup.full_motion?<div className="block text-sm font-medium text-amber-100">
                        Arahan gerak · Adegan {i+1}
                        <textarea className={control+' mt-1 text-sm leading-5'} rows={6} maxLength={1200}
                            aria-label={'Arahan gerak adegan '+(i+1)} placeholder="Contoh: Perempuan di kiri mengangkat sendok. Kamera tetap."
                            value={setup.motion_prompts[i]} disabled={!!busy} onChange={e=>setAt('motion_prompts',i,e.target.value)}/>
                        <button className="mt-1 block text-xs text-slate-400 underline" disabled={!!busy} type="button" onClick={()=>setAt('motion_prompts',i,sceneMotion(s))}>Gunakan arahan naskah</button>
                        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                            <button type="button" className={button} disabled={!!busy} onClick={()=>setAt('motion_takes',i,{seed:1+Math.floor(Math.random()*2147483646)})}>Ganti variasi</button>
                            <span>{setup.motion_takes[i]?.seed?'Variasi '+setup.motion_takes[i].seed:'Variasi awal'}</span>
                        </div>
                        <details className="mt-2 text-xs text-slate-300">
                            <summary className="cursor-pointer">Potong gerak · {setup.motion_ranges[i].start}–{setup.motion_ranges[i].end}%</summary>
                            <p className="my-2">Buang bagian awal atau akhir yang rusak. Sisa gerak diperlambat agar durasi dialog tetap sama.</p>
                            {['start','end'].map(side=><label className="flex items-center gap-2" key={side}>
                                {side==='start'?'Awal':'Akhir'}
                                <input type="range" disabled={!!busy} className="min-w-0 flex-1 accent-amber-300" min={side==='start'?0:setup.motion_ranges[i].start+20}
                                    max={side==='start'?setup.motion_ranges[i].end-20:100} value={setup.motion_ranges[i][side]}
                                    onChange={e=>setAt('motion_ranges',i,{...setup.motion_ranges[i],[side]:Number(e.target.value)})}/>
                                {setup.motion_ranges[i][side]}%
                            </label>)}
                        </details>
                    </div>:<div className="flex flex-wrap gap-1">{labels.filter(([k])=>setup.focus[i]?.[k]).map(([k,label])=><button className={button} key={k} onClick={()=>{const next={...setup.focus[i]};delete next[k];setAt('focus',i,next);}}>{label} ×</button>)}</div>}
                    {setup.motion&&parsed.cast.length>1&&parsed.cast.some((c,k)=>!setup.focus[i]?.[k] && s.lines.some(l=>l.speaker===c.name))&&
                        <p className="text-xs text-amber-200">Wajah penutur yang belum ditandai — {parsed.cast.filter((c,k)=>!setup.focus[i]?.[k] && s.lines.some(l=>l.speaker===c.name)).map(c=>c.name).join(', ')}</p>}
                    {s.lines.map((line,j)=><p className="text-sm" key={j}><b className="text-slate-400">{line.speaker}</b> {line.words}</p>)}
                    <p className="text-xs text-slate-400">{[s.kamera,s.sfx,s.ending].filter(Boolean).join(' · ')}</p>
                </article>)}</div>
                {warungAudio && <label className="flex items-start gap-2 rounded-lg bg-slate-950/60 p-3 text-sm">
                    <input className="mt-1 accent-amber-300" type="checkbox" disabled={!!busy} checked={setup.warung_audio} onChange={e=>update({warung_audio:e.target.checked})}/>
                    <span>Warung Sore · musik komedi, suasana warung dan denting sendok
                        <span className="block text-xs text-slate-400">Campur dengan dialog dan simpan ketiga WAV dalam folder aset proyek. ZIP tersedia setelah render.</span>
                    </span>
                </label>}
                <div className="flex flex-wrap items-center gap-3">
                    <select aria-label="Resolusi animatik" className={control+' max-w-36'} value={setup.resolution} onChange={e=>update({resolution:e.target.value})}><option value="hd">HD</option><option value="fullhd">Full HD</option></select>
                    <select aria-label="Subtitle animatik" className={control+' max-w-52'} value={setup.caption} onChange={e=>update({caption:e.target.value})}><option value="burned_and_srt">Subtitle + SRT</option><option value="srt_only">SRT terpisah</option><option value="none">Tanpa subtitle</option></select>
                    <button className={button} disabled={!!busy||!setup.images.every(Boolean)} onClick={savePackage}>Unduh paket proyek</button>
                    <button disabled={!!busy||missingVoice||!setup.images.every(Boolean)||(setup.full_motion&&gpu?.available===false)} onClick={run} className={primary+' ml-auto'}><Play size={16}/>{setup.full_motion?'Jalankan video di Kaggle':'Jalankan video'}</button>
                </div>
                {!setup.images.every(Boolean)&&<p className="text-right text-xs text-amber-200">Lengkapi gambar setiap adegan untuk menjalankan video.</p>}
            </>}
            {(busy||error)&&<p role="status" className={'sticky bottom-3 z-20 rounded-lg bg-slate-800 p-3 text-sm '+(error?'text-rose-300':'text-amber-200')}>{error||busy}</p>}
        </div>}
    </section>;
}
