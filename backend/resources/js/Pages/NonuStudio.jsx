import KriukartaEpisodeStudio from './KriukartaEpisodeStudio';
import IllustratedScript from './IllustratedScript';
import CreativeStudio, { SceneTools, control, button } from './CreativeStudio';
import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const BUSY = ['processing', 'rendering_kaggle'];
const STATUS_LABEL = {
    draft: 'Draft', processing: 'Diproses', rendering_kaggle: 'Render Kaggle', completed: 'Selesai', failed: 'Gagal',
};
const STATUS_STYLE = {
    draft: 'border-slate-600 bg-slate-800 text-slate-300',
    processing: 'border-amber-500/40 bg-amber-500/10 text-amber-200',
    rendering_kaggle: 'border-sky-500/40 bg-sky-500/10 text-sky-200',
    completed: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200',
    failed: 'border-rose-500/40 bg-rose-500/10 text-rose-200',
};
const STAGE_LABEL = {
    queued: 'Antrean', storyboard: 'Menyusun storyboard & analisis ilustrasi', voicing: 'Menyuarakan dialog (TTS)',
    kaggle: 'Full Motion AI · Kaggle GPU', rendering: 'Merender frame', mixing: 'Mix audio, BGM, subtitle & encode', packaging: 'Membuat bundle',
    completed: 'Selesai', failed: 'Gagal', cancelled: 'Dibatalkan',
};
const VOICE_FALLBACK = { key: 'AUTO', label: 'Otomatis (usia & gender)' };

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
        const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        const err = new Error(firstErr || data.message || `Gagal (${res.status})`);
        err.data = data;
        throw err;
    }
    return data;
}

async function apiForm(url, formData) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: formData,
        credentials: 'same-origin',
    });
    let data = {};
    try { data = await res.json(); } catch (e) { /* ignore */ }
    if (!res.ok) {
        const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        const err = new Error(firstErr || data.message || `Gagal (${res.status})`);
        err.data = data;
        throw err;
    }
    return data;
}

function Swatch({ color }) {
    return <span className="inline-block h-3.5 w-3.5 rounded-full border border-white/30" style={{ background: `#${String(color || '888888').replace('#', '')}` }} />;
}

function VoiceSelect({ value, onChange, voices, allowAuto = false }) {
    return (
        <select value={value || ''} onChange={(e) => onChange(e.target.value)}
            className="w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200 outline-none focus:border-amber-400">
            {allowAuto && <option value="">{VOICE_FALLBACK.label}</option>}
            {!allowAuto && <option value="">Pilih suara…</option>}
            {(voices || []).map((v) => <option key={v.key} value={v.key}>{v.key} · {v.label}</option>)}
        </select>
    );
}

function CharacterCard({ c, selected, onToggle }) {
    return (
        <button type="button" onClick={onToggle} aria-pressed={selected}
            className={`flex w-full items-center gap-3 rounded-xl border p-2.5 text-left transition-colors ${selected ? 'border-amber-400 bg-amber-400/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-600'}`}>
            <img src={c.asset_url} alt="" className="h-14 w-14 shrink-0 rounded-lg border border-slate-700 bg-slate-900 object-cover" />
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2 text-sm font-semibold text-slate-100">
                    <span className="truncate">{c.name}</span>
                    {c.is_saved ? <span className="rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] text-emerald-300">Library</span>
                        : <span className="rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] text-amber-300">Draf saya</span>}
                </span>
                <span className="mt-0.5 block truncate text-[11px] text-slate-400">
                    {c.appearance?.locked && 'Terkunci · '}{c.age ? `${c.age} th` : 'usia ?'} · {c.gender || '-'} · {c.appearance?.visual_style || (c.style_type === 'human_realistic' ? 'Manusia' : '3D Cartoon')} · {c.voice_profile_id}
                </span>
            </span>
            <span className={`text-xs font-bold ${selected ? 'text-amber-300' : 'text-slate-500'}`}>{selected ? '✓' : '+'}</span>
        </button>
    );
}

function ProjectStatus({ project }) {
    return (
        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-lg font-bold text-slate-100">{project.title || 'Tanpa judul'}</h2>
                <span className={`rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${STATUS_STYLE[project.status] || STATUS_STYLE.draft}`}>{STATUS_LABEL[project.status] || project.status}</span>
                <span className="text-xs text-slate-500">{project.artwork_style || (project.visual_style === 'human_realistic' ? 'Manusia Semi-Realistis' : '3D Cartoon')}</span>
            </div>
            <p className="mt-1 text-xs text-slate-400">{project.message || STAGE_LABEL[project.stage] || '—'}</p>
            {project.status==='rendering_kaggle'&&<p className="mt-2 text-xs text-sky-200">Anda bisa menutup halaman ini. Studio akan mengambil klip dan menggabungkannya dengan dialog secara otomatis.</p>}
            {BUSY.includes(project.status) && (
                <div className="mt-3">
                    <div className="h-2 overflow-hidden rounded-full bg-slate-800">
                        <div className="h-full rounded-full bg-amber-400 transition-all" style={{ width: `${Math.max(3, Math.min(100, project.progress || 0))}%` }} />
                    </div>
                    <div className="mt-1.5 flex justify-between text-[11px] text-slate-400">
                        <span>{STAGE_LABEL[project.stage] || project.stage || 'Memproses'}</span><span>{project.progress || 0}%</span>
                    </div>
                </div>
            )}
        </div>
    );
}

