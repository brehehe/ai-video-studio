import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import objects from '../../../tools/v61/objects.json';
import sceneRules from '../../../tools/v61/scene_rules.json';

const BUSY = ['queued', 'planning', 'validating', 'voicing', 'timing', 'previewing', 'rendering', 'mixing', 'checking'];
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

async function api(url, method = 'GET', body) {
    const res = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: body !== undefined ? JSON.stringify(body) : undefined,
        credentials: 'same-origin',
    });
    let data = {};
    try { data = await res.json(); } catch (e) { /* ignore */ }
    if (!res.ok) {
        const err = new Error(data.message || (res.status === 419 ? 'Sesi kedaluwarsa — muat ulang halaman.' : `Gagal (${res.status})`));
        err.data = data;
        throw err;
    }
    return data;
}

const STATUS_LABEL = {
    queued: 'Dalam antrean', planning: 'Menyusun cerita', validating: 'Memvalidasi', voicing: 'Menyuarakan dialog',
    timing: 'Menghitung waktu', previewing: 'Pratinjau shot', rendering: 'Merender frame', mixing: 'Menggabungkan video',
    checking: 'Memeriksa hasil', ready: 'Siap', needs_asset: 'Aset belum tersedia', needs_review: 'Perlu ditinjau',
    paused_capacity: 'Dijeda (mesin sibuk)', cancelled: 'Dibatalkan', failed: 'Gagal',
};
const STATUS_STYLE = {
    ready: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
    failed: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
    cancelled: 'bg-slate-500/15 text-slate-300 border-slate-500/30',
    needs_review: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
    needs_asset: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
    paused_capacity: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
};
const SAMPLES = [
    { id: 'tamu', title: 'Bel Pintu Misterius', location: 'Teras · motor, bel dan pintu', canvas: true },
    { id: 'koin', title: 'Ayah Menanam Uang', location: 'Kebun', canvas: true },
    { id: 'cabai', title: 'Ibu Menanam Cabai', location: 'Halaman', canvas: true, seconds: 15, prompt: 'Ibu menanam sayur di halaman rumah, kemudian Bapak datang membawa terasi dan ingin menanamnya supaya bisa langsung panen sambal.' },
    { id: 'nasi', title: 'Ibu Menggoreng Beras', location: 'Dapur', canvas: true },
    { id: 'ibu', title: 'Ibu Menggoreng Beras', location: 'Dapur' },
    { id: 'ayah', title: 'Ayah Menanam Uang', location: 'Kebun' },
];

const objectPattern = new RegExp('\\b(?:' + Object.keys(objects.names).sort((a,b) => b.length-a.length)
    .map(name => name.replace(/[.*+?^\${}()|[\]\\]/g, '\\$&')).join('|') + ')\\b', 'giu');
const actions = Object.entries(objects.motion).map(([key, pattern]) => [key, new RegExp('\\b(?:' + pattern + ')\\b', 'i')]);
const actionNames = { fish:'Memancing', grow:'Menanam', cook:'Memasak', ride:'Berkendara', fly:'Terbang', chase:'Mengejar', find:'Mencari', give:'Menyerahkan benda' };
const illustrationCount = new Set(Object.values(objects.names)).size;

function IllustrationPicker({ onChoose }) {
    const [query,setQuery] = useState('');
    const matches = Object.keys(objects.names).filter(name => name.includes(query.trim().toLowerCase())).sort((a,b)=>a.length-b.length).slice(0,12);
    return <details className="mt-3 text-sm">
        <summary className="cursor-pointer text-amber-300">Cari benda dan hewan di {illustrationCount} ilustrasi</summary>
        <input value={query} aria-label="Cari ilustrasi" type="search" onChange={e=>setQuery(e.target.value)}
            placeholder="Cari kucing, balon, sepeda…" className="mt-3 w-full rounded-xl border border-slate-700 bg-slate-950 p-3 text-slate-100" />
        <div className="mt-2 flex flex-wrap gap-2">
            {matches.map(name=><button type="button" key={name} onClick={()=>onChoose(name)}
                className="rounded-full border border-slate-700 px-3 py-1.5 text-slate-200 hover:border-amber-300">+ {name}</button>)}
            {!matches.length && <p className="text-slate-400">Belum ada ilustrasi persis. Untuk benda sederhana, sebutkan bentuk atau warnanya dalam judul.</p>}
        </div>
        <p className="mt-2 text-xs text-slate-500">Ilustrasi Noto Emoji oleh Google · Nama Indonesia dari Unicode CLDR</p>
    </details>;
}

function SceneCheck({ prompt, form, setForm, catalog }) {
    const idea = prompt.trim().toLowerCase();
    if (idea.length < 4 || form.visual_engine !== 'canvas2d') return null;
    const rules = sceneRules.filter(item => new RegExp('\\b(?:' + item.pattern + ')\\b', 'i').test(idea));
    const named = items => items.filter(item => idea.split(/[^a-z0-9_]+/).includes(item.id));
    const places = named(catalog.sets);
    const actors = named(catalog.actors);
    const objects = named(catalog.props);
    const rule = rules.length === 1 && !/\b(?:tanpa|jangan|bukan|tidak)\s+(?:suara\s+)?(?:bel|pot|wajan|buku|bakso)\b/.test(idea) ? rules[0] : null;
    const motor = /\b(?:suara|bunyi|deru|efek|mendengar|terdengar)\s+(?:mesin\s+)?(?:sepeda\s+)?motor\b/g;
    const visible = idea.replace(motor, '').replace(/\b(?:tanpa|jangan|bukan) (?:ada |pakai )?[\w-]+/g,'');
    const art = [...new Set(visible.match(objectPattern) || [])];
    const motion = actions.find(([,rx])=>rx.test(visible))?.[0];
    const shore = visible.match(/\b(kolam|sungai|danau|empang|laut|pantai)\b/)?.[1] || (motion==='fish' ? 'kolam' : '');
    const auto = art.length || shore;
    const limit = !!auto && (art.length>3 || actors.length>2 || places.length>1);
    const conflict = rule && places.some(p => p.id !== rule.place && !(['garden','coin'].includes(rule.key) && ['halaman','kebun'].includes(p.id)));
    const location = shore || (places.length ? places.map(p => p.label).join(', ') : rule?.title);
    const note = shore && places.some(p=>['kelas','dapur'].includes(p.id)) ? 'Pilih satu latar utama, perairan atau ruangan.'
        : limit ? 'Pisahkan ide menjadi beberapa cerita dengan maksimal dua pemeran, satu lokasi, dan tiga objek utama.'
        : motion==='fish' ? 'Pancing dan pelampung bergerak bersama. Hasil pancingan muncul saat tali ditarik.'
        : !auto && motion && !rule && !objects.length ? 'Studio akan mencoba menyusun benda dari bentuk sederhana. Jika bentuknya belum cocok, periksa pratinjau dan perjelas judul.'
        : auto ? 'Ilustrasi akan disusun sesuai aksi. Aktifkan pratinjau untuk mengecek hasil sebelum ekspor.'
        : conflict ? 'Lokasi dan benda perlu diperiksa bersama. Perjelas tempat aksi di dalam ide.'
        : rules.length > 1 ? 'Ada beberapa aksi utama. Jelaskan urutan perpindahan tempat dan benda.'
        : !rule ? 'Studio akan menyusun lokasi dan aksi dari naskah. Sebutkan tokoh, tempat dan benda utama agar lebih tepat.'
        : rule.detail;
    const review = form.mode === 'review';
    return (
        <aside aria-label="Analisis judul" className="mt-2 rounded-xl border border-slate-700 bg-slate-950/70 p-4 text-sm leading-relaxed">
            <h3 className="font-semibold text-amber-200">Analisis awal {location && <span>· {location}</span>}</h3>
            <p className="mt-1 text-slate-300">{note}</p>
            {!!auto && <div className="mt-2 flex flex-wrap gap-2">
                {[actionNames[motion],...art].filter(Boolean).map((word,i)=><span key={i} className="rounded-lg bg-sky-400/10 px-2 py-1 text-sky-200">{word}</span>)}
            </div>}
            {motor.test(idea) && <p className="text-slate-300">Motor terdengar dari luar layar.</p>}
            {!rule && objects.length > 0 && <p className="text-slate-400">Benda yang disebut · {objects.map(p => p.label).join(', ')}</p>}
            {actors.length > 0 && form.narration !== 'single' && <p className="mt-1 text-xs text-slate-400">Tokoh · {actors.map(a => a.label + ' (' + (form.actor_voices[a.id] || a.voice) + ')').join(', ')}</p>}
            <label className="mt-3 flex items-start gap-2 text-sm text-slate-200">
                <input type="checkbox" className="mt-1 accent-amber-400" checked={review} onChange={e => setForm({ ...form, mode:e.target.checked ? 'review' : 'auto' })} />
                Periksa gambar tiap adegan sebelum render akhir
            </label>
        </aside>
    );
}

