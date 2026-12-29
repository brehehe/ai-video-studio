import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Check, Clapperboard, Coins, Download, Film, LoaderCircle, MessageCircle, Phone, Play, Plus,
    RefreshCw, Save, Sparkles, Trash2, Utensils,
} from 'lucide-react';
import { button, control } from './CreativeStudio';

const primary = 'inline-flex items-center justify-center gap-2 rounded-xl bg-amber-300 px-5 py-2.5 text-sm font-bold text-slate-950 shadow-lg shadow-amber-400/10 hover:bg-amber-200 disabled:opacity-50';
const EXAMPLES = [
    {
        title: 'Kasbon, Satpam Bakwan',
        concept: 'Jebri minta kasbon bakwan ke Bu Taktik. Bu Taktik setuju asal Kasbon menjaga gorengannya. Tapi HP Jebri bergetar, Bu Taktik menelepon Nala, dan Kasbon justru ikut mengawal bakwan langsung ke perutnya. Akhirnya Jebri tetap harus membayar.',
    },
    {
        title: 'Paket untuk Pak Wito',
        concept: 'Mas Antarjo bingung mencari rumah Pak Rawito di Gang Celetuk. HP-nya bergetar, Pak Rapatno menelepon memberi petunjuk berbelit, sementara Mbah Sepoi sudah tahu paketnya salah alamat.',
    },
    {
        title: 'Ide Jalur Cepat',
        concept: 'Jebri bikin jalur antre cepat di warung. Semua warga pindah ke sana, HP semua orang bergetar bersamaan, dan Jebri malah terakhir dilayani karena sibuk mengatur orang lain.',
    },
];
const SETTING_LABEL = { warung: 'Warung Bu Taktik', gang: 'Gang Celetuk', halaman: 'Halaman warga' };
const STATUS = {
    generating: { label: 'Menyusun naskah AI…', cls: 'border-amber-500/40 bg-amber-500/10 text-amber-200' },
    ready: { label: 'Siap diedit', cls: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200' },
    failed: { label: 'Gagal', cls: 'border-rose-500/40 bg-rose-500/10 text-rose-200' },
};
const DETAIL_ICON = { call_split: Phone, phone_buzz: Phone, eat: Utensils, pay: Coins, gesture: MessageCircle };

function detailIcon(type) {
    return DETAIL_ICON[type] || Sparkles;
}

export default function KriukartaConcept({ kriukarta, api, notify, onProject }) {
    const castRows = kriukarta?.characters || [];
    const speakable = castRows.filter((c) => c.name !== 'Kasbon');
    const [title, setTitle] = useState('');
    const [concept, setConcept] = useState('');
    const [duration, setDuration] = useState(30);
    const [ratio, setRatio] = useState('16:9');
    const [caption, setCaption] = useState('burned_and_srt');
    const [titleMode, setTitleMode] = useState('hook');
    const [selected, setSelected] = useState([]);
    const [drafts, setDrafts] = useState([]);
    const [draft, setDraft] = useState(null);
    const [dirty, setDirty] = useState([]);
    const [busy, setBusy] = useState('');
    const [saving, setSaving] = useState(null);
    const [loadingDraft, setLoadingDraft] = useState('');
    const [autoPendingId, setAutoPendingId] = useState(null);
    const [error, setError] = useState('');
    const editorRef = useRef(null);

    const valid = title.trim().length >= 3 && concept.trim().length >= 12;
    const formPayload = () => ({
        title: title.trim(), concept: concept.trim(), duration_sec: Number(duration), ratio, caption,
        title_mode: titleMode, cast_ids: selected,
    });

    const updateListEntry = (row) => {
        setDrafts((prev) => {
            const rest = prev.filter((d) => d.id !== row.id);
            return [{ ...(prev.find((d) => d.id === row.id) || {}), ...row }, ...rest];
        });
    };
    const loadList = useCallback(async () => {
        try {
            const { data } = await api('/nonu/kriukarta/drafts');
            setDrafts(Array.isArray(data) ? data : []);
        } catch { /* daftar draf opsional */ }
    }, [api]);
    useEffect(() => { loadList(); }, [loadList]);

    // Polling draf yang sedang disusun AI.
    useEffect(() => {
        if (!draft || draft.status !== 'generating') return undefined;
        const id = draft.id;
        const timer = setInterval(async () => {
            try {
                const { data } = await api('/nonu/kriukarta/drafts/' + id);
                setDraft((prev) => (prev && prev.id === id ? data : prev));
                if (data.status !== 'generating') {
                    updateListEntry({ id: data.id, title: data.title, status: data.status, scenes_count: data.scenes?.length || 0, updated_at: data.updated_at, assembled_project_id: data.assembled_project_id });
                    if (data.status === 'ready') notify('Naskah & adegan siap. Edit tiap adegan bila perlu, lalu gabungkan.');
                    if (data.status === 'failed') setError(data.error || 'AI gagal menyusun naskah.');
                }
            } catch { /* coba lagi di putaran berikutnya */ }
        }, 2500);
        return () => clearInterval(timer);
    }, [draft?.id, draft?.status]);

    const fillExample = (i) => {
        const ex = EXAMPLES[i % EXAMPLES.length];
        setTitle(ex.title);
        setConcept(ex.concept);
        setError('');
    };
    const toggleCast = (id) => {
        if (!id) return;
        setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : prev.length >= 8 ? prev : [...prev, id]));
    };
    const createDraft = async (autoRender = false) => {
        if (!valid) return setError('Isi judul dan konsep cerita dulu (minimal 1–2 kalimat).');
        setBusy('create');
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/drafts', 'POST', formPayload());
            setDraft(data);
            setDirty([]);
            setAutoPendingId(autoRender ? data.id : null);
            loadList();
            notify(autoRender ? 'AI menyusun naskah; episode akan langsung digabung & dirender setelah siap…' : 'AI sedang menyusun naskah & detail visual tiap adegan…');
            setTimeout(() => editorRef.current?.scrollIntoView({ behavior: 'smooth' }), 150);
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy('');
        }
    };
    const openDraft = async (id) => {
        setLoadingDraft(id);
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/drafts/' + id);
            setDraft(data);
            setDirty([]);
            setTimeout(() => editorRef.current?.scrollIntoView({ behavior: 'smooth' }), 100);
        } catch (e) {
            setError(e.message);
        } finally {
            setLoadingDraft('');
        }
    };
    const reloadDraft = async () => {
        if (!draft) return;
        if (dirty.length) {
            setDirty([]);
        }
        await openDraft(draft.id);
    };
    const openProject = async (id) => {
        try {
            const { data } = await api('/nonu/projects/' + id);
            onProject(data);
        } catch (e) {
            setError(e.message);
        }
    };

    const patchScene = (index, patch) => {
        setDraft((prev) => ({
            ...prev,
            scenes: prev.scenes.map((s, i) => (i === index ? { ...s, ...patch } : s)),
        }));
        setDirty((prev) => (prev.includes(index) ? prev : [...prev, index]));
    };
    const patchLine = (si, li, patch) => {
        const lines = (draft.scenes[si].lines || []).map((l, k) => (k === li ? { ...l, ...patch } : l));
        patchScene(si, { lines });
    };
    const addLine = (si) => {
        const lines = draft.scenes[si].lines || [];
        if (lines.length >= 3) return;
        patchScene(si, { lines: [...lines, { speaker: speakable[0]?.name || '', words: '' }] });
    };
    const removeLine = (si, li) => {
        const lines = (draft.scenes[si].lines || []).filter((_, k) => k !== li);
        if (lines.length === 0) return notify('Minimal satu baris dialog per adegan.', true);
        patchScene(si, { lines });
    };
    const toggleSceneCast = (si, name) => {
        const scene = draft.scenes[si];
        const cast = scene.cast || [];
        if (cast.includes(name)) {
            if ((scene.lines || []).some((l) => l.speaker === name)) return notify(`${name} masih bicara di adegan ini.`, true);
            if (cast.length <= 1) return notify('Minimal satu tokoh dalam adegan.', true);
            patchScene(si, { cast: cast.filter((n) => n !== name) });
        } else {
            if (cast.length >= 4) return notify('Maksimal 4 tokoh per adegan.', true);
            patchScene(si, { cast: [...cast, name] });
        }
    };
    const saveScene = async (index) => {
        setSaving(index);
        setError('');
        try {
            const s = draft.scenes[index];
            const body = {
                title: s.title, setting: s.setting, action: s.action, duration_sec: Number(s.duration_sec) || 7.5,
                fx: s.fx || '', cast: s.cast || [], lines: (s.lines || []).map((l) => ({ speaker: l.speaker, words: l.words })),
            };
            const { data } = await api(`/nonu/kriukarta/drafts/${draft.id}/scenes/${index}`, 'PATCH', body);
            const otherDirty = dirty.filter((i) => i !== index);
            setDraft((prev) => {
                if (!prev) return data;
                return { ...data, scenes: (data.scenes || []).map((s, i) => (otherDirty.includes(i) && prev.scenes?.[i] ? prev.scenes[i] : s)) };
            });
            setDirty(otherDirty);
            updateListEntry({ id: data.id, title: data.title, status: data.status, scenes_count: data.scenes?.length || 0, updated_at: data.updated_at, assembled_project_id: data.assembled_project_id });
            notify(`Adegan ${index + 1} ditersimpan & detail visualnya diperbarui.`);
        } catch (e) {
            setError(e.message);
        } finally {
            setSaving(null);
        }
    };
    const assemble = async () => {
        if (!draft || draft.status !== 'ready' || dirty.length > 0) return;
        setBusy('assemble');
        setError('');
        try {
            const key = globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
            const { data } = await api(`/nonu/kriukarta/drafts/${draft.id}/assemble`, 'POST', { idempotency_key: key });
            setDraft((prev) => ({ ...prev, assembled_project_id: data.id }));
            updateListEntry({ id: draft.id, title: draft.title, status: 'ready', scenes_count: draft.scenes?.length || 0, updated_at: new Date().toISOString(), assembled_project_id: data.id });
            notify('Semua adegan digabung. Episode masuk antrean render 2D CPU (Remotion → HyperFrames).');
            onProject(data);
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy('');
        }
    };

    // Tombol "Buat & Langsung Render": begitu naskah AI siap, otomatis gabung & render.
    useEffect(() => {
        if (!draft || draft.status !== 'ready' || autoPendingId !== draft.id) return;
        if (dirty.length > 0 || saving !== null || busy !== '') return;
        setAutoPendingId(null);
        assemble();
    }, [draft?.id, draft?.status, autoPendingId, dirty.length, saving, busy]);

    return (
        <>
            <section className="mb-5 scroll-mt-20 overflow-hidden rounded-2xl border border-amber-400/40 bg-slate-900">
                <div className="grid gap-0 lg:grid-cols-12">
                    <div className="border-b border-slate-800 p-4 sm:p-5 lg:col-span-7 lg:border-b-0 lg:border-r">
                        <div className="mb-3 flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-400/40 bg-amber-400/10 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-200">
                                <Sparkles size={12} /> Kriukarta · Konsep jadi video
                            </span>
                            <span className="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-[11px] font-medium text-emerald-200">2D Remotion → HyperFrames · CPU tanpa GPU</span>
                            <span className="rounded-full border border-sky-500/30 bg-sky-500/10 px-2.5 py-1 text-[11px] font-medium text-sky-200">Detail visual per adegan</span>
                        </div>
                        <h2 className="text-xl font-black tracking-tight text-slate-50">Tulis judul & konsep, yang lain studio kerjakan</h2>
                        <p className="mt-1 max-w-xl text-sm text-slate-400">
                            Naskah dipecah per adegan: latar, dialog, gerak tokoh, telepon kiri–kanan, HP bergetar, makan, bayar, dan SFX. Edit & simpan tiap adegan, lalu gabungkan menjadi satu episode.
                        </p>

                        <div className="mt-4 space-y-3">
                            <label className="block text-xs font-semibold text-slate-300">Judul episode
                                <input value={title} onChange={(e) => { setTitle(e.target.value); setError(''); }} maxLength={120}
                                    placeholder="Mis. Kasbon, Satpam Bakwan"
                                    className={control + ' mt-1 text-base font-semibold'} />
                            </label>
                            <label className="block text-xs font-semibold text-slate-300">Konsep cerita (1–3 kalimat, sebut detail penting seperti telepon, HP bergetar, makan, bayar)
                                <textarea value={concept} onChange={(e) => { setConcept(e.target.value); setError(''); }} rows={3} maxLength={2000}
                                    placeholder="Mis. Jebri minta kasbon bakwan. Bu Taktik setuju asal Kasbon menjaga. HP Jebri bergetar, Bu Taktik menelepon Nala, lalu Kasbon memakan bakwannya. Akhirnya Jebri tetap membayar."
                                    className={control + ' mt-1 leading-6'} />
                            </label>
                            <div className="grid gap-2 sm:grid-cols-4">
                                <label className="text-[11px] text-slate-400">Durasi
                                    <select className={control + ' mt-1'} value={duration} onChange={(e) => setDuration(Number(e.target.value))}>
                                        {[15, 30, 45, 60].map((n) => <option key={n} value={n}>{n} detik</option>)}
                                    </select>
                                </label>
                                <label className="text-[11px] text-slate-400">Rasio
                                    <select className={control + ' mt-1'} value={ratio} onChange={(e) => setRatio(e.target.value)}>
                                        <option value="16:9">16:9 · Lanskap</option><option value="9:16">9:16 · Vertikal</option><option value="1:1">1:1 · Persegi</option>
                                    </select>
                                </label>
                                <label className="text-[11px] text-slate-400">Subtitle
                                    <select className={control + ' mt-1'} value={caption} onChange={(e) => setCaption(e.target.value)}>
                                        <option value="burned_and_srt">Terdapat di video + SRT</option><option value="srt_only">SRT terpisah</option><option value="none">Tanpa subtitle</option>
                                    </select>
                                </label>
                                <label className="text-[11px] text-slate-400">Judul pembuka
                                    <select className={control + ' mt-1'} value={titleMode} onChange={(e) => setTitleMode(e.target.value)}>
                                        <option value="hook">Hook otomatis</option><option value="none">Tanpa judul di gambar</option>
                                    </select>
                                </label>
                            </div>
                            <div>
                                <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-[11px] font-semibold text-slate-300">Pemeran <span className="font-normal text-slate-500">(opsional — kosong = otomatis: Jebri, Nala, Bu Taktik, Kasbon)</span></span>
                                    {selected.length > 0 && <button type="button" onClick={() => setSelected([])} className="text-[11px] text-amber-300 hover:underline">Kosongkan · otomatis</button>}
                                </div>
                                <div className="flex max-h-36 flex-wrap gap-1.5 overflow-y-auto pr-1">
                                    {castRows.map((c) => {
                                        const on = selected.includes(c.id);
                                        return <button type="button" key={c.code} title={c.role + ' · ' + c.voice} disabled={!c.id} onClick={() => toggleCast(c.id)}
                                            className={'flex items-center gap-1.5 rounded-full border py-0.5 pl-1 pr-2.5 text-[11px] transition-colors disabled:opacity-40 ' + (on ? 'border-amber-300 bg-amber-300/15 text-amber-100' : 'border-slate-700 bg-slate-950 text-slate-300 hover:border-slate-500')}>
                                            {c.asset_url && <img src={c.asset_url} alt="" className="h-7 w-7 rounded-full bg-white object-contain" />}
                                            <span className="font-medium">{c.name}</span>
                                            {on && <span className="text-amber-300">✓</span>}
                                        </button>;
                                    })}
                                </div>
                            </div>
                        </div>

                        <div className="mt-4 flex flex-wrap items-center gap-2">
                            <button type="button" disabled={busy !== '' || !valid} onClick={() => createDraft(false)} className={primary}>
                                {busy === 'create' ? <LoaderCircle size={16} className="animate-spin" /> : <Clapperboard size={16} />}
                                {busy === 'create' ? 'Mengirim…' : 'Buat Naskah & Adegan'}
                            </button>
                            <button type="button" disabled={busy !== '' || !valid} onClick={() => createDraft(true)} className={button + ' py-2.5'}>
                                <Sparkles size={14} />Buat &amp; Langsung Render
                            </button>
                            <span className="text-[11px] text-slate-500">Contoh ide:</span>
                            {EXAMPLES.map((ex, i) => (
                                <button type="button" key={ex.title} onClick={() => fillExample(i)} className="rounded-lg border border-slate-700 px-2 py-1 text-[11px] text-slate-300 hover:border-amber-400/60 hover:text-amber-200">{ex.title}</button>
                            ))}
                        </div>
                        {error && <p role="alert" className="mt-3 rounded-lg border border-rose-500/30 bg-rose-950/60 px-3 py-2 text-sm text-rose-200">{error}</p>}
                    </div>

                    <div className="bg-slate-950/40 p-4 sm:p-5 lg:col-span-5">
                        <div className="flex items-center justify-between gap-2">
                            <h3 className="flex items-center gap-2 text-sm font-bold text-slate-200"><Film size={16} className="text-amber-300" />Draf episode</h3>
                            <span className="text-[11px] text-slate-500">{drafts.length} tersimpan</span>
                        </div>
                        <div className="mt-2 max-h-60 space-y-2 overflow-y-auto pr-1">
                            {drafts.map((d) => {
                                const st = STATUS[d.status] || STATUS.ready;
                                return <button type="button" key={d.id} onClick={() => openDraft(d.id)} disabled={loadingDraft === d.id}
                                    className={'w-full rounded-xl border p-2.5 text-left transition-colors ' + (draft?.id === d.id ? 'border-amber-400 bg-amber-400/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-600')}>
                                    <div className="flex items-center gap-2">
                                        <span className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-100">{d.title}</span>
                                        <span className={'rounded-full border px-2 py-0.5 text-[10px] ' + st.cls}>{st.label}</span>
                                    </div>
                                    <div className="mt-1 text-[11px] text-slate-400">
                                        {loadingDraft === d.id ? 'Memuat…' : `${d.scenes_count || 0} adegan${d.assembled_project_id ? ' · sudah pernah digabung' : ''}`}
                                    </div>
                                </button>;
                            })}
                            {drafts.length === 0 && <p className="rounded-xl border border-dashed border-slate-800 p-3 text-xs text-slate-500">Belum ada draf. Tulis judul + konsep lalu klik Buat Naskah &amp; Adegan.</p>}
                        </div>
                        <ol className="mt-4 space-y-2 text-xs text-slate-400">
                            {[
                                'Naskah AI menulis 2–8 adegan + detail visualnya.',
                                'Tiap adegan bisa diedit & disimpan sendiri (aksi, dialog, latar, durasi, pemain).',
                                'Detail visual otomatis dihitung ulang: HP bergetar, telepon kiri–kanan, makan, bayar/koin, gestur, SFX.',
                                'Jika semua adegan sudah cocok, klik Gabungkan Jadi 1 Episode & Render.',
                            ].map((line, i) => <li key={i} className="flex gap-2"><span className="grid h-5 w-5 shrink-0 place-items-center rounded-md bg-amber-400/10 text-[10px] font-bold text-amber-300">{i + 1}</span><span>{line}</span></li>)}
                        </ol>
                    </div>
                </div>
            </section>

            {draft && (
                <section ref={editorRef} className="mb-5 scroll-mt-20 rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-black text-slate-50">{draft.title}</h2>
                                <span className={'rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ' + (STATUS[draft.status] || STATUS.ready).cls}>{(STATUS[draft.status] || STATUS.ready).label}</span>
                                {draft.status === 'ready' && <span className="text-xs text-slate-400">{draft.scenes?.length || 0} adegan · {draft.duration_sec} dtk · {draft.ratio}</span>}
                            </div>
                            {draft.logline && <p className="mt-1 max-w-3xl text-xs leading-5 text-slate-400">{draft.logline}</p>}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <a href={`/nonu/kriukarta/drafts/${draft.id}/json`} className={button + ' inline-flex items-center gap-1.5'}><Download size={13} />Unduh JSON</a>
                            <button type="button" onClick={reloadDraft} className={button}><RefreshCw size={13} />Muat ulang dari server</button>
                            {draft.assembled_project_id && <button type="button" onClick={() => openProject(draft.assembled_project_id)} className={button}>Buka produksi episode</button>}
                        </div>
                    </div>

                    {draft.status === 'generating' && (
                        <div className="mt-4 flex items-center gap-3 rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm text-amber-100">
                            <LoaderCircle size={20} className="animate-spin text-amber-300" />
                            <div><b>AI sedang menyusun naskah & detail visual…</b><span className="block text-xs text-amber-200/70">±1–2 menit di antrean CPU. Halaman ini akan memperbarui otomatis.</span></div>
                        </div>
                    )}
                    {draft.status === 'failed' && (
                        <div className="mt-4 rounded-xl border border-rose-500/30 bg-rose-950/40 p-4 text-sm text-rose-200">
                            Gagal menyusun naskah: {draft.error || 'coba lagi.'}
                        </div>
                    )}

                    {draft.status === 'ready' && (
                        <>
                            <div className="mt-4 grid gap-4 xl:grid-cols-2">
                                {(draft.scenes || []).map((scene, si) => {
                                    const dirtyScene = dirty.includes(si);
                                    return (
                                        <article key={si} className={'rounded-2xl border bg-slate-950/70 p-4 ' + (dirtyScene ? 'border-amber-400/70' : 'border-slate-800')}>
                                            <div className="mb-2 flex flex-wrap items-center gap-2">
                                                <span className="rounded-md bg-amber-400/15 px-2 py-0.5 text-[11px] font-bold text-amber-200">Adegan {si + 1}</span>
                                                <span className="text-[11px] text-slate-500">{SETTING_LABEL[scene.setting] || scene.setting} · {scene.duration_sec} dtk</span>
                                                {dirtyScene && <span className="rounded-full border border-amber-400/50 px-2 py-0.5 text-[10px] text-amber-200">Belum disimpan</span>}
                                            </div>

                                            <div className="grid gap-2 sm:grid-cols-12">
                                                <label className="text-[11px] text-slate-400 sm:col-span-7">Judul adegan
                                                    <input value={scene.title || ''} maxLength={60} onChange={(e) => patchScene(si, { title: e.target.value })}
                                                        className={control + ' mt-1 py-1.5 text-xs'} />
                                                </label>
                                                <label className="text-[11px] text-slate-400 sm:col-span-3">Latar
                                                    <select value={scene.setting || 'warung'} onChange={(e) => patchScene(si, { setting: e.target.value })}
                                                        className={control + ' mt-1 py-1.5 text-xs'}>
                                                        <option value="warung">Warung Bu Taktik</option><option value="gang">Gang Celetuk</option><option value="halaman">Halaman</option>
                                                    </select>
                                                </label>
                                                <label className="text-[11px] text-slate-400 sm:col-span-2">Durasi
                                                    <input type="number" step="0.5" min="4" max="20" value={scene.duration_sec ?? 7.5} onChange={(e) => patchScene(si, { duration_sec: Number(e.target.value) })}
                                                        className={control + ' mt-1 py-1.5 text-xs'} />
                                                </label>
                                            </div>

                                            <label className="mt-2 block text-[11px] text-slate-400">Aksi & detail visual <span className="text-slate-500">(sebut aksi kecil: memegang HP, bergetar, menelepon, menyuap, membayar, menunjuk, dll.)</span>
                                                <textarea rows={2} value={scene.action || ''} maxLength={240} onChange={(e) => patchScene(si, { action: e.target.value })}
                                                    className={control + ' mt-1 py-1.5 text-xs leading-5'} />
                                            </label>

                                            <div className="mt-2">
                                                <div className="mb-1 flex items-center justify-between text-[11px] text-slate-400">
                                                    <span>Dialog <span className="text-slate-500">(total maks. ±12 kata per adegan agar pas dengan durasi)</span></span>
                                                    <button type="button" onClick={() => addLine(si)} disabled={(scene.lines || []).length >= 3} className="inline-flex items-center gap-1 text-amber-300 hover:underline disabled:opacity-40"><Plus size={11} />Baris</button>
                                                </div>
                                                <div className="space-y-1.5">
                                                    {(scene.lines || []).map((line, li) => (
                                                        <div key={li} className="flex gap-1.5">
                                                            <select value={line.speaker || ''} onChange={(e) => patchLine(si, li, { speaker: e.target.value })}
                                                                className={control + ' w-36 shrink-0 py-1.5 text-xs'}>
                                                                {!speakable.some((c) => c.name === line.speaker) && line.speaker && <option value={line.speaker}>{line.speaker}</option>}
                                                                {speakable.map((c) => <option key={c.code} value={c.name}>{c.name}</option>)}
                                                            </select>
                                                            <input value={line.words || ''} maxLength={150} onChange={(e) => patchLine(si, li, { words: e.target.value })}
                                                                className={control + ' py-1.5 text-xs'} placeholder="Kalimat dialog…" />
                                                            <button type="button" onClick={() => removeLine(si, li)} title="Hapus baris" className="rounded-lg border border-slate-700 px-2 text-rose-300 hover:border-rose-500"><Trash2 size={13} /></button>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>

                                            <div className="mt-2">
                                                <div className="mb-1 text-[11px] text-slate-400">Tokoh yang tampil <span className="text-slate-500">(maks. 4)</span></div>
                                                <div className="flex flex-wrap gap-1">
                                                    {castRows.map((c) => {
                                                        const on = (scene.cast || []).includes(c.name);
                                                        return <button type="button" key={c.code} onClick={() => toggleSceneCast(si, c.name)}
                                                            className={'rounded-full border px-2 py-0.5 text-[10px] ' + (on ? 'border-amber-300 bg-amber-300/15 text-amber-100' : 'border-slate-700 bg-slate-950 text-slate-400 hover:border-slate-500')}>
                                                            {c.name}
                                                        </button>;
                                                    })}
                                                </div>
                                            </div>

                                            <div className="mt-2 rounded-xl border border-slate-800 bg-slate-900/50 p-2.5 text-[11px] text-slate-300">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-bold uppercase tracking-wide text-slate-400">Denah &amp; pose</span>
                                                    <span className="text-slate-500">{scene.denah || 'Tata letak otomatis dari daftar tokoh'}</span>
                                                </div>
                                                <div className="mt-1.5 flex flex-wrap gap-1">
                                                    {(scene.layers || []).map((l) => {
                                                        const pos = l.x < 0.36 ? 'kiri' : (l.x > 0.64 ? 'kanan' : 'tengah');
                                                        const duduk = l.posture === 'duduk';
                                                        return <span key={l.name} className={'rounded px-1.5 py-0.5 text-[10px] ' + (duduk ? 'bg-amber-400/15 text-amber-200' : 'bg-slate-800 text-slate-300')}>{l.name} · {duduk ? 'duduk' : 'berdiri'} · {pos}</span>;
                                                    })}
                                                    {scene.table && <span className="rounded bg-orange-500/15 px-1.5 py-0.5 text-[10px] text-orange-200">meja depan aktif</span>}
                                                </div>
                                            </div>

                                            <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/60 p-2.5">
                                                <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                                    <span className="text-[11px] font-bold uppercase tracking-wide text-slate-400">Detail visual otomatis</span>
                                                    <input value={scene.fx || ''} maxLength={16} onChange={(e) => patchScene(si, { fx: e.target.value.toUpperCase() })}
                                                        placeholder="FX (mis. KRIUK!)" className={control + ' ml-auto max-w-36 py-1 text-[11px] uppercase'} />
                                                </div>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {(scene.details || []).map((d, di) => {
                                                        const Icon = detailIcon(d.type);
                                                        return <span key={di} className="inline-flex items-center gap-1 rounded-lg border border-sky-500/25 bg-sky-500/10 px-2 py-1 text-[11px] text-sky-100"><Icon size={12} />{d.label}</span>;
                                                    })}
                                                    {(scene.details || []).length === 0 && <span className="text-[11px] text-slate-500">Belum ada detail khusus — tulis aksi seperti “HP bergetar”, “menelepon”, “menyuap bakwan”, atau “membayar” lalu simpan.</span>}
                                                </div>
                                                {dirtyScene && <p className="mt-1.5 text-[10px] text-amber-200/80">Klik Simpan Adegan untuk menghitung ulang detail visual dari teks terbaru.</p>}
                                            </div>

                                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                                <button type="button" onClick={() => saveScene(si)} disabled={saving !== null || !dirtyScene} className={primary + ' px-4 py-2 text-xs'}>
                                                    {saving === si ? <LoaderCircle size={14} className="animate-spin" /> : <Save size={14} />}
                                                    {saving === si ? 'Menyimpan…' : 'Simpan Adegan'}
                                                </button>
                                                {dirtyScene && <button type="button" onClick={() => openDraft(draft.id)} disabled={saving !== null} className={button}>Batalkan perubahan</button>}
                                                {!dirtyScene && <span className="inline-flex items-center gap-1 text-[11px] text-emerald-300"><Check size={12} />Tersimpan</span>}
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>

                            <div className="sticky bottom-3 z-10 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-400/40 bg-slate-900/95 p-3 shadow-2xl backdrop-blur">
                                <div className="text-xs text-slate-300">
                                    <b className="text-slate-100">{draft.scenes?.length || 0} adegan</b> · total {draft.duration_sec} dtk · {draft.ratio}
                                    {dirty.length > 0 && <span className="block text-amber-200">Simpan dulu perubahan adegan {dirty.map((i) => i + 1).join(', ')} sebelum digabung.</span>}
                                    {draft.assembled_project_id && <span className="block text-emerald-300">Episode terakhir sudah digabung & dirender di proyek {draft.assembled_project_id.slice(0, 8)}…</span>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {draft.assembled_project_id && <button type="button" onClick={() => openProject(draft.assembled_project_id)} className={button}><Play size={13} />Lihat hasil episode</button>}
                                    <button type="button" onClick={assemble} disabled={busy !== '' || dirty.length > 0 || saving !== null} className={primary}>
                                        {busy === 'assemble' ? <LoaderCircle size={16} className="animate-spin" /> : <Play size={16} />}
                                        {busy === 'assemble' ? 'Menggabungkan…' : 'Gabungkan Jadi 1 Episode & Render'}
                                    </button>
                                </div>
                            </div>
                        </>
                    )}
                </section>
            )}
        </>
    );
}