function SceneAnalysis({ scene }) {
    const p = scene.parsed_scene_prompt || {};
    const a = p.analysis;
    const pal = p.palette_override || a?.palette || {};
    return (
        <div className="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
            {p.set && <span className="rounded bg-slate-800 px-2 py-0.5 text-slate-300">Latar: {p.set}</span>}
            {p.light && <span className="rounded bg-slate-800 px-2 py-0.5 text-slate-300">Cahaya: {p.light}</span>}
            {p.camera && <span className="rounded bg-slate-800 px-2 py-0.5 text-slate-300">Kamera: {p.camera}</span>}
            {p.vision?.description && <p className="w-full text-slate-300">{p.vision.description}</p>}
            {a && !a.error && (
                <>
                    <span className="rounded bg-sky-500/10 px-2 py-0.5 text-sky-200">Suasana: {a.mood}</span>
                    <span className="rounded bg-sky-500/10 px-2 py-0.5 text-sky-200">Sisi subjek: {a.subject_side}</span>
                    <span className="rounded bg-sky-500/10 px-2 py-0.5 text-sky-200">Horizon: {Math.round((a.horizon_ratio || 0) * 100)}%</span>
                    {Object.entries(pal).filter(([k]) => ['sky', 'ground', 'grass', 'far'].includes(k)).map(([k, v]) => (
                        <span key={k} className="inline-flex items-center gap-1 rounded bg-slate-800 px-2 py-0.5 text-slate-300"><Swatch color={v} />{k}</span>
                    ))}
                </>
            )}
            {p.fallback_latar && <span className="rounded bg-amber-500/10 px-2 py-0.5 text-amber-200">Tanpa ilustrasi — latar dari deskripsi</span>}
            {scene.illustration_url && <a className="text-amber-300 hover:underline" href={scene.illustration_url} target="_blank" rel="noreferrer">Lihat ilustrasi acuan ↗</a>}
        </div>
    );
}

