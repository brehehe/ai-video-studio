import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { BookOpen, Braces, Check, CheckCircle2, Clapperboard, Clock, Copy, FileJson, LoaderCircle, Lock, LockOpen, Play, Plus, RefreshCw, Save, ShieldCheck, Sparkles, Trash2, TriangleAlert } from 'lucide-react';
import { button, control } from './CreativeStudio';

const primary = 'inline-flex items-center justify-center gap-2 rounded-xl bg-amber-300 px-5 py-2.5 text-sm font-bold text-slate-950 shadow-lg shadow-amber-400/10 hover:bg-amber-200 disabled:cursor-not-allowed disabled:opacity-40';
const miniBtn = 'inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2 py-1 text-[10px] font-semibold text-slate-300 hover:border-amber-400/60 disabled:opacity-40';
const miniDanger = 'inline-flex items-center gap-1 rounded-lg border border-rose-500/40 px-2 py-1 text-[10px] font-semibold text-rose-300 hover:bg-rose-500/10 disabled:opacity-30';
const pretty = (value) => JSON.stringify(value, null, 2);
const parseText = (text) => JSON.parse(text);
const asArray = (v) => (Array.isArray(v) ? v : []);
const clampNum = (v, min, max, fallback) => {
    const n = Number(v);
    return Number.isFinite(n) ? Math.max(min, Math.min(max, n)) : fallback;
};
const sceneList = (obj) => {
    if (!obj || typeof obj !== 'object') return [];
    if (Array.isArray(obj.scenes)) return obj.scenes;
    if (obj.scene && typeof obj.scene === 'object') return [obj.scene];
    return [];
};
const MIN_TOTAL = 35;
const MAX_TOTAL = 45;
const EXPRESSION_FALLBACK = ['smile', 'happy_joyful', 'sad', 'angry', 'curious', 'surprised', 'annoyed_teasing', 'focused_rushed', 'alert_watchful'];
const EXPRESSION_LABELS = {
    smile: 'senyum', happy_joyful: 'gembira', sad: 'sedih', angry: 'marah', curious: 'penasaran',
    surprised: 'kaget / terkejut', annoyed_teasing: 'kesal / menggoda', focused_rushed: 'fokus / buru-buru', alert_watchful: 'waspada (Kasbon)',
};
const POSTURES = ['standing', 'walking', 'light_jog', 'sitting', 'sitting_alert', 'sitting_at_table', 'talking', 'reacting'];
const ARCHETYPES = ['gang', 'warung', 'halaman', 'dalam_rumah', 'dalam_warung', 'pos_ronda', 'gang_samping'];
const CORE_FALLBACK = [
    ['jebri_kilat', 'Jebri Kilat'], ['nala_nalar', 'Nala Nalar'], ['bu_taktik', 'Bu Taktik'], ['cak_murdi', 'Cak Murdi'], ['kasbon', 'Kasbon'],
    ['pak_rapatno', 'Pak Rapatno'], ['mikra_warta', 'Mikra Warta'], ['mas_antarjo', 'Mas Antarjo'], ['mbah_sepoi', 'Mbah Sepoi'],
    ['dik_sidik', 'Dik Sidik'], ['gesa_detik', 'Gesa Detik'], ['pak_rawito', 'Pak Rawito'], ['pipit_poin', 'Pipit Poin'], ['bang_gongso', 'Bang Gongso'], ['rana_klik', 'Rana Klik'],
];

