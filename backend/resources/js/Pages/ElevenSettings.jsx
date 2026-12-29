import { useEffect, useState } from 'react';
import { button, control } from './CreativeStudio';

function Account({account:a,send,busy}){
    const [priority,setPriority]=useState(a.priority);
    const [reserve,setReserve]=useState(a.reserve);
    return <div className="space-y-2 rounded-lg border border-slate-700 bg-slate-950 p-3">
        <div className="flex flex-wrap items-center gap-2">
            <b className="break-all">{a.label}</b>
            <span className="text-slate-400">{a.tier} · {a.voices?.length||0} suara</span>
            <label className="ml-auto flex items-center gap-2"><input type="checkbox" checked={a.enabled} disabled={busy}
                onChange={e=>send('/'+a.id,'PATCH',{enabled:e.target.checked})}/>Aktif</label>
        </div>
        <div className={a.remaining<=a.reserve?'text-amber-200':'text-emerald-300'}>
            {a.remaining.toLocaleString('id-ID')} / {a.credits.toLocaleString('id-ID')} kredit tersisa
            {a.remaining<=a.reserve?' · Di batas cadangan':''}
        </div>
        <p className="text-xs text-slate-400">Diperiksa {new Date(a.checked_at).toLocaleString('id-ID')}{a.reset_at?' · Reset '+new Date(a.reset_at).toLocaleDateString('id-ID'):''}</p>
        {a.problem&&<p className="text-amber-200">{a.problem}</p>}
        <div className="flex flex-wrap items-end gap-2">
            <label>Prioritas<input type="number" className={control+' block max-w-24'} min={1} max={999} value={priority} onChange={e=>setPriority(e.target.value)}/></label>
            <label>Cadangan<input type="number" className={control+' block max-w-32'} min={0} value={reserve} onChange={e=>setReserve(e.target.value)}/></label>
            <button className={button} disabled={busy} onClick={()=>send('/'+a.id,'PATCH',{priority,reserve})}>Simpan</button>
            <button className={button} disabled={busy} onClick={()=>send('/'+a.id+'/refresh','POST')}>Cek kredit & suara</button>
            <button className={button+' text-rose-300'} disabled={busy} onClick={()=>confirm('Lepas akun ini dari studio?')&&send('/'+a.id,'DELETE')}>Lepas</button>
        </div>
    </div>;
}

export default function ElevenSettings({api,accounts,setAccounts}){
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    const secure=location.protocol==='https:'||['localhost','127.0.0.1','[::1]'].includes(location.hostname);
    const send=async(path='',method='GET',body)=>{
        setBusy(true);setError('');
        try{
            const {data}=await api('/nonu/eleven'+path,method,body);
            if(Array.isArray(data))setAccounts(data);
        }catch(e){setError(e.message);}
        finally{setBusy(false);}
    };
    useEffect(()=>{send();},[]);
    return <details className="mt-3 rounded-xl border border-slate-700 p-3 text-sm">
        <summary className="cursor-pointer font-semibold text-amber-200">ElevenLabs · {accounts.length} akun terhubung</summary>
        <div className="mt-3 space-y-3">
            <p className="text-xs leading-5 text-slate-300">Gunakan API key dengan izin User Read, Voices Read, dan Text to Speech. Satu key untuk tiap workspace. Urutan dimulai dari angka terkecil. Saat kredit menipis, studio mencoba workspace berbayar berikutnya yang memiliki Voice ID yang sama. Akun gratis digunakan sendiri.</p>
            <p className="text-xs text-slate-400">Saldo mengikuti workspace. Batas per key dan pemakaian di luar studio dapat berbeda. Atur batas tagihan langsung di ElevenLabs.</p>
            {accounts.map(a=><Account key={a.id} account={a} busy={busy} send={send}/>)}
            {secure?<form className="flex flex-wrap gap-2" autoComplete="off" onSubmit={e=>{
                e.preventDefault();
                const form=e.currentTarget;
                const data=Object.fromEntries(new FormData(form));
                form.reset();
                send('','POST',{...data,reserve:500,priority:Math.min(999,10+accounts.length)});
            }}>
                <input className={control+' flex-1 basis-36'} required name="label" maxLength={80} placeholder="Nama akun"/>
                <input className={control+' flex-1 basis-52'} required type="password" autoComplete="new-password" minLength={16} maxLength={256} name="api_key" placeholder="API key ElevenLabs"/>
                <button className={button} disabled={busy}>Hubungkan akun</button>
            </form>:<p className="break-words rounded-lg bg-slate-950 p-3 text-xs leading-5">Gunakan HTTPS atau akses lokal untuk menambahkan key. Dari terminal server di folder backend, jalankan <code className="text-amber-200">php artisan studio:eleven-add</code> lalu muat ulang halaman ini.</p>}
            {busy&&<p role="status">Memeriksa ElevenLabs…</p>}
            {error&&<p role="alert" className="text-rose-300">{error}</p>}
        </div>
    </details>;
}
