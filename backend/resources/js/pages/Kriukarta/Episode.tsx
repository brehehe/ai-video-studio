import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle, ArrowLeft, Ban, CheckCircle2, Clock3, Coins, Download, FileAudio, FileJson, FileText,
    Film, Image as ImageIcon, Layers, Loader2, Play, RefreshCw, RotateCcw, Sparkles, Volume2, Wand2, XCircle,
} from 'lucide-react';
import { motion } from 'framer-motion';
import { useEffect, useMemo, useState } from 'react';
import AppShell from '../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, Label, Progress, Spinner, Textarea } from '../../components/ui';
import { apiFetch, formatBytes, formatJakarta, statusColor, timeAgo, uuid } from '../../lib/utils';

const FLOW_STEPS = [
    { key: 'queued', label: 'Antrean' },
    { key: 'validating', label: 'Validasi Naskah' },
    { key: 'planning', label: 'Sutradara Qwen' },
    { key: 'casting', label: 'Casting Suara' },
    { key: 'budgeting', label: 'Biaya & Reservasi' },
    { key: 'synthesizing', label: 'Sintesis Suara' },
    { key: 'timing', label: 'Waktu & Takarir' },
    { key: 'animating', label: 'Animasi 2D' },
    { key: 'mixing', label: 'Campur Audio' },
    { key: 'encoding', label: 'Encoding MP4' },
    { key: 'verifying', label: 'QC' },
    { key: 'ready', label: 'Siap' },
] as const;

const ARTIFACT_LABELS: Record<string, string> = {
    video: 'MP4 bertakarir',
    video_clean: 'MP4 bersih',
    poster: 'Sampul JPG',
    srt: 'Takarir SRT',
    ass: 'Takarir ASS',
    narration: 'Narasi WAV',
    mix: 'Campuran WAV',
    timeline: 'Timeline JSON',
    storyboard: 'Storyboard JPG',
    qc: 'Laporan QC JSON',
    report: 'Laporan teknis MD',
    shot: 'Still shot',
};

function stepIndex(status: string): number {
    const idx = FLOW_STEPS.findIndex((s) => s.key === status);
    if (idx >= 0) return idx;
    if (status === 'failed') return -1;
    if (status.startsWith('waiting')) return FLOW_STEPS.length - 1;
    return 0;
}

function ArtifactButton({ art }: { art: any }) {
    const label = ARTIFACT_LABELS[art.kind] ?? art.kind;
    if (art.kind === 'shot') return null;
    return (
        <a
            href={art.url}
            target="_blank"
            rel="noreferrer"
            className="flex items-center justify-between gap-2 rounded-xl border border-[#034E53]/15 bg-white px-3 py-2.5 text-left text-xs font-semibold text-[#211C2C] transition hover:border-[#034E53]/40 hover:bg-[#034E53]/5"
        >
            <span className="flex items-center gap-2">
                {art.kind === 'video' || art.kind === 'video_clean' ? <Film className="h-4 w-4 text-[#034E53]" /> : art.kind === 'srt' || art.kind === 'ass' || art.kind === 'report' || art.kind === 'timeline' || art.kind === 'qc' ? <FileJson className="h-4 w-4 text-[#034E53]" /> : art.kind === 'narration' || art.kind === 'mix' ? <FileAudio className="h-4 w-4 text-[#034E53]" /> : <ImageIcon className="h-4 w-4 text-[#034E53]" />}
                {label}
            </span>
            <span className="flex items-center gap-1.5 text-[10px] font-normal text-[#211C2C]/50"><span>{formatBytes(art.bytes)}</span><Download className="h-3.5 w-3.5" /></span>
        </a>
    );
}