const newScene = (n) => ({
    scene_id: n,
    scene_number: n,
    title: `Scene ${n}`,
    purpose: 'Tulis aksi visual scene ini.',
    duration_sec: 7.0,
    status: 'draft',
    continuity: { from_prev_scene: n > 1 ? n - 1 : null, to_next_scene: '' },
    beat_and_rhythm: {
        trigger: '', anticipation_sec: 0.4, anticipation: 'Jeda singkat sebelum aksi utama: tokoh menoleh/mengubah ekspresi.',
        main_action: '', follow_through_and_payoff: 'Gerak melambat dan posisi/ekspresi akhir menyambung ke scene berikutnya.',
        micro_pause_sec: 0.2, pacing: 'conversational', camera_variety_note: '',
    },
    location_system: {
        mode: 'create_new', archetype: 'gang', location_id: `gang_scene_${n}_ep`, label: `Lokasi Baru Scene ${n}`,
        space_type: 'outdoor_alley_scene',
        character_fit: { featured_characters: ['jebri_kilat', 'kasbon'], design_adaptation: '' },
        svg_blueprint: {
            svg_file: `nonu/kriukarta/svg/dynamic/gang_scene_${n}_ep.svg`, generate_svg_if_missing: true,
            viewBox: '0 0 1080 1920', layout_style: 'layered_zone_and_route_map', layers: [],
            denah: {
                summary: '',
                zones: { start_zone: { x: 30, y: 78, type: 'entry_walk_jog' }, kasbon_corner: { x: 78, y: 84, type: 'sitting_alert' } },
                paths: [],
            },
        },
        fresh_design_twist: { camera_angle: '', lighting_mood: '', new_visual_idea: '' },
    },
    layout: {
        type: 'single_pov',
        split_screen: { enabled: false, orientation: 'left_right', left_character: null, right_character: null, divider_style: 'clean_vertical_line' },
        camera: { shot: 'medium', motion: 'steady_tracking', parallax_strength: 'medium', no_text_overlays: true, parallax: true },
    },
    environment: { time_of_day: 'daytime', street_and_houses: ['gang_celetuk', 'rumah_warga', 'pot_tanaman'], secondary_motion: ['leaves_wind', 'dust_motes'] },
    props: [],
    characters: [
        {
            id: 'jebri_kilat', posture: 'walking', anchor_start: 'start_zone', anchor_end: 'start_zone',
            expression: 'focused_rushed', expression_transition: { from: 'focused_rushed', to: 'curious', at_progress: 0.65 },
            facial_cues: { eyes: 'focused_ahead', mouth: 'determined_light_smile' },
            motion: { primary: 'walk_forward_along_path', secondary: ['step_bounce', 'arm_swing', 'body_sway'], prop_action: null },
            dialogue: { enabled: false, line: null, lip_sync: false },
        },
        {
            id: 'kasbon', posture: 'sitting_alert', anchor_start: 'kasbon_corner', anchor_end: 'kasbon_corner',
            expression: 'alert_watchful', expression_transition: { from: 'alert_watchful', to: 'curious', at_progress: 0.5 },
            facial_cues: { eyes: 'tracking_movement', mouth: 'calm_closed' },
            motion: { primary: 'sit_alert_and_track_action', secondary: ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe'], prop_action: null },
            dialogue: { enabled: false, line: null, lip_sync: false },
        },
    ],
    audio: {
        allow_new_backsound: true, allow_new_sfx: true,
        backsound: { mode: 'generate_new', prompt_hint: '', ducking_enabled: true },
        ambience: { mode: 'generate_new', prompt_hint: '' },
        sfx: [], voiceover: null,
    },
    prompts: { svg_generation_prompt: '', visual_render_prompt: '', audio_generation_prompt: '', audio_motion_note: '' },
});

const newCharacter = (row) => ({
    id: row?.id || 'jebri_kilat',
    name: row?.name || 'Jebri Kilat',
    role: row?.role || '',
    locked_identity: true,
    locked_voice: true,
    posture: 'standing',
    anchor_start: null,
    anchor_end: null,
    expression: 'smile',
    expression_transition: { from: 'smile', to: 'smile', at_progress: 0.65 },
    facial_cues: { brows: 'relaxed_soft', eyes: 'warm_soft', mouth: 'gentle_smile' },
    motion: { primary: 'stand_and_react', secondary: ['breathe', 'body_sway', 'blink'], prop_action: null },
    dialogue: { enabled: false, line: null, lip_sync: false },
});

function Field({ label, children, className = '' }) {
    return (
        <label className={'block ' + className}>
            <span className="mb-0.5 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">{label}</span>
            {children}
        </label>
    );
}
function TInput({ label, value, onChange, className = '', type = 'text', ...rest }) {
    return (
        <Field label={label} className={className}>
            <input type={type} value={value ?? ''} onChange={(e) => onChange(type === 'number' ? e.target.value : e.target.value)} className={control + ' py-1.5 text-xs'} {...rest} />
        </Field>
    );
}
function TArea({ label, value, onChange, rows = 2, className = '', placeholder = '' }) {
    return (
        <Field label={label} className={className}>
            <textarea value={value ?? ''} onChange={(e) => onChange(e.target.value)} rows={rows} placeholder={placeholder} className={control + ' py-1.5 text-xs leading-5'} />
        </Field>
    );
}
function TSelect({ label, value, onChange, options, className = '' }) {
    return (
        <Field label={label} className={className}>
            <select value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={control + ' py-1.5 text-xs'}>
                {options.map((opt) => {
                    const v = Array.isArray(opt) ? opt[0] : opt;
                    const l = Array.isArray(opt) ? opt[1] : (EXPRESSION_LABELS[opt] ? `${opt} — ${EXPRESSION_LABELS[opt]}` : opt);
                    return <option key={String(v)} value={String(v)}>{l}</option>;
                })}
            </select>
        </Field>
    );
}
function TCheck({ label, checked, onChange, hint = '' }) {
    return (
        <label className="flex items-start gap-2 rounded-lg border border-slate-800 bg-slate-950/50 px-2.5 py-1.5 text-[11px] text-slate-300">
            <input type="checkbox" checked={!!checked} onChange={(e) => onChange(e.target.checked)} className="mt-0.5 accent-amber-300" />
            <span><b className="font-semibold text-slate-200">{label}</b>{hint && <span className="block text-[10px] text-slate-500">{hint}</span>}</span>
        </label>
    );
}
function FormSection({ title, badge = '', children, tone = 'slate' }) {
    const border = tone === 'amber' ? 'border-amber-400/25' : tone === 'sky' ? 'border-sky-500/25' : tone === 'emerald' ? 'border-emerald-500/20' : 'border-slate-800';
    return (
        <section className={'rounded-xl border bg-slate-950/60 p-3 ' + border}>
            <div className="mb-2 flex flex-wrap items-center gap-2">
                <h4 className="text-xs font-bold uppercase tracking-wide text-slate-200">{title}</h4>
                {badge && <span className="rounded-full border border-slate-700 px-2 py-0.5 text-[10px] text-slate-400">{badge}</span>}
            </div>
            {children}
        </section>
    );
}

function ensureDocShape(obj) {
    const meta = obj.episode && typeof obj.episode === 'object' ? obj.episode : (obj.episode_meta && typeof obj.episode_meta === 'object' ? obj.episode_meta : null);
    if (!obj.episode || typeof obj.episode !== 'object') {
        const src = meta || {};
        obj.episode = {
            episode_number: src.episode_number ?? obj.episode_number ?? 1,
            episode_id: src.episode_id || obj.episode_id || 'kriukarta-ep01',
            saga: src.saga || obj.project || 'KRIUKARTA',
            brand: src.brand || obj.brand || 'NONU Studio',
            title: src.title || obj.title || 'Episode Kriukarta',
            tagline: src.tagline || obj.tagline || 'Kotanya kecil, dramanya nggak selesai-selesai.',
            genre: src.genre || obj.genre || 'komedi_kehidupan_sehari_hari',
            aspect_ratio: src.aspect_ratio || obj.aspect_ratio || '9:16',
            duration_plan_sec: src.duration_plan_sec || obj.duration_plan_sec || { min_total: 35, max_total: 45, ideal_total: obj.target_episode_duration_sec || 40, scene_range: [5, 8] },
            ideal_duration_sec: src.ideal_duration_sec || obj.ideal_duration_sec || obj.target_episode_duration_sec || 40,
            visual_progression: src.visual_progression || obj.visual_progression || {
                initial_stage: '2D_cartoon_motion_comic', target_stage: '3D_stylized_cartoon',
                current_stage: obj.visual_stage || '2D_cartoon_motion_comic_to_3D_stylized_cartoon', anti_flat_style: true,
            },
            cast_universe: src.cast_universe || obj.cast_universe || { total_characters: 15, core_characters: ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon'] },
            locks_and_generation_rules: src.locks_and_generation_rules || obj.locks_and_generation_rules || {},
        };
    }
    const ep = obj.episode;
    const dp = ep.duration_plan_sec && typeof ep.duration_plan_sec === 'object' ? ep.duration_plan_sec : {};
    ep.duration_plan_sec = {
        min_total: 35, max_total: 45, ...dp,
        ideal_total: Number(dp.ideal_total ?? ep.ideal_duration_sec ?? obj.target_episode_duration_sec ?? 40),
        scene_range: Array.isArray(dp.scene_range) ? dp.scene_range : [5, 8],
    };
    ep.locks_and_generation_rules = ep.locks_and_generation_rules && typeof ep.locks_and_generation_rules === 'object' ? ep.locks_and_generation_rules : (obj.locks_and_generation_rules || {});
    if (!Array.isArray(obj.scenes)) obj.scenes = obj.scene ? [obj.scene] : [];
    delete obj.scene;
    return obj;
}

function syncMirrors(doc) {
    const ep = doc.episode;
    const locks = ep.locks_and_generation_rules || {};
    doc.episode_id = ep.episode_id;
    doc.episode_number = ep.episode_number;
    doc.title = ep.title;
    doc.project = ep.saga || doc.project;
    doc.brand = ep.brand || doc.brand;
    doc.tagline = ep.tagline;
    doc.genre = ep.genre;
    doc.aspect_ratio = ep.aspect_ratio;
    doc.target_episode_duration_sec = Number(ep.duration_plan_sec.ideal_total);
    doc.ideal_duration_sec = doc.target_episode_duration_sec;
    ep.ideal_duration_sec = doc.target_episode_duration_sec;
    doc.duration_plan_sec = ep.duration_plan_sec;
    doc.visual_stage = ep.visual_progression?.current_stage || doc.visual_stage;
    doc.visual_progression = ep.visual_progression;
    doc.cast_universe = ep.cast_universe;
    doc.locks_and_generation_rules = locks;
    if (doc.master_bible && typeof doc.master_bible === 'object') {
        doc.master_bible.saga = ep.saga || doc.master_bible.saga;
        doc.master_bible.brand = ep.brand || doc.master_bible.brand;
        doc.master_bible.tagline = ep.tagline;
        doc.master_bible.genre = ep.genre;
        doc.master_bible.character_lock = { ...(doc.master_bible.character_lock || {}), allow_new_characters: false, keep_voice_consistent: true, allow_identity_change: false };
        doc.master_bible.dynamic_generation = {
            ...(doc.master_bible.dynamic_generation || {}),
            locations: {
                ...(doc.master_bible.dynamic_generation?.locations || {}),
                allow_new: !!locks.allow_new_locations, reuse_existing_first: true, generate_denah_and_bg: !!locks.allow_new_locations,
                character_fit_design: !!locks.allow_character_fit_design,
            },
            audio: {
                ...(doc.master_bible.dynamic_generation?.audio || {}),
                allow_new_backsound: !!locks.allow_new_backsound, allow_new_sfx: !!locks.allow_new_sfx, cache_by_hash: true, ducking_enabled: true,
            },
        };
        if (doc.master_bible.text_policy) {
            doc.master_bible.text_policy.allow_action_text_overlays = false;
            doc.master_bible.text_policy.title_position = locks.title_overlay_allowed === 'none' ? 'none' : (locks.title_overlay_allowed === 'opening_only' ? 'opening_only' : 'opening_or_closing_only');
        }
    }
    return doc;
}

export default function KriukartaEpisodeStudio({ api, notify, onProject }) {
    const [jsonText, setJsonText] = useState('');
    const [episode, setEpisode] = useState(null);
    const [preview, setPreview] = useState(null);
    const [warnings, setWarnings] = useState([]);
    const [episodesList, setEpisodesList] = useState([]);
    const [busy, setBusy] = useState('');
    const [error, setError] = useState('');
    const [caption, setCaption] = useState('burned_and_srt');
    const [titleMode, setTitleMode] = useState('hook');
    const [aiTitle, setAiTitle] = useState('');
    const [aiConcept, setAiConcept] = useState('');
    const [aiDuration, setAiDuration] = useState(40);
    const [aiRatio, setAiRatio] = useState('9:16');
    const [editorMode, setEditorMode] = useState('form');
    const [sceneIdx, setSceneIdx] = useState(0);
    const [previewing, setPreviewing] = useState(-1);
    const [newSaga, setNewSaga] = useState('KRIUKARTA');
    const [newEpTitle, setNewEpTitle] = useState('');
    const episodeRef = useRef(null);
    const autoSaveQueue = useRef(Promise.resolve());
    const autoTimerRef = useRef(null);
    const editVersionRef = useRef(0);
    useEffect(() => {
        episodeRef.current = episode;
    }, [episode]);
    useEffect(() => () => { if (autoTimerRef.current) clearTimeout(autoTimerRef.current); }, []);

    const loadList = useCallback(async () => {
        try {
            const { data } = await api('/nonu/kriukarta/episodes');
            setEpisodesList(Array.isArray(data) ? data : []);
            return Array.isArray(data) ? data : [];
        } catch {
            return [];
        }
    }, [api]);

    const openEpisode = useCallback(async (id, silent = false, targetScene = 0) => {
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        editVersionRef.current += 1;
        if (!silent) setBusy('load');
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/episodes/' + id);
            episodeRef.current = data;
            setEpisode(data);
            setPreview(data.payload);
            setWarnings(data.warnings || []);
            setJsonText(pretty(data.payload));
            setSceneIdx(Math.max(0, Number(targetScene) || 0));
        } catch (e) {
            setError(e.message);
        } finally {
            if (!silent) setBusy('');
        }
    }, [api]);

    useEffect(() => {
        (async () => {
            const list = await loadList();
            if (list.length > 0) {
                await openEpisode(list[0].id, true);
            } else {
                try {
                    const { data } = await api('/nonu/kriukarta/episodes/template');
                    setJsonText(pretty(data));
                    setPreview(data);
                    setEpisode(null);
                } catch (e) {
                    setError(e.message);
                }
            }
        })();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!episode || episode.status !== 'generating' || !episode.id) return undefined;
        const id = episode.id;
        const timer = setInterval(async () => {
            try {
                const { data } = await api('/nonu/kriukarta/episodes/' + id);
                setEpisode(data);
                if (data.status === 'ready') {
                    setPreview(data.payload);
                    setWarnings(data.warnings || []);
                    setJsonText(pretty(data.payload));
                    setSceneIdx(0);
                    loadList();
                    notify('Qwen selesai membuat JSON episode. Periksa tiap scene di Form/JSON, kunci yang sudah pas, lalu Render.');
                } else if (data.status === 'failed') {
                    setError(data.error || 'Qwen gagal membuat JSON episode.');
                    loadList();
                }
            } catch (e) {
                setError(e.message);
            }
        }, 3000);
        return () => clearInterval(timer);
    }, [episode?.id, episode?.status]);

    const parsedText = useMemo(() => {
        try { return parseText(jsonText); } catch { return null; }
    }, [jsonText]);
    const textDocValid = parsedText && typeof parsedText === 'object' && (Array.isArray(parsedText.scenes) || parsedText.scene || parsedText.episode || parsedText.episode_meta || Array.isArray(parsedText.characters));
    const active = preview || (textDocValid ? parsedText : null) || episode?.payload || null;
    const scenes = sceneList(active);
    const safeSceneIdx = Math.min(sceneIdx, Math.max(0, scenes.length - 1));
    const activeScene = scenes[safeSceneIdx] || null;
    const totalDuration = scenes.reduce((sum, s) => sum + (Number(s.duration_sec) || 0), 0);
    const targetOk = totalDuration >= MIN_TOTAL - 0.05 && totalDuration <= MAX_TOTAL + 0.05;
    const durationOk = totalDuration >= 5 - 0.05 && totalDuration <= 120 + 0.05;
    const lockedCount = scenes.filter((s) => s.status === 'locked').length;
    const allLocked = scenes.length > 0 && lockedCount === scenes.length;
    const canRender = Boolean(active && scenes.length > 0 && allLocked && durationOk && busy === '');
    const bible = active?.master_bible || null;
    const catalog = useMemo(() => {
        const rows = asArray(bible?.characters);
        if (rows.length > 0) {
            return rows.map((c) => ({ id: c.id, name: c.name, role: c.role || '', voice: c.voice || {}, identity: c.identity || '' }));
        }
        return CORE_FALLBACK.map(([id, name]) => ({ id, name, role: '', voice: {}, identity: '' }));
    }, [bible]);
    const expressionOptions = useMemo(() => {
        const keys = Object.keys(bible?.expressions || {});
        return keys.length > 0 ? keys : EXPRESSION_FALLBACK;
    }, [bible]);
    const catalogById = useMemo(() => Object.fromEntries(catalog.map((c) => [c.id, c])), [catalog]);

    const sagaTree = useMemo(() => {
        const rows = [];
        const seen = new Set();
        for (const item of Array.isArray(episodesList) ? episodesList : []) {
            if (!item || !item.id) continue;
            seen.add(item.id);
            const isCurrent = episode?.id && item.id === episode.id;
            const payload = isCurrent && active ? active : (item.payload || {});
            rows.push({ ...item, payload });
        }
        if (episode?.id && active && !seen.has(episode.id)) {
            rows.unshift({ ...episode, payload: active });
        }
        const map = new Map();
        for (const row of rows) {
            const p = row.payload || {};
            const meta = p.episode || p.episode_meta || {};
            const saga = String(meta.saga || p.project || 'KRIUKARTA').trim() || 'KRIUKARTA';
            const sceneArr = sceneList(p);
            const total = sceneArr.reduce((sum, s) => sum + (Number(s.duration_sec) || 0), 0);
            const locked = sceneArr.filter((s) => s.status === 'locked').length;
            const epNumber = Number(meta.episode_number) || (parseInt(String(meta.episode_id || row.episode_key || '').replace(/^.*-ep/, ''), 10) || 1);
            const entry = {
                id: row.id, episode_id: meta.episode_id || row.episode_key || '', title: meta.title || row.title || 'Episode',
                episode_number: epNumber, status: row.status || 'draft', updated_at: row.updated_at || '',
                scenes: sceneArr, total, locked,
            };
            if (!map.has(saga)) map.set(saga, []);
            map.get(saga).push(entry);
        }
        return Array.from(map.entries()).map(([saga, episodes]) => {
            episodes.sort((a, b) => (a.episode_number - b.episode_number) || String(a.episode_id).localeCompare(String(b.episode_id)));
            return {
                saga, episodes,
                totalScenes: episodes.reduce((n, e) => n + e.scenes.length, 0),
                totalDuration: episodes.reduce((n, e) => n + e.total, 0),
            };
        }).sort((a, b) => a.saga.localeCompare(b.saga));
    }, [episodesList, episode?.id, active]);

    const persistDocument = useCallback((obj, version) => {
        const payloadJson = JSON.stringify(obj);
        const targetId = episodeRef.current?.id || null;
        autoSaveQueue.current = autoSaveQueue.current.then(async () => {
            const res = targetId
                ? await api('/nonu/kriukarta/episodes/' + targetId, 'PATCH', { json: payloadJson })
                : await api('/nonu/kriukarta/episodes', 'POST', { json: payloadJson });
            const saved = res.data;
            if (version === editVersionRef.current) {
                episodeRef.current = saved;
                setEpisode(saved);
                setPreview(saved.payload);
                setJsonText(pretty(saved.payload));
                setWarnings(saved.warnings || []);
                setError('');
                loadList();
            }
        }).catch((e) => {
            setError('Gagal menyimpan otomatis: ' + (e.message || 'periksa koneksi.'));
        });
        return autoSaveQueue.current;
    }, [api, loadList]);

    const scheduleAutoSave = useCallback((obj) => {
        if (autoTimerRef.current) clearTimeout(autoTimerRef.current);
        const version = editVersionRef.current;
        autoTimerRef.current = setTimeout(() => {
            autoTimerRef.current = null;
            if (version === editVersionRef.current) persistDocument(obj, version);
        }, 900);
    }, [persistDocument]);

    const mutateDoc = useCallback((fn, message = '', shape = true, autoSave = 'debounce') => {
        try {
            const obj = parseText(jsonText);
            if (shape) ensureDocShape(obj);
            fn(obj);
            editVersionRef.current += 1;
            const version = editVersionRef.current;
            setJsonText(pretty(obj));
            setPreview(obj);
            setError('');
            if (autoSave === true) {
                if (autoTimerRef.current) {
                    clearTimeout(autoTimerRef.current);
                    autoTimerRef.current = null;
                }
                persistDocument(obj, version);
            } else if (autoSave === 'debounce') {
                scheduleAutoSave(obj);
            }
            if (message) notify(message);
            return obj;
        } catch (e) {
            setError(e.message && e.message.includes('JSON') ? 'JSON belum valid: ' + e.message : (e.message || 'Gagal mengubah JSON.'));
            return null;
        }
    }, [jsonText, notify, persistDocument, scheduleAutoSave]);

    const editEpisode = useCallback((fn) => {
        mutateDoc((doc) => {
            fn(doc.episode, doc);
            doc.episode.duration_plan_sec.ideal_total = clampNum(doc.episode.duration_plan_sec.ideal_total, MIN_TOTAL, MAX_TOTAL, 40);
            syncMirrors(doc);
        });
    }, [mutateDoc]);

    const editScene = useCallback((mutator, message = '') => {
        mutateDoc((doc) => {
            const idx = Math.min(sceneIdx, Math.max(0, doc.scenes.length - 1));
            if (idx < 0 || !doc.scenes[idx]) return;
            const copy = JSON.parse(JSON.stringify(doc.scenes[idx]));
            const ret = mutator(copy, doc, idx);
            doc.scenes[idx] = ret && typeof ret === 'object' ? ret : copy;
        }, message);
    }, [mutateDoc, sceneIdx]);

    const generateWithQwen = async () => {
        if (aiTitle.trim().length < 3 || aiConcept.trim().length < 12) return setError('Isi judul dan konsep untuk generate JSON.');
        setBusy('generate');
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/episodes/generate', 'POST', {
                title: aiTitle.trim(), concept: aiConcept.trim(), duration_sec: aiDuration, aspect_ratio: aiRatio,
            });
            setEpisode(data);
            setPreview(null);
            setWarnings([]);
            loadList();
            notify('Qwen sedang menyusun JSON episode 5–6 scene (35–45 dtk): Master Bible terkunci, lokasi/backsound/SFX baru…');
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy('');
        }
    };

    const loadTemplate = async () => {
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        setBusy('template');
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/episodes/template');
            const doc = JSON.parse(JSON.stringify(data));
            const curMeta = active?.episode || null;
            if (curMeta && episode?.id) {
                const keepId = curMeta.episode_id || data.episode.episode_id;
                const keepNum = curMeta.episode_number || data.episode.episode_number || 1;
                const keepSaga = curMeta.saga || data.episode.saga || 'KRIUKARTA';
                const keepTitle = curMeta.title || data.episode.title;
                doc.episode = {
                    ...doc.episode, ...curMeta,
                    episode_number: keepNum, episode_id: keepId, saga: keepSaga, title: keepTitle,
                    duration_plan_sec: curMeta.duration_plan_sec || doc.episode.duration_plan_sec,
                    ideal_duration_sec: curMeta.ideal_duration_sec || 40,
                    locks_and_generation_rules: curMeta.locks_and_generation_rules || doc.episode.locks_and_generation_rules,
                };
                if (doc.master_bible) doc.master_bible.saga = keepSaga;
                doc.episode_id = keepId;
                doc.project = keepSaga;
                doc.title = keepTitle;
                doc.target_episode_duration_sec = doc.episode.duration_plan_sec?.ideal_total || 40;
                doc.ideal_duration_sec = doc.target_episode_duration_sec;
                doc.scenes = (data.scenes || []).map((s, i) => ({ ...s, scene_id: i + 1, scene_number: i + 1, status: 'draft' }));
                editVersionRef.current += 1;
                const version = editVersionRef.current;
                setJsonText(pretty(doc));
                setPreview(doc);
                setWarnings([]);
                setSceneIdx(0);
                await persistDocument(doc, version);
                notify('Template 6 scene dimuat & tersimpan ke episode ini (status draft).');
            } else {
                setJsonText(pretty(data));
                setPreview(data);
                setWarnings([]);
                setEpisode(null);
                setSceneIdx(0);
                notify('Template standar dimuat: episode meta + Master Bible + 6 scene / 40 dtk. Klik Simpan Episode untuk menyimpan.');
            }
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy('');
        }
    };

    const createEpisode = async () => {
        if (busy !== '') return;
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        editVersionRef.current += 1;
        setBusy('new-episode');
        setError('');
        try {
            const saga = (newSaga.trim() || 'KRIUKARTA');
            const slugSaga = saga.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '') || 'saga';
            const usedNums = (episodesList || [])
                .filter((item) => String(item?.payload?.episode?.saga || item?.payload?.project || 'KRIUKARTA').trim().toLowerCase() === saga.toLowerCase())
                .map((item) => Number(item?.payload?.episode?.episode_number || 0));
            let num = Math.max(0, ...usedNums) + 1;
            let episodeId = `${slugSaga}-ep${String(num).padStart(2, '0')}`;
            const existingIds = new Set((episodesList || []).map((item) => item?.payload?.episode?.episode_id || item?.episode_key));
            while (existingIds.has(episodeId)) {
                num += 1;
                episodeId = `${slugSaga}-ep${String(num).padStart(2, '0')}`;
            }
            const title = newEpTitle.trim() || `Episode ${num}`;
            const tagline = active?.master_bible?.tagline || active?.tagline || 'Kotanya kecil, dramanya nggak selesai-selesai.';
            const locks = {
                character_identity_locked: true, character_voice_locked: true, allow_new_characters: false,
                allow_new_locations: true, allow_character_fit_design: true, allow_new_backsound: true, allow_new_sfx: true,
                text_overlays_for_action_or_emotion: false, title_overlay_allowed: 'opening_or_closing_only',
            };
            const plan = { min_total: 35, max_total: 45, ideal_total: 40, scene_range: [5, 8] };
            const progress = { initial_stage: '2D_cartoon_motion_comic', target_stage: '3D_stylized_cartoon', current_stage: '2D_cartoon_motion_comic_to_3D_stylized_cartoon', anti_flat_style: true };
            const castUniverse = { total_characters: 15, core_characters: ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon'] };
            const base = {
                episode: {
                    episode_number: num, episode_id: episodeId, saga, brand: 'NONU Studio', title, tagline,
                    genre: 'komedi_kehidupan_sehari_hari', aspect_ratio: '9:16', duration_plan_sec: plan, ideal_duration_sec: 40,
                    visual_progression: progress, cast_universe: castUniverse, locks_and_generation_rules: locks,
                },
                episode_id: episodeId, project: saga, brand: 'NONU Studio', title, tagline, genre: 'komedi_kehidupan_sehari_hari',
                aspect_ratio: '9:16', target_episode_duration_sec: 40, ideal_duration_sec: 40, duration_plan_sec: plan,
                visual_stage: progress.current_stage, visual_progression: progress, cast_universe: castUniverse,
                locks_and_generation_rules: locks, scenes: [],
            };
            const res = await api('/nonu/kriukarta/episodes', 'POST', { json: JSON.stringify(base) });
            const saved = res.data;
            episodeRef.current = saved;
            setEpisode(saved);
            setPreview(saved.payload);
            setJsonText(pretty(saved.payload));
            setWarnings(saved.warnings || []);
            setSceneIdx(0);
            setEditorMode('form');
            setNewEpTitle('');
            await loadList();
            notify(`Episode ${num} dibuat di saga ${saga}. Klik Tambah Scene atau Muat template lengkap untuk mulai mengisi.`);
        } catch (e) {
            setError(e.message || 'Gagal membuat episode baru.');
        } finally {
            setBusy('');
        }
    };

    const deleteEpisode = async (id, title) => {
        if (busy !== '' || !id) return;
        if (typeof window !== 'undefined' && !window.confirm(`Hapus episode "${title}"? Semua scene di episode ini ikut terhapus.`)) return;
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        editVersionRef.current += 1;
        setBusy('delete-episode');
        setError('');
        try {
            await api('/nonu/kriukarta/episodes/' + id, 'DELETE');
            notify('Episode dihapus.');
            const wasCurrent = episode?.id === id;
            const list = await loadList();
            if (wasCurrent) {
                if (episodeRef.current?.id === id) episodeRef.current = null;
                if (list.length > 0) {
                    await openEpisode(list[0].id, true, 0);
                } else {
                    const { data } = await api('/nonu/kriukarta/episodes/template');
                    episodeRef.current = null;
                    setEpisode(null);
                    setPreview(data);
                    setJsonText(pretty(data));
                    setWarnings([]);
                    setSceneIdx(0);
                }
            }
        } catch (e) {
            setError(e.message || 'Gagal menghapus episode.');
        } finally {
            setBusy('');
        }
    };

    const openSceneFromTree = async (epId, index) => {
        if (busy !== '') return;
        if (episode?.id !== epId) {
            await openEpisode(epId, false, index);
        } else {
            setSceneIdx(index);
        }
        setEditorMode('form');
        setTimeout(() => {
            if (typeof document !== 'undefined') {
                document.getElementById('kriukarta-scene-editor')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }, 120);
    };

    const validateJson = useCallback(async (silent = false) => {
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        if (!silent) setBusy('validate');
        setError('');
        try {
            const { data } = await api('/nonu/kriukarta/episodes/validate', 'POST', { json: jsonText });
            editVersionRef.current += 1;
            setPreview(data.payload);
            setJsonText(pretty(data.payload));
            setWarnings(data.warnings || []);
            return data;
        } catch (e) {
            setError(e.message);
            throw e;
        } finally {
            if (!silent) setBusy('');
        }
    }, [api, jsonText]);

    const formatJson = async () => {
        try {
            const data = await validateJson(true);
            setJsonText(pretty(data.payload));
            setPreview(data.payload);
            setWarnings(data.warnings || []);
            notify('JSON dirapikan: Master Bible, lokasi/SVG blueprint, ekspresi, audio & prompt siap.');
        } catch (e) {
            setError(e.message);
        }
    };

    const mutateScenes = (fn, message, afterIdx = null, autoSave = true) => {
        const result = mutateDoc((doc) => {
            ensureDocShape(doc);
            doc.scenes = fn(asArray(doc.scenes));
        }, message, true, autoSave);
        if (result && afterIdx !== null) setSceneIdx(Math.max(0, afterIdx));
    };
    const addScene = () => {
        const next = newScene(scenes.length + 1);
        mutateScenes((list) => [...list, next], `Scene ${next.scene_id} ditambahkan & tersimpan. Scene saat ini tetap terbuka — klik tab "Scene ${next.scene_id}" di daftar scene untuk mengisinya.`);
        setEditorMode('form');
    };
    const duplicateScene = (i) => mutateScenes((list) => {
        if (!list[i]) return list;
        const copy = JSON.parse(JSON.stringify(list[i]));
        copy.scene_id = list.length + 1;
        copy.scene_number = list.length + 1;
        copy.title = (copy.title || 'Scene') + ' (salinan)';
        copy.status = 'draft';
        delete copy.motion_path;
        return [...list, copy];
    }, 'Scene diduplikasi ke urutan akhir & tersimpan otomatis.');
    const removeScene = (i) => mutateScenes((list) => list.filter((_, k) => k !== i), 'Scene dihapus & tersimpan otomatis ke server.');
    const resetScene = (i) => mutateScenes((list) => {
        if (!list[i]) return list;
        const oldId = list[i].scene_id ?? i + 1;
        const fresh = newScene(i + 1);
        fresh.scene_id = oldId;
        fresh.scene_number = oldId;
        fresh.title = `Scene ${oldId}`;
        fresh.continuity = { from_prev_scene: i > 0 ? (list[i - 1].scene_id ?? i) : null, to_next_scene: '' };
        const next = [...list];
        next[i] = fresh;
        return next;
    }, 'Scene dikosongkan & tersimpan otomatis; siap diisi ulang.');
    const deleteAllScenes = () => mutateScenes(() => [], 'Semua scene dihapus & tersimpan otomatis. Klik Tambah Scene untuk mengisi ulang.', 0);
    const toggleLock = (i) => mutateScenes((list) => list.map((s, k) => (k === i ? { ...s, status: s.status === 'locked' ? 'draft' : 'locked' } : s)), 'Status scene diperbarui & tersimpan otomatis.');
    const lockAll = () => mutateScenes((list) => list.map((s) => ({ ...s, status: 'locked' })), 'Semua scene dikunci & tersimpan otomatis.');
    const unlockAll = () => mutateScenes((list) => list.map((s) => ({ ...s, status: 'draft' })), 'Semua scene dibuka kembali & tersimpan otomatis.');

    const saveEpisode = async () => {
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        setBusy('save');
        setError('');
        try {
            const data = await validateJson(true);
            editVersionRef.current += 1;
            const body = { json: JSON.stringify(data.payload) };
            const res = episode?.id
                ? await api('/nonu/kriukarta/episodes/' + episode.id, 'PATCH', body)
                : await api('/nonu/kriukarta/episodes', 'POST', body);
            setEpisode(res.data);
            setPreview(res.data.payload);
            setWarnings(res.data.warnings || data.warnings || []);
            setJsonText(pretty(res.data.payload));
            await loadList();
            notify('Episode JSON tersimpan.');
            return res.data;
        } catch (e) {
            setError(e.message);
            return null;
        } finally {
            setBusy('');
        }
    };

    const previewScene = async (index) => {
        if (busy !== '' || previewing !== -1) return;
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        setPreviewing(index);
        setError('');
        try {
            const obj = parseText(jsonText);
            ensureDocShape(obj);
            editVersionRef.current += 1;
            const version = editVersionRef.current;
            setJsonText(pretty(obj));
            setPreview(obj);
            await persistDocument(obj, version);
            const ep = episodeRef.current;
            if (!ep?.id) throw new Error('Episode belum tersimpan.');
            const key = globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
            const { data } = await api(`/nonu/kriukarta/episodes/${ep.id}/preview-scene`, 'POST', {
                scene_index: index, caption, title_mode: titleMode, idempotency_key: key,
            });
            notify(`Preview Scene ${index + 1} diproses: denah → ilustrasi → suara → video. Cek hasilnya di panel produksi.`);
            onProject(data);
        } catch (e) {
            setError(e.message || 'Gagal render preview scene.');
        } finally {
            setPreviewing(-1);
        }
    };

    const processRender = async () => {
        setBusy('render');
        setError('');
        try {
            const saved = await saveEpisode();
            if (!saved) return;
            if (!saved.all_locked) {
                setError(`Kunci dulu semua scene (status "locked"): ${saved.locked_count}/${saved.scene_count} terkunci.`);
                return;
            }
            if (!saved.duration_ok) {
                setError(`Total durasi ${Number(saved.total_duration_sec || 0).toFixed(1)} dtk di luar batas 5–120 dtk. Sesuaikan durasi/jumlah scene.`);
                return;
            }
            const key = globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
            const { data } = await api(`/nonu/kriukarta/episodes/${saved.id}/render`, 'POST', {
                caption, title_mode: titleMode, idempotency_key: key,
            });
            setEpisode((prev) => ({ ...(prev || saved), rendered_project_id: data.id, status: 'processing' }));
            await loadList();
            notify('Episode utuh diproses: semua scene digabung → suara → video Remotion (fallback HyperFrames).');
            onProject(data);
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy('');
        }
    };

    const navigateScene = (dir) => {
        setSceneIdx((i) => Math.max(0, Math.min(Math.max(0, scenes.length - 1), i + dir)));
    };
    const selectSceneTab = (i) => {
        setSceneIdx(i);
        setEditorMode('form');
        setTimeout(() => {
            if (typeof document !== 'undefined') {
                document.getElementById('kriukarta-scene-editor')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }, 80);
    };
    const saveCurrentScene = async (goNext = false) => {
        if (autoTimerRef.current) {
            clearTimeout(autoTimerRef.current);
            autoTimerRef.current = null;
        }
        try {
            const obj = parseText(jsonText);
            ensureDocShape(obj);
            let idxNow = Math.min(safeSceneIdx, Math.max(0, obj.scenes.length - 1));
            const title = obj.scenes?.[idxNow]?.title || `Scene ${idxNow + 1}`;
            let createdNext = false;
            let targetIdx = idxNow;
            if (goNext) {
                if (idxNow < obj.scenes.length - 1) {
                    targetIdx = idxNow + 1;
                } else if (obj.scenes.length > 0 && obj.scenes.length < 20) {
                    obj.scenes.push(newScene(obj.scenes.length + 1));
                    targetIdx = obj.scenes.length - 1;
                    createdNext = true;
                }
            }
            editVersionRef.current += 1;
            const version = editVersionRef.current;
            setJsonText(pretty(obj));
            setPreview(obj);
            setError('');
            await persistDocument(obj, version);
            notify(createdNext
                ? `Scene ${idxNow + 1} (${title}) tersimpan. Scene ${targetIdx + 1} baru dibuat & siap diisi.`
                : `Scene ${idxNow + 1} (${title}) tersimpan.`);
            if (goNext) {
                if (targetIdx !== idxNow) {
                    setSceneIdx(targetIdx);
                } else if (idxNow >= obj.scenes.length - 1) {
                    notify(obj.scenes.length >= 20 ? 'Sudah 20 scene (batas maksimal). Klik Tambah Scene bila perlu.' : 'Belum ada scene; klik Tambah Scene.');
                }
            }
        } catch (e) {
            setError(e.message || 'Gagal menyimpan scene.');
        }
    };

    const jsonValid = parsedText !== null;

    return (
        <section className="mb-5 scroll-mt-20 overflow-hidden rounded-2xl border border-amber-400/40 bg-slate-900">
            <div className="border-b border-slate-800 bg-slate-950/60 p-4 sm:p-5">
                <div className="flex flex-wrap items-end gap-2">
                    <div className="mr-auto min-w-48">
                        <h3 className="flex items-center gap-2 text-sm font-bold text-slate-100"><BookOpen size={15} className="text-amber-300" />Struktur Saga → Episode → Scene</h3>
                        <p className="mt-0.5 text-[11px] text-slate-400">Klik episode/scene untuk membuka & mengedit. Tiap item menampilkan status, durasi, jumlah scene/tokoh/dialog/SFX, lokasi, dan lock masing-masing.</p>
                    </div>
                    <label className="text-[10px] text-slate-400">Saga
                        <input value={newSaga} onChange={(e) => setNewSaga(e.target.value)} placeholder="mis. KRIUKARTA" list="kriukarta-saga-list" className={control + ' mt-0.5 w-36 py-1.5 text-xs'} />
                        <datalist id="kriukarta-saga-list">{sagaTree.map((g) => <option key={g.saga} value={g.saga} />)}</datalist>
                    </label>
                    <label className="text-[10px] text-slate-400">Judul episode baru
                        <input value={newEpTitle} onChange={(e) => setNewEpTitle(e.target.value)} placeholder={`Episode ${(episodesList?.length || 0) + 1}`} className={control + ' mt-0.5 w-48 py-1.5 text-xs'} />
                    </label>
                    <button type="button" onClick={createEpisode} disabled={busy !== ''} className={button + ' py-2 text-xs'} title="Buat episode draft baru di saga yang dipilih"><Plus size={12} />Episode Baru</button>
                </div>
                <div className="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {sagaTree.map((group) => (
                        <div key={group.saga} className="rounded-xl border border-amber-400/20 bg-slate-900/70 p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs font-black uppercase tracking-wider text-amber-200">Saga: {group.saga}</span>
                                <span className="ml-auto text-[10px] text-slate-500">{group.episodes.length} episode · {group.totalScenes} scene · {group.totalDuration.toFixed(1)} dtk</span>
                            </div>
                            <div className="mt-2 space-y-2">
                                {group.episodes.map((ep) => (
                                    <div key={ep.id} className={'rounded-lg border p-2 ' + (ep.id === episode?.id ? 'border-amber-300/60 bg-amber-300/5' : 'border-slate-800 bg-slate-950/40')}>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <button type="button" onClick={() => openEpisode(ep.id)} disabled={busy !== ''} className="min-w-0 flex-1 text-left">
                                                <span className="block truncate text-[11px] font-bold text-slate-100">Episode {ep.episode_number} · {ep.title}</span>
                                                <span className="block text-[10px] text-slate-500">{ep.episode_id} · {ep.scenes.length} scene · {ep.total.toFixed(1)} dtk · {ep.locked}/{ep.scenes.length} locked · {ep.updated_at ? new Date(ep.updated_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '-'}</span>
                                            </button>
                                            <span className={'rounded-full border px-1.5 py-0.5 text-[9px] ' + (ep.status === 'completed' ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200' : ep.status === 'failed' ? 'border-rose-500/40 bg-rose-500/10 text-rose-200' : 'border-slate-700 bg-slate-800 text-slate-300')}>{ep.status}</span>
                                            <button type="button" onClick={() => deleteEpisode(ep.id, `Episode ${ep.episode_number} · ${ep.title}`)} disabled={busy !== ''} title="Hapus episode ini" className={miniDanger}><Trash2 size={10} /></button>
                                        </div>
                                        <div className="mt-1.5 space-y-1 border-l border-slate-700 pl-2">
                                            {ep.scenes.length === 0 && <p className="text-[10px] text-slate-500">Belum ada scene — buka episode lalu klik Tambah Scene atau Muat template lengkap.</p>}
                                            {ep.scenes.map((sc, i) => {
                                                const locked = sc.status === 'locked';
                                                const activeSceneRow = ep.id === episode?.id && i === safeSceneIdx;
                                                const charCount = Array.isArray(sc.characters) ? sc.characters.length : 0;
                                                const dialogueCount = Array.isArray(sc.characters) ? sc.characters.filter((c) => c?.dialogue && c.dialogue.enabled !== false && (c.dialogue.line || c.dialogue.text || typeof c.dialogue === 'string')).length : 0;
                                                const sfxCount = Array.isArray(sc.audio?.sfx) ? sc.audio.sfx.length : 0;
                                                const locLabel = sc.location_system?.label || sc.layout?.location || '-';
                                                const locMode = sc.location_system?.mode || 'existing';
                                                const isFinal = ep.scenes.length > 1 && i === ep.scenes.length - 1;
                                                return (
                                                    <button key={i} type="button" onClick={() => openSceneFromTree(ep.id, i)} disabled={busy !== ''}
                                                        className={'block w-full rounded-md border px-2 py-1 text-left text-[10px] ' + (activeSceneRow ? 'border-amber-300/70 bg-amber-300/10 text-amber-100' : 'border-slate-800 bg-slate-900/60 text-slate-300 hover:border-slate-600')}>
                                                        <span className="flex flex-wrap items-center gap-1">
                                                            <b className="truncate">Scene {sc.scene_id ?? i + 1} · {sc.title || 'Tanpa judul'}</b>
                                                            {isFinal && <span className="rounded bg-slate-800 px-1 text-[9px] text-slate-400">final</span>}
                                                            <span className={'ml-auto rounded px-1 text-[9px] ' + (locked ? 'bg-emerald-500/15 text-emerald-200' : 'bg-amber-400/15 text-amber-200')}>{locked ? '🔒 locked' : 'draft'}</span>
                                                        </span>
                                                        <span className="mt-0.5 flex flex-wrap gap-x-2 text-[9px] text-slate-500">
                                                            <span>{Number(sc.duration_sec || 0).toFixed(1)} dtk</span>
                                                            <span>{charCount} tokoh</span>
                                                            <span>{dialogueCount} dialog</span>
                                                            <span>{sfxCount} SFX</span>
                                                            <span>{locMode} · {locLabel}</span>
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                    {sagaTree.length === 0 && <p className="rounded-xl border border-dashed border-slate-700 p-3 text-xs text-slate-500">Belum ada episode tersimpan. Isi Saga + Judul di atas lalu klik Episode Baru, atau tambah scene untuk mulai episode pertama.</p>}
                </div>
            </div>
            <div className="grid gap-0 lg:grid-cols-12">
                <div id="kriukarta-scene-editor" className="border-b border-slate-800 p-4 sm:p-5 lg:col-span-7 lg:border-b-0 lg:border-r">
                    <div className="mb-3 flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-400/40 bg-amber-400/10 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-200">
                            <FileJson size={12} /> Kriukarta · Episode JSON + Form Input
                        </span>
                        <span className="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-[11px] font-medium text-emerald-200">Karakter & suara terkunci · Lokasi/Audio/Alur dinamis</span>
                    </div>
                    <h2 className="text-xl font-black tracking-tight text-slate-50">Full flow JSON episode — lengkap dengan form input per scene</h2>
                    <p className="mt-1 text-sm text-slate-400">
                        Identitas & suara 15 tokoh terkunci di <code className="text-amber-200">master_bible</code>. Tiap scene mengatur lokasi baru/denah/SVG, ekspresi + facial cues, gerak berlapis, dialog, backsound, ambience, SFX, dan prompt — bisa lewat <b>Form Input</b> atau edit <b>JSON</b> langsung.
                    </p>

                    <div className="mt-3 rounded-xl border border-amber-400/30 bg-slate-950/70 p-2.5">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {scenes.map((sc, i) => (
                                <button key={i} type="button" onClick={() => selectSceneTab(i)}
                                    title={`Buka Scene ${sc.scene_id ?? i + 1}: ${sc.title || 'Tanpa judul'}`}
                                    className={'inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-[11px] font-bold transition ' + (i === safeSceneIdx ? 'border-amber-300 bg-amber-300 text-slate-950 shadow' : sc.status === 'locked' ? 'border-emerald-500/50 bg-emerald-950/40 text-emerald-200 hover:border-emerald-300' : 'border-slate-700 bg-slate-900 text-slate-300 hover:border-amber-400/60')}>
                                    Scene {sc.scene_id ?? i + 1}
                                    <span className={'rounded px-1 text-[9px] font-semibold ' + (i === safeSceneIdx ? 'bg-slate-950/15 text-slate-900' : sc.status === 'locked' ? 'bg-emerald-500/15 text-emerald-200' : 'bg-slate-800 text-slate-400')}>
                                        {sc.status === 'locked' ? '🔒' : 'draft'}
                                    </span>
                                </button>
                            ))}
                            <button type="button" onClick={addScene} disabled={busy !== '' || scenes.length >= 20}
                                className="inline-flex items-center gap-1 rounded-lg border border-dashed border-sky-400/60 px-2.5 py-1.5 text-[11px] font-bold text-sky-200 hover:bg-sky-500/10 disabled:opacity-40">
                                <Plus size={12} />Tambah Scene
                            </button>
                            <button type="button" onClick={processRender} disabled={!canRender || busy !== ''}
                                title={!allLocked ? 'Kunci semua scene dulu (tombol Kunci Semua) untuk render semua scene' : (!durationOk ? 'Total durasi harus 5–120 dtk' : 'Render semua scene menjadi satu episode utuh')}
                                className="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-400/50 bg-emerald-500/15 px-3 py-1.5 text-[11px] font-bold text-emerald-100 hover:bg-emerald-500/25 disabled:cursor-not-allowed disabled:opacity-40">
                                {busy === 'render' ? <LoaderCircle size={13} className="animate-spin" /> : <Play size={13} />}Render Semua Scene
                            </button>
                        </div>
                        {activeScene ? (
                            <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-slate-800 pt-2 text-[11px]">
                                <span className="font-semibold text-amber-200">Scene aktif: Scene {activeScene.scene_id ?? safeSceneIdx + 1} — {activeScene.title || 'Tanpa judul'}</span>
                                <span className="text-slate-500">{activeScene.duration_sec ?? 7} dtk · {asArray(activeScene.characters).length} tokoh · {activeScene.status === 'locked' ? 'locked' : 'draft'}</span>
                                <button type="button" onClick={() => saveCurrentScene(false)} disabled={busy !== ''} className={miniBtn + ' border-amber-400/50 bg-amber-400/10 text-amber-200 hover:bg-amber-400/20'}><Save size={11} />Simpan Scene {activeScene.scene_id ?? safeSceneIdx + 1}</button>
                                <button type="button" onClick={() => previewScene(safeSceneIdx)} disabled={busy !== '' || previewing !== -1} className={miniBtn + ' border-sky-400/50 bg-sky-500/10 text-sky-200 hover:bg-sky-500/20'}>
                                    {previewing === safeSceneIdx ? <LoaderCircle size={11} className="animate-spin" /> : <Play size={11} />}Render Preview Scene {activeScene.scene_id ?? safeSceneIdx + 1}
                                </button>
                                <button type="button" onClick={() => toggleLock(safeSceneIdx)} disabled={busy !== ''} className={miniBtn + (activeScene.status === 'locked' ? ' border-emerald-400/50 text-emerald-200' : '')}>
                                    {activeScene.status === 'locked' ? <LockOpen size={11} /> : <Lock size={11} />}{activeScene.status === 'locked' ? 'Buka Kunci' : 'Kunci Scene'}
                                </button>
                                {!allLocked && <span className="text-[10px] text-amber-300">Kunci semua scene dulu untuk Render Semua Scene ({lockedCount}/{scenes.length} locked)</span>}
                            </div>
                        ) : (
                            <p className="mt-2 border-t border-slate-800 pt-2 text-[11px] text-slate-500">Belum ada scene. Klik <b>Tambah Scene</b> untuk membuat Scene 1 — atau buka episode lain di panel Saga di atas.</p>
                        )}
                    </div>

                    <div className="mt-4 rounded-xl border border-sky-500/25 bg-sky-500/5 p-3">
                        <div className="mb-2 flex flex-wrap items-center gap-2 text-xs font-semibold text-sky-200">
                            <Sparkles size={13} />Generate JSON episode dengan Qwen (Ollama lokal)
                            <span className="font-normal text-slate-400">— 5–6 scene, 35–45 dtk, lokasi show-specific, backsound/SFX baru; belum merender video.</span>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <input value={aiTitle} onChange={(e) => setAiTitle(e.target.value)} maxLength={120} placeholder="Judul episode, mis. Pagi Kilat di Ujung Gang" className={control + ' py-2 text-xs'} />
                            <textarea value={aiConcept} onChange={(e) => setAiConcept(e.target.value)} rows={2} maxLength={1000}
                                placeholder="Konsep cerita: siapa, di mana, masalah, aksi kecil (HP bergetar, menelepon, makan, bayar), akhir."
                                className={control + ' py-2 text-xs'} />
                            <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                                <select aria-label="Durasi target" className={control + ' w-28 py-2 text-xs'} value={aiDuration} onChange={(e) => setAiDuration(Number(e.target.value))}>
                                    {[35, 40, 45].map((n) => <option key={n} value={n}>{n} dtk</option>)}
                                </select>
                                <select aria-label="Rasio" className={control + ' w-32 py-2 text-xs'} value={aiRatio} onChange={(e) => setAiRatio(e.target.value)}>
                                    <option value="9:16">9:16 Vertikal</option><option value="16:9">16:9 Lanskap</option><option value="1:1">1:1 Persegi</option>
                                </select>
                                <button type="button" onClick={generateWithQwen} disabled={busy !== '' || episode?.status === 'generating'} className={button + ' py-2.5'}>
                                    {episode?.status === 'generating' ? <LoaderCircle size={14} className="animate-spin" /> : <Sparkles size={14} />}
                                    {episode?.status === 'generating' ? 'Qwen menyusun JSON… (±2–4 menit)' : 'Generate JSON dengan Qwen'}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <div className="inline-flex overflow-hidden rounded-xl border border-slate-700 bg-slate-950">
                            <button type="button" onClick={() => setEditorMode('form')} className={'px-3 py-1.5 text-xs font-semibold ' + (editorMode === 'form' ? 'bg-amber-300 text-slate-950' : 'text-slate-300 hover:bg-slate-800')}>
                                Form Input
                            </button>
                            <button type="button" onClick={() => setEditorMode('json')} className={'px-3 py-1.5 text-xs font-semibold ' + (editorMode === 'json' ? 'bg-amber-300 text-slate-950' : 'text-slate-300 hover:bg-slate-800')}>
                                JSON
                            </button>
                        </div>
                        <button type="button" onClick={loadTemplate} disabled={busy !== ''} className={button}><RefreshCw size={13} />Muat template lengkap</button>
                        <button type="button" onClick={formatJson} disabled={busy !== ''} className={button}><Braces size={13} />Rapikan &amp; Validasi</button>
                        <button type="button" onClick={lockAll} disabled={busy !== '' || scenes.length === 0} className={button}><Lock size={13} />Kunci Semua</button>
                        <button type="button" onClick={unlockAll} disabled={busy !== '' || scenes.length === 0} className={button}><LockOpen size={13} />Buka Semua</button>
                        <button type="button" onClick={deleteAllScenes} disabled={busy !== '' || scenes.length === 0} title="Hapus semua scene agar bisa diisi ulang dari awal" className={button + ' border-rose-500/40 text-rose-300 hover:border-rose-400'}><Trash2 size={13} />Hapus Semua Scene</button>
                        {episodesList.length > 0 && (
                            <select aria-label="Episode tersimpan" className={control + ' ml-auto max-w-52'} value={episode?.id || ''} onChange={(e) => e.target.value && openEpisode(e.target.value)}>
                                <option value="">Episode tersimpan…</option>
                                {episodesList.map((ep) => <option key={ep.id} value={ep.id}>{ep.episode_key} · {ep.title} ({ep.status})</option>)}
                            </select>
                        )}
                    </div>

                    {editorMode === 'json' ? (
                        <>
                            <textarea
                                value={jsonText}
                                onChange={(e) => { setJsonText(e.target.value); setError(''); setPreview(null); }}
                                spellCheck={false}
                                rows={30}
                                aria-label="JSON episode Kriukarta"
                                placeholder="Tempel JSON episode KRIUKARTA di sini…"
                                className="mt-3 w-full rounded-xl border border-slate-700 bg-slate-950 p-3 font-mono text-[11px] leading-5 text-slate-200 outline-none focus:border-amber-400"
                            />
                            <p className="mt-1 rounded-lg border border-sky-500/20 bg-sky-500/5 px-2.5 py-1.5 text-[10px] leading-4 text-sky-200/90">
                                <b>Mode tempel per scene:</b> JSON berisi satu <code>scene</code> (seperti contoh <code>episode_meta</code> + <code>scene</code>) akan <b>digabung berdasarkan <code>scene_id</code></b> ke episode yang sedang dibuka — scene lain (mis. Scene 1) tidak terhapus. Jika <code>scene_id</code> sudah ada, scene itu diganti. Format <code>scenes: [...]</code> tetap menggantikan seluruh daftar scene. Klik <b>Rapikan &amp; Validasi</b> / <b>Simpan Episode</b> untuk menerapkan.
                            </p>
                        </>
                    ) : (
                        <div className="mt-3 max-h-[70vh] space-y-3 overflow-y-auto rounded-xl border border-slate-800 bg-slate-950/50 p-3 pr-2">
                            {!jsonValid && (
                                <p className="rounded-lg border border-rose-500/30 bg-rose-950/60 px-3 py-2 text-xs text-rose-200">
                                    JSON di editor tidak valid. Perbaiki di mode JSON atau muat template. {error}
                                </p>
                            )}
                            {jsonValid && active && (
                                <EpisodeForm doc={active} ep={active.episode || {}} editEpisode={editEpisode} />
                            )}
                            {jsonValid && active && (
                                <>
                                    {activeScene ? (
                                        <>
                                            <SceneBasicForm scene={activeScene} idx={safeSceneIdx} totalScenes={scenes.length} editScene={editScene} onDelete={() => removeScene(safeSceneIdx)} onReset={() => resetScene(safeSceneIdx)}
                                                onPrev={() => navigateScene(-1)} onNext={() => navigateScene(1)} onSaveScene={() => saveCurrentScene(false)} onSaveAndNext={() => saveCurrentScene(true)}
                                                onPreview={() => previewScene(safeSceneIdx)} previewing={previewing !== -1} />
                                            <SceneBeatForm scene={activeScene} editScene={editScene} />
                                            <SceneLocationForm scene={activeScene} editScene={editScene} catalog={catalog} />
                                            <SceneLayoutForm scene={activeScene} editScene={editScene} catalog={catalog} />
                                            <SceneCastForm scene={activeScene} editScene={editScene} catalog={catalog} catalogById={catalogById} expressionOptions={expressionOptions} />
                                            <SceneAudioForm scene={activeScene} editScene={editScene} />
                                            <ScenePromptsForm scene={activeScene} editScene={editScene} />
                                        </>
                                    ) : (
                                        <p className="rounded-lg border border-dashed border-slate-700 p-3 text-xs text-slate-500">Belum ada scene. Klik Scene untuk menambah.</p>
                                    )}
                                </>
                            )}
                        </div>
                    )}

                    <div className="mt-3 grid gap-2 sm:grid-cols-4">
                        <label className="text-[11px] text-slate-400">Subtitle
                            <select className={control + ' mt-1'} value={caption} onChange={(e) => setCaption(e.target.value)}>
                                <option value="burned_and_srt">Burn + SRT</option><option value="srt_only">SRT saja</option><option value="none">Tanpa subtitle</option>
                            </select>
                        </label>
                        <label className="text-[11px] text-slate-400">Teks judul
                            <select className={control + ' mt-1'} value={titleMode} onChange={(e) => setTitleMode(e.target.value)}>
                                <option value="hook">Judul pembuka saja</option><option value="none">Tanpa judul</option>
                            </select>
                        </label>
                        <div className="flex items-end gap-2 sm:col-span-2 sm:justify-end">
                            <button type="button" onClick={saveEpisode} disabled={busy !== ''} className={button + ' py-2.5'}>
                                {busy === 'save' ? <LoaderCircle size={14} className="animate-spin" /> : <Save size={14} />}Simpan Episode
                            </button>
                            <button type="button" onClick={processRender} disabled={!canRender || busy !== ''} title={!allLocked ? 'Kunci semua scene dulu untuk render episode utuh' : (!durationOk ? 'Total durasi harus 5–120 dtk' : 'Render semua scene jadi satu episode utuh')} className={primary}>
                                {busy === 'render' ? <LoaderCircle size={16} className="animate-spin" /> : <Play size={16} />}
                                {busy === 'render' ? 'Memproses…' : 'Render Episode Utuh'}
                            </button>
                        </div>
                    </div>
                    <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px]">
                        <span className={allLocked ? 'inline-flex items-center gap-1 text-emerald-300' : 'inline-flex items-center gap-1 text-amber-300'}>
                            {allLocked ? <CheckCircle2 size={12} /> : <Lock size={12} />}
                            {lockedCount}/{scenes.length} scene terkunci (locked)
                        </span>
                        <span className={durationOk ? 'inline-flex items-center gap-1 text-emerald-300' : 'inline-flex items-center gap-1 text-amber-300'} title="Preview per scene tetap bisa dirender untuk cek walau total belum 35–45 dtk">
                            {durationOk ? <Check size={12} /> : <TriangleAlert size={12} />}
                            Total {totalDuration.toFixed(1)} dtk · {scenes.length} scene {targetOk ? '(target 35–45 ✓)' : (durationOk ? '(di luar target 35–45, tetap bisa dirender)' : '(batas 5–120 dtk)')}
                        </span>
                        {previewing !== -1 && <span className="inline-flex items-center gap-1 text-sky-300"><LoaderCircle size={12} className="animate-spin" />Menyiapkan preview Scene {previewing + 1}…</span>}
                        <span className="inline-flex items-center gap-1 text-slate-500"><Clock size={12} />{scenes.length} scene · target {active?.episode?.ideal_duration_sec || active?.target_episode_duration_sec || 40} dtk</span>
                    </div>
                    {error && <p role="alert" className="mt-3 rounded-lg border border-rose-500/30 bg-rose-950/60 px-3 py-2 text-sm text-rose-200">{error}</p>}
                    {warnings.length > 0 && <div className="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-xs text-amber-200">{warnings.map((w, i) => <p key={i}>• {w}</p>)}</div>}
                </div>

                <div className="bg-slate-950/40 p-4 sm:p-5 lg:col-span-5">
                    <div className="flex items-start justify-between gap-2">
                        <div>
                            <h3 className="flex items-center gap-2 text-sm font-bold text-slate-100"><Clapperboard size={15} className="text-amber-300" />{active?.episode?.title || active?.title || 'Ringkasan episode'}</h3>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                {active ? `${active.episode?.episode_id || active.episode_id || '-'} · ${active.aspect_ratio || active.episode?.aspect_ratio || '-'} · target ${active.episode?.ideal_duration_sec || active.target_episode_duration_sec || '-'} dtk · ${scenes.length} scene (±${totalDuration.toFixed(1)} dtk)` : 'Muat template, generate Qwen, atau tempel JSON lalu Rapikan & Validasi.'}
                            </p>
                        </div>
                        {episode && <span className="rounded-full border border-slate-600 bg-slate-800 px-2 py-0.5 text-[10px] text-slate-300">{episode.status}</span>}
                    </div>

                    {bible && (
                        <details className="mt-3 rounded-xl border border-amber-400/25 bg-amber-400/5 p-3 text-[11px] text-slate-300">
                            <summary className="flex cursor-pointer flex-wrap items-center gap-2 font-semibold text-amber-200">
                                <BookOpen size={13} /> Master Bible tersimpan di episode
                                <span className="rounded-full border border-amber-400/30 px-1.5 py-0.5 text-[10px] font-normal text-amber-100/80">{bible.saga} · {catalog.length} tokoh · {bible.scene_plan?.min_scenes}–{bible.scene_plan?.max_scenes} scene · {bible.scene_plan?.min_total_sec}–{bible.scene_plan?.max_total_sec} dtk</span>
                            </summary>
                            <div className="mt-2 space-y-1.5">
                                <p><span className="text-slate-500">Tagline:</span> {bible.tagline}</p>
                                <p><span className="text-slate-500">Gaya:</span> {bible.visual_stage} — {bible.style}</p>
                                <p className="flex flex-wrap gap-1"><span className="text-slate-500">Karakter & suara terkunci:</span>{catalog.map((c) => <span key={c.id} className="rounded bg-slate-800 px-1.5 py-0.5 text-[10px] text-slate-200" title={c.voice?.voice_name || c.voice?.voice_id || ''}>{c.name} · 🔒 suara</span>)}</p>
                                <p className="flex flex-wrap gap-1"><span className="text-slate-500">Ekspresi baku:</span>{expressionOptions.map((e) => <span key={e} className="rounded border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-300">{e}</span>)}</p>
                                <p className="flex flex-wrap gap-1"><span className="text-slate-500">Lokasi dasar:</span>{Object.values(bible.locations || {}).map((l) => <span key={l.id} className="rounded border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-300" title={l.denah}>{l.label}</span>)}<span className="rounded border border-emerald-500/40 px-1.5 py-0.5 text-[10px] text-emerald-200">+ lokasi baru (create_new)</span></p>
                                <p className="text-slate-500">Audio dinamis: backsound/ambience/SFX boleh generate baru per scene, cache by hash; ducking aktif saat dialog. Konflik identitas/suara karakter terkunci (allow_new_characters: false).</p>
                            </div>
                        </details>
                    )}

                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" onClick={addScene} disabled={busy !== ''} className={button + ' py-1.5 text-[11px]'}><Plus size={12} />Tambah Scene</button>
                        <button type="button" onClick={lockAll} disabled={busy !== '' || scenes.length === 0} className={button + ' py-1.5 text-[11px]'}><ShieldCheck size={12} />Kunci Semua</button>
                        <button type="button" onClick={deleteAllScenes} disabled={busy !== '' || scenes.length === 0} className={button + ' border-rose-500/40 py-1.5 text-[11px] text-rose-300 hover:border-rose-400'}><Trash2 size={12} />Hapus Semua Scene</button>
                    </div>

                    <div className="mt-3 max-h-[560px] space-y-2.5 overflow-y-auto pr-1">
                        {scenes.map((s, i) => {
                            const locked = s.status === 'locked';
                            return (
                                <article key={i} className={'rounded-xl border p-3 text-xs ' + (locked ? 'border-emerald-500/40 bg-emerald-950/20' : 'border-slate-800 bg-slate-950/70')}>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="rounded bg-amber-400/15 px-1.5 py-0.5 font-bold text-amber-200">Scene {s.scene_id ?? i + 1}</span>
                                        <button type="button" onClick={() => selectSceneTab(i)} title="Klik untuk membuka & mengedit Scene ini" className="min-w-0 flex-1 truncate text-left font-bold text-slate-100 hover:text-amber-200">{s.title || 'Tanpa judul'}</button>
                                        <span className="text-slate-500">{s.duration_sec} dtk</span>
                                        <button type="button" onClick={() => previewScene(i)} disabled={busy !== '' || previewing !== -1} title="Render preview Scene ini saja dulu untuk cek hasil"
                                            className="rounded border border-sky-500/40 p-1 text-sky-300 hover:bg-sky-500/10 disabled:opacity-40">
                                            {previewing === i ? <LoaderCircle size={11} className="animate-spin" /> : <Play size={11} />}
                                        </button>
                                        <button type="button" onClick={() => toggleLock(i)} title={locked ? 'Buka kunci scene (jadi draft)' : 'Kunci scene (locked)'}
                                            className={'inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-semibold ' + (locked ? 'border-emerald-400/50 bg-emerald-500/15 text-emerald-200 hover:bg-emerald-500/25' : 'border-slate-600 bg-slate-800 text-slate-300 hover:border-amber-400/60')}>
                                            {locked ? <Lock size={10} /> : <LockOpen size={10} />}{locked ? 'locked' : 'draft'}
                                        </button>
                                        <button type="button" title="Duplikat scene (salinan draft)" onClick={() => duplicateScene(i)} className="rounded border border-slate-700 p-1 text-slate-300 hover:border-amber-400/60"><Copy size={11} /></button>
                                        <button type="button" title="Hapus scene (bisa juga untuk scene locked)" onClick={() => removeScene(i)} className="rounded border border-slate-700 p-1 text-rose-300 hover:border-rose-500"><Trash2 size={11} /></button>
                                    </div>
                                    <p className="mt-1 text-[11px] text-slate-300">{s.purpose}</p>
                                    <div className="mt-1 text-[10px] text-slate-500">
                                        Lokasi: <span className="text-slate-400">{s.location_system?.label || s.denah?.summary || s.layout?.location || '-'}</span>
                                        <span> · mode {s.location_system?.mode || 'existing'}{s.location_system?.archetype ? ` (${s.location_system.archetype})` : ''}</span>
                                        {s.layout?.camera?.motion && <span> · kamera {s.layout.camera.shot || '-'}/{s.layout.camera.motion}</span>}
                                    </div>
                                    {s.beat_and_rhythm?.trigger && <p className="mt-1 line-clamp-2 text-[10px] leading-4 text-slate-500">Pemicu: {s.beat_and_rhythm.trigger}</p>}
                                    <div className="mt-2 flex flex-wrap gap-1">
                                        {(s.characters || []).map((c) => {
                                            const duduk = /sit|duduk|seated/i.test(c.posture || '');
                                            const dlgRaw = c.dialogue;
                                            const dlg = typeof dlgRaw === 'string' ? dlgRaw : (dlgRaw && dlgRaw.enabled !== false && (dlgRaw.line || dlgRaw.text || dlgRaw.words) ? (dlgRaw.line || dlgRaw.text || dlgRaw.words) : null);
                                            const sec = Array.isArray(c.motion?.secondary) ? c.motion.secondary : asArray(c.secondary_motion);
                                            return (
                                                <div key={c.id} className={'rounded px-1.5 py-0.5 text-[10px] ' + (duduk ? 'bg-amber-400/15 text-amber-200' : 'bg-slate-800 text-slate-300')} title={dlg || ''}>
                                                    <span className="font-semibold">{c.name || c.id}</span> · {c.posture}
                                                    {c.expression ? ` · ${c.expression}` : ''}{c.expression_transition?.to && c.expression_transition.to !== c.expression ? `→${c.expression_transition.to}` : ''}
                                                    {' '}· x{Math.round(Number(c.position?.x ?? 50))}/y{Math.round(Number(c.position?.y ?? 85))}
                                                    {c.anchor_start || c.anchor_end ? ` · ${c.anchor_start || '?'}→${c.anchor_end || '?'}` : ''}{dlg ? ' 💬' : ''}
                                                    {sec.length > 0 && <span className="block text-[9px] text-slate-500">{sec.slice(0, 4).join(' · ')}</span>}
                                                </div>
                                            );
                                        })}
                                    </div>
                                    {(s.audio?.sfx || []).length > 0 && (
                                        <div className="mt-1.5 flex flex-wrap gap-1">
                                            {s.audio.sfx.map((sfx, k) => <span key={k} title={sfx.description || ''} className="rounded border border-sky-500/25 bg-sky-500/10 px-1.5 py-0.5 text-[10px] text-sky-100">🔊 {sfx.id}{sfx.resolved_sound ? `→${sfx.resolved_sound}` : ''}</span>)}
                                        </div>
                                    )}
                                    {s.audio?.backsound?.cache_key && (
                                        <div className="mt-1 flex flex-wrap gap-1 text-[9px] text-slate-500">
                                            <span className="rounded border border-slate-700 px-1.5 py-0.5">🎵 {s.audio.backsound.resolved_music_mode || s.audio.backsound.mode} · {s.audio.backsound.cache_key}</span>
                                            <span className="rounded border border-slate-700 px-1.5 py-0.5">🌿 {s.audio.ambience?.resolved_profile || s.audio.ambience?.mode || '-'} · {s.audio.ambience?.cache_key || '-'}</span>
                                        </div>
                                    )}
                                </article>
                            );
                        })}
                        {active && scenes.length === 0 && <p className="rounded-xl border border-dashed border-slate-800 p-3 text-xs text-slate-500">Belum ada scene. Klik Tambah Scene atau Muat template lengkap.</p>}
                    </div>
                    {active && (
                        <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/60 p-3 text-[11px] leading-5 text-slate-400">
                            <b className="text-slate-200">Alur bertahap:</b> (1) identitas + suara karakter terkunci di Master Bible, (2) isi &amp; simpan tiap scene lewat Form/JSON, (3) klik <b>Render Preview Scene Ini</b> (ikon ▶ di kartu scene) untuk cek hasil per scene tanpa menunggu scene lain — jumlah scene bebas, &gt;6 boleh, total fleksibel hingga 120 dtk, (4) setelah semua scene cocok, klik <b>Kunci Semua</b> lalu <b>Render Episode Utuh</b> untuk menggabungkan semuanya berurutan menjadi satu video.
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

function EpisodeForm({ ep, editEpisode }) {
    const dp = ep.duration_plan_sec || {};
    const locks = ep.locks_and_generation_rules || {};
    const set = (path, value) => editEpisode((e) => { if (path === 'saga') e.saga = value; else if (path === 'title') e.title = value; else if (path === 'episode_id') e.episode_id = value; else if (path === 'episode_number') e.episode_number = Number(value) || 1; else if (path === 'tagline') e.tagline = value; else if (path === 'genre') e.genre = value; else if (path === 'aspect_ratio') e.aspect_ratio = value; else if (path === 'ideal_total') e.duration_plan_sec.ideal_total = clampNum(value, MIN_TOTAL, MAX_TOTAL, 40); });
    const setLock = (key, value) => editEpisode((e) => { e.locks_and_generation_rules = { ...(e.locks_and_generation_rules || {}), [key]: value, character_identity_locked: true, character_voice_locked: true, allow_new_characters: false, text_overlays_for_action_or_emotion: false }; });
    return (
        <FormSection title="Episode Meta" badge="target ideal 35–45 dtk · bebas >6 scene · batas total 120 dtk · karakter & suara terkunci" tone="amber">
            <div className="grid gap-2 sm:grid-cols-3">
                <TInput label="Saga" value={ep.saga} onChange={(v) => set('saga', v)} placeholder="KRIUKARTA" />
                <TInput label="Judul episode" value={ep.title} onChange={(v) => set('title', v)} />
                <TInput label="Episode ID" value={ep.episode_id} onChange={(v) => set('episode_id', v)} />
                <TInput label="Episode number" type="number" value={ep.episode_number ?? 1} onChange={(v) => set('episode_number', v)} />
                <TInput label="Genre" value={ep.genre} onChange={(v) => set('genre', v)} />
                <TSelect label="Aspect ratio" value={ep.aspect_ratio} onChange={(v) => set('aspect_ratio', v)} options={[['9:16', '9:16 Vertikal'], ['16:9', '16:9 Lanskap'], ['1:1', '1:1 Persegi']]} />
                <TInput label="Target durasi (target ideal 35–45 dtk)" type="number" min={MIN_TOTAL} max={MAX_TOTAL} value={dp.ideal_total ?? ep.ideal_duration_sec ?? 40} onChange={(v) => set('ideal_total', v)} />
                <TArea label="Tagline" value={ep.tagline} onChange={(v) => set('tagline', v)} className="sm:col-span-2" />
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                <TCheck label="allow_new_locations" checked={locks.allow_new_locations !== false} onChange={(v) => setLock('allow_new_locations', v)} hint="Boleh membuat lokasi/denah/SVG baru (mode create_new)." />
                <TCheck label="allow_character_fit_design" checked={locks.allow_character_fit_design !== false} onChange={(v) => setLock('allow_character_fit_design', v)} hint="Desain lokasi menyesuaikan karakter yang hadir." />
                <TCheck label="allow_new_backsound" checked={locks.allow_new_backsound !== false} onChange={(v) => setLock('allow_new_backsound', v)} hint="Backsound baru per scene + ducking + cache by hash." />
                <TCheck label="allow_new_sfx" checked={locks.allow_new_sfx !== false} onChange={(v) => setLock('allow_new_sfx', v)} hint="SFX/ambience baru per scene (langkah, angin, HP, kunyahan, koin)." />
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2">
                <TSelect label="Teks judul" className="w-56" value={locks.title_overlay_allowed || 'opening_or_closing_only'} onChange={(v) => setLock('title_overlay_allowed', v)} options={[['opening_or_closing_only', 'Pembuka/penutup saja'], ['opening_only', 'Pembuka saja'], ['none', 'Tanpa teks judul']]} />
                <span className="mt-4 inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-[10px] text-emerald-200"><Lock size={10} />character_identity_locked &amp; character_voice_locked = true</span>
                <span className="mt-4 inline-flex items-center gap-1 rounded-full border border-slate-700 px-2 py-1 text-[10px] text-slate-400">text_overlays_for_action_or_emotion = false</span>
            </div>
        </FormSection>
    );
}

function SceneBasicForm({ scene, idx, totalScenes = 1, editScene, onDelete, onReset, onPrev, onNext, onSaveScene, onSaveAndNext, onPreview, previewing = false }) {
    return (
        <FormSection title={`Scene ${scene.scene_id ?? idx + 1} — Dasar & Status`} badge={`Scene ${idx + 1} dari ${totalScenes} · ${scene.status === 'locked' ? 'locked' : 'draft'}`}>
            <div className="grid gap-2 sm:grid-cols-4">
                <TInput label="Judul scene" value={scene.title} onChange={(v) => editScene((s) => { s.title = v; })} className="sm:col-span-2" />
                <TInput label="Durasi (5–8 dtk)" type="number" step="0.5" min="5" max="8" value={scene.duration_sec ?? 7} onChange={(v) => editScene((s) => { s.duration_sec = clampNum(v, 5, 8, 7); })} />
                <TSelect label="Status" value={scene.status || 'draft'} onChange={(v) => editScene((s) => { s.status = v; })} options={[['draft', 'draft'], ['locked', 'locked']]} />
                <TArea label="Purpose / aksi utama" value={scene.purpose} onChange={(v) => editScene((s) => { s.purpose = v; if (!s.beat_and_rhythm?.main_action) { s.beat_and_rhythm = { ...(s.beat_and_rhythm || {}), main_action: v }; } })} rows={3} className="sm:col-span-4" />
                <TInput label="From prev scene (id / null)" value={scene.continuity?.from_prev_scene ?? ''} onChange={(v) => editScene((s) => { s.continuity = { ...(s.continuity || {}), from_prev_scene: v === '' ? null : (Number.isFinite(Number(v)) ? Number(v) : v) }; })} />
                <TArea label="To next scene" value={scene.continuity?.to_next_scene || ''} onChange={(v) => editScene((s) => { s.continuity = { ...(s.continuity || {}), to_next_scene: v }; })} className="sm:col-span-3" />
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-slate-800 pt-2">
                <button type="button" onClick={onPrev} disabled={idx <= 0} className={miniBtn}><span aria-hidden>←</span> Sebelumnya</button>
                <button type="button" onClick={onSaveScene} className={miniBtn + ' border-amber-400/50 bg-amber-400/10 text-amber-200 hover:bg-amber-400/20'}><Save size={11} />Simpan Scene Ini</button>
                <button type="button" onClick={onSaveAndNext} className={miniBtn + ' border-emerald-400/50 bg-emerald-500/10 text-emerald-200 hover:bg-emerald-500/20'}><Save size={11} />Simpan &amp; Lanjut ke Scene Berikutnya →</button>
                <button type="button" onClick={onPreview} disabled={previewing} className={miniBtn + ' border-sky-400/50 bg-sky-500/10 text-sky-200 hover:bg-sky-500/20'} title="Render scene ini saja dulu untuk cek hasil (tidak perlu scene lain locked)">
                    {previewing ? <LoaderCircle size={11} className="animate-spin" /> : <Play size={11} />}Render Preview Scene Ini (cek)
                </button>
                <button type="button" onClick={onNext} disabled={idx >= totalScenes - 1} className={miniBtn}>Berikutnya <span aria-hidden>→</span></button>
                <button type="button" onClick={onReset} className={miniBtn}><RefreshCw size={11} />Kosongkan / Isi Ulang Scene</button>
                <button type="button" onClick={onDelete} className={miniDanger}><Trash2 size={11} />Hapus Scene Ini</button>
                <span className="text-[10px] text-slate-500">Edit Form juga tersimpan otomatis (±0,9 dtk). Klik tab Scene di atas untuk pindah scene; Tambah Scene tidak menutup scene yang sedang dibuka; hapus scene berlaku juga untuk yang locked.</span>
            </div>
        </FormSection>
    );
}

function SceneBeatForm({ scene, editScene }) {
    const b = scene.beat_and_rhythm || {};
    const set = (key, val) => editScene((s) => {
        s.beat_and_rhythm = { ...(s.beat_and_rhythm || {}), [key]: val };
        if (key === 'trigger' && !s.beat_and_rhythm.main_action) s.beat_and_rhythm.main_action = val;
    });
    return (
        <FormSection title="Beat & Rhythm · Cause–Effect" badge="trigger → reaksi → payoff">
            <div className="grid gap-2 sm:grid-cols-2">
                <TArea label="Trigger (pemicu)" value={b.trigger || ''} onChange={(v) => set('trigger', v)} />
                <TArea label="Anticipation (jeda/reaksi)" value={b.anticipation || ''} onChange={(v) => set('anticipation', v)} />
                <TArea label="Main action" value={b.main_action || ''} onChange={(v) => set('main_action', v)} />
                <TArea label="Follow through & payoff" value={b.follow_through_and_payoff || ''} onChange={(v) => set('follow_through_and_payoff', v)} />
                <TInput label="Anticipation sec" type="number" step="0.05" min="0" max="2" value={b.anticipation_sec ?? 0.4} onChange={(v) => set('anticipation_sec', clampNum(v, 0, 2, 0.4))} />
                <TInput label="Micro-pause sec" type="number" step="0.05" min="0" max="1.5" value={b.micro_pause_sec ?? 0.2} onChange={(v) => set('micro_pause_sec', clampNum(v, 0, 1.5, 0.2))} />
                <TInput label="Pacing" value={b.pacing || ''} onChange={(v) => set('pacing', v)} placeholder="brisk_morning_flow / conversational_to_payoff" />
                <TInput label="Camera variety note" value={b.camera_variety_note || ''} onChange={(v) => set('camera_variety_note', v)} />
            </div>
        </FormSection>
    );
}

function SceneLocationForm({ scene, editScene, catalog }) {
    const ls = scene.location_system || {};
    const bp = ls.svg_blueprint || {};
    const denah = bp.denah || {};
    const zones = denah.zones && typeof denah.zones === 'object' ? denah.zones : {};
    const paths = asArray(denah.paths);
    const fit = ls.character_fit || {};
    const featured = asArray(fit.featured_characters);
    const twist = ls.fresh_design_twist || {};
    const updLs = (mutator) => editScene((s) => {
        s.location_system = s.location_system || {};
        s.location_system.svg_blueprint = s.location_system.svg_blueprint || {};
        s.location_system.svg_blueprint.denah = s.location_system.svg_blueprint.denah || { summary: '', zones: {}, paths: [] };
        if (!s.location_system.svg_blueprint.denah.zones || typeof s.location_system.svg_blueprint.denah.zones !== 'object') s.location_system.svg_blueprint.denah.zones = {};
        if (!Array.isArray(s.location_system.svg_blueprint.denah.paths)) s.location_system.svg_blueprint.denah.paths = [];
        mutator(s, s.location_system, s.location_system.svg_blueprint, s.location_system.svg_blueprint.denah);
    });
    const setZone = (name, field, value) => updLs((s, l, b, d) => {
        const z = d.zones[name] || { x: 50, y: 70, type: 'zone' };
        z[field] = field === 'x' || field === 'y' ? clampNum(value, 0, 100, 50) : value;
        d.zones[name] = z;
    });
    const renameZone = (oldName, newName) => {
        const clean = String(newName || '').trim().replace(/[^a-zA-Z0-9_\-]+/g, '_');
        if (!clean || clean === oldName) return;
        editScene((s) => {
            const d = s.location_system.svg_blueprint.denah;
            const entries = Object.entries(d.zones || {});
            const next = {};
            entries.forEach(([k, v]) => { next[k === oldName ? clean : k] = v; });
            d.zones = next;
            (s.characters || []).forEach((c) => {
                if (c.anchor_start === oldName) c.anchor_start = clean;
                if (c.anchor_end === oldName) c.anchor_end = clean;
            });
        });
    };
    const addZone = () => updLs((s, l, b, d) => {
        let n = 1;
        let key = `zona_${n}`;
        while (d.zones[key]) { n += 1; key = `zona_${n}`; }
        d.zones[key] = { x: 50, y: 72, type: 'stand_interact' };
    });
    const removeZone = (name) => updLs((s, l, b, d) => { delete d.zones[name]; });
    const toggleFeatured = (id, checked) => updLs((s, l) => {
        l.character_fit = l.character_fit || {};
        const cur = new Set(asArray(l.character_fit.featured_characters));
        if (checked) cur.add(id); else cur.delete(id);
        l.character_fit.featured_characters = Array.from(cur);
    });
    return (
        <FormSection title="Location System · Denah · SVG Blueprint" badge={ls.mode === 'create_new' ? 'create_new → SVG+PNG dinamis' : 'existing / reuse'} tone="emerald">
            <div className="grid gap-2 sm:grid-cols-4">
                <TSelect label="Mode lokasi" value={ls.mode || 'existing'} onChange={(v) => updLs((s, l) => { l.mode = v; if (v === 'create_new') { l.svg_blueprint.generate_svg_if_missing = true; } })} options={[['existing', 'existing (pakai ulang latar)'], ['create_new', 'create_new (generate SVG+PNG)']]} />
                <TInput label="Archetype" value={ls.archetype || ''} onChange={(v) => updLs((s, l) => { l.archetype = v; })} list="kriukarta-archetypes" />
                <datalist id="kriukarta-archetypes">{ARCHETYPES.map((a) => <option key={a} value={a} />)}</datalist>
                <TInput label="Location ID" value={ls.location_id || ''} onChange={(v) => updLs((s, l) => { l.location_id = v; if (l.mode === 'create_new' || !s.layout?.location) { s.layout = { ...(s.layout || {}), location: v }; } })} className="sm:col-span-2" />
                <TInput label="Label lokasi" value={ls.label || ''} onChange={(v) => updLs((s, l) => { l.label = v; })} />
                <TInput label="Space type" value={ls.space_type || ''} onChange={(v) => updLs((s, l) => { l.space_type = v; })} />
                <TArea label="Character-fit design adaptation" value={fit.design_adaptation || ''} onChange={(v) => updLs((s, l) => { l.character_fit = { ...(l.character_fit || {}), design_adaptation: v }; })} rows={2} className="sm:col-span-4" placeholder="Bagaimana denah/properti menyesuaikan tokoh yang hadir (bangku santai Cak Murdi, sudut Kasbon, meja Bu Taktik, dll.)" />
            </div>
            <div className="mt-2">
                <span className="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Featured characters (character_fit)</span>
                <div className="flex flex-wrap gap-1">
                    {catalog.map((c) => {
                        const on = featured.includes(c.id);
                        return (
                            <button key={c.id} type="button" onClick={() => toggleFeatured(c.id, !on)}
                                className={'rounded-full border px-2 py-0.5 text-[10px] ' + (on ? 'border-emerald-400/60 bg-emerald-500/15 text-emerald-100' : 'border-slate-700 text-slate-400 hover:border-slate-500')}>
                                {c.name}
                            </button>
                        );
                    })}
                </div>
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                <TInput label="SVG file" value={bp.svg_file || ''} onChange={(v) => updLs((s, l, b) => { b.svg_file = v; })} className="sm:col-span-2" />
                <TInput label="viewBox" value={bp.viewBox || ''} onChange={(v) => updLs((s, l, b) => { b.viewBox = v; })} />
                <TInput label="Layout style" value={bp.layout_style || ''} onChange={(v) => updLs((s, l, b) => { b.layout_style = v; })} list="kriukarta-layout-styles" />
                <datalist id="kriukarta-layout-styles"><option value="layered_zone_and_route_map" /><option value="layered_zone_and_cutaway_detail" /><option value="interior_cutaway_and_zones" /></datalist>
                <TCheck label="generate_svg_if_missing" checked={bp.generate_svg_if_missing !== false} onChange={(v) => updLs((s, l, b) => { b.generate_svg_if_missing = v; })} hint="Buat file SVG + raster PNG bila belum ada." />
            </div>
            <TArea label="Denah summary" value={denah.summary || ''} onChange={(v) => updLs((s, l, b, d) => { d.summary = v; })} className="mt-2" />
            <div className="mt-2 rounded-lg border border-slate-800 bg-slate-900/40 p-2">
                <div className="mb-1 flex items-center justify-between gap-2">
                    <span className="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Zones / Anchors ({Object.keys(zones).length})</span>
                    <button type="button" onClick={addZone} className={miniBtn}><Plus size={10} />Zona</button>
                </div>
                <div className="space-y-1.5">
                    {Object.entries(zones).map(([name, z]) => (
                        <div key={name} className="grid grid-cols-12 gap-1.5">
                            <input defaultValue={name} onBlur={(e) => renameZone(name, e.target.value)} title="Nama zona (Enter/blur untuk ganti)" className={control + ' col-span-4 py-1 text-[11px]'} />
                            <input type="number" min="0" max="100" value={z.x ?? 50} onChange={(e) => setZone(name, 'x', e.target.value)} title="x %" className={control + ' col-span-2 py-1 text-[11px]'} />
                            <input type="number" min="0" max="100" value={z.y ?? 70} onChange={(e) => setZone(name, 'y', e.target.value)} title="y %" className={control + ' col-span-2 py-1 text-[11px]'} />
                            <input value={z.type || ''} onChange={(e) => setZone(name, 'type', e.target.value)} title="type" placeholder="type" className={control + ' col-span-3 py-1 text-[11px]'} />
                            <button type="button" onClick={() => removeZone(name)} title="Hapus zona" className={miniDanger + ' col-span-1 justify-center'}><Trash2 size={10} /></button>
                        </div>
                    ))}
                    {Object.keys(zones).length === 0 && <p className="text-[10px] text-slate-500">Belum ada zona. Tambahkan anchor agar gerak/denah lebih terarah.</p>}
                </div>
                <p className="mt-1.5 text-[10px] text-slate-500">Paths blueprint: {paths.length} jalur {paths.map((p) => p.path_id).filter(Boolean).join(', ')}{paths.length === 0 ? ' (gerak dihitung otomatis dari anchor/posisi)' : ''}</p>
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                <TInput label="Fresh twist — camera angle" value={twist.camera_angle || ''} onChange={(v) => updLs((s, l) => { l.fresh_design_twist = { ...(l.fresh_design_twist || {}), camera_angle: v }; })} />
                <TInput label="Fresh twist — lighting mood" value={twist.lighting_mood || ''} onChange={(v) => updLs((s, l) => { l.fresh_design_twist = { ...(l.fresh_design_twist || {}), lighting_mood: v }; })} />
                <TInput label="Environment type" value={scene.environment?.time_of_day || 'daytime'} onChange={(v) => editScene((s) => { s.environment = { ...(s.environment || {}), time_of_day: v }; })} />
                <TArea label="Fresh twist — new visual idea" value={twist.new_visual_idea || ''} onChange={(v) => updLs((s, l) => { l.fresh_design_twist = { ...(l.fresh_design_twist || {}), new_visual_idea: v }; })} className="sm:col-span-3" rows={2} />
            </div>
        </FormSection>
    );
}

function SceneLayoutForm({ scene, editScene, catalog }) {
    const layout = scene.layout || {};
    const split = layout.split_screen || {};
    const cam = layout.camera || {};
    const setLayout = (mutator) => editScene((s) => { s.layout = s.layout || {}; s.layout.split_screen = s.layout.split_screen || { enabled: false, orientation: 'left_right', left_character: null, right_character: null, divider_style: 'clean_vertical_line' }; s.layout.camera = s.layout.camera || {}; mutator(s.layout, s.layout.split_screen, s.layout.camera); });
    const charIds = catalog.map((c) => c.id);
    return (
        <FormSection title="Layout · Split Screen · Kamera">
            <div className="grid gap-2 sm:grid-cols-4">
                <TSelect label="Layout type" value={layout.type || 'single_pov'} onChange={(v) => setLayout((l) => { l.type = v; })} options={['single_pov', 'two_shot', 'group_shot', 'split_screen']} />
                <TInput label="Camera shot" value={cam.shot || ''} onChange={(v) => setLayout((l, sp, c) => { c.shot = v; })} list="kriukarta-shots" />
                <datalist id="kriukarta-shots"><option value="wide_to_medium_tracking" /><option value="medium" /><option value="medium_close" /><option value="close_reaction" /><option value="medium_two_shot" /></datalist>
                <TInput label="Camera motion" value={cam.motion || ''} onChange={(v) => setLayout((l, sp, c) => { c.motion = v; })} className="sm:col-span-2" />
                <TSelect label="Parallax strength" value={String(cam.parallax_strength || 'medium')} onChange={(v) => setLayout((l, sp, c) => { c.parallax_strength = v; })} options={[['low', 'low'], ['medium', 'medium'], ['high', 'high']]} />
                <TCheck label="Parallax aktif" checked={cam.parallax !== false} onChange={(v) => setLayout((l, sp, c) => { c.parallax = v; })} />
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-4">
                <TCheck label="Split screen" checked={!!split.enabled} onChange={(v) => setLayout((l, sp) => { sp.enabled = v; if (v && l.type === 'single_pov') l.type = 'split_screen'; })} />
                <TSelect label="Orientasi split" value={split.orientation || 'left_right'} onChange={(v) => setLayout((l, sp) => { sp.orientation = v; })} options={[['left_right', 'Kiri | Kanan'], ['top_bottom', 'Atas | Bawah']]} />
                <TInput label="Split kiri" value={split.left_character || ''} onChange={(v) => setLayout((l, sp) => { sp.left_character = v || null; })} list="kriukarta-char-ids" />
                <TInput label="Split kanan" value={split.right_character || ''} onChange={(v) => setLayout((l, sp) => { sp.right_character = v || null; })} list="kriukarta-char-ids" />
                <datalist id="kriukarta-char-ids">{charIds.map((id) => <option key={id} value={id} />)}</datalist>
                <TInput label="Divider style" value={split.divider_style || 'clean_vertical_line'} onChange={(v) => setLayout((l, sp) => { sp.divider_style = v; })} />
                <div className="flex items-end pb-1 text-[10px] text-slate-500 sm:col-span-3">Split screen menampilkan garis pembatas + komposisi kiri/kanan (mis. telepon dua tempat). Parallax menggerakkan latar lebih lambat dari layer karakter.</div>
            </div>
        </FormSection>
    );
}

function SceneCastForm({ scene, editScene, catalog, catalogById, expressionOptions }) {
    const chars = asArray(scene.characters);
    const zones = Object.keys(scene.location_system?.svg_blueprint?.denah?.zones || {});
    const exprOptions = expressionOptions.map((e) => [e, `${e} — ${EXPRESSION_LABELS[e] || ''}`]);
    const updateChar = (ci, mutator) => editScene((s) => {
        if (!Array.isArray(s.characters)) s.characters = [];
        const c = s.characters[ci];
        if (!c) return;
        mutator(c, s);
    });
    const invalidate = (c) => { delete c.keyframes; delete c.motion_path; };
    const addChar = () => editScene((s) => {
        if (!Array.isArray(s.characters)) s.characters = [];
        const used = new Set(s.characters.map((c) => c.id));
        const row = catalog.find((c) => !used.has(c.id)) || catalog[0];
        s.characters.push(newCharacter(row));
    });
    const removeChar = (ci) => editScene((s) => {
        if (!Array.isArray(s.characters) || s.characters.length <= 1) return;
        s.characters.splice(ci, 1);
    });
    const changeId = (ci, newId) => updateChar(ci, (c) => {
        const row = catalogById[newId];
        c.id = newId;
        if (row) {
            c.name = row.name;
            c.role = row.role || c.role;
            c.voice_profile = { ...(row.voice || {}), locked: true };
        }
        c.locked_identity = true;
        c.locked_voice = true;
        invalidate(c);
    });
    return (
        <FormSection title="Characters · Ekspresi · Mimik · Gerak Berlapis" badge={`${chars.length} tokoh · identitas & suara terkunci`} tone="amber">
            <datalist id="kriukarta-zone-list">{zones.map((z) => <option key={z} value={z} />)}</datalist>
            <div className="space-y-2.5">
                {chars.map((c, ci) => {
                    const motion = c.motion || {};
                    const secondary = Array.isArray(motion.secondary) ? motion.secondary : asArray(c.secondary_motion);
                    const dlg = typeof c.dialogue === 'string' ? { enabled: true, line: c.dialogue, lip_sync: false } : (c.dialogue || { enabled: false, line: null, lip_sync: false });
                    const trans = c.expression_transition || { from: c.expression || 'focused_rushed', to: c.expression || 'focused_rushed', at_progress: 0.65 };
                    const cues = c.facial_cues && typeof c.facial_cues === 'object' ? c.facial_cues : {};
                    const cueKeys = Array.from(new Set([...Object.keys(cues), 'brows', 'eyes', 'mouth']));
                    const row = catalogById[c.id];
                    const voice = c.voice_profile || row?.voice || {};
                    return (
                        <div key={ci} className="rounded-xl border border-slate-800 bg-slate-900/50 p-2.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <select value={c.id || ''} onChange={(e) => changeId(ci, e.target.value)} className={control + ' w-44 py-1 text-xs font-semibold'}>
                                    {catalog.map((opt) => <option key={opt.id} value={opt.id}>{opt.name}</option>)}
                                    {!row && <option value={c.id}>{c.name || c.id}</option>}
                                </select>
                                <span className="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] text-emerald-200"><Lock size={9} />identitas terkunci</span>
                                <span className="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] text-emerald-200" title={voice.voice_name || voice.voice_id || ''}><Lock size={9} />suara: {voice.voice_id || `${c.id}_vo_fixed`}{voice.eleven_voice_id ? ` · ${voice.eleven_voice_id.slice(0, 6)}…` : ''}</span>
                                <span className="ml-auto text-[10px] text-slate-500">{c.role || row?.role || ''}</span>
                                <button type="button" onClick={() => removeChar(ci)} disabled={chars.length <= 1} title="Hapus karakter" className={miniDanger}><Trash2 size={10} /></button>
                            </div>
                            <div className="mt-2 grid gap-2 sm:grid-cols-4">
                                <TSelect label="Posture" value={c.posture || 'standing'} onChange={(v) => updateChar(ci, (ch) => { ch.posture = v; invalidate(ch); })} options={POSTURES} />
                                <TSelect label="Expression" value={c.expression || 'focused_rushed'} onChange={(v) => updateChar(ci, (ch) => { ch.expression = v; ch.expression_transition = { ...(ch.expression_transition || { from: v, to: v, at_progress: 0.65 }), from: ch.expression_transition?.from || v }; })} options={exprOptions} />
                                <TCheck label="Dialog aktif" checked={!!dlg.enabled} onChange={(v) => updateChar(ci, (ch) => { ch.dialogue = { ...dlg, enabled: v, lip_sync: v ? dlg.lip_sync !== false : false }; })} />
                                <TCheck label="Lip sync" checked={!!dlg.lip_sync} onChange={(v) => updateChar(ci, (ch) => { ch.dialogue = { ...dlg, lip_sync: v }; })} />
                                <TInput label="Anchor start (zona)" value={c.anchor_start || ''} onChange={(v) => updateChar(ci, (ch) => { ch.anchor_start = v || null; invalidate(ch); })} list="kriukarta-zone-list" />
                                <TInput label="Anchor end (zona)" value={c.anchor_end || ''} onChange={(v) => updateChar(ci, (ch) => { ch.anchor_end = v || null; invalidate(ch); })} list="kriukarta-zone-list" />
                                <TInput label="Position x %" type="number" min="0" max="100" value={c.position?.x ?? 50} onChange={(v) => updateChar(ci, (ch) => { ch.position = { ...(ch.position || {}), x: clampNum(v, 0, 100, 50) }; invalidate(ch); })} />
                                <TInput label="Position y %" type="number" min="0" max="100" value={c.position?.y ?? 85} onChange={(v) => updateChar(ci, (ch) => { ch.position = { ...(ch.position || {}), y: clampNum(v, 0, 100, 85) }; invalidate(ch); })} />
                                <TSelect label="Transisi ekspresi — from" value={trans.from || c.expression || 'focused_rushed'} onChange={(v) => updateChar(ci, (ch) => { ch.expression_transition = { ...trans, from: v }; })} options={exprOptions} />
                                <TSelect label="Transisi ekspresi — to" value={trans.to || c.expression || 'focused_rushed'} onChange={(v) => updateChar(ci, (ch) => { ch.expression_transition = { ...trans, to: v }; })} options={exprOptions} />
                                <TInput label="Transisi pada progress (0–1)" type="number" step="0.05" min="0.05" max="0.95" value={trans.at_progress ?? 0.65} onChange={(v) => updateChar(ci, (ch) => { ch.expression_transition = { ...trans, at_progress: clampNum(v, 0.05, 0.95, 0.65) }; })} />
                                <TInput label="Prop action" value={motion.prop_action || ''} onChange={(v) => updateChar(ci, (ch) => { ch.motion = { ...(ch.motion || {}), prop_action: v || null }; })} placeholder="hold_buzzing_smartphone / eat_bakwan" />
                                <TInput label="Motion primary" value={motion.primary || ''} onChange={(v) => updateChar(ci, (ch) => { ch.motion = { ...(ch.motion || {}), primary: v }; invalidate(ch); })} className="sm:col-span-2" />
                                <TInput label="Motion secondary (pisah koma)" value={secondary.join(', ')} onChange={(v) => updateChar(ci, (ch) => { const list = String(v).split(/[,\s]+/).map((t) => t.trim()).filter(Boolean); ch.motion = { ...(ch.motion || {}), secondary: list }; ch.secondary_motion = list; })} className="sm:col-span-2" />
                            </div>
                            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                                {cueKeys.map((key) => (
                                    <TInput key={key} label={`Facial cue — ${key}`} value={cues[key] || ''} onChange={(v) => updateChar(ci, (ch) => { ch.facial_cues = { ...(ch.facial_cues || {}), [key]: v }; })} />
                                ))}
                                <TArea label="Dialog line" value={dlg.line || ''} onChange={(v) => updateChar(ci, (ch) => { ch.dialogue = { ...dlg, line: v || null, enabled: !!v && dlg.enabled !== false }; })} className="sm:col-span-3" rows={2} placeholder="Teks dialog/VO karakter (kosongkan bila tidak bicara)" />
                            </div>
                            {Array.isArray(c.motion_path) && c.motion_path.length > 0 && (
                                <p className="mt-1.5 text-[10px] text-slate-500">
                                    Waypoints tersimpan: {c.motion_path.map((w) => `${w.t}:x${w.x}/y${w.y}/s${w.scale ?? 1}`).join(' → ')}
                                    {(c.keyframes?.start || c.keyframes?.end) ? ` · keyframes x${c.keyframes?.start?.x ?? '?'}→${c.keyframes?.end?.x ?? '?'}` : ''}
                                </p>
                            )}
                        </div>
                    );
                })}
                {chars.length === 0 && <p className="text-[11px] text-slate-500">Scene belum punya karakter. Pembuka wajib ada karakter.</p>}
            </div>
            <button type="button" onClick={addChar} className={miniBtn + ' mt-2'}><Plus size={11} />Tambah Karakter</button>
        </FormSection>
    );
}

function SceneAudioForm({ scene, editScene }) {
    const audio = scene.audio || {};
    const back = typeof audio.backsound === 'string' ? { mode: 'generate_new', prompt_hint: audio.backsound, ducking_enabled: true } : (audio.backsound || { mode: 'generate_new', prompt_hint: '', ducking_enabled: true });
    const amb = typeof audio.ambience === 'string' ? { mode: 'generate_new', prompt_hint: audio.ambience } : (audio.ambience || { mode: 'generate_new', prompt_hint: '' });
    const sfx = asArray(audio.sfx).map((row) => (typeof row === 'string' ? { id: row, description: row, sync_to: '', timing: '' } : row));
    const updAudio = (mutator) => editScene((s) => { s.audio = s.audio || {}; if (!Array.isArray(s.audio.sfx)) s.audio.sfx = []; mutator(s.audio); });
    const setBack = (key, val) => updAudio((a) => { a.backsound = { ...(typeof a.backsound === 'object' && a.backsound ? a.backsound : back), [key]: val }; });
    const setAmb = (key, val) => updAudio((a) => { a.ambience = { ...(typeof a.ambience === 'object' && a.ambience ? a.ambience : amb), [key]: val }; });
    const setSfx = (i, key, val) => updAudio((a) => { const rows = a.sfx.map((r, k) => (k === i ? { ...(typeof r === 'object' ? r : { id: String(r), description: String(r), sync_to: '', timing: '' }), [key]: val } : r)); a.sfx = rows; });
    const addSfx = () => updAudio((a) => { a.sfx = [...a.sfx, { id: `sfx_${a.sfx.length + 1}`, description: '', sync_to: '' }]; });
    const removeSfx = (i) => updAudio((a) => { a.sfx = a.sfx.filter((_, k) => k !== i); });
    const vo = typeof audio.voiceover === 'string' ? audio.voiceover : '';
    return (
        <FormSection title="Audio Dinamis · Backsound · Ambience · SFX · Voiceover" badge="cache by hash · ducking saat dialog" tone="sky">
            <div className="grid gap-2 sm:grid-cols-2">
                <TCheck label="allow_new_backsound" checked={audio.allow_new_backsound !== false} onChange={(v) => updAudio((a) => { a.allow_new_backsound = v; })} />
                <TCheck label="allow_new_sfx" checked={audio.allow_new_sfx !== false} onChange={(v) => updAudio((a) => { a.allow_new_sfx = v; })} />
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                <TSelect label="Backsound mode" value={back.mode || 'generate_new'} onChange={(v) => setBack('mode', v)} options={[['generate_new', 'generate_new (pilih/generate + cache)'], ['reuse', 'reuse (pakai cache)'], ['off', 'off (tanpa musik)']]} />
                <TCheck label="Ducking saat dialog" checked={back.ducking_enabled !== false} onChange={(v) => setBack('ducking_enabled', v)} />
                <TSelect label="Ambience mode" value={amb.mode || 'generate_new'} onChange={(v) => setAmb('mode', v)} options={[['generate_new', 'generate_new'], ['reuse', 'reuse'], ['off', 'off']]} />
                <TArea label="Backsound prompt hint" value={back.prompt_hint || ''} onChange={(v) => setBack('prompt_hint', v)} className="sm:col-span-3" placeholder="Musik pembuka pagi ceria, ringan, mudah di-ducking…" />
                <TArea label="Ambience prompt hint" value={amb.prompt_hint || ''} onChange={(v) => setAmb('prompt_hint', v)} className="sm:col-span-3" placeholder="Suasana pagi gang / dalam warung / halaman…" />
                {(back.cache_key || amb.cache_key) && (
                    <p className="text-[10px] text-slate-500 sm:col-span-3">
                        {back.cache_key && <>🎵 backsound: {back.cache_key} · mode musik <b className="text-slate-400">{back.resolved_music_mode || '-'}</b> </>}
                        {amb.cache_key && <> · 🌿 ambience: {amb.cache_key} · <b className="text-slate-400">{amb.resolved_profile || '-'}</b></>}
                    </p>
                )}
            </div>
            <div className="mt-2 rounded-lg border border-slate-800 bg-slate-900/40 p-2">
                <div className="mb-1 flex items-center justify-between gap-2">
                    <span className="text-[10px] font-semibold uppercase tracking-wide text-slate-500">SFX ({sfx.length})</span>
                    <button type="button" onClick={addSfx} className={miniBtn}><Plus size={10} />SFX</button>
                </div>
                <div className="space-y-1.5">
                    {sfx.map((row, i) => (
                        <div key={i} className="grid grid-cols-12 gap-1.5">
                            <input value={row.id || ''} onChange={(e) => setSfx(i, 'id', e.target.value)} placeholder="id, mis. brisk_steps" className={control + ' col-span-3 py-1 text-[11px]'} />
                            <input value={row.description || ''} onChange={(e) => setSfx(i, 'description', e.target.value)} placeholder="deskripsi" className={control + ' col-span-4 py-1 text-[11px]'} />
                            <input value={row.sync_to || ''} onChange={(e) => setSfx(i, 'sync_to', e.target.value)} placeholder="sync_to" className={control + ' col-span-3 py-1 text-[11px]'} />
                            <input value={row.timing || ''} onChange={(e) => setSfx(i, 'timing', e.target.value)} placeholder="timing" className={control + ' col-span-1 py-1 text-[10px]'} />
                            <button type="button" onClick={() => removeSfx(i)} className={miniDanger + ' col-span-1 justify-center'}><Trash2 size={10} /></button>
                            {row.resolved_sound && <span className="col-span-12 text-[9px] text-sky-300/80">resolved_sound: {row.resolved_sound}</span>}
                        </div>
                    ))}
                    {sfx.length === 0 && <p className="text-[10px] text-slate-500">Belum ada SFX. Tambahkan langkah, angin, dering/getar HP, kunyahan, koin, lonceng, dll.</p>}
                </div>
            </div>
            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                <TArea label="Voiceover (opsional; null bila tanpa VO)" value={vo} onChange={(v) => updAudio((a) => { a.voiceover = v.trim() === '' ? null : v; })} rows={2} />
                <div className="flex items-end text-[10px] leading-4 text-slate-500">Dialog karakter diambil dari blok Characters (dialog line). Karakter dengan <code>locked_voice: true</code> selalu memakai profil suara tetap dari Master Bible.</div>
            </div>
        </FormSection>
    );
}

function ScenePromptsForm({ scene, editScene }) {
    const p = scene.prompts || {};
    const set = (key, val) => editScene((s) => {
        s.prompts = { ...(s.prompts || {}), [key]: val };
        if (key === 'visual_render_prompt') s.prompts.visual_prompt = val;
    });
    return (
        <FormSection title="Prompts · SVG Blueprint · Visual · Audio" badge="otomatis terisi, tetap bisa diedit">
            <div className="grid gap-2">
                <TArea label="SVG generation prompt" value={p.svg_generation_prompt || ''} onChange={(v) => set('svg_generation_prompt', v)} rows={2} />
                <TArea label="Visual render prompt" value={p.visual_render_prompt || p.visual_prompt || ''} onChange={(v) => set('visual_render_prompt', v)} rows={4} />
                <TArea label="Audio generation prompt" value={p.audio_generation_prompt || ''} onChange={(v) => set('audio_generation_prompt', v)} rows={2} />
                <TArea label="Audio motion note" value={p.audio_motion_note || ''} onChange={(v) => set('audio_motion_note', v)} rows={2} />
            </div>
        </FormSection>
    );
}
