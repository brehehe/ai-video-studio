import { useEffect, useState, useRef } from 'react';
import { Aperture, BookImage, Clapperboard, LoaderCircle, Sparkles, UserRound } from 'lucide-react';

export const control = 'min-w-0 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-amber-400 outline-none';
export const button = 'rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-200 hover:border-amber-400 disabled:opacity-50';
const primary = 'inline-flex items-center justify-center gap-2 rounded-lg bg-amber-400 px-4 py-2.5 text-sm font-bold text-slate-950 hover:bg-amber-300 disabled:opacity-50';
const kinds = [['character','Karakter',UserRound],['illustration','Ilustrasi',BookImage],['storyboard','Storyboard',Clapperboard]];

const newProfile = {name:'',age:28,gender:'',voice_profile_id:'',shirt_color:'',personality:'',relations:'',outfit:'',appearance:{}};
function VoiceTake({scene,patch}) {
    const recorder = useRef(null);
    const [error,setError]=useState('');
    const [recording,setRecording]=useState(false);
    const [preview,setPreview]=useState('');
    useEffect(()=>{
        if (!scene.audio) {setPreview('');return;}
        const url=URL.createObjectURL(scene.audio);
        setPreview(url);
        return ()=>URL.revokeObjectURL(url);
    },[scene.audio]);
    useEffect(()=>()=>{const r=recorder.current;if(r){r.onstop=null;r.stream.getTracks().forEach(t=>t.stop());}},[]);
    const record=async()=>{
        if(recording){recorder.current.stop();return;}
        let stream;
        try {
            stream=await navigator.mediaDevices.getUserMedia({audio:true});
            const r=new MediaRecorder(stream);
            recorder.current=r;
            const parts=[];
            r.ondataavailable=e=>parts.push(e.data);
            r.onstop=()=>{
                stream.getTracks().forEach(t=>t.stop());setRecording(false);
                patch({audio:new File(parts,'suara.'+(r.mimeType.includes('mp4')?'mp4':'webm'),{type:r.mimeType})});
            };
            r.start();setRecording(true);
            setTimeout(()=>{if(r.state==='recording')r.stop();},19500);
        } catch(e){stream?.getTracks().forEach(t=>t.stop());setError('Mikrofon tidak tersedia. Izinkan akses atau unggah rekaman.');}
    };
    return <details className="text-xs text-slate-300"><summary className="cursor-pointer">{scene.audio||scene.hasRecording?'Rekaman khusus':'Suara otomatis · ganti dengan rekaman'}</summary>
        <div className="my-2 flex flex-wrap items-center gap-2">
            <input className="max-w-full" aria-label="Unggah rekaman" type="file" accept="audio/*" onChange={e=>patch({audio:e.target.files?.[0]})}/>
            {navigator.mediaDevices?.getUserMedia && window.MediaRecorder ? <button className={button} onClick={record}>{recording?'Berhenti':'Rekam suara'}</button> : <span>Mikrofon memerlukan HTTPS.</span>}
            {(scene.audio||scene.hasRecording)&&<button className={button} onClick={()=>patch({audio:null,hasRecording:false,detach_audio:true})}>Gunakan TTS</button>}
            {preview&&<audio controls src={preview}/>}
        </div>
        {error||'Satu penutur dan satu baris teks per rekaman. Maksimal 20 detik. Kosongkan teks untuk transkripsi otomatis Bahasa Indonesia.'}
    </details>;
}