export default function EpisodePage({ initial, revisions = [], projectId }: any) {
    const [data, setData] = useState<any>(initial);
    const [tab, setTab] = useState<'ringkasan' | 'suara' | 'biaya' | 'timeline'>('ringkasan');
    const [actionBusy, setActionBusy] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const [reviseOpen, setReviseOpen] = useState(false);
    const [revJudul, setRevJudul] = useState(initial?.project?.title ?? initial?.revision?.title ?? '');
    const [revNarasi, setRevNarasi] = useState(initial?.revision?.narrative ?? '');
    const [revBusy, setRevBusy] = useState(false);
    const [revError, setRevError] = useState<string | null>(null);
    const [revIdem] = useState(() => uuid());

    const rev = data.revision;
    const status: string = rev.status;
    const isPolling = !['ready', 'cancelled', 'failed'].includes(status) && !status.startsWith('waiting');
    const currentIdx = stepIndex(status);

    useEffect(() => {
        setData(initial);
        setRevJudul(initial?.project?.title ?? initial?.revision?.title ?? '');
        setRevNarasi(initial?.revision?.narrative ?? '');
        setActionError(null);
    }, [initial?.revision?.id]);

    useEffect(() => {
        if (!isPolling) return;
        let stopped = false;
        const tick = async () => {
            if (document.hidden || stopped) return;
            try {
                const fresh = await apiFetch(`/studio/kriukarta/revisions/${rev.id}/progress`);
                if (!stopped) setData(fresh);
            } catch {
                /* keep last state; next poll retries */
            }
        };
        const timer = window.setInterval(tick, 2500);
        return () => {
            stopped = true;
            window.clearInterval(timer);
        };
    }, [rev.id, isPolling]);

    const artifacts = data.artifacts ?? [];
    const mainArtifacts = artifacts.filter((a: any) => a.kind !== 'shot');
    const shotArtifacts = artifacts.filter((a: any) => a.kind === 'shot');
    const segments = data.segments ?? [];
    const shots = data.shots ?? [];
    const events = data.events ?? [];
    const cost = rev.cost ?? {};

    const runAction = async (name: string, url: string) => {
        setActionBusy(name);
        setActionError(null);
        try {
            const fresh = await apiFetch(url, { method: 'POST', body: JSON.stringify({}) });
            setData(fresh);
            if (name === 'resume' && ['ready', 'cancelled', 'failed'].includes(fresh?.revision?.status) === false) {
                // polling effect restarts automatically when status leaves waiting/failed
            }
        } catch (e: any) {
            setActionError(e?.data?.message || e?.message || 'Tindakan gagal.');
        } finally {
            setActionBusy(null);
        }
    };

    const submitRevise = async () => {
        setRevBusy(true);
        setRevError(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/revisions/${rev.id}/revise`, {
                method: 'POST',
                headers: { 'Idempotency-Key': uuid() },
                body: JSON.stringify({ judul: revJudul.trim(), narasi: revNarasi.trim() }),
            });
            router.visit(res.episode_url || `/studio/kriukarta/episodes/${projectId}?revision=${res.revision_id}`);
        } catch (e: any) {
            setRevError(e?.data?.message || Object.values(e?.data?.errors ?? {}).flat().join(' ') || e?.message || 'Gagal membuat revisi.');
        } finally {
            setRevBusy(false);
        }
    };

    return (
        <AppShell active="/studio/kriukarta">
            <Head title={rev.title} />
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <Link href="/studio/kriukarta" className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#034E53] hover:underline">
                    <ArrowLeft className="h-3.5 w-3.5" /> Kembali ke Studio
                </Link>
                <div className="flex flex-wrap items-center gap-1.5">
                    {revisions.map((r: any) => (
                        <Link
                            key={r.id}
                            href={`/studio/kriukarta/episodes/${projectId}?revision=${r.id}`}
                            className={`rounded-full border px-2.5 py-1 text-[11px] font-semibold ${r.id === rev.id ? 'border-[#034E53] bg-[#034E53] text-[#FFF9EB]' : 'border-[#034E53]/20 bg-white/70 text-[#211C2C]/70 hover:border-[#034E53]/50'}`}
                            title={`${r.title} • ${r.status_label}`}
                        >
                            Rev {r.revision_no} • {r.status_label}
                        </Link>
                    ))}
                </div>
            </div>

            <motion.div initial={{ opacity: 0, y: 6 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.2 }}>
                <Card className="mb-5 overflow-hidden">
                    <div className="flex flex-col gap-4 p-5 lg:flex-row lg:items-start lg:justify-between">
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge className={statusColor(status)}>{rev.status_label}</Badge>
                                <span className="text-[11px] text-[#211C2C]/55">Revisi {rev.revision_no} • dibuat {timeAgo(rev.created_at)}</span>
                                {rev.voice_mode && <Badge className="border-[#034E53]/20 bg-[#034E53]/5 text-[#034E53]">{rev.voice_mode === 'local' ? 'Suara lokal (uji)' : 'ElevenLabs'}</Badge>}
                                {rev.planner && <Badge className="border-[#034E53]/20 bg-[#034E53]/5 text-[#034E53]">{rev.planner}</Badge>}
                            </div>
                            <h1 className="mt-2 text-2xl font-black tracking-tight text-[#034E53]">{rev.title}</h1>
                            <p className="mt-2 line-clamp-3 max-w-3xl text-sm leading-relaxed text-[#211C2C]/70">{rev.narrative}</p>
                            <div className="mt-4">
                                <div className="mb-1.5 flex items-center justify-between text-xs font-semibold text-[#211C2C]/65">
                                    <span>{rev.stage_message || rev.status_label}</span>
                                    <span>{rev.progress}%</span>
                                </div>
                                <Progress value={rev.progress} />
                            </div>
                            {rev.can_cancel && (
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <Button size="sm" variant="outline" onClick={() => runAction('cancel', `/studio/kriukarta/revisions/${rev.id}/cancel`)} disabled={actionBusy !== null}>
                                        {actionBusy === 'cancel' ? <Spinner /> : <Ban className="h-3.5 w-3.5" />} Batalkan
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => setReviseOpen((v) => !v)} disabled={revBusy}>
                                        <Wand2 className="h-3.5 w-3.5" /> Buat versi baru
                                    </Button>
                                </div>
                            )}
                        </div>

                        <div className="w-full shrink-0 lg:w-[300px]">
                            {data.video_url ? (
                                <video src={data.video_url} poster={data.poster_url ?? undefined} controls playsInline className="aspect-[9/16] w-full rounded-2xl bg-black shadow-md" />
                            ) : (
                                <div className="flex aspect-[9/16] w-full flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-[#034E53]/30 bg-[#034E53]/5 p-4 text-center">
                                    {status === 'failed' || status === 'cancelled' ? (
                                        <XCircle className="h-10 w-10 text-red-500/70" />
                                    ) : status.startsWith('waiting') ? (
                                        <AlertTriangle className="h-10 w-10 text-amber-500/80" />
                                    ) : (
                                        <Loader2 className="h-10 w-10 animate-spin text-[#034E53]/60" />
                                    )}
                                    <div className="text-sm font-bold text-[#034E53]">{rev.status_label}</div>
                                    <div className="max-w-[240px] text-xs leading-relaxed text-[#211C2C]/60">{rev.stage_message || 'Video 9:16 akan muncul di sini setelah selesai.'}</div>
                                </div>
                            )}
                            {data.poster_url && !data.video_url && <img src={data.poster_url} alt="Sampul" className="mt-2 w-full rounded-xl" />}
                        </div>
                    </div>
                </Card>

                {actionError && <Alert tone="error" className="mb-4">{actionError}</Alert>}

                {(status.startsWith('waiting') || status === 'failed' || status === 'cancelled') && (
                    <Alert tone={status === 'failed' ? 'error' : status === 'cancelled' ? 'info' : 'warning'} className="mb-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div className="flex gap-2">
                                {status === 'failed' ? <XCircle className="mt-0.5 h-5 w-5 shrink-0" /> : <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />}
                                <div>
                                    <div className="font-bold">{status === 'failed' ? 'Pekerjaan tertahan' : status === 'cancelled' ? 'Revisi dibatalkan' : 'Menunggu tindakan admin'}</div>
                                    <div className="mt-0.5 text-xs leading-relaxed">{rev.stage_message || rev.status_label}{rev.error_code ? ` • kode: ${rev.error_code}` : ''}</div>
                                    {rev.error_message && <div className="mt-1 text-[11px] opacity-75">{rev.error_message}</div>}
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {rev.waiting_action && (
                                    <Link href={rev.waiting_action.href} className="inline-flex h-9 items-center rounded-xl border border-current/30 bg-white/70 px-3 text-xs font-bold hover:bg-white">
                                        {rev.waiting_action.label}
                                    </Link>
                                )}
                                {rev.can_resume && (
                                    <Button size="sm" variant="primary" onClick={() => runAction('resume', `/studio/kriukarta/revisions/${rev.id}/resume`)} disabled={actionBusy !== null}>
                                        {actionBusy === 'resume' ? <Spinner /> : <RotateCcw className="h-3.5 w-3.5" />} Lanjutkan
                                    </Button>
                                )}
                            </div>
                        </div>
                    </Alert>
                )}

                {Array.isArray(rev.missing_assets) && rev.missing_assets.length > 0 && (
                    <Alert tone="warning" className="mb-4">
                        <strong>Aset belum tersedia:</strong> {rev.missing_assets.join(', ')}. Sistem tidak mengganti dengan properti acak; adegan tetap memakai narasi/aset relevan yang tersedia.
                    </Alert>
                )}

                {reviseOpen && (
                    <Card className="mb-5">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2"><Wand2 className="h-4 w-4" /> Buat Versi Baru (Revisi Immutable)</CardTitle>
                            <CardDescription>Revisi lama tetap utuh. Perubahan teks hanya memakai ulang cache suara segmen yang identik; shot &amp; render dibuat ulang.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {revError && <Alert tone="error">{revError}</Alert>}
                            <div>
                                <Label htmlFor="rev-judul">Judul</Label>
                                <Input id="rev-judul" value={revJudul} onChange={(e) => setRevJudul(e.target.value)} maxLength={100} />
                            </div>
                            <div>
                                <Label htmlFor="rev-narasi">Narasi Cerita</Label>
                                <Textarea id="rev-narasi" rows={7} value={revNarasi} onChange={(e) => setRevNarasi(e.target.value)} />
                            </div>
                            <div className="flex justify-end gap-2">
                                <Button variant="ghost" onClick={() => setReviseOpen(false)}>Tutup</Button>
                                <Button variant="yellow" onClick={submitRevise} disabled={revBusy || !revJudul.trim() || !revNarasi.trim()}>
                                    {revBusy ? <><Spinner /> Mengirim revisi…</> : <><Sparkles className="h-4 w-4" /> Kirim Revisi</>}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card className="mb-5">
                    <CardContent className="overflow-x-auto py-4">
                        <div className="flex min-w-max items-center gap-1.5">
                            {FLOW_STEPS.map((step, i) => {
                                const done = currentIdx >= 0 && i < currentIdx && status !== 'failed';
                                const active = currentIdx === i || (status === 'ready' && step.key === 'ready');
                                return (
                                    <div key={step.key} className="flex items-center gap-1.5">
                                        <div className={`flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold ${done ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : active ? 'border-[#034E53] bg-[#034E53] text-[#FFF9EB]' : 'border-[#034E53]/15 bg-white/60 text-[#211C2C]/45'}`}>
                                            {done ? <CheckCircle2 className="h-3 w-3" /> : active && status !== 'ready' ? <Loader2 className="h-3 w-3 animate-spin" /> : null}
                                            {step.label}
                                        </div>
                                        {i < FLOW_STEPS.length - 1 && <span className="h-px w-3 bg-[#034E53]/15" />}
                                    </div>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>

                <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card><CardContent className="py-3"><div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wide text-[#211C2C]/50"><Clock3 className="h-3.5 w-3.5" /> Durasi</div><div className="mt-1 text-xl font-black text-[#034E53]">{rev.timeline?.duration_sec ? `${rev.timeline.duration_sec} dtk` : '—'}</div><div className="text-[11px] text-[#211C2C]/50">{rev.timeline?.frames ? `${rev.timeline.frames} frame @ 24 fps` : 'Menunggu timeline'}</div></CardContent></Card>
                    <Card><CardContent className="py-3"><div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wide text-[#211C2C]/50"><Layers className="h-3.5 w-3.5" /> Segmen &amp; Shot</div><div className="mt-1 text-xl font-black text-[#034E53]">{segments.length} / {shots.length}</div><div className="text-[11px] text-[#211C2C]/50">{rev.stats?.words ?? 0} kata</div></CardContent></Card>
                    <Card><CardContent className="py-3"><div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wide text-[#211C2C]/50"><Coins className="h-3.5 w-3.5" /> Kredit</div><div className="mt-1 text-xl font-black text-[#034E53]">{Number(cost.actual ?? 0).toLocaleString('id-ID')} / ±{Number(cost.estimated ?? 0).toLocaleString('id-ID')}</div><div className="text-[11px] text-[#211C2C]/50">aktual / estimasi • cache hit {cost.cache_hits ?? 0}</div></CardContent></Card>
                    <Card><CardContent className="py-3"><div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wide text-[#211C2C]/50"><RefreshCw className="h-3.5 w-3.5" /> Terakhir diperbarui</div><div className="mt-1 text-sm font-black text-[#034E53]">{timeAgo(data.polled_at)}</div><div className="text-[11px] text-[#211C2C]/50">{formatJakarta(data.polled_at)}</div></CardContent></Card>
                </div>

                {mainArtifacts.length > 0 && (
                    <Card className="mb-5">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2"><Download className="h-4 w-4" /> Hasil &amp; Unduhan</CardTitle>
                            <CardDescription>Semua berkas dilayani lewat route terautentikasi (Range didukung untuk video).</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {mainArtifacts.map((a: any) => <ArtifactButton key={a.id} art={a} />)}
                        </CardContent>
                    </Card>
                )}

                <div className="mb-3 flex flex-wrap gap-1.5">
                    {[
                        ['ringkasan', 'Ringkasan & Shot'],
                        ['suara', `Suara (${segments.length})`],
                        ['biaya', 'Biaya & Reservasi'],
                        ['timeline', 'Timeline & Event'],
                    ].map(([k, label]) => (
                        <button key={k} onClick={() => setTab(k as any)} className={`rounded-xl px-3.5 py-2 text-xs font-bold transition ${tab === k ? 'bg-[#034E53] text-[#FFF9EB]' : 'bg-white/70 text-[#211C2C]/70 hover:bg-[#034E53]/10'}`}>{label}</button>
                    ))}
                </div>

                {tab === 'ringkasan' && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader><CardTitle>Papan Cerita &amp; Aset Terpakai</CardTitle><CardDescription>Setiap shot menampilkan pemeran, latar, benda, efek, kamera, dan frame.</CardDescription></CardHeader>
                            <CardContent>
                                {shots.length === 0 ? <div className="py-6 text-center text-sm text-[#211C2C]/50">Shot akan muncul setelah Qwen lokal selesai merencanakan.</div> : (
                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                        {shots.map((s: any) => (
                                            <div key={s.id} className="overflow-hidden rounded-2xl border border-[#034E53]/12 bg-white">
                                                <div className="relative aspect-[9/16] max-h-56 w-full overflow-hidden bg-[#034E53]/10">
                                                    {s.assets?.background ? <img src={s.assets.background} alt={s.lokasi} className="h-full w-full object-cover" loading="lazy" /> : <div className="flex h-full items-center justify-center text-[#034E53]/40"><ImageIcon className="h-8 w-8" /></div>}
                                                    <span className="absolute left-2 top-2 rounded-full bg-[#211C2C]/80 px-2 py-0.5 text-[10px] font-bold text-white">Shot {s.seq + 1}</span>
                                                    {s.assets?.prop && <img src={s.assets.prop} alt={s.benda} className="absolute right-2 top-2 h-14 w-14 rounded-lg bg-white/85 object-contain p-1 shadow" />}
                                                    {s.assets?.fx && <img src={s.assets.fx} alt={s.efek} className="absolute bottom-2 right-2 h-12 w-12 object-contain" />}
                                                </div>
                                                <div className="space-y-1.5 p-3 text-xs">
                                                    <div className="font-semibold leading-snug text-[#211C2C]">{s.teks || '—'}</div>
                                                    <div className="flex flex-wrap gap-1">
                                                        {(s.pemeran ?? []).map((a: any) => <Badge key={a.id} className="border-[#034E53]/20 bg-[#034E53]/8 text-[#034E53]">{a.name}{s.suara === a.id ? ' 🗣' : ''}</Badge>)}
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-x-2 gap-y-0.5 text-[11px] text-[#211C2C]/60">
                                                        <span>Lokasi: <strong>{s.lokasi}</strong></span>
                                                        <span>Cahaya: <strong>{s.cahaya}</strong></span>
                                                        <span>Gerak: <strong>{s.gerak}</strong></span>
                                                        <span>Emosi: <strong>{s.emosi}</strong></span>
                                                        <span>Kamera: <strong>{s.kamera}</strong></span>
                                                        <span>Frame: <strong>{s.frame_start ?? '—'}–{s.frame_end ?? '—'}</strong></span>
                                                    </div>
                                                    {s.benda && <div className="text-[11px] text-[#211C2C]/60">Benda: <strong>{s.benda}</strong>{s.assets?.prop_is_extension ? ' (ekstensi prosedural)' : ''}</div>}
                                                    {s.efek && <div className="text-[11px] text-[#211C2C]/60">Efek: <strong>{s.efek}</strong></div>}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                        {shotArtifacts.length > 0 && (
                            <Card>
                                <CardHeader><CardTitle>Still Shot &amp; Storyboard</CardTitle></CardHeader>
                                <CardContent className="flex flex-wrap gap-2">
                                    {artifacts.filter((a: any) => a.kind === 'storyboard').map((a: any) => (
                                        <a key={a.id} href={a.url} target="_blank" rel="noreferrer" className="block overflow-hidden rounded-xl border border-[#034E53]/15">
                                            <img src={a.url} alt="Storyboard" className="max-h-72 object-contain" />
                                        </a>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                )}

                {tab === 'suara' && (
                    <Card>
                        <CardHeader><CardTitle>Potongan Suara &amp; Artikulasi</CardTitle><CardDescription>Urutan segmen sesuai naskah. Suara hanya disintesis untuk teks yang belum ada di cache.</CardDescription></CardHeader>
                        <CardContent className="space-y-2.5">
                            {segments.length === 0 && <div className="py-6 text-center text-sm text-[#211C2C]/50">Segmen belum dibuat.</div>}
                            {segments.map((s: any) => (
                                <div key={s.id} className="rounded-xl border border-[#034E53]/10 bg-white p-3">
                                    <div className="flex flex-wrap items-center gap-2 text-[11px]">
                                        <span className="rounded-full bg-[#034E53] px-2 py-0.5 font-bold text-[#FFF9EB]">#{s.seq + 1}</span>
                                        <Badge className={s.type === 'dialogue' ? 'border-amber-300 bg-amber-50 text-amber-950' : 'border-[#034E53]/20 bg-[#034E53]/5 text-[#034E53]'}>{s.type === 'dialogue' ? 'Dialog' : 'Narasi'}</Badge>
                                        <span className="font-semibold text-[#211C2C]/75">{s.speaker_name}{s.speaker_role ? ` • ${s.speaker_role}` : ''}</span>
                                        {s.voice_name && <span className="text-[#211C2C]/50">suara: {s.voice_name}</span>}
                                        {s.cache_hit && <Badge className="border-emerald-300 bg-emerald-50 text-emerald-900">cache hit</Badge>}
                                        {s.duration_sec !== null && <span className="text-[#211C2C]/50">{s.duration_sec} dtk</span>}
                                        {s.cost_actual !== null && <span className="ml-auto text-[#211C2C]/50">{Number(s.cost_actual).toFixed(0)} kredit</span>}
                                    </div>
                                    <div className="mt-1.5 text-sm leading-relaxed text-[#211C2C]">{s.display_text}</div>
                                    {s.spoken_text && s.spoken_text !== s.display_text && <div className="mt-0.5 text-[11px] italic text-[#211C2C]/50">Tutur: {s.spoken_text}</div>}
                                    {s.audio_url && (
                                        <div className="mt-2 flex items-center gap-2">
                                            <Volume2 className="h-3.5 w-3.5 text-[#034E53]" />
                                            <audio controls preload="none" src={s.audio_url} className="h-8 w-full max-w-md" />
                                        </div>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {tab === 'biaya' && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader><CardTitle className="flex items-center gap-2"><Coins className="h-4 w-4" /> Ringkasan Biaya Revisi</CardTitle></CardHeader>
                            <CardContent className="grid gap-3 sm:grid-cols-4">
                                <div className="rounded-xl bg-[#034E53]/5 p-3"><div className="text-[11px] text-[#211C2C]/55">Estimasi total</div><div className="text-xl font-black text-[#034E53]">{Number(cost.estimated ?? 0).toFixed(2)}</div></div>
                                <div className="rounded-xl bg-[#034E53]/5 p-3"><div className="text-[11px] text-[#211C2C]/55">Tercatat aktual</div><div className="text-xl font-black text-[#034E53]">{Number(cost.actual ?? 0).toFixed(2)}</div></div>
                                <div className="rounded-xl bg-[#034E53]/5 p-3"><div className="text-[11px] text-[#211C2C]/55">Segmen ditagih</div><div className="text-xl font-black text-[#034E53]">{cost.billable_segments ?? 0}</div></div>
                                <div className="rounded-xl bg-[#034E53]/5 p-3"><div className="text-[11px] text-[#211C2C]/55">Cache hit</div><div className="text-xl font-black text-[#034E53]">{cost.cache_hits ?? 0}</div></div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader><CardTitle>Rincian Per Segmen</CardTitle><CardDescription>Unit kredit. Mode lokal tidak memakai kredit; mode ElevenLabs memakai reservasi atomik sebelum POST.</CardDescription></CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full min-w-[560px] text-left text-xs">
                                    <thead className="text-[11px] uppercase tracking-wide text-[#211C2C]/50"><tr><th className="py-2">#</th><th>Pembicara</th><th>Teks</th><th className="text-right">Estimasi</th><th className="text-right">Aktual</th></tr></thead>
                                    <tbody>
                                        {segments.map((s: any) => (
                                            <tr key={s.id} className="border-t border-[#034E53]/8">
                                                <td className="py-2 font-bold text-[#034E53]">{s.seq + 1}</td>
                                                <td>{s.speaker_name}</td>
                                                <td className="max-w-[280px] truncate">{s.display_text}</td>
                                                <td className="text-right">{Number(s.cost_estimate ?? 0).toFixed(2)}</td>
                                                <td className="text-right">{s.cost_actual !== null ? Number(s.cost_actual).toFixed(2) : '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'timeline' && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Card>
                            <CardHeader><CardTitle>Event &amp; Tahap</CardTitle><CardDescription>Log aman dari server (tanpa rahasia).</CardDescription></CardHeader>
                            <CardContent>
                                <div className="space-y-2">
                                    {events.slice().reverse().map((e: any, i: number) => (
                                        <div key={i} className="flex gap-2 text-xs">
                                            <span className="mt-1 h-2 w-2 shrink-0 rounded-full bg-[#034E53]/50" />
                                            <div>
                                                <div className="font-semibold text-[#211C2C]">{e.stage} {e.progress !== null ? `• ${e.progress}%` : ''}</div>
                                                {e.message && <div className="text-[#211C2C]/60">{e.message}</div>}
                                                <div className="text-[10px] text-[#211C2C]/40">{formatJakarta(e.created_at)}</div>
                                            </div>
                                        </div>
                                    ))}
                                    {events.length === 0 && <div className="text-sm text-[#211C2C]/50">Belum ada event.</div>}
                                </div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader><CardTitle>Timeline Render</CardTitle><CardDescription>Frame, durasi, dan berkas timeline JSON.</CardDescription></CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                <div className="flex justify-between"><span>Frames</span><strong>{rev.timeline?.frames ?? '—'}</strong></div>
                                <div className="flex justify-between"><span>Durasi</span><strong>{rev.timeline?.duration_sec ? `${rev.timeline.duration_sec} dtk` : '—'}</strong></div>
                                <div className="flex justify-between"><span>Jumlah shot</span><strong>{rev.timeline?.shots ?? shots.length}</strong></div>
                                <div className="flex justify-between"><span>Takarir (kartu)</span><strong>{rev.timeline?.cues ?? '—'}</strong></div>
                                <div className="flex justify-between"><span>Render</span><strong>{rev.render?.elapsed_ms ? `${(rev.render.elapsed_ms / 1000).toFixed(1)} dtk` : '—'}</strong></div>
                                {artifacts.filter((a: any) => a.kind === 'timeline').map((a: any) => (
                                    <a key={a.id} href={a.url} target="_blank" rel="noreferrer" className="mt-2 flex items-center gap-2 text-xs font-semibold text-[#034E53] hover:underline"><FileJson className="h-4 w-4" /> Unduh timeline.json</a>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                )}
            </motion.div>
        </AppShell>
    );
}