export default function NonuStudio() {
    const { props } = usePage();
    const cfg = props.config || {};
    const voices = cfg.voices || [];
    const example = cfg.structured_example || '';
    const [library, setLibrary] = useState(props.characters || []);
    const [projects, setProjects] = useState(props.projects || []);
    const [active, setActive] = useState(null);
    const [form, setForm] = useState({
        title: '', ratio:'9:16', resolution:'hd', music_mode:'soft',sfx:true, caption:'burned_and_srt', visual_style: '3d_cartoon', narrative_raw: '',
        narrator_voice: cfg.narrator_voice || 'M2', bgm: true, title_mode: 'hook',
        intro_text: '', outro_text: '',
    });
    const [editingScript,setEditingScript]=useState(false);
    const [uploaded,setUploaded]=useState(0);
    const [pasteOpen, setPasteOpen] = useState(false);
    const [pasteText, setPasteText] = useState(example);
    const [scenes, setScenes] = useState([]);
    const [selectedIds, setSelectedIds] = useState([]);
    const [newChars, setNewChars] = useState([]);
    const [globalFiles, setGlobalFiles] = useState([]);
    const [draft,setDraft] = useState({kind:'character',prompt:'',shape:'portrait',style:'3d',seed:'',reference_id:'',duration:30,automatic:false,instructions:'',theme:''});
    const [globalAsset,setGlobalAsset]=useState(null);
    const [references,setReferences]=useState([]);
    const [busy, setBusy] = useState('');
    const [toast, setToast] = useState('');
    const [error, setError] = useState('');
    const [loadingId, setLoadingId] = useState('');
    const idemRef = useRef('');
    const activeIdRef = useRef('');
    activeIdRef.current = active?.id || '';

    const notify = (msg, isErr = false) => {
        if (isErr) { setError(msg); setTimeout(() => setError(''), 8000); } else { setToast(msg); setTimeout(() => setToast(''), 4200); }
    };

    const refreshBootstrap = useCallback(async () => {
        try {
            const d = await api('/nonu/bootstrap');
            setLibrary(d.characters || []);
            setProjects(d.projects || []);
        } catch (e) { /* ignore */ }
    }, []);

    const loadProject = useCallback(async (id, silent = false) => {
        try {
            if (!silent) setLoadingId(id);
            const d = await api(`/nonu/projects/${id}`);
            setActive(d.data);
        } catch (e) { if (!silent) notify(e.message, true); } finally { if (!silent) setLoadingId(''); }
    }, []);

    useEffect(() => {
        if (!active || !BUSY.includes(active.status)) return undefined;
        const t = setInterval(() => { if (activeIdRef.current) loadProject(activeIdRef.current, true); }, 1600);
        return () => clearInterval(t);
    }, [active?.id, active?.status, loadProject]);

    useEffect(() => {
        if (active && !BUSY.includes(active.status)) refreshBootstrap();
    }, [active?.status, active?.id, refreshBootstrap]);

    useEffect(() => {
        const requested=new URLSearchParams(window.location.search).get('project');
        if ((props.projects || []).length && !activeIdRef.current) {
            const id=requested && /^[a-f0-9-]{36}$/i.test(requested)?requested:props.projects[0].id;
            loadProject(id,true);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const selectedSaved = useMemo(() => library.filter((c) => selectedIds.includes(c.id)), [library, selectedIds]);
    const totalChars = selectedIds.length + newChars.filter((c) => c.name.trim()).length;

    const toggleSaved = (id) => setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    const addNewChar = () => setNewChars((prev) => [...prev, { name: '', age: '', gender: '', description: '', voice_profile_id: '' }]);
    const updateNewChar = (i, patch) => setNewChars((prev) => prev.map((c, k) => (k === i ? { ...c, ...patch } : c)));
    const removeNewChar = (i) => setNewChars((prev) => prev.filter((_, k) => k !== i));

    const charactersForParse = () => ([
        ...selectedSaved.map((c) => ({ id:c.id, name: c.name, age: c.age, gender: c.gender, description: c.description || '' })),
        ...newChars.filter((c) => c.name.trim()).map((c) => ({
            name: c.name.trim(), age: c.age === '' ? null : Number(c.age), gender: c.gender || null,
            description: c.description || '', voice_profile_id: c.voice_profile_id || null,
        })),
    ]);

    const splitNarrative = async () => {
        if (!form.narrative_raw.trim()) { notify('Tulis narasi dulu.', true); return; }
        setBusy('split');
        try {
            const d = await api('/nonu/parse', 'POST', {
                title: form.title, visual_style: form.visual_style, narrative: form.narrative_raw,
                characters: charactersForParse(), voice_over: {},
            });
            const sc = (d.data.scenes || []).map((s) => ({ ...s, file: null }));
            setScenes(sc);
            const parsedChars = d.data.characters || [];
            if (parsedChars.length && totalChars === 0) {
                const addNew = [];
                const addIds = [];
                parsedChars.forEach((c) => {
                    if (c.match_saved_id) addIds.push(c.match_saved_id);
                    else addNew.push({ name: c.name, age: c.age ?? '', gender: c.gender || '', description: c.description || '', voice_profile_id: c.voice_profile_id || '' });
                });
                if (addIds.length) setSelectedIds(addIds);
                if (addNew.length) setNewChars(addNew);
            }
            notify(`${sc.length} scene siap diedit. Unggah ilustrasi per scene bila ada.`);
        } catch (e) { notify(e.message, true); } finally { setBusy(''); }
    };

    const applyParsed = async (text) => {
        if (!text.trim()) { notify('Tempel naskah terstruktur dulu.', true); return; }
        setBusy('parse');
        try {
            const d = await api('/nonu/parse', 'POST', { text });
            const p = d.data;
            setForm((prev) => ({
                ...prev, title: p.title || prev.title, visual_style: p.visual_style || prev.visual_style,
                narrative_raw: p.narrative_raw || prev.narrative_raw,
                narrator_voice: p.narrator_voice || prev.narrator_voice,
            }));
            setScenes((p.scenes || []).map((s) => ({ ...s, file: null })));
            const ids = [];
            const fresh = [];
            (p.characters || []).forEach((c) => {
                if (c.match_saved_id) ids.push(c.match_saved_id);
                else fresh.push({
                    name: c.name, age: c.age ?? '', gender: c.gender || '', description: c.description || '',
                    voice_profile_id: c.voice_profile_id || '',
                });
            });
            setSelectedIds(ids);
            setNewChars(fresh);
            setPasteOpen(false);
            notify(`Form terisi dari naskah: ${(p.scenes || []).length} scene, ${(p.characters || []).length} karakter.`);
        } catch (e) { notify(e.message, true); } finally { setBusy(''); }
    };

    const updateScene = (i, patch) => setScenes((prev) => prev.map((s, k) => (k === i ? { ...s, ...patch } : s)));
    const removeScene = (i) => setScenes((prev) => prev.filter((_, k) => k !== i));
    const addScene = () => setScenes((prev) => [...prev, { narration_text: '', duration_sec: 5, action_emotion: 'berbicara dan bereaksi', file: null }]);

    const saveCharacterToLibrary = async (id) => {
        try {
            await api(`/nonu/characters/${id}/save`, 'POST');
            notify('Karakter disimpan ke Library.');
            refreshBootstrap();
            if (activeIdRef.current) loadProject(activeIdRef.current, true);
        } catch (e) { notify(e.message, true); }
    };

    const jump = id => document.getElementById(id)?.scrollIntoView({behavior:'smooth'});
    const useBoard = task => {
        const input=task.input;
        if(input.revise) {
            if(!scenes[input.revise-1]) return notify('Buka proyek asal untuk menerapkan revisi.',true);
            const row=task.result.scenes[0];
            updateScene(input.revise-1,{...row,duration_sec:scenes[input.revise-1].duration_sec});
        }else{
            const chars=input.characters?.length?input.characters:task.result.names.map(name=>library.find(c=>c.name===name)||{name});
            setSelectedIds(chars.filter(c=>c.id).map(c=>c.id));
            setNewChars(chars.filter(c=>!c.id).map(c=>({...c,age:c.age??'',description:c.description||'',gender:c.gender||'',voice_profile_id:c.voice_profile_id||''})));
            setScenes(task.result.scenes);
            setForm(prev=>({...prev, title:input.title||prev.title, visual_style:input.visual_style||prev.visual_style,
                narrative_raw:input.prompt,ratio:input.ratio||prev.ratio,caption:input.caption||prev.caption,parent_id:input.parent_id||null,
                resolution:input.resolution||prev.resolution,bgm:input.bgm??prev.bgm,music_mode:input.music_mode||prev.music_mode,sfx:input.sfx??prev.sfx,
                intro_text:input.intro_text||'',outro_text:input.outro_text||'',title_mode:input.title_mode||prev.title_mode,narrator_voice:input.narrator_voice||prev.narrator_voice}));
            setGlobalAsset(input.reference_id?{id:input.reference_id,url:'/nonu/tasks/'+input.reference_id+'/image'}:null);
            setGlobalFiles([]);
        }
        jump('editor');
    };
    const pickImage = (t,target)=>{
        if(target==='all') {setGlobalAsset(t);setGlobalFiles([]);}
        else if(scenes[Number(target)]) updateScene(Number(target),{asset_id:t.id,asset_url:t.url,file:null});
        else return notify('Pilih adegan yang tersedia.',true);
        notify('Referensi diterapkan.');
    };
    const openCopy = (episode=false)=>{
        setForm({...form,...active.options,title:episode?'':active.title,visual_style:active.visual_style,
            narrative_raw:episode?'':active.narrative_raw,parent_id:active.id});
        setSelectedIds(active.characters.map(c=>c.id));setNewChars([]);
        setGlobalFiles([]);setGlobalAsset(null);
        setScenes(episode?[]:active.scenes.map(s=>({...s.parsed_scene_prompt?.direction,action_emotion:s.parsed_scene_prompt?.action_emotion||'',
            duration_sec:s.duration_sec,narration_text:s.narration_text,character_ids:s.characters.map(c=>c.id),
            asset_id:s.parsed_scene_prompt?.source_asset_id,asset_url:s.illustration_url,source_scene_id:s.id,hasRecording:!!s.parsed_scene_prompt?.recording})));
        setDraft(d=>({...d,kind:'storyboard',revise:null,prompt:'',instructions:episode?'Lanjutkan episode sebelumnya. '+active.narrative_raw.slice(-420):''}));
        jump(episode?'creative':'editor');
    };
    const createProject = async () => {
        if(scenes.length>10) return notify('Maksimal 10 adegan per video. Pisahkan cerita menjadi dua episode.',true);
        if (!scenes.length && !form.narrative_raw.trim() && totalChars === 0) {
            notify('Isi judul/narasi atau pilih karakter dulu.', true); return;
        }
        setBusy('create'); setError('');
        try {
            let sc = scenes;
            if (sc.length === 0 && form.narrative_raw.trim()) {
                const d = await api('/nonu/parse', 'POST', {
                    title: form.title, visual_style: form.visual_style, narrative: form.narrative_raw,
                    characters: charactersForParse(), voice_over: {},
                });
                sc = (d.data.scenes || []).map((s) => ({ ...s, file: null }));
                setScenes(sc);
            }
            if (!idemRef.current) {
                idemRef.current = (crypto.randomUUID ? crypto.randomUUID() : `nonu-${Date.now()}-${Math.random().toString(16).slice(2)}`);
            }
            const fd = new FormData();
            fd.append('title', form.title);
            fd.append('resolution',form.resolution);fd.append('ratio',form.ratio);fd.append('caption',form.caption);
            if(form.parent_id) fd.append('parent_id',form.parent_id);
            if(globalAsset) fd.append('global_asset_id',globalAsset.id);
            fd.append('visual_style', form.visual_style);
            fd.append('narrative_raw', form.narrative_raw);
            fd.append('narrator_voice', form.narrator_voice || 'M2');
            fd.append('music_mode',form.music_mode);fd.append('sfx',form.sfx?'1':'0');
            fd.append('bgm', form.bgm ? '1' : '0');
            fd.append('title_mode', form.title_mode || 'hook');
            fd.append('intro_text', form.intro_text || '');
            fd.append('outro_text', form.outro_text || '');
            fd.append('idempotency_key', idemRef.current);
            const chars = [
                ...selectedIds.map((id) => ({ id })),
                ...newChars.filter((c) => c.name.trim()).map((c) => ({
                    name: c.name.trim(), age: c.age === '' ? null : Number(c.age), gender: c.gender || null,
                    description: c.description || '', voice_profile_id: c.voice_profile_id || null,
                })),
            ];
            fd.append('characters', JSON.stringify(chars));
            fd.append('scenes', JSON.stringify(sc.map((s) => ({
                narration_text: s.narration_text || '', duration_sec: Number(s.duration_sec) || 5,
                action_emotion: s.action_emotion || '', camera:s.camera||null,location:s.location||null,illustration:s.illustration||null,
                asset_id:s.file?null:s.asset_id,character_ids:s.character_ids?.filter(id=>selectedIds.includes(id)),source_scene_id:s.source_scene_id,detach_audio:s.detach_audio,detach_image:s.detach_image,
            }))));
            sc.forEach((s,i)=>{if(s.audio) fd.append('recordings['+i+']',s.audio);});
            sc.forEach((s, i) => { if (s.file) fd.append(`scene_images[${i}]`, s.file); });
            globalFiles.forEach((f) => fd.append('illustrations[]', f));
            const d = await apiForm('/nonu/projects', fd);
            idemRef.current = '';
            setActive(d.data);
            notify('Proyek NONU dibuat dan masuk antrean produksi.');
            refreshBootstrap();
        } catch (e) { notify(e.message, true); } finally { setBusy(''); }
    };

    const rerender = async () => {
        if (!active) return;
        setBusy('render');
        try {
            const d = await api(`/nonu/projects/${active.id}/render`, 'POST', {
                bgm: active.options?.bgm??!!form.bgm, intro_text: active.options?.intro_text ?? '', outro_text: active.options?.outro_text ?? '',
            });
            setActive(d.data);
            notify('Render ulang dimasukkan ke antrean.');
        } catch (e) { notify(e.message, true); } finally { setBusy(''); }
    };

    const speakerName = (id) => {
        if (id === 'narrator') return 'Narator';
        const c = (active?.characters || []).find((x) => x.engine_id === id || x.id === id);
        return c?.name || id;
    };

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100">
            <Head title="NONU Studio 6.3 · Pratinjau — Hybrid AI Video" />
            <header className="sticky top-0 z-20 border-b border-slate-800/80 bg-slate-950/90 backdrop-blur">
                <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
                    <a href="/nonu" className="flex items-center gap-2.5">
                        <span className="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-amber-300 to-rose-400 text-sm font-black text-slate-950">N</span>
                        <span>
                            <span className="block text-sm font-bold leading-tight">NONU Studio <span className="text-amber-300">6.3 · Pratinjau</span></span>
                            <span className="block text-[11px] text-slate-400">Cerita, animasi & ilustrasi</span>
                        </span>
                    </a>
                    <div className="ml-auto flex items-center gap-2 text-sm text-slate-400">
                        <a href="/" className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs hover:border-slate-500">Studio V6.2</a>
                        <span className="hidden sm:inline">{props.user?.name}</span>
                        <button onClick={() => router.post('/logout')} className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs hover:border-slate-500">Keluar</button>
                    </div>
                </div>
            </header>

            {toast && <div className="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-xl border border-emerald-500/30 bg-emerald-950/95 px-4 py-2.5 text-sm text-emerald-200 shadow-xl">{toast}</div>}
            {error && <div className="fixed bottom-4 left-1/2 z-50 max-w-xl -translate-x-1/2 rounded-xl border border-rose-500/30 bg-rose-950/95 px-4 py-2.5 text-sm text-rose-200 shadow-xl">{error}</div>}

            <main className="mx-auto max-w-7xl px-4 pb-24 pt-6">
                <section className="mb-5 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <div className="mb-1 inline-flex items-center gap-2 rounded-full border border-amber-400/30 bg-amber-400/10 px-3 py-1 text-xs font-medium text-amber-200">
                            Qwen Director · DreamShaper · Blender
                        </div>
                        <h1 className="text-2xl font-black tracking-tight sm:text-3xl">Produksi video dari cerita dan ilustrasi</h1>
                        <p className="mt-1 max-w-3xl text-sm text-slate-400">
                            Gambar, analisis, suara dan video diproses di server lokal. Pilih Storyboard untuk membuat video dari satu ide.
                        </p>
                    </div>
                    <button type="button" onClick={() => { setPasteText(example); setPasteOpen(true); }}
                        className="rounded-xl border border-slate-700 px-4 py-2 text-sm text-slate-200 hover:border-amber-400/60 hover:text-amber-200">
                        Mode paste terstruktur
                    </button>
                </section>

                <KriukartaEpisodeStudio {...{api, notify}} onProject={p=>{setActive(p);refreshBootstrap();setUploaded(n=>n+1);setTimeout(()=>jump('production'),80);}}/>

                <IllustratedScript warungAudio={cfg.warung_audio} gpu={cfg.full_motion} {...{api,apiForm,active,voices,notify}} editing={editingScript}
                    onEditDone={()=>setEditingScript(false)} refresh={()=>setUploaded(n=>n+1)}
                    onProject={p=>{setActive(p);refreshBootstrap();setTimeout(()=>jump('production'),80);}}/>
                <CreativeStudio uploaded={uploaded} {...{api,apiForm,notify,form,scenes,draft,setDraft,globalAsset,setGlobalAsset,references,setReferences}}
                    saved={library} cast={charactersForParse()} voices={cfg.voices} onApply={useBoard} onPick={pickImage}
                    loadProject={async id=>{await loadProject(id);setTimeout(()=>jump('production'),80);}}
                    onSaved={c=>{setLibrary(prev=>[c,...prev]);setSelectedIds(prev=>[...prev,c.id]);notify('Karakter tersimpan dan dipilih.');}}/>
                <div id="editor" className="grid scroll-mt-20 gap-5 lg:grid-cols-12">
                    <section className="space-y-4 lg:col-span-8">
                        {pasteOpen && (
                            <div className="rounded-2xl border border-amber-500/30 bg-slate-900/80 p-4">
                                <div className="mb-2 flex items-center justify-between gap-2">
                                    <h2 className="text-sm font-bold text-amber-200">Paste Naskah Terstruktur</h2>
                                    <button type="button" onClick={() => setPasteOpen(false)} className="text-xs text-slate-400 hover:text-slate-200">Tutup</button>
                                </div>
                                <textarea rows={9} value={pasteText} onChange={(e) => setPasteText(e.target.value)}
                                    placeholder={example} className="w-full rounded-xl border border-slate-700 bg-slate-950 p-3 font-mono text-xs text-slate-200 outline-none focus:border-amber-400" />
                                <div className="mt-2 flex flex-wrap gap-2">
                                    <button type="button" disabled={busy === 'parse'} onClick={() => applyParsed(pasteText)}
                                        className="rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950 hover:bg-amber-300 disabled:opacity-50">
                                        {busy === 'parse' ? 'Mem-parsing…' : 'Parse & Isi Form'}
                                    </button>
                                    <button type="button" onClick={() => setPasteText(example)} className="rounded-xl border border-slate-700 px-3 py-2 text-xs text-slate-300 hover:border-slate-500">Isi contoh</button>
                                    <span className="self-center text-[11px] text-slate-500">Format: Judul, Gaya Visual, Narasi, Karakter, Voice Over.</span>
                                </div>
                            </div>
                        )}

                        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4 sm:p-5">
                            <h2 className="mb-3 text-sm font-bold uppercase tracking-wider text-slate-400">1 · Ide & Gaya</h2>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="text-xs text-slate-400 sm:col-span-2">Judul Video
                                    <input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} maxLength={120}
                                        placeholder="Mis. Bakso Sore di Kampung"
                                        className="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-slate-100 outline-none focus:border-amber-400" />
                                </label>
                                <div className="sm:col-span-2">
                                    <div className="mb-1.5 text-xs text-slate-400">Gaya Visual</div>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {(cfg.styles || []).map((s) => (
                                            <button type="button" key={s.id} onClick={() => setForm({ ...form, visual_style: s.id })}
                                                className={`rounded-xl border px-3 py-2.5 text-left ${form.visual_style === s.id ? 'border-amber-400 bg-amber-400/10 text-amber-200' : 'border-slate-700 text-slate-300 hover:bg-slate-800'}`}>
                                                <span className="block text-sm font-bold">{s.label}</span>
                                                <span className="mt-0.5 block text-[11px] opacity-80">{s.hint}</span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <label className="text-xs text-slate-400">Narasi Cerita
                                    <textarea rows={4} value={form.narrative_raw} onChange={(e) => setForm({ ...form, narrative_raw: e.target.value })}
                                        placeholder="Tulis cerita atau dialog per scene. Contoh: Sore hari di kampung, Sari menghampiri gerobak bakso. Sari: &quot;Pak, satu bakso hangat ya.&quot;"
                                        className="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-slate-100 outline-none focus:border-amber-400" />
                                </label>
                            </div>

                            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                                <label className="text-xs text-slate-400">Narator
                                    <div className="mt-1"><VoiceSelect value={form.narrator_voice} onChange={(v) => setForm({ ...form, narrator_voice: v || 'M2' })} voices={voices} /></div>
                                </label>
                                <label className="text-xs text-slate-400">Judul pembuka
                                    <select value={form.title_mode} onChange={(e) => setForm({ ...form, title_mode: e.target.value })}
                                        className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200 outline-none focus:border-amber-400">
                                        <option value="hook">Hook otomatis (0–2,2 dtk)</option><option value="none">Tanpa judul di gambar</option>
                                    </select>
                                </label>
                                <label className="flex items-center gap-2 self-end rounded-lg border border-slate-800 bg-slate-950/50 px-3 py-2 text-xs text-slate-300">
                                    <input type="checkbox" checked={!!form.bgm} onChange={(e) => setForm({ ...form, bgm: e.target.checked })} className="accent-amber-400" />
                                    Musik latar
                                </label>
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4 sm:p-5">
                            <div className="mb-3 flex flex-wrap items-center gap-2">
                                <h2 className="text-sm font-bold uppercase tracking-wider text-slate-400">2 · Scene & Ilustrasi</h2>
                                <button type="button" disabled={busy === 'split'} onClick={splitNarrative}
                                    className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-200 hover:border-amber-400/60 disabled:opacity-50">
                                    {busy === 'split' ? 'Memecah…' : 'Pecah Narasi → Scene'}
                                </button>
                                <button type="button" className={button} onClick={()=>{setDraft(d=>({...d,kind:'storyboard',automatic:false,revise:null,prompt:form.narrative_raw}));jump('creative');}}>Susun dengan Qwen</button>
                                <button type="button" disabled={scenes.length>=10} onClick={addScene} className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500">+ Scene manual</button>
                                <span className="text-[11px] text-slate-500">Ilustrasi opsional per scene; dipakai sebagai acuan palet, cahaya, komposisi & blocking.</span>
                            </div>
                            {globalAsset && <div className="mb-3 flex items-center gap-3 text-sm"><img className="h-16 rounded" src={globalAsset.url} alt="Ilustrasi global"/>Referensi global<button className={button} onClick={()=>setGlobalAsset(null)}>Lepas</button></div>}
                            {!globalAsset && (
                                <div className="rounded-xl border border-dashed border-slate-700 bg-slate-950/40 p-4 text-sm text-slate-400">
                                    Klik <b>Pecah Narasi → Scene</b> untuk mengedit tiap scene dan mengunggah ilustrasi, atau biarkan sistem memecah otomatis saat membuat video.
                                    <div className="mt-3">
                                        <label className="text-xs text-slate-400">Ilustrasi umum (opsional, dipetakan berurutan ke scene)
                                            <input type="file" multiple accept="image/png,image/jpeg,image/webp" onChange={(e) => setGlobalFiles(Array.from(e.target.files || []))}
                                                className="mt-1 block w-full cursor-pointer rounded-lg border border-slate-700 bg-slate-950 p-2 text-xs text-slate-300 file:mr-3 file:rounded-md file:border-0 file:bg-amber-400 file:px-2.5 file:py-1 file:text-xs file:font-bold file:text-slate-950" />
                                        </label>
                                        {globalFiles.length > 0 && <div className="mt-1 text-[11px] text-slate-500">{globalFiles.map((f) => f.name).join(', ')}</div>}
                                    </div>
                                </div>
                            )}
                            <div className="space-y-3">
                                {scenes.map((s, i) => (
                                    <div key={i} className="rounded-xl border border-slate-800 bg-slate-950/60 p-3">
                                        <div className="mb-2 flex items-center gap-2">
                                            <span className="rounded-md bg-slate-800 px-2 py-0.5 text-[11px] font-semibold text-amber-200">Scene {i + 1}</span>
                                            <label className="ml-auto flex items-center gap-1 text-[11px] text-slate-400">Durasi
                                                <input type="number" step="0.5" min="2" max="20" value={s.duration_sec ?? 5}
                                                    onChange={(e) => updateScene(i, { duration_sec: e.target.value })}
                                                    className="w-16 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-200" /> dtk
                                            </label>
                                            <button type="button" onClick={() => removeScene(i)} className="rounded-lg border border-slate-700 px-2 py-1 text-xs text-rose-300 hover:border-rose-500">Hapus</button>
                                        </div>
                                        <textarea rows={2} value={s.narration_text || ''} onChange={(e) => updateScene(i, { narration_text: e.target.value })}
                                            placeholder="Narasi/dialog scene ini. Awali dialog dengan Nama: &quot;...&quot;"
                                            className="w-full rounded-lg border border-slate-700 bg-slate-950 p-2.5 text-sm text-slate-100 outline-none focus:border-amber-400" />
                                        <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                            <input value={s.action_emotion || ''} onChange={(e) => updateScene(i, { action_emotion: e.target.value })}
                                                placeholder="Aksi/emosi, mis. memesan dengan ramah"
                                                className="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200 outline-none focus:border-amber-400" />
                                            <label className="flex items-center gap-2 rounded-lg border border-dashed border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-400">
                                                <span className="shrink-0">Ilustrasi:</span>
                                                <input type="file" accept="image/png,image/jpeg,image/webp"
                                                    onChange={(e) => updateScene(i, { file: e.target.files?.[0] || null })}
                                                    className="w-full cursor-pointer text-xs file:mr-2 file:rounded file:border-0 file:bg-slate-700 file:px-2 file:py-0.5 file:text-xs file:text-slate-100" />
                                            </label>
                                        </div>
                                        <SceneTools scene={s} patch={patch=>updateScene(i,{...patch,...(patch.asset_url===null?{detach_image:true}:{})})} library={selectedSaved}
                                            onDraw={()=>{setDraft(d=>({...d,kind:'illustration',shape:'landscape',prompt:s.illustration||[s.location,s.action_emotion,s.narration_text].filter(Boolean).join(', '),reference_id:''}));jump('creative');}}
                                            onRevise={instructions=>{setDraft(d=>({...d,kind:'storyboard',automatic:false,prompt:[s.narration_text,s.action_emotion].join(' '),revise:i+1,instructions}));jump('creative');}}/>
                                        {s.file && <div className="mt-1 text-[11px] text-emerald-300">Gambar: {s.file.name}</div>}
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4 sm:p-5">
                            <h2 className="mb-3 text-sm font-bold uppercase tracking-wider text-slate-400">3 · Intro / Outro & Produksi</h2>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="text-xs text-slate-400">Teks Intro (opsional)
                                    <input value={form.intro_text} onChange={(e) => setForm({ ...form, intro_text: e.target.value })} maxLength={240}
                                        placeholder="Mis. Selamat datang di cerita sore ini."
                                        className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none focus:border-amber-400" />
                                </label>
                                <label className="text-xs text-slate-400">Teks Outro (opsional)
                                    <input value={form.outro_text} onChange={(e) => setForm({ ...form, outro_text: e.target.value })} maxLength={240}
                                        placeholder="Mis. Terima kasih sudah menonton."
                                        className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none focus:border-amber-400" />
                                </label>
                            </div>
                            <div className="mt-4 flex flex-wrap items-center gap-3">
                                <div className="grid w-full grid-cols-2 gap-2">
                                    <select disabled={!form.bgm} aria-label="Musik" className={control} value={form.music_mode} onChange={e=>setForm({...form,music_mode:e.target.value})}>
                                        <option value="soft">Musik ringan</option><option value="komedi">Komedi</option><option value="misteri">Misteri</option>
                                    </select>
                                    <label className="text-sm"><input type="checkbox" checked={form.sfx} onChange={e=>setForm({...form,sfx:e.target.checked})}/> Efek suara otomatis</label>
                                    <select aria-label="Resolusi" className={control} value={form.resolution} onChange={e=>setForm({...form,resolution:e.target.value})}>
                                        <option value="hd">HD</option><option value="fullhd">Full HD</option>
                                    </select>
                                    <select aria-label="Rasio" className={control} value={form.ratio} onChange={e=>setForm({...form,ratio:e.target.value})}>
                                        <option value="9:16">Vertikal · 9:16</option><option value="16:9">Lanskap · 16:9</option><option value="1:1">Persegi · 1:1</option>
                                    </select>
                                    <select aria-label="Subtitle" className={control} value={form.caption} onChange={e=>setForm({...form,caption:e.target.value})}>
                                        <option value="burned_and_srt">Subtitle + SRT</option><option value="srt_only">Subtitle opsional</option><option value="none">Tanpa subtitle</option>
                                    </select>
                                </div>
                                <button type="button" onClick={createProject} disabled={busy === 'create'}
                                    className="rounded-xl bg-amber-400 px-6 py-2.5 text-base font-bold text-slate-950 shadow-lg shadow-amber-400/20 hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50">
                                    {busy === 'create' ? 'Mengirim…' : 'Buat Video NONU'}
                                </button>
                                <span className="text-xs text-slate-500">{form.ratio} · 30 fps · {totalChars} karakter · {scenes.length || 'auto'} scene</span>
                            </div>
                        </div>
                    </section>

                    <aside className="space-y-4 lg:col-span-4">
                        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h2 className="text-sm font-bold uppercase tracking-wider text-slate-400">Character Vault</h2>
                                <span className="text-[11px] text-slate-500">{library.length} karakter</span>
                            </div>
                            <div className="max-h-72 space-y-2 overflow-y-auto pr-1">
                                {library.map((c) => <CharacterCard key={c.id} c={c} selected={selectedIds.includes(c.id)} onToggle={() => toggleSaved(c.id)} />)}
                                {library.length === 0 && <p className="text-xs text-slate-500">Belum ada karakter di pustaka.</p>}
                            </div>
                            <div className="mt-4 border-t border-slate-800 pt-3">
                                <div className="mb-2 flex items-center justify-between">
                                    <h3 className="text-xs font-bold uppercase tracking-wider text-slate-400">Karakter Baru (Ad-hoc)</h3>
                                    <button type="button" onClick={addNewChar} className="rounded-lg border border-slate-700 px-2.5 py-1 text-xs text-amber-200 hover:border-amber-400/60">+ Tambah</button>
                                </div>
                                <div className="space-y-3">
                                    {newChars.map((c, i) => (
                                        <div key={i} className="rounded-xl border border-slate-800 bg-slate-950/60 p-3">
                                            <div className="grid grid-cols-6 gap-2">
                                                <input value={c.name} onChange={(e) => updateNewChar(i, { name: e.target.value })} placeholder="Nama, mis. Sari"
                                                    className="col-span-3 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-100 outline-none focus:border-amber-400" />
                                                <input type="number" min="1" max="120" value={c.age} onChange={(e) => updateNewChar(i, { age: e.target.value })} placeholder="Usia"
                                                    className="col-span-1 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-100 outline-none focus:border-amber-400" />
                                                <select value={c.gender} onChange={(e) => updateNewChar(i, { gender: e.target.value })}
                                                    className="col-span-2 rounded-lg border border-slate-700 bg-slate-950 px-1.5 py-1.5 text-xs text-slate-200">
                                                    <option value="">Auto</option><option value="perempuan">Perempuan</option><option value="laki-laki">Laki-laki</option>
                                                </select>
                                            </div>
                                            <input value={c.description} onChange={(e) => updateNewChar(i, { description: e.target.value })}
                                                placeholder="Deskripsi singkat: pakaian, sifat, ciri (mis. penjual bakso 56 th, kumis, celemek biru)"
                                                className="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-100 outline-none focus:border-amber-400" />
                                            <div className="mt-2 flex items-center gap-2">
                                                <div className="flex-1"><VoiceSelect value={c.voice_profile_id} onChange={(v) => updateNewChar(i, { voice_profile_id: v })} voices={voices} allowAuto /></div>
                                                <button type="button" onClick={() => removeNewChar(i)} className="rounded-lg border border-slate-700 px-2 py-1.5 text-xs text-rose-300 hover:border-rose-500">Hapus</button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <p className="mt-2 text-[11px] leading-relaxed text-slate-500">
                                    Karakter baru otomatis dibuatkan profil visual, prompt konsistensi, dan suara sesuai usia/gender. Setelah video selesai, klik <b>Simpan ke Library</b> agar bisa dipakai lagi lintas episode.
                                </p>
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="text-sm font-bold uppercase tracking-wider text-slate-400">Proyek NONU</h2>
                                <span className="text-[11px] text-slate-500">{projects.length}</span>
                            </div>
                            <div className="max-h-72 space-y-2 overflow-y-auto pr-1">
                                {projects.map((p) => (
                                    <button type="button" key={p.id} onClick={() => loadProject(p.id)}
                                        className={`w-full rounded-xl border p-2.5 text-left transition-colors ${active?.id === p.id ? 'border-amber-400 bg-amber-400/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-600'}`}>
                                        <div className="flex items-center gap-2">
                                            <span className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-100">{p.title || 'Tanpa judul'}</span>
                                            <span className={`rounded-full border px-2 py-0.5 text-[10px] ${STATUS_STYLE[p.status] || STATUS_STYLE.draft}`}>{STATUS_LABEL[p.status] || p.status}</span>
                                        </div>
                                        <div className="mt-1 text-[11px] text-slate-400">{p.scenes_count || 0} scene · {p.artwork_style || (p.visual_style === 'human_realistic' ? 'Manusia' : '3D Cartoon')}{p.has_video ? ' · MP4 siap' : ''}</div>
                                        {BUSY.includes(p.status) && <div className="mt-1.5 h-1 overflow-hidden rounded-full bg-slate-800"><div className="h-full bg-amber-400" style={{ width: `${p.progress || 0}%` }} /></div>}
                                    </button>
                                ))}
                                {projects.length === 0 && <p className="text-xs text-slate-500">Belum ada proyek. Buat proyek pertamamu di form sebelah.</p>}
                            </div>
                        </div>
                    </aside>
                </div>

                {active && (
                    <section id="production" className="mt-6 scroll-mt-20 space-y-4">
                        <div className="flex gap-2"><button className={button} onClick={()=>active.options?.artwork?setEditingScript(true):openCopy(false)}>Edit sebagai revisi</button>
                        {!active.options?.artwork && <button className={button} onClick={()=>openCopy(true)}>Lanjutkan episode</button>}
                        {active.options?.parent_id && <button className={button} onClick={()=>loadProject(active.options.parent_id)}>Buka versi sebelumnya</button>}</div>
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="min-w-0 flex-1"><ProjectStatus project={active} /></div>
                        </div>

                        {active.status === 'completed' && (
                            <div className="grid gap-5 lg:grid-cols-12">
                                <div className="lg:col-span-5">
                                    <div className="overflow-hidden rounded-2xl border border-slate-800 bg-black">
                                        {active.video_url && (
                                            <video key={active.updated_at} className="mx-auto max-h-[78vh] w-full" controls playsInline poster={active.poster_url || undefined} src={`${active.video_url}?t=${encodeURIComponent(active.updated_at || '')}`} />
                                        )}
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {active.exports.map((e) => (
                                            <a key={e.kind} href={e.url} target="_blank" rel="noreferrer"
                                                className="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-200 hover:border-amber-400/60 hover:text-amber-200">
                                                {e.label}
                                            </a>
                                        ))}
                                        <button type="button" disabled={busy === 'render'} onClick={rerender}
                                            className="rounded-lg border border-amber-500/50 px-3 py-1.5 text-xs text-amber-200 hover:bg-amber-400/10 disabled:opacity-50">Render ulang</button>
                                    </div>
                                    {active.qa?.face_motion?.length>0 && <div className="mt-3 space-y-1 rounded-xl bg-slate-900 p-3 text-xs text-slate-300">
                                        <b>Gerak wajah</b>
                                        {active.qa.face_motion.map(row=><p key={row.scene}>Adegan {row.scene} · {row.tracked.join(', ')||'Tidak ada wajah yang digerakkan'}
                                            {row.unmatched.length>0&&<span className="text-amber-300"> · Periksa titik wajah {row.unmatched.join(', ')}</span>}
                                        </p>)}
                                    </div>}
                                    {active.verified?.loudness && (
                                        <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/60 p-3 text-[11px] text-slate-400">
                                            <b className="text-slate-300">QA:</b> {active.qa?.status || '—'} · {active.verified.frames} frame · {active.verified.fps} fps · {active.verified.width}×{active.verified.height} · LUFS {active.verified.loudness.integrated_lufs} · True peak {active.verified.loudness.true_peak_dbtp} dBTP · {active.verified.captions} caption
                                        </div>
                                    )}
                                    {(active.characters || []).length > 0 && (
                                        <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/60 p-3">
                                            <div className="mb-2 text-xs font-bold uppercase tracking-wider text-slate-400">Karakter proyek</div>
                                            <div className="space-y-2">
                                                {active.characters.map((c) => (
                                                    <div key={c.id} className="flex items-center gap-2 text-xs text-slate-300">
                                                        <span className="font-semibold text-slate-100">{c.name}</span>
                                                        <span className="text-slate-500">{c.voice}</span>
                                                        {!c.is_saved && c.owned && (
                                                            <button type="button" onClick={() => saveCharacterToLibrary(c.id)}
                                                                className="ml-auto rounded-md border border-emerald-500/40 px-2 py-1 text-[11px] text-emerald-200 hover:bg-emerald-500/10">Simpan ke Library</button>
                                                        )}
                                                        {c.is_saved && <span className="ml-auto rounded bg-emerald-500/10 px-2 py-0.5 text-[10px] text-emerald-300">Library</span>}
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                                <div className="space-y-3 lg:col-span-7">
                                    <h3 className="text-sm font-bold uppercase tracking-wider text-slate-400">Scene & Analisis Gambar</h3>
                                    {(active.scenes || []).map((s) => (
                                        <div key={s.id} className="rounded-2xl border border-slate-800 bg-slate-900/60 p-3">
                                            <div className="flex items-start gap-3">
                                                {s.illustration_url && <img src={s.illustration_url} alt="" className="h-20 w-14 shrink-0 rounded-lg border border-slate-700 object-cover" />}
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="rounded bg-slate-800 px-2 py-0.5 text-[11px] font-semibold text-amber-200">Scene {s.scene_order}</span>
                                                        <span className="text-[11px] text-slate-500">{s.duration_sec} dtk</span>
                                                        {(s.characters || []).map((c) => <span key={c.id} className="rounded bg-slate-800 px-2 py-0.5 text-[11px] text-slate-300">{c.name}</span>)}
                                                    </div>
                                                    <p className="mt-1.5 text-sm leading-relaxed text-slate-200">{s.narration_text}</p>
                                                    {(s.parsed_scene_prompt?.speech || []).length > 0 && (
                                                        <ul className="mt-2 space-y-1 text-xs text-slate-400">
                                                            {s.parsed_scene_prompt.speech.map((sp, k) => (
                                                                <li key={k}><span className="text-sky-300">{speakerName(sp.speaker)}:</span> “{sp.words}”</li>
                                                            ))}
                                                        </ul>
                                                    )}
                                                    <SceneAnalysis scene={s} />
                                                    {s.parsed_scene_prompt?.action_emotion && <div className="mt-1.5 text-[11px] text-slate-500">Aksi/emosi: {s.parsed_scene_prompt.action_emotion}</div>}
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        {active.status !== 'completed' && (
                            <div className="grid gap-4 lg:grid-cols-2">
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                    <h3 className="mb-2 text-sm font-bold uppercase tracking-wider text-slate-400">Scene</h3>
                                    <div className="space-y-2">
                                        {(active.scenes || []).map((s) => (
                                            <div key={s.id} className="rounded-xl border border-slate-800 bg-slate-950/60 p-3 text-sm text-slate-300">
                                                <div className="mb-1 flex items-center gap-2 text-[11px] text-slate-500">
                                                    <span className="rounded bg-slate-800 px-2 py-0.5 font-semibold text-amber-200">Scene {s.scene_order}</span>
                                                    <span>{s.duration_sec} dtk</span>
                                                    {s.illustration_url && <a href={s.illustration_url} target="_blank" rel="noreferrer" className="text-amber-300 hover:underline">ilustrasi ↗</a>}
                                                </div>
                                                {s.narration_text}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-slate-800 bg-slate-900/60 p-4">
                                    <h3 className="mb-2 text-sm font-bold uppercase tracking-wider text-slate-400">Karakter</h3>
                                    <div className="space-y-2 text-sm text-slate-300">
                                        {(active.characters || []).map((c) => (
                                            <div key={c.id} className="flex items-center gap-2">
                                                <span className="font-semibold text-slate-100">{c.name}</span>
                                                <span className="text-xs text-slate-500">{c.age ? `${c.age} th` : ''} · {c.voice}</span>
                                            </div>
                                        ))}
                                        {(active.characters || []).length === 0 && <p className="text-xs text-slate-500">Tanpa karakter (narasi latar saja).</p>}
                                    </div>
                                    {active.status === 'failed' && (
                                        <button type="button" disabled={busy === 'render'} onClick={rerender}
                                            className="mt-3 rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950 hover:bg-amber-300 disabled:opacity-50">Render ulang</button>
                                    )}
                                </div>
                            </div>
                        )}
                    </section>
                )}
            </main>
        </div>
    );
}