export function SceneTools({ scene, patch, onDraw, library, onRevise }) {
    const [instruction, setInstruction] = useState('');
    return <div className="mt-2 space-y-2">
        <div className="grid gap-2 sm:grid-cols-2">
            <select aria-label="Kamera" className={control} value={scene.camera || ''} onChange={e=>patch({camera:e.target.value})}>
                <option value="">Kamera otomatis</option>
                {['lebar','dekat','dua_tokoh','gerak_mendekat','reaksi'].map(c=><option key={c} value={c}>{c.replaceAll('_',' ')}</option>)}
            </select>
            <select aria-label="Lokasi" className={control} value={scene.location || ''} onChange={e=>patch({location:e.target.value})}>
                <option value="">Lokasi otomatis</option>
                {['gang','kelas','lapangan','halaman','dapur','kebun'].map(c=><option key={c}>{c}</option>)}
            </select>
        </div>
        {library.length>0 && <fieldset className="flex flex-wrap gap-3 text-xs text-slate-300">
            <legend className="mb-1 text-slate-400">Pemeran · kosongkan untuk otomatis</legend>
            {library.map(c=><label key={c.id}><input type="checkbox" className="accent-amber-400" checked={(scene.character_ids || []).includes(c.id)}
                onChange={e=>patch({character_ids:e.target.checked ? [...(scene.character_ids||[]),c.id] : scene.character_ids.filter(id=>id!==c.id)})}/> {c.name}</label>)}
        </fieldset>}
        <div className="flex flex-wrap gap-2">
            <input className={control+' flex-1'} placeholder="Deskripsi visual" value={scene.illustration || ''} onChange={e=>patch({illustration:e.target.value})}/>
            <button className={button} onClick={onDraw}>Buat ilustrasi</button>
        </div>
        {scene.asset_url && !scene.file && <div className="flex items-center gap-2"><img className="h-24 rounded-lg" src={scene.asset_url} alt="Referensi adegan"/><button className={button} onClick={()=>patch({asset_id:null,asset_url:null})}>Lepas gambar</button></div>}
        <VoiceTake scene={scene} patch={patch}/>
        <details className="text-xs text-amber-200"><summary className="cursor-pointer">Revisi dengan Qwen</summary>
            <div className="mt-2 flex gap-2"><input className={control} placeholder="Buat ekspresinya lebih terkejut" value={instruction} onChange={e=>setInstruction(e.target.value)}/>
            <button disabled={!instruction.trim()} className={button} onClick={()=>onRevise(instruction)}>Usulkan</button></div></details>
    </div>;
}