function StorySamples({ examples, usePrompt, engine }) {
    const [playing, setPlaying] = useState('');
    return (
        <section className="mx-auto mt-7 max-w-3xl">
            <h2 className="mb-1 text-sm font-semibold text-slate-200">Coba cerita keluarga</h2>
            <p className="mb-3 text-sm text-slate-400">{engine === 'canvas2d' ? 'Empat contoh ini punya gerakan khusus. Untuk cerita baru, cukup tulis judul dan pilih durasi.' : 'Contoh animasi 3D dari Studio.'}</p>
            <div className="grid gap-4 sm:grid-cols-2">
                {SAMPLES.filter(sample => !!sample.canvas === (engine === 'canvas2d')).map(({ id, title, location, seconds = 30, prompt }) => (
                    <article key={id} className="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900">
                        {examples.includes(id) && (playing === id ? (
                            <video className="mx-auto max-h-[58vh] w-full bg-black" autoPlay controls playsInline src={`/studio/samples/${id}.mp4`} />
                        ) : (
                            <button type="button" onClick={() => setPlaying(id)} className="group relative block aspect-[2/1] w-full overflow-hidden" aria-label={`Putar ${title}`}>
                                <img className="h-full w-full object-cover transition-transform group-hover:scale-105" src={`/studio/samples/${id}.jpg`} alt="" />
                                <span className="absolute bottom-3 left-3 rounded-full bg-slate-950/90 px-3 py-1 text-xs text-white">▶  0:{seconds}</span>
                            </button>
                        ))}
                        <div className="p-4">
                            <div className="text-xs text-slate-400">{engine === 'canvas2d' ? '2D' : '3D'} · {location}</div>
                            <h3 className="my-1 text-base font-bold">{title}</h3>
                            <div className="mt-3 flex flex-wrap items-center gap-3 text-sm">
                                <button type="button" className="font-semibold text-amber-300 hover:underline" onClick={() => usePrompt(prompt || title,seconds)}>Pakai ide ini ↗</button>
                                {examples.includes(id) && <a className="text-slate-300 hover:underline" href={`/studio/samples/${id}.mp4?download=1`}>Unduh MP4</a>}
                            </div>
                        </div>
                    </article>
                ))}
            </div>
        </section>
    );
}

function fmtBytes(n) {
    if (!n) return '';
    if (n > 1048576) return `${(n / 1048576).toFixed(1)} MB`;
    return `${Math.max(1, Math.round(n / 1024))} KB`;
}
function fmtSec(s) {
    if (s === null || s === undefined) return '';
    s = Math.max(0, Math.round(s));
    return s >= 60 ? `${Math.floor(s / 60)} m ${s % 60} dtk` : `${s} dtk`;
}
function Badge({ status }) {
    return (
        <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium ${STATUS_STYLE[status] || 'bg-sky-500/10 text-sky-300 border-sky-500/30'}`}>
            {BUSY.includes(status) && <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-current" />}
            {STATUS_LABEL[status] || status}
        </span>
    );
}
function Swatch({ color }) {
    return <span className="inline-block h-3.5 w-3.5 rounded-full border border-white/20" style={{ background: `#${color}` }} />;
}

function ShotEditor({ shot, catalog, disabled, onSave }) {
    const d = shot.data;
    const [open, setOpen] = useState(false);
    const [camera, setCamera] = useState(d.camera);
    const [light, setLight] = useState(d.light);
    const [effects, setEffects] = useState(d.sfx || []);
    const updateEffect = (i, patch) => setEffects(items => items.map((item, n) => n === i ? { ...item, ...patch } : item));
    const [texts, setTexts] = useState((d.speech || []).map((s) => s.words));
    const [saving, setSaving] = useState(false);
    const [err, setErr] = useState('');
    const setDef = catalog.sets.find((s) => s.id === d.set);
    const lights = setDef?.lights || ['pagi'];
    const actorLabel = (id) => catalog.actors.find((a) => a.id === id)?.label || (id === 'narrator' ? 'Narator' : id);
    const propLabel = (id) => catalog.props.find((p) => p.id === id)?.label || id;
    const verbLabel = (id) => catalog.motions.find((m) => m.id === id)?.label || id;
    const save = async () => {
        setSaving(true); setErr('');
        try {
            const speech = (d.speech || []).map((s, i) => ({ ...s, words: (texts[i] || '').trim() }));
            await onSave(shot.id, { camera, light, speech, sfx: effects });
            setOpen(false);
        } catch (e) {
            setErr(e.message + (e.data?.errors?.shot ? `: ${[].concat(e.data.errors.shot).join(', ')}` : ''));
        } finally { setSaving(false); }
    };
    return (
        <div className={`rounded-xl border ${shot.dirty ? 'border-amber-400/50' : 'border-slate-800'} bg-slate-900/60 p-4`}>
            <div className="flex flex-wrap items-center gap-2 text-sm">
                <span className="rounded-md bg-slate-800 px-2 py-0.5 font-mono text-xs text-amber-300">{shot.id}</span>
                <span className="font-medium">{setDef?.label || d.set}</span>
                <span className="text-slate-400">· {(d.ms / 1000).toFixed(1)} dtk · kamera {catalog.cameras.find((c) => c.id === d.camera)?.label || d.camera} · {d.light}</span>
                {shot.dirty && <span className="rounded bg-amber-400/20 px-1.5 text-xs text-amber-300">diedit</span>}
                <button onClick={() => setOpen(!open)} disabled={disabled} className="ml-auto rounded-lg border border-slate-700 px-2.5 py-1 text-xs hover:border-amber-400 disabled:opacity-40">
                    {open ? 'Tutup' : 'Edit adegan'}
                </button>
            </div>
            <div className="mt-2 flex flex-wrap gap-1.5 text-xs text-slate-300">
                {(d.cast || []).map((c) => <span key={c} className="rounded bg-slate-800 px-1.5 py-0.5">{actorLabel(c)}</span>)}
                {(d.props || []).map((p) => <span key={p} className="rounded bg-teal-900/50 px-1.5 py-0.5 text-teal-200">{propLabel(p)}</span>)}
                {(d.sfx || []).map((e, i) => <span key={i} className="rounded bg-amber-900/40 px-1.5 py-0.5 text-amber-200">{catalog.sfx.find(v => v.id === e.sound)?.label || e.sound} · {(e.at_ms / 1000).toFixed(2)} dtk</span>)}
                {(d.actions || []).map((a, i) => (
                    <span key={i} className="rounded border border-slate-700 px-1.5 py-0.5 text-slate-400">{actorLabel(a.who)}: {verbLabel(a.verb)}{a.target ? ` → ${propLabel(a.target)}` : ''}</span>
                ))}
            </div>
            {d.placement && <p className="mt-2 text-xs text-amber-200">{d.placement}</p>}
            {(d.speech || []).length > 0 && !open && (
                <div className="mt-2 space-y-1">
                    {d.speech.map((s, i) => (
                        <div key={i} className="text-sm text-slate-200"><span className="text-slate-400">{actorLabel(s.speaker)} {s.voice_id || s.voice}</span> “{s.words}”</div>
                    ))}
                </div>
            )}
            {open && (
                <div className="mt-3 space-y-3 border-t border-slate-800 pt-3">
                    <div className="flex flex-wrap gap-3">
                        <label className="text-xs text-slate-400">Kamera
                            <select value={camera} onChange={(e) => setCamera(e.target.value)} className="ml-2 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100">
                                {catalog.cameras.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
                            </select>
                        </label>
                        <label className="text-xs text-slate-400">Cahaya
                            <select value={light} onChange={(e) => setLight(e.target.value)} className="ml-2 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100">
                                {lights.map((l) => <option key={l} value={l}>{l}</option>)}
                            </select>
                        </label>
                    </div>
                    {(d.speech || []).map((s, i) => (
                        <label key={i} className="block text-xs text-slate-400">{actorLabel(s.speaker)}
                            <input value={texts[i] || ''} onChange={(e) => { const t = [...texts]; t[i] = e.target.value; setTexts(t); }}
                                className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-sm text-slate-100" />
                        </label>
                    ))}
                    <div className="space-y-2 rounded-lg bg-slate-950/60 p-3">
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <strong>Efek suara</strong>
                            <button type="button" className="text-amber-300" onClick={() => setEffects([...effects, {sound:'bel', at_ms:0}])}>+ Tambah efek</button>
                        </div>
                        {effects.map((fx, i) => (
                            <div key={i} className="space-y-2">
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <select className="max-w-full rounded-lg bg-slate-800 p-2" value={fx.sound} aria-label="Jenis efek" onChange={e => updateEffect(i, {sound:e.target.value})}>
                                        {catalog.sfx.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}
                                    </select>
                                    <label>Mulai pada {Number(fx.at_ms/1000).toFixed(2)} dtk
                                        <input type="range" min={0} max={d.ms-1} step={1} value={fx.at_ms} onChange={e => updateEffect(i,{at_ms:Number(e.target.value)})} className="block accent-amber-300" />
                                    </label>
                                    <button type="button" className="text-rose-300" onClick={() => setEffects(effects.filter((_, n) => i !== n))}>Hapus efek</button>
                                </div>
                                <audio controls preload="none" className="h-9 w-full" aria-label="Dengarkan efek" key={fx.sound} src={`/studio/samples/fx-${fx.sound}.mp3`} />
                            </div>
                        ))}
                    </div>
                    {(d.speech || []).length === 0 && <div className="text-xs text-slate-500">Shot ini tanpa dialog. Kamera & cahaya tetap bisa diubah.</div>}
                    {err && <div className="rounded-lg bg-rose-500/10 px-3 py-2 text-xs text-rose-300">{err}</div>}
                    <div className="flex gap-2">
                        <button onClick={save} disabled={saving} className="rounded-lg bg-amber-400 px-3 py-1.5 text-sm font-semibold text-slate-950 hover:bg-amber-300 disabled:opacity-50">
                            {saving ? 'Menyimpan…' : 'Simpan perubahan'}
                        </button>
                        <button onClick={() => { setOpen(false); setEffects(d.sfx || []); setTexts((d.speech || []).map((s) => s.words)); setCamera(d.camera); setLight(d.light); }} className="rounded-lg border border-slate-700 px-3 py-1.5 text-sm hover:border-slate-500">Batal</button>
                    </div>
                </div>
            )}
        </div>
    );
}

export default function Studio() {
    const { props } = usePage();
    const [catalog, setCatalog] = useState(props.catalog);
    const [cfg, setCfg] = useState(props.config);
    const [projects, setProjects] = useState(props.projects || []);
    const [active, setActive] = useState(null);
    const [prompt, setPrompt] = useState('');
    const [adv, setAdv] = useState(false);
    const [form, setForm] = useState({
        visual_engine: 'canvas2d',
        duration_seconds: props.config?.default_duration || 30,
        ratio: props.config?.default_ratio || '9:16',
        quality: 'final',
        mode: 'auto',
        fps: props.config?.default_fps || 30,
        title_mode: props.config?.title_mode || 'hook',
        subtitle_burn: true,
        narrator_voice: '',
        narration: 'hybrid',
        actor_voices: {},
        background: 'auto',
    });
    const narratorKey = form.narrator_voice || (form.visual_engine === 'canvas2d' ? 'F5' : 'M2');
    const [voiceActor, setVoiceActor] = useState('raka');
    const [effect, setEffect] = useState('bel');
    const selectedActor = catalog?.actors?.find(a => a.id === voiceActor);
    const actorVoice = form.actor_voices[voiceActor] || selectedActor?.voice || 'M5';
    const rolePreview = ['ayah','raka','ibu'].includes(voiceActor) && actorVoice === selectedActor?.voice;
    const voiceClip = rolePreview ? `role-${voiceActor}` : `preview-${actorVoice}-off`;
    const soundtrack = form.background !== 'auto' ? form.background
        : /\b(?:bel|pintu|motor|misteri\w*|kejutan|tamu)\b/i.test(prompt) ? 'misteri'
        : /\b(?:tenang|lembut|edukasi|haru|sedih)\b/i.test(prompt) ? 'soft' : 'komedi';
    const previewMusic = /\btanpa (?:musik|backsound)/i.test(prompt) ? 'off' : soundtrack;
    const [busy, setBusy] = useState('');
    const [toast, setToast] = useState('');
    const [error, setError] = useState('');
    const [infoOpen, setInfoOpen] = useState(false);
    const ideaRef = useRef(null);
    const requestKey = useRef(null);
    const activeIdRef = useRef(null);
    activeIdRef.current = active?.id || null;

    const notify = (msg, isErr = false) => { if (isErr) { setError(msg); setTimeout(() => setError(''), 7000); } else { setToast(msg); setTimeout(() => setToast(''), 4000); } };

    const refreshBootstrap = useCallback(async () => {
        try {
            const d = await api('/studio/bootstrap');
            setCatalog(d.catalog); setCfg(d.config); setProjects(d.projects);
        } catch (e) { /* diam */ }
    }, []);

    const loadProject = useCallback(async (id, silent = false) => {
        try {
            const d = await api(`/studio/projects/${id}`);
            setActive((prev) => (prev && prev.id === d.data.id ? d.data : d.data));
        } catch (e) { if (!silent) notify(e.message, true); }
    }, []);

    // polling proyek aktif selama berjalan
    useEffect(() => {
        if (!active || !BUSY.includes(active.status)) return undefined;
        const t = setInterval(() => { if (activeIdRef.current) loadProject(activeIdRef.current, true); }, 1500);
        return () => clearInterval(t);
    }, [active?.id, active?.status, loadProject]);
    useEffect(() => {
        if (active && !BUSY.includes(active.status)) refreshBootstrap();
    }, [active?.status, active?.id, refreshBootstrap]);

    const opts = () => {
        const o = {
            visual_engine: form.visual_engine,
            duration_seconds: Number(form.duration_seconds), ratio: form.ratio, quality: form.quality,
            mode: form.mode, fps: Number(form.fps || 30), title_mode: form.title_mode || 'hook',
            subtitle_burn: !!form.subtitle_burn, narration: form.narration, background: form.background,
        };
        if (form.narration !== 'dialogue' && form.narrator_voice) o.narrator_voice = form.narrator_voice;
        if (form.narration !== 'single' && Object.keys(form.actor_voices).length) o.actor_voices = form.actor_voices;
        return o;
    };

    const create = async () => {
        if (prompt.trim().length < 4) { notify('Tulis ide cerita dulu (minimal 4 karakter).', true); return; }
        setBusy('create'); setError('');
        try {
            const payload = { prompt: prompt.trim(), options: opts() };
            const fingerprint = JSON.stringify(payload);
            if (requestKey.current?.fingerprint !== fingerprint) {
                requestKey.current = { fingerprint, id: Array.from(crypto.getRandomValues(new Uint32Array(4))).join('-') };
            }
            const d = await api('/studio/projects', 'POST', { ...payload, idempotency_key: requestKey.current.id });
            requestKey.current = null;
            setActive(d.data); refreshBootstrap(); notify('Proyek dibuat — video diproses otomatis.');
        } catch (e) { notify(e.message + (e.data?.errors ? ' ' + Object.values(e.data.errors).flat().join(' ') : ''), true); }
        finally { setBusy(''); }
    };
    const act = async (kind) => {
        if (!active) return;
        setBusy(kind); setError('');
        try {
            const map = { cancel: 'cancel', resume: 'resume', render: 'render' };
            const d = await api(`/studio/projects/${active.id}/${map[kind]}`, 'POST', kind === 'render' ? { options: active.options } : {});
            if (d.data) setActive(d.data);
            notify(d.message || 'Berhasil.');
            refreshBootstrap();
        } catch (e) { notify(e.message, true); }
        finally { setBusy(''); }
    };
    const variation = async () => {
        if (!active) return;
        setBusy('variation');
        try {
            const d = await api('/studio/projects', 'POST', { prompt: active.prompt, options: { ...active.options, seed: 1 + Math.floor(Math.random() * 99999997), approved: false } });
            setActive(d.data); refreshBootstrap(); notify('Variasi baru dibuat.');
        } catch (e) { notify(e.message, true); }
        finally { setBusy(''); }
    };
    const removeProject = async (id) => {
        setBusy('delete');
        try {
            await api(`/studio/projects/${id}`, 'DELETE');
            if (active?.id === id) setActive(null);
            refreshBootstrap(); notify('Proyek dihapus.');
        } catch (e) { notify(e.message, true); }
        finally { setBusy(''); }
    };
    const saveShot = async (shotKey, payload) => {
        if (!active) return;
        const d = await api(`/studio/projects/${active.id}/shots/${shotKey}`, 'PATCH', payload);
        setActive(d.data); refreshBootstrap(); notify(`Adegan ${shotKey} diperbarui. Klik Render ulang untuk video baru.`);
    };
    const exportOf = (kind) => (active?.exports || []).find((e) => e.kind === kind);
    const mp4 = exportOf('mp4');
    const poster = exportOf('poster');
    const planningFailure = active?.status === 'failed' && /plan_invalid/.test(active?.message || active?.job?.error || '');
    const isBusy = active && BUSY.includes(active.status);
    const shots = active?.shots || [];
    const castManifest = active?.plan?.cast || [];
    const actorInfo = (id) => catalog.actors.find((a) => a.id === id) || {};
    const voiceLabel = (key) => catalog.voices.find((v) => v.key === key)?.label || key;

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100">
            <Head title="Animasi 2D dan 3D dari Satu Prompt" />
            <header className="sticky top-0 z-20 border-b border-slate-800/80 bg-slate-950/90 backdrop-blur">
                <div className="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
                    <button onClick={() => { setActive(null); refreshBootstrap(); }} className="flex items-center gap-2 text-left">
                        <span className="grid h-8 w-8 place-items-center rounded-lg bg-amber-400 font-black text-slate-950">{(active ? active.options?.visual_engine : form.visual_engine) === 'canvas2d' ? '2D' : '3D'}</span>
                        <span>
                            <span className="block text-sm font-bold leading-tight">AI Video Studio <span className="text-amber-300">V6.2</span></span>
                            <span className="block text-[11px] leading-tight text-slate-400">Generator Video AI · Studio lokal</span>
                        </span>
                    </button>
                    <div className="ml-auto flex items-center gap-3 text-sm text-slate-400">
                        <span className="hidden sm:inline">{props.user?.name}</span>
                        <a href="/nonu" className="rounded-lg border border-amber-500/50 bg-amber-400/10 px-3 py-1.5 text-xs font-semibold text-amber-200 hover:bg-amber-400/20">NONU Studio 6.3 · Pratinjau</a>
                        <button onClick={() => router.post('/logout')} className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs hover:border-slate-500">Keluar</button>
                    </div>
                </div>
            </header>

            {toast && <div className="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-xl border border-emerald-500/30 bg-emerald-950/95 px-4 py-2.5 text-sm text-emerald-200 shadow-xl">{toast}</div>}
            {error && <div className="fixed bottom-4 left-1/2 z-50 max-w-xl -translate-x-1/2 rounded-xl border border-rose-500/30 bg-rose-950/95 px-4 py-2.5 text-sm text-rose-200 shadow-xl">{error}</div>}

            <main className="mx-auto max-w-6xl px-4 pb-20">
                {!active && (
                    <>
                        <section className="pt-7 pb-5 text-center sm:pt-10">
                            <div className="mb-3 inline-flex items-center gap-2 rounded-full border border-amber-400/30 bg-amber-400/10 px-3 py-1 text-xs font-medium text-amber-200">
                                Animasi 2D & 3D · TikTok, Reels & YouTube Shorts
                            </div>
                            <h1 className="text-3xl font-black tracking-tight sm:text-5xl">Apa ceritamu hari ini?</h1>
                            <p className="mx-auto mt-3 max-w-2xl text-sm text-slate-400 sm:text-base">
                                Tulis ide, tokoh, atau dialog yang kamu inginkan. Studio menyusun adegan, suara Indonesia, dan subtitle untuk videomu.
                            </p>
                        </section>

                        <section className="mx-auto max-w-3xl rounded-2xl border border-slate-800 bg-slate-900/70 p-4 shadow-2xl sm:p-5">
                            <div role="group" aria-label="Gaya animasi" className="mb-4 grid grid-cols-2 gap-2">
                                {[['canvas2d', 'Kartun 2D', 'Canvas · Chibi'], ['blender3d', 'Animasi 3D', 'Blender · Studio']].map(([value, label, hint]) => (
                                    <button type="button" key={value} aria-pressed={form.visual_engine === value}
                                        onClick={() => setForm(prev => ({ ...prev, visual_engine: value }))}
                                        className={`rounded-xl border px-3 py-2.5 text-left transition-colors ${form.visual_engine === value ? 'border-amber-400 bg-amber-400/10 text-amber-200' : 'border-slate-700 text-slate-300 hover:bg-slate-800'}`}>
                                        <span className="block text-sm font-bold">{label}</span>
                                        <span className="mt-0.5 block text-xs opacity-80">{hint}</span>
                                    </button>
                                ))}
                            </div>
                            <textarea ref={ideaRef} aria-label="Ide video" value={prompt} onChange={(e) => {
                                setPrompt(e.target.value);
                                const seconds = e.target.value.match(/\b(15|30|45|60)\s*(detik|dtk)\b/i);
                                if (seconds) setForm(prev => ({ ...prev, duration_seconds: Number(seconds[1]) }));
                            }} rows={3} maxLength={4000}
                                placeholder="Misalnya, Kakek Memancing di Kolam Susu…" 
                                className="w-full resize-none rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-base outline-none placeholder:text-slate-600 focus:border-amber-400" />
                            {form.visual_engine === 'canvas2d' && <IllustrationPicker onChoose={name=>{
                                setPrompt(value=>(value.trim()+' '+name).trim().slice(0,4000));
                                ideaRef.current?.focus();
                            }} />}
                            <SceneCheck prompt={prompt} form={form} setForm={setForm} catalog={catalog} />
                            <div className="mt-3 flex flex-wrap items-center gap-3">
                                <div role="group" aria-label="Durasi video" className="flex flex-wrap rounded-xl bg-slate-950 p-1">
                                    {[15,30,45,60].map(seconds => <button key={seconds} type="button" aria-pressed={seconds === form.duration_seconds}
                                        onClick={() => setForm({ ...form, duration_seconds: seconds })}
                                        className={`rounded-lg px-2 py-2 text-sm font-semibold sm:px-3 ${seconds === form.duration_seconds ? 'bg-slate-700 text-amber-200' : 'text-slate-400 hover:text-white'}`}>{seconds} dtk</button>)}
                                </div>
                                <button onClick={create} disabled={busy === 'create' || prompt.trim().length < 4}
                                    className="rounded-xl bg-amber-400 px-6 py-2.5 text-base font-bold text-slate-950 shadow-lg shadow-amber-400/20 hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-40">
                                    {busy === 'create' ? 'Mengirim…' : 'Buat video'}
                                </button>
                                <button onClick={() => setAdv(!adv)} className="rounded-xl border border-slate-700 px-4 py-2.5 text-sm text-slate-300 hover:border-slate-500">
                                    {adv ? 'Sembunyikan pilihan lanjutan' : 'Pilihan lanjutan'}
                                </button>
                                <span className="text-xs text-slate-500">{form.ratio} · {form.fps} fps · {form.quality === 'final' ? 'Final' : 'Pratinjau'} · Privat</span>
                            </div>
                            {adv && (
                                <div className="mt-4 grid gap-3 border-t border-slate-800 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                                    <label className="text-xs text-slate-400">Penceritaan
                                        <select value={form.narration} onChange={(e) => setForm({ ...form, narration: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="hybrid">Narator dan dialog</option><option value="dialogue">Dialog tanpa narator</option><option value="single">Satu narator</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Rasio
                                        <select value={form.ratio} onChange={(e) => setForm({ ...form, ratio: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="9:16">9:16 vertikal</option><option value="16:9">16:9 horizontal</option><option value="1:1">1:1 persegi</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Kualitas
                                        <select value={form.quality} onChange={(e) => setForm({ ...form, quality: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="final">Final · tinggi 1280 px</option><option value="pratinjau">Pratinjau cepat</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Mode
                                        <select value={form.mode} onChange={(e) => setForm({ ...form, mode: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="auto">Otomatis penuh</option><option value="review">Tinjau pratinjau dulu</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Frame rate (asli)
                                        <select value={form.fps} onChange={(e) => setForm({ ...form, fps: Number(e.target.value) })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value={30}>30 fps (disarankan, seperti referensi)</option><option value={24}>24 fps</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Judul pembuka
                                        <select value={form.title_mode} onChange={(e) => setForm({ ...form, title_mode: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="hook">Hook otomatis (0–2,2 dtk, putih-kuning)</option><option value="none">Tanpa judul di gambar</option>
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Suara narator
                                        <select disabled={form.narration === 'dialogue'} value={form.narrator_voice} onChange={(e) => setForm({ ...form, narrator_voice: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="">Otomatis · {form.visual_engine === 'canvas2d' ? 'F5' : 'M2'}</option>
                                            {(catalog.voices || []).filter((v) => v.engine === 'supertonic').map((v) => <option key={v.key} value={v.key}>{v.key} · {v.label}</option>)}
                                        </select>
                                    </label>
                                    <label className="text-xs text-slate-400">Musik latar
                                        <select value={form.background} onChange={(e) => setForm({ ...form, background: e.target.value })} className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                                            <option value="auto">Otomatis sesuai cerita</option>
                                            <option value="misteri">Misteri jenaka</option>
                                            <option value="komedi">Komedi ringan</option>
                                            <option value="soft">Komedi · pelan</option>
                                            <option value="off">Tanpa musik dan suasana</option>
                                        </select>
                                    </label>
                                    <label className="flex items-center gap-2 self-end rounded-lg border border-slate-800 bg-slate-950/50 px-3 py-2 text-xs text-slate-300">
                                        <input type="checkbox" checked={!!form.subtitle_burn} onChange={(e) => setForm({ ...form, subtitle_burn: e.target.checked })} /> Tampilkan subtitle dalam video
                                    </label>
                                    <div className="rounded-xl bg-slate-950/70 p-3 sm:col-span-2 lg:col-span-3">
                                        {form.narration === 'dialogue' ? (
                                            <p className="text-xs text-slate-300">Hanya tokoh yang berbicara. Suara mengikuti karakter yang tampil.</p>
                                        ) : (
                                            <>
                                                <p className="mb-2 text-xs font-semibold text-amber-200">Dengarkan contoh narator {narratorKey} dan latar pilihanmu</p>
                                                <audio controls preload="none" className="h-10 w-full" aria-label="Contoh narator dan musik"
                                                    key={narratorKey + previewMusic} src={`/studio/samples/preview-${narratorKey}-${previewMusic}.mp3`} />
                                            </>
                                        )}
                                        <p className="mt-2 text-xs text-slate-400">{previewMusic === 'off' ? 'Efek adegan tetap terdengar.' : 'Musik otomatis mengecil saat ada yang berbicara.'}</p>
                                    </div>
                                    {form.narration !== 'single' && (
                                        <div className="min-w-0 rounded-xl bg-slate-950/70 p-3 sm:col-span-2 lg:col-span-3">
                                            <p className="text-xs font-semibold text-amber-200">Suara tokoh · Supertonic 3</p>
                                            <div className="my-2 grid gap-2 sm:grid-cols-2">
                                                <select aria-label="Pilih tokoh" className="rounded-lg bg-slate-900 p-2 text-sm" value={voiceActor} onChange={e => setVoiceActor(e.target.value)}>
                                                    {catalog.actors.filter(a => form.visual_engine === 'canvas2d' || !['kakek','nenek'].includes(a.id)).map(a => <option key={a.id} value={a.id}>{a.label} · {form.actor_voices[a.id] || 'Otomatis'}</option>)}
                                                </select>
                                                <select aria-label="Suara tokoh" className="rounded-lg bg-slate-900 p-2 text-sm" value={form.actor_voices[voiceActor] || ''} onChange={e => {
                                                    const voices = { ...form.actor_voices };
                                                    if (e.target.value) voices[voiceActor] = e.target.value;
                                                    else delete voices[voiceActor];
                                                    setForm({ ...form, actor_voices: voices });
                                                }}>
                                                    <option value="">Otomatis · {selectedActor?.voice}</option>
                                                    {catalog.voices.map(v => <option key={v.key} value={v.key}>{v.key} · {v.label}</option>)}
                                                </select>
                                            </div>
                                            <audio controls preload="none" aria-label="Contoh suara tokoh" className="h-10 w-full" key={voiceClip} src={`/studio/samples/${voiceClip}.mp3`} />
                                            {rolePreview && <p className="mt-2 text-xs text-amber-200">Cuplikan dialog {selectedActor?.label} · {actorVoice}</p>}
                                            <p className="mt-2 text-xs text-slate-400">Pilih tokoh lain untuk mengatur suaranya juga. Jika dua pembicara memakai suara yang sama, Studio membedakannya otomatis.</p>
                                        </div>
                                    )}
                                    <div className="min-w-0 rounded-xl bg-slate-950/70 p-3 sm:col-span-2 lg:col-span-3">
                                        <label className="text-xs font-semibold text-amber-200">Dengarkan efek adegan
                                            <select className="my-2 w-full rounded-lg bg-slate-900 p-2 text-sm text-slate-200" value={effect} onChange={e => setEffect(e.target.value)}>
                                                {catalog.sfx.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}
                                            </select>
                                        </label>
                                        <audio controls preload="none" aria-label="Contoh efek" className="h-10 w-full" key={effect} src={`/studio/samples/fx-${effect}.mp3`} />
                                        <p className="mt-2 text-xs text-slate-400">Untuk memakai efek, tulis aksinya dalam ide cerita. Misalnya, “Terdengar suara sepeda motor lewat, bel berbunyi, lalu Ibu membuka pintu.”</p>
                                    </div>
                                </div>
                            )}
                        </section>

                        <StorySamples key={form.visual_engine} engine={form.visual_engine} examples={cfg.examples || []} usePrompt={(idea,seconds) => {
                            setPrompt(idea);
                            setForm(prev => ({ ...prev, duration_seconds: seconds }));
                            ideaRef.current?.focus();
                            ideaRef.current?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                        }} />

                        <section className="mt-10 grid gap-4 md:grid-cols-4">
                            <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                <div className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Karakter</div>
                                <div className="flex flex-wrap gap-1.5">
                                    {(catalog.actors || []).map((a) => (
                                        <span key={a.id} title={`${a.label} · suara ${voiceLabel(a.voice)}`} className="inline-flex items-center gap-1.5 rounded-lg bg-slate-800/80 px-2 py-1 text-xs">
                                            <Swatch color={a.shirt} />{a.label}
                                        </span>
                                    ))}
                                </div>
                            </div>
                            <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                <div className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Lokasi</div>
                                <ul className="space-y-1 text-sm text-slate-300">{(catalog.sets || []).map((s) => <li key={s.id}>• {s.label}</li>)}</ul>
                            </div>
                            <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                <div className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Properti</div>
                                <div className="flex flex-wrap gap-1.5 text-xs text-slate-300">{(catalog.props || []).map((p) => <span key={p.id} className="rounded bg-slate-800/80 px-2 py-1">{p.label}</span>)}</div>
                            </div>
                            <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                <div className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Suara Indonesia</div>
                                <div className="text-sm text-slate-300">{catalog.narrator?.label} · Supertonic 3 ({catalog.voices?.filter((v) => v.engine === 'supertonic').length} gaya)</div>
                                <div className="mt-1 text-xs text-slate-500">Semua suara menggunakan Supertonic 3. Durasi dialog mengikuti hasil rekaman.</div>
                            </div>
                        </section>

                        <section className="mt-8 grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                <div className="mb-3 flex items-center justify-between">
                                    <h2 className="font-semibold">Riwayat proyek</h2>
                                    <span className="text-xs text-slate-500">{projects.length} proyek</span>
                                </div>
                                {projects.length === 0 && <div className="rounded-xl border border-dashed border-slate-800 p-6 text-center text-sm text-slate-500">Belum ada proyek. Tulis idemu di atas lalu klik Buat video.</div>}
                                <div className="max-h-96 space-y-2 overflow-auto pr-1">
                                    {projects.map((p) => (
                                        <div key={p.id} className="group flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-950/50 p-3 hover:border-amber-400/50">
                                            <button onClick={() => loadProject(p.id)} className="min-w-0 flex-1 text-left">
                                                <div className="truncate text-sm font-medium">{p.title || 'Tanpa judul'}</div>
                                                <div className="truncate text-xs text-slate-500">{p.prompt}</div>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                                    <Badge status={p.status} />
                                                    <span>{p.visual_engine === 'canvas2d' ? '2D' : '3D'} · {p.duration_seconds || 30} dtk · {p.ratio}</span>
                                                    {p.has_video && <span className="text-emerald-400">● ada video</span>}
                                                    {p.status === 'rendering' && p.frames_total > 0 && <span>{p.progress}/{p.frames_total} frame</span>}
                                                </div>
                                            </button>
                                            <button onClick={() => removeProject(p.id)} title="Hapus proyek" className="rounded-lg border border-transparent px-2 py-1 text-xs text-slate-600 hover:border-rose-500/40 hover:text-rose-300">hapus</button>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="space-y-4">
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4">
                                    <h2 className="font-semibold">Uji suara Indonesia</h2>
                                    <p className="my-2 text-sm text-slate-400">Dengarkan contoh narator dan musik. Pilih suara lain di Pilihan lanjutan.</p>
                                    <audio controls preload="none" className="w-full min-w-0" key={narratorKey + previewMusic} src={`/studio/samples/preview-${narratorKey}-${previewMusic}.mp3`} />
                                </div>
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/50 p-4 text-xs text-slate-400">
                                    <div className="mb-2 text-sm font-semibold text-slate-200">Cara kerja singkat</div>
                                    <ol className="list-decimal space-y-1 pl-4">
                                        <li>Qwen lokal menyusun cerita dari ide dan aset yang tersedia. Jika aset utama belum ada, Studio memberi tahu apa yang kurang.</li>
                                        <li>Dialog disuarakan TTS Indonesia, durasi WAV diukur, jadwal & SRT dikunci.</li>
                                        <li>Studio menampilkan tiga cuplikan per adegan dan merender video dengan {form.visual_engine === 'canvas2d' ? 'Canvas 2D' : 'Blender dan raster CPU'}.</li>
                                        <li>Audio + SFX digabung, MP4 H.264/AAC diverifikasi FFprobe, ekspor privat disimpan.</li>
                                    </ol>
                                </div>
                            </div>
                        </section>
                    </>
                )}

                {active && (
                    <section className="pt-6">
                        <button onClick={() => { setActive(null); refreshBootstrap(); }} className="mb-4 text-sm text-slate-400 hover:text-amber-300">← Proyek baru</button>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="min-w-0">
                                <h1 className="break-words text-2xl font-bold sm:text-3xl">{active.title || 'Tanpa judul'}</h1>
                                <p className="mt-1 max-w-2xl break-words text-sm text-slate-400">“{active.prompt}”</p>
                                <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                                    <Badge status={active.status} />
                                    <span>{active.options?.visual_engine === 'canvas2d' ? 'Kartun 2D' : 'Animasi 3D'} · {active.options?.duration_seconds || 30} dtk · {active.options?.ratio || '9:16'} · {active.options?.quality === 'pratinjau' ? 'pratinjau' : 'final'}</span>
                                    {active.revision && <span>revisi v{active.revision.version}</span>}
                                    {active.shots?.length > 0 && <span>{active.shots.length} shot</span>}
                                    {active.needs_render && <span className="rounded bg-amber-400/15 px-2 py-0.5 text-amber-300">perubahan belum dirender</span>}
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {isBusy && <button onClick={() => act('cancel')} disabled={busy === 'cancel'} className="rounded-xl border border-rose-500/40 px-4 py-2 text-sm text-rose-300 hover:bg-rose-500/10">Batalkan</button>}
                                {['cancelled', 'failed', 'paused_capacity'].includes(active.status) && <button onClick={() => act('resume')} disabled={busy === 'resume'} className="rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-300">Lanjutkan</button>}
                                {active.status === 'needs_review' && (active.previews?.length > 0) && active.settings?.awaiting_review && active.options?.mode === 'review' && <button onClick={() => act('resume')} disabled={busy === 'resume'} className="rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-300">Lanjutkan Render</button>}
                                {!isBusy && active.revision && <button onClick={() => act('render')} disabled={busy === 'render'} className="rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-300 disabled:opacity-50">{mp4 && !active.needs_render ? 'Render ulang' : 'Render video'}</button>}
                                {!isBusy && active.revision && <button onClick={variation} disabled={busy === 'variation'} className="rounded-xl border border-slate-700 px-4 py-2 text-sm hover:border-amber-400">Buat variasi</button>}
                            </div>
                        </div>

                        <div className="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_360px]">
                            <div className="space-y-4">
                                {/* Panel pekerjaan */}
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="font-semibold">{STATUS_LABEL[active.status] || active.status}</div>
                                        {active.job?.frames_total > 0 && <div className="text-xs text-slate-400">{active.job.progress || 0} / {active.job.frames_total} frame {active.job.eta_seconds ? `· sisa ±${fmtSec(active.job.eta_seconds)}` : ''}</div>}
                                    </div>
                                    <div className="mt-1 text-sm text-slate-300">{planningFailure ? 'Naskah belum selesai. Klik Lanjutkan untuk menyusun ulang dari judul yang sama.' : active.message || active.job?.message || '—'}</div>
                                    {active.job?.frames_total > 0 && (
                                        <div className="mt-3 h-2 overflow-hidden rounded-full bg-slate-800">
                                            <div className={`h-full rounded-full bg-amber-400 transition-all ${isBusy && active.status !== 'rendering' && active.status !== 'previewing' ? 'animate-pulse' : ''}`}
                                                style={{ width: `${Math.min(100, Math.round(((active.job.progress || 0) / Math.max(1, active.job.frames_total)) * 100))}%` }} />
                                        </div>
                                    )}
                                    {active.job?.warnings?.length > 0 && (
                                        <ul className="mt-3 space-y-1 rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-200">
                                            {active.job.warnings.map((w, i) => <li key={i}>⚠ {w}</li>)}
                                        </ul>
                                    )}
                                    {!planningFailure && active.job?.error && active.job.error !== active.message && <div className="mt-3 rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-300">{active.job.error}</div>}
                                    {active.status === 'needs_asset' && active.settings?.missing_assets?.length > 0 && (
                                        <div className="mt-3 rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-200">
                                            Periksa ide untuk <b>{active.settings.missing_assets.join(', ')}</b>. Ide asli tetap tersimpan.
                                            <button type="button" className="ml-2 font-bold underline" onClick={()=>{
                                                setPrompt(active.prompt);
                                                setForm(prev=>({...prev,...active.options,actor_voices:active.options?.actor_voices || {},visual_engine:'canvas2d'}));
                                                setActive(null);
                                            }}>Ubah ide di Kartun 2D</button>
                                        </div>
                                    )}
                                    {active.job?.timings && Object.keys(active.job.timings).length > 0 && !isBusy && (
                                        <div className="mt-3 flex flex-wrap gap-2 text-[11px] text-slate-500">
                                            {Object.entries(active.job.timings).map(([k, v]) => <span key={k} className="rounded bg-slate-800/70 px-2 py-0.5">{k}: {v} dtk</span>)}
                                            {active.job.runner && <span className="rounded bg-slate-800/70 px-2 py-0.5">runner: {active.job.runner}</span>}
                                        </div>
                                    )}
                                </div>

                                {/* Pemutar hasil */}
                                {mp4 ? (
                                    <div className="rounded-2xl border border-slate-800 bg-black/60 p-3">
                                        <video key={mp4.url} controls playsInline poster={poster?.url} src={mp4.url} className="mx-auto max-h-[70vh] w-auto max-w-full rounded-xl" />
                                        <div className="mt-3 flex flex-wrap items-center gap-2">
                                            <a href={mp4.url + "?download=1"} className="rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-300">Unduh MP4</a>
                                            {exportOf('cover') && <a href={exportOf('cover').url} className="rounded-xl border border-slate-700 px-3 py-2 text-sm hover:border-slate-500">Sampul</a>}
                                            {poster && <a href={poster.url + "?download=1"} className="rounded-xl border border-slate-700 px-3 py-2 text-sm hover:border-slate-500">Poster PNG</a>}
                                            {exportOf('srt') && <a href={exportOf('srt').url} className="rounded-xl border border-slate-700 px-3 py-2 text-sm hover:border-slate-500">SRT</a>}
                                            {exportOf('bundle') && <a href={exportOf('bundle').url} className="rounded-xl border border-slate-700 px-3 py-2 text-sm hover:border-slate-500">Paket ZIP</a>}
                                            <span className="ml-auto text-xs text-slate-500">{fmtBytes(mp4.bytes)} · {mp4.meta?.width}×{mp4.meta?.height} · {(mp4.meta?.frames || 0)} frame{mp4.meta?.subtitle_burn ? ' · subtitle terbakar' : ''}</span>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="rounded-2xl border border-dashed border-slate-800 p-8 text-center text-sm text-slate-500">
                                        {isBusy ? 'Video sedang diproses. Halaman ini memperbarui status otomatis.' : 'Belum ada video. Klik Render video untuk memproses storyboard.'}
                                    </div>
                                )}

                                {/* Pratinjau shot */}
                                {(active.previews || []).length > 0 && (
                                    <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                        <div className="mb-3 flex items-center justify-between">
                                            <h2 className="font-semibold">Pratinjau tiap shot</h2>
                                            <span className="text-xs text-slate-500">{active.previews.reduce((total,p) => total + (p.frames?.length || 1), 0)} frame uji</span>
                                        </div>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            {active.previews.map((p) => (
                                                <figure key={p.shot} className="overflow-hidden rounded-xl border border-slate-800 bg-slate-950">
                                                    <img src={p.url} alt={`Pratinjau ${p.shot}`} className="mx-auto max-h-80 w-full object-contain" loading="lazy" />
                                                    <figcaption className="px-2 py-1 text-center text-[11px] text-slate-400">{p.shot}{p.frames?.length === 3 && ' · Awal / Aksi / Akhir'}</figcaption>
                                                </figure>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {/* Storyboard editor */}
                                {shots.length > 0 && (
                                    <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                        <div className="mb-3 flex items-center justify-between">
                                            <h2 className="font-semibold">Storyboard & edit adegan</h2>
                                            <span className="text-xs text-slate-500">Revisi ringan: ubah dialog/kamera/cahaya lalu Render ulang</span>
                                        </div>
                                        <div className="space-y-3">
                                            {shots.map((s) => <ShotEditor key={s.id + (active.revision?.id || '')} shot={s} catalog={catalog} disabled={isBusy} onSave={saveShot} />)}
                                        </div>
                                    </div>
                                )}
                            </div>

                            <aside className="space-y-4">
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                    <h2 className="mb-2 text-sm font-semibold">Tokoh terkunci (manifest proyek)</h2>
                                    {castManifest.length === 0 && <div className="text-xs text-slate-500">Manifest aktor muncul setelah cerita disusun.</div>}
                                    <div className="space-y-2">
                                        {castManifest.map((c) => {
                                            const info = actorInfo(c.id);
                                            return (
                                                <div key={c.id} className="flex items-center gap-2 rounded-lg bg-slate-950/50 px-2.5 py-2 text-xs">
                                                    <Swatch color={c.shirt || info.shirt} />
                                                    <div className="min-w-0 flex-1">
                                                        <div className="truncate font-medium text-slate-200">{info.label || c.id} <span className="text-slate-500">· rig {c.rig || info.rig}</span></div>
                                                        <div className="truncate text-slate-500">suara {voiceLabel(c.voice)} · versi rig v001</div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                    <p className="mt-2 text-[11px] text-slate-500">Pemeran & versi rig disimpan per proyek; variasi tidak menimpa versi lama.</p>
                                </div>

                                {active.events?.length > 0 && (
                                    <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                        <h2 className="mb-2 text-sm font-semibold">Catatan proses</h2>
                                        <ul className="max-h-64 space-y-1.5 overflow-auto pr-1 text-xs">
                                            {active.events.map((e) => (
                                                <li key={e.id} className={e.level === 'error' ? 'text-rose-300' : e.level === 'warning' ? 'text-amber-300' : 'text-slate-400'}>
                                                    <span className="mr-1 text-slate-600">{e.at ? new Date(e.at).toLocaleTimeString('id-ID') : ''}</span>{e.message}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                                {active.settings?.verified && (
                                    <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4 text-xs text-slate-400">
                                        <h2 className="mb-2 text-sm font-semibold text-slate-200">Pemeriksaan video</h2>
                                        <div className="mb-2 text-amber-200">{active.settings.verified.qa_status === 'TINJAU' ? 'Periksa jeda suara dan subtitle.' : 'Putar dan dengarkan sebelum mengunggah.'}</div>
                                        {exportOf('qa_status') && <a className="underline" href={exportOf('qa_status').url}>Unduh laporan teknis</a>}
                                        <div>✓ {active.settings.verified.frames} frame · {active.settings.verified.width}×{active.settings.verified.height} · {active.settings.verified.fps} fps</div>
                                        <div>✓ {active.settings.verified.codec}/{active.settings.verified.pix_fmt} · {active.settings.verified.audio}</div>
                                        <div>✓ durasi {(active.settings.verified.duration_ms / 1000).toFixed(1)} dtk · {active.settings.verified.subtitle_burn ? 'subtitle terbakar' : 'subtitle track saja'}</div>
                                    </div>
                                )}
                            </aside>
                        </div>
                    </section>
                )}
            </main>
        </div>
    );
}