export default function CreativeStudio({ uploaded, api, apiForm, notify, form, cast, scenes, onApply, onPick, onSaved, loadProject, saved, voices, draft, setDraft, globalAsset, setGlobalAsset, references, setReferences }) {
    const [items,setItems]=useState([]);
    const [page,setPage]=useState(1);
    const [next,setNext]=useState(false);
    const [loading,setLoading]=useState(false);
    const [filter,setFilter]=useState('');
    const [category,setCategory]=useState('');
    const [file,setFile]=useState(null);
    const [target,setTarget]=useState('all');
    const [profile,setProfile]=useState(newProfile);
    const changeLook=(field,value)=>setProfile(prev=>({...prev,appearance:{...prev.appearance,[field]:value}}));
    const [focus,setFocus]=useState(null);
    const [refresh,setRefresh]=useState(0);
    const patch=values=>setDraft(prev=>({...prev,...values}));
    const {kind,prompt,style,shape,seed,automatic,duration,theme,instructions,reference_id}=draft;
    useEffect(()=>{setFile(null);},[kind]);
    const board=kind==='storyboard';
    useEffect(()=>{
        let alive=true,timer;
        async function reload() {
            try {
                const d=await api('/nonu/tasks?'+new URLSearchParams({page,q:filter,kind:category}));
                if (!alive) return;
                setItems(d.data);setNext(!!d.next_page_url);
                if (d.data.some(t=>['queued','processing'].includes(t.status))) timer=setTimeout(reload,4000);
            } catch(e) { if(alive) notify(e.message,true); }
        }
        timer=setTimeout(reload,filter?280:0);
        return ()=>{alive=false;clearTimeout(timer);};
    },[page,refresh,category,filter,uploaded]);
    const submit=async()=>{
        setLoading(true);
        try {
            if(board){
                await api('/nonu/tasks','POST',{...form, kind, prompt:prompt.trim()||form.narrative_raw||form.title||(globalAsset?'':cast.map(c=>c.name).join(', ')),
                    characters:cast, theme, instructions, duration, automatic:automatic && !draft.revise,
                    revise:draft.revise, reference_id:globalAsset?.id, seed:seed||null});
            }else{
                const data=new FormData();
                for(const [key,value] of Object.entries({kind,prompt,style,shape,seed,reference_id})) if(value!==''&&value!=null) data.append(key,value);
                if(file) data.append('file',file);
                await apiForm('/nonu/tasks',data);
                setFile(null);
            }
            setPage(1);setRefresh(r=>r+1);setFilter('');setCategory('');
            notify('Tugas masuk antrean. Hasil tersimpan di pustaka pribadi.');
        } catch(e){notify(e.message,true);} finally{setLoading(false);}
    };
    const save=async()=>{
        setLoading(true);
        try{
            const {name,age,gender,voice_profile_id,shirt_color,appearance,...extra}=profile;
            const d=await api('/nonu/characters','POST',{name,age,gender,voice_profile_id,shirt_color,appearance,profile:extra,style_type:form.visual_style,
                description:references[0].input.prompt.slice(0,500),references:references.map(t=>t.id),save:true});
            onSaved(d.data);setReferences([]);setProfile(newProfile);
        }catch(e){notify(e.message,true);}finally{setLoading(false);}
    };
    const duplicate=id=>{
        const c=saved.find(c=>c.id===id);
        if(!c) return;
        const look=c.appearance;
        setReferences(look.reference_ids.map(key=>({id:key,url:'/nonu/tasks/'+key+'/image',input:{prompt:c.description||c.name}})));
        setProfile({...newProfile,...look.profile,name:c.name.slice(0,52)+' Salinan',age:c.age??'',gender:c.gender||'',voice_profile_id:c.voice_profile_id,
            shirt_color:'#'+look.shirt,appearance:{hair:look.hair,hair_color:'#'+look.hair_color,skin:'#'+look.skin,pants:'#'+look.pants,
            face:look.face||'polos',pitch:look.pitch,speed:look.speed,height:look.height||''}});
        requestAnimationFrame(()=>document.getElementById('character-profile')?.scrollIntoView({behavior:'smooth'}));
    };
    const changeKind=k=>{
        setFile(null);patch({kind:k,shape:k==='character'?'portrait':'landscape',prompt:'',reference_id:'',revise:null});
    };
    return <section id="creative" className="mb-6 scroll-mt-20 overflow-hidden rounded-2xl border border-slate-700 bg-slate-900">
        <div className="grid lg:grid-cols-5">
        <div className="space-y-3 border-b border-slate-700 p-4 sm:p-5 lg:col-span-2 lg:border-b-0 lg:border-r">
            <h2 className="flex items-center gap-2 text-lg font-bold"><Aperture size={20} className="text-amber-300"/> Studio kreatif</h2>
            <div className="flex rounded-xl bg-slate-950 p-1">{kinds.map(([k,label,Icon])=><button key={k} onClick={()=>changeKind(k)} className={'flex flex-1 items-center justify-center gap-1 rounded-lg px-1 py-2 text-xs font-semibold '+(kind===k?'bg-slate-700 text-white':'text-slate-400')}><Icon size={14}/>{label}</button>)}</div>
            {kind==='character' && saved.some(c=>c.appearance?.reference_ids?.length>0) &&
                <select value="" className={control} aria-label="Salin profil" onChange={e=>duplicate(e.target.value)}>
                    <option value="">Buat variasi dari profil tersimpan…</option>
                    {saved.filter(c=>c.appearance?.reference_ids?.length>0).map(c=><option key={c.id} value={c.id}>{c.name}</option>)}
                </select>}
            <textarea rows={4} className={control} aria-label="Deskripsi" value={prompt} maxLength={board?5000:650} onChange={e=>patch({prompt:e.target.value})}
                placeholder={board?(globalAsset?'Kosongkan cerita dan judul untuk memakai ilustrasi global sebagai sumber cerita.':'Tulis cerita atau gunakan narasi dari formulir di bawah.'):kind==='character'?'Misalnya, Sari, 28 tahun, rambut disanggul, blus kuning, senyum hangat.':'Misalnya, gerobak bakso di jalan kampung saat matahari terbenam.'}/>
            {board ? <>
                <div className="flex gap-2"><input value={theme} className={control} placeholder="Tema / genre" onChange={e=>patch({theme:e.target.value})}/>
                <select className={control} value={duration} onChange={e=>patch({duration:Number(e.target.value)})}>{[10,15,20,30,45,60,90,120].map(n=><option key={n} value={n}>{n} detik</option>)}</select></div>
                <input className={control} value={instructions} placeholder="Arahan sutradara" onChange={e=>patch({instructions:e.target.value})}/>
                {globalAsset && <div className="flex items-center gap-2 text-xs text-amber-200"><img className="h-14 w-20 rounded object-cover" src={globalAsset.url} alt="Referensi global"/>Referensi cerita dan adegan</div>}
                <p className="text-xs text-slate-400">Pemeran dari Character Vault · {cast.map(c=>c.name).join(', ')||'dipilih Qwen'}</p>
                {draft.revise ? <p className="text-sm text-amber-200">Revisi adegan {draft.revise} · terapkan hasil di pustaka.</p> :
                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={automatic} onChange={e=>patch({automatic:e.target.checked})}/> Langsung render setelah storyboard siap</label>}
            </> : <>
                <div className="flex gap-2">
                    <select className={control} value={style} onChange={e=>patch({style:e.target.value})}>
                        <option value="3d">Film animasi 3D</option><option value="paint">Ilustrasi gouache</option><option value="anime">Kartun 2D</option><option value="cinema">Semi-realistis</option>
                    </select>
                    <select className={control} value={shape} onChange={e=>patch({shape:e.target.value})}><option value="portrait">Potret</option><option value="square">Persegi</option><option value="landscape">Lanskap</option></select>
                </div>
                <input type="number" min="0" max="2147483647" placeholder="Seed acak · isi angka untuk mengulang" className={control} value={seed} onChange={e=>patch({seed:e.target.value})}/>
                {reference_id && <button className={button} onClick={()=>patch({reference_id:''})}>Variasi dari gambar terpilih ×</button>}
                <label className="block text-xs text-slate-300">Atau simpan gambar sendiri · maksimal 8 MB
                <input key={file?.name||'empty'} type="file" accept="image/png,image/jpeg,image/webp" onChange={e=>setFile(e.target.files[0]||null)} className="mt-1 block w-full rounded-lg border border-dashed border-slate-700 p-2"/></label>
                {file && <button className={button} onClick={()=>setFile(null)}>{file.name} ×</button>}
            </>}
            <button className={primary+' w-full'} disabled={loading||(!board&&!prompt.trim()&&!file)} onClick={submit}><Sparkles size={16}/>{board?(automatic&&!draft.revise?'Susun dan render video':'Susun storyboard'):(file?'Simpan dan analisis':'Buat gambar')}</button>
            <p className="text-xs leading-5 text-slate-400">{board?'Qwen 4B menyusun dialog, aksi, lokasi dan kamera. Sesuaikan hasil sebelum render jika mode otomatis mati.':'Gambar dibuat di CPU dalam beberapa menit. Gambar menjadi referensi visual. Blender menggunakan model karakter 3D yang tersedia.'}</p>
        </div>
        <div className="min-w-0 p-4 sm:p-5 lg:col-span-3">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-bold">Pustaka pribadi</h2>
                <input className={control+' max-w-52'} placeholder="Cari seluruh pustaka" maxLength={100} value={filter} onChange={e=>{setPage(1);setFilter(e.target.value);}}/>
                <select aria-label="Jenis aset" className={control+' max-w-40'} value={category} onChange={e=>{setCategory(e.target.value);setPage(1);}}>
                    <option value="">Semua jenis</option>{kinds.map(([key,label])=><option key={key} value={key}>{label}</option>)}
                </select>
            </div>
            <div className="mb-3 flex flex-wrap items-center gap-2 text-xs text-slate-300">
                Terapkan ilustrasi ke
                <select className={control+' max-w-48'} value={target} onChange={e=>setTarget(e.target.value)}><option value="all">Seluruh proyek</option>{scenes.map((s,i)=><option key={i} value={i}>Adegan {i+1}</option>)}</select>
                {globalAsset && <button className={button} onClick={()=>setGlobalAsset(null)}>Referensi global ×</button>}
            </div>
            <div className="grid max-h-[480px] grid-cols-2 gap-3 overflow-y-auto pr-1 sm:grid-cols-3">
                {!items.length && <p className="col-span-full rounded-xl border border-dashed border-slate-700 p-8 text-center text-sm text-slate-400">Gambar dan storyboard akan tersimpan di sini.</p>}
                {items.map(t=><article key={t.id} className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-700 bg-slate-950">
                    {t.url ? <button onClick={()=>setFocus(t)}><img loading="lazy" className="aspect-[5/4] w-full object-cover object-top" src={t.url} alt={t.input.prompt}/></button> :
                    <div className="grid aspect-[5/4] place-content-center bg-slate-800 p-2 text-center text-xs">
                        {t.status==='ready'?<><Clapperboard className="mx-auto mb-1 text-amber-300"/>{t.result.scenes.length} adegan</>:t.status==='failed'?t.message:<><LoaderCircle className="mx-auto mb-1 animate-spin"/>{t.status==='queued'?'Dalam antrean':'Sedang dibuat'}</>}
                    </div>}
                    <div className="flex flex-1 flex-col gap-1.5 p-2">
                        <p title={t.input.prompt} className="mb-auto line-clamp-2 break-words text-xs leading-5 text-slate-300">{t.input.prompt}</p>
                        {t.url && <>
                            <button className={button} onClick={()=>onPick(t,target)}>{target==='all'?'Pakai global':'Pakai di adegan '+(Number(target)+1)}</button>
                            <button className={button} onClick={()=>{if(references.length===1&&references[0].id===t.id)setProfile(newProfile);setReferences(r=>r.some(x=>x.id===t.id)?r.filter(x=>x.id!==t.id):[...r,t]);}}>{references.some(x=>x.id===t.id)?'✓ Referensi':'＋ Karakter'}</button>
                        </>}
                        {t.result?.scenes && <button className={button} onClick={()=>onApply(t)}>{t.input.revise?'Terapkan revisi':'Buka di editor'}</button>}
                        {t.result?.project_id && <button className={button} onClick={()=>loadProject(t.result.project_id)}>Lihat produksi</button>}
                        {t.status==='failed' && <button className={button} onClick={()=>{setFile(null);patch({...t.input,reference_id:t.input.reference_id||'',seed:t.input.seed||''});}}>Isi ulang</button>}
                    </div>
                </article>)}
            </div>
            {(next||page>1)&&<div className="mt-3 flex justify-between"><button className={button} disabled={page===1} onClick={()=>setPage(p=>p-1)}>Sebelumnya</button><button className={button} disabled={!next} onClick={()=>setPage(p=>p+1)}>Berikutnya</button></div>}
        </div>
        </div>
        {references.length>0&&<div id="character-profile" className="scroll-mt-16 space-y-3 border-t border-slate-700 p-5">
            <h3 className="font-bold">Simpan karakter · {references.length} referensi</h3>
            <div className="flex gap-2 overflow-auto">{references.map(r=><button key={r.id} onClick={()=>{setReferences(prev=>prev.filter(x=>x.id!==r.id));if(references.length===1)setProfile(newProfile);}}><img className="h-20 rounded-lg" src={r.url} alt="Lepas referensi"/></button>)}</div>
            <p className="text-xs text-slate-400">Gambar pertama menjadi potret. Nama, suara, kostum dan referensi disimpan bersama agar dapat dipakai lagi.</p>
            <div className="grid gap-2 sm:grid-cols-3 lg:grid-cols-4">
            {[['name','Nama karakter'],['age','Usia'],['gender','Jenis kelamin'],['personality','Kepribadian'],['relations','Hubungan'],['outfit','Kostum']].map(([k,label])=><label key={k} className="text-xs text-slate-400">{label}<input className={control} value={profile[k]} onChange={e=>setProfile({...profile,[k]:e.target.value})}/></label>)}
            <label className="text-xs text-slate-400">Warna baju 3D
                <div className="flex gap-2"><input className="h-9 w-14" type="color" value={profile.shirt_color||'#F4C23B'} onChange={e=>setProfile({...profile,shirt_color:e.target.value})}/>
                <button className={button} onClick={()=>setProfile({...profile,shirt_color:''})}>{profile.shirt_color?'Reset warna':'Otomatis'}</button></div>
            </label>
            <label className="text-xs text-slate-400">Suara<select className={control} value={profile.voice_profile_id} onChange={e=>setProfile({...profile,voice_profile_id:e.target.value})}><option value="">Otomatis</option>{voices.map(v=><option key={v.key} value={v.key}>{v.label}</option>)}</select></label>
            <button className={primary+' self-end'} disabled={loading||!profile.name.trim()} onClick={save}>Simpan dan pilih</button></div>
            <details className="rounded-lg border border-slate-700 p-3">
                <summary className="cursor-pointer text-sm text-amber-200">Detail tampilan, suara, dan perilaku</summary>
                <div className="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    {[['hair','Rambut',['pendek','jambul','kuncir','sanggul','cepak','hijab']],['face','Ciri wajah',['polos','kacamata','kumis']]].map(([key,label,choices])=>
                    <label key={key} className="text-xs text-slate-400">{label}<select className={control} value={profile.appearance[key]||''} onChange={e=>changeLook(key,e.target.value)}>
                        <option value="">Otomatis</option>{choices.map(x=><option key={x}>{x}</option>)}</select></label>)}
                    {[['height','Tinggi (cm)',90,205,1],['pitch','Nada suara',0.85,1.15,.01],['speed','Kecepatan suara',0.85,1.20,.01]].map(([key,label,min,max,step])=>
                    <label key={key} className="text-xs text-slate-400">{label}<input type="number" className={control} placeholder={'Otomatis · '+min+'–'+max} min={min} max={max} step={step} value={profile.appearance[key]||''} onChange={e=>changeLook(key,e.target.value)}/></label>)}
                    {[['skin','Kulit','#E3B088'],['hair_color','Rambut','#231C1B'],['pants','Bawahan','#2C3E5E']].map(([key,label,color])=>
                    <label key={key} className="text-xs text-slate-400">Warna {label.toLowerCase()}<span className="flex gap-2"><input type="color" className="h-9 w-14" value={profile.appearance[key]||color} onChange={e=>changeLook(key,e.target.value)}/>
                    <button className={button} onClick={()=>changeLook(key,'')}>{profile.appearance[key]?'Reset':'Otomatis'}</button></span></label>)}
                    <p className="col-span-full text-xs text-slate-400">Catatan untuk Qwen saat menyusun cerita</p>
                    {[['role','Peran'],['body','Bentuk tubuh'],['face_shape','Bentuk wajah'],['accessories','Aksesori'],['movement','Ciri gerak'],['expression','Ekspresi'],['speech','Gaya bicara']].map(([key,label])=>
                    <label key={key} className="text-xs text-slate-400">{label}<input className={control} maxLength={300} value={profile[key]||''} onChange={e=>setProfile({...profile,[key]:e.target.value})}/></label>)}
                </div>
            </details>
        </div>}
        {focus&&<dialog open className="fixed inset-0 z-50 m-auto max-h-[92vh] w-[min(94vw,600px)] overflow-y-auto rounded-2xl border border-slate-600 bg-slate-900 p-4 text-slate-100 shadow-2xl">
            <button className={button+' float-right mb-2'} onClick={()=>setFocus(null)}>Tutup ×</button>
            <img className="mx-auto max-h-[55vh] rounded-lg" src={focus.url} alt={focus.input.prompt}/>
            <p className="mt-3 text-sm">{focus.input.prompt}</p><p className="my-2 text-xs text-slate-400">{focus.result.vision?.description||focus.message}{focus.input.seed!=null && ' · Seed '+focus.input.seed}</p>
            <div className="flex flex-wrap gap-2"><a download href={focus.url} className={button}>Unduh</a>
                <button className={button} onClick={()=>{setFile(null);patch({kind:focus.kind,style:focus.input.style,shape:focus.input.shape,prompt:focus.input.prompt,reference_id:focus.id,seed:''});setFocus(null);}}>Buat variasi</button>
            </div>
        </dialog>}
    </section>;
}
