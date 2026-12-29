import { Head } from '@inertiajs/react';
import { Mic2, RefreshCw, Lock, Play, Search, AlertTriangle, CheckCircle2, Volume2, UserRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import AppShell from '../../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Spinner } from '../../../components/ui';
import { apiFetch, formatJakarta } from '../../../lib/utils';

const FILTERS = [
    ['all', 'Semua'],
    ['unmatched', 'Belum cocok'],
    ['locked', 'Sudah terkunci'],
    ['missing', 'Suara hilang'],
    ['no_access', 'Tidak berizin'],
] as const;

function stateBadge(status: string) {
    if (status === 'locked') return 'border-emerald-300 bg-emerald-50 text-emerald-900';
    if (status === 'missing') return 'border-red-300 bg-red-50 text-red-900';
    if (status === 'no_access') return 'border-amber-300 bg-amber-50 text-amber-950';
    return 'border-[#034E53]/20 bg-[#034E53]/5 text-[#034E53]';
}

export default function Voices({ roles: initialRoles = [], samples = [], voicesCount = 0, castVersion = 1, liveEnabled = false, summary }: any) {
    const [roles, setRoles] = useState<any[]>(initialRoles);
    const [filter, setFilter] = useState<string>('all');
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [versions, setVersions] = useState(castVersion);
    const [sampleModal, setSampleModal] = useState<any | null>(null);

    const filtered = useMemo(() => roles.filter((r) => filter === 'all' ? true : r.status === filter), [roles, filter]);

    const refreshRoles = async () => {
        const res = await fetch('/studio/kriukarta/admin/voices', { headers: { Accept: 'text/html' } });
        if (res.ok) {
            window.location.reload();
        }
    };

    const sync = async () => {
        setBusy('sync'); setError(null); setNotice(null);
        try {
            const res = await apiFetch('/studio/kriukarta/admin/voices/sync', { method: 'POST', body: JSON.stringify({}) });
            const added = (res.results ?? []).reduce((a: number, r: any) => a + (r.voices ?? 0), 0);
            setNotice(res.results?.length ? `Sinkronisasi selesai: ${added} suara dari ${res.results.length} pool.` : 'Belum ada key/pool aktif untuk disinkronkan. Tambahkan key di menu Kunci ElevenLabs.');
            if (res.results?.length) window.location.reload();
        } catch (e: any) {
            setError(e?.data?.message || e?.data?.error || e?.message || 'Sinkronisasi gagal.');
        } finally { setBusy(null); }
    };

    const lockVoice = async (role: any, voiceRowId: string) => {
        setBusy(role.role + ':' + voiceRowId); setError(null); setNotice(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/admin/cast/${encodeURIComponent(role.role)}`, { method: 'PUT', body: JSON.stringify({ voice_row_id: voiceRowId }) });
            setVersions(res.cast_version);
            const chosen = role.candidates?.find((c: any) => c.voice_row_id === voiceRowId);
            setRoles((list) => list.map((r) => {
                if (r.role !== role.role) return r;
                const updated = { ...r, locked: true, status: 'locked', cast: { ...res.cast, voice_id: chosen?.voice_id, voice_name: chosen?.name, workspace: r.cast?.workspace } };
                return updated;
            }));
            setNotice(`Suara untuk ${role.name} dikunci. Versi casting baru: ${res.cast_version}. Episode berikutnya memakai versi ini.`);
        } catch (e: any) {
            setError(e?.data?.message || e?.data?.error || e?.message || 'Gagal mengunci suara.');
        } finally { setBusy(null); }
    };

    const audition = async (role: any, voice: any) => {
        setBusy('audition:' + voice.voice_row_id); setError(null); setNotice(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/admin/voices/${voice.voice_row_id}/auditions`, { method: 'POST', body: JSON.stringify({ confirm_cost: true, text: role.line }) });
            setNotice(res.ok ? 'Audisi selesai.' : (res.message || 'Audisi tidak dijalankan.'));
        } catch (e: any) {
            setError(e?.data?.message || e?.data?.error || e?.message || 'Audisi ditolak.');
        } finally { setBusy(null); }
    };

    return (
        <AppShell active="/studio/kriukarta/admin/voices">
            <Head title="Studio Suara" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Administrator</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Studio Suara — 25 Warga + Narator</h1>
                    <p className="text-sm text-[#211C2C]/65">Sinkronkan katalog suara akun secara baca-saja, tinjau tiga kandidat, lalu kunci suara per peran. Tidak ada suara publik yang ditambahkan otomatis.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" onClick={sync} disabled={busy !== null}>{busy === 'sync' ? <Spinner /> : <RefreshCw className="h-4 w-4" />} Sinkron Suara (baca-saja)</Button>
                    <Button variant="outline" size="sm" onClick={refreshRoles}><Search className="h-4 w-4" /> Muat Ulang</Button>
                </div>
            </div>

            <div className="mb-4 grid gap-3 sm:grid-cols-4">
                <Card><CardContent className="py-3 text-xs"><div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/50">Suara tersinkron</div><div className="mt-1 text-xl font-black text-[#034E53]">{voicesCount}</div></CardContent></Card>
                <Card><CardContent className="py-3 text-xs"><div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/50">Versi casting</div><div className="mt-1 text-xl font-black text-[#034E53]">v{versions}</div></CardContent></Card>
                <Card><CardContent className="py-3 text-xs"><div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/50">Narator</div><div className="mt-1 text-sm font-black text-[#034E53]">{summary?.required_missing?.length === 0 ? 'Terkunci' : 'Belum terkunci'}</div></CardContent></Card>
                <Card><CardContent className="py-3 text-xs"><div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/50">Mode Live</div><div className="mt-1 text-sm font-black text-[#034E53]">{liveEnabled ? 'Aktif' : 'Terkunci'}</div></CardContent></Card>
            </div>

            {error && <Alert tone="error" className="mb-4">{error}</Alert>}
            {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}
            {voicesCount === 0 && (
                <Alert tone="warning" className="mb-4">
                    Belum ada suara akun tersinkron. Tambahkan API key ElevenLabs di menu <strong>Kunci ElevenLabs</strong> lalu klik <strong>Sinkron Suara</strong>. Kandidat publik di bawah hanya referensi dan tidak otomatis dipakai.
                </Alert>
            )}

            <div className="mb-4 flex flex-wrap gap-1.5">
                {FILTERS.map(([key, label]) => {
                    const count = key === 'all' ? roles.length : roles.filter((r) => r.status === key).length;
                    return (
                        <button key={key} onClick={() => setFilter(key)} className={`rounded-xl px-3 py-2 text-xs font-bold ${filter === key ? 'bg-[#034E53] text-[#FFF9EB]' : 'bg-white/70 text-[#211C2C]/65 hover:bg-[#034E53]/10'}`}>
                            {label} ({count})
                        </button>
                    );
                })}
            </div>

            <div className="grid gap-4 xl:grid-cols-2">
                {filtered.map((role: any) => (
                    <Card key={role.role} className={role.status === 'locked' ? 'border-emerald-300/70' : ''}>
                        <CardHeader className="pb-3">
                            <div className="flex items-start gap-3">
                                <div className="h-20 w-16 shrink-0 overflow-hidden rounded-xl border border-[#034E53]/15 bg-[#034E53]/5">
                                    {role.portrait ? (
                                        <img src={`/studio/kriukarta/asset-file?path=${encodeURIComponent(role.portrait)}`} alt={role.name} className="h-full w-full object-cover" loading="lazy" />
                                    ) : (
                                        <div className="flex h-full items-center justify-center text-[#034E53]/35"><UserRound className="h-7 w-7" /></div>
                                    )}
                                </div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <CardTitle>{role.name}</CardTitle>
                                        <Badge className={stateBadge(role.status)}>{role.status === 'locked' ? 'Terkunci' : role.status === 'missing' ? 'Suara hilang' : role.status === 'no_access' ? 'Tidak berizin' : 'Belum cocok'}</Badge>
                                        <span className="text-[11px] text-[#211C2C]/45">ID {role.id}</span>
                                    </div>
                                    <CardDescription className="mt-1"><strong>{role.job}</strong> • {role.gender === 'male' ? 'pria' : 'perempuan'} • {role.register} • {role.brief}</CardDescription>
                                    <div className="mt-1.5 rounded-lg bg-[#034E53]/5 px-2.5 py-1.5 text-[11px] italic text-[#211C2C]/70">“{role.line}”</div>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-3 pt-0">
                            {role.cast && (
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-xs">
                                    <div>
                                        <span className="font-bold text-emerald-950">Suara aktif: {role.cast.voice_name || role.cast.voice_id}</span>
                                        <div className="text-[10px] text-emerald-900/65">{role.cast.voice_id} • {role.cast.model_id} • v{role.cast.version} • {role.cast.workspace ?? 'workspace -'} • {formatJakarta(role.cast.locked_at)}</div>
                                    </div>
                                    <CheckCircle2 className="h-4 w-4 text-emerald-700" />
                                </div>
                            )}
                            <div className="space-y-2">
                                <div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/45">Tiga Kandidat Teratas</div>
                                {(role.candidates ?? []).length === 0 && (
                                    <div className="rounded-xl border border-dashed border-[#034E53]/20 p-3 text-xs text-[#211C2C]/50">
                                        Belum ada kandidat dari suara akun. {role.search_hint ? <>Petunjuk pencarian: <strong>{role.search_hint}</strong>.</> : null}
                                    </div>
                                )}
                                {(role.candidates ?? []).map((c: any, idx: number) => {
                                    const isCurrent = role.cast?.voice_row_id === c.voice_row_id;
                                    return (
                                        <div key={c.voice_row_id || c.voice_id} className="rounded-xl border border-[#034E53]/10 bg-white p-2.5">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-1.5 text-xs font-bold text-[#211C2C]">
                                                        <span className="flex h-5 w-5 items-center justify-center rounded-full bg-[#034E53]/10 text-[10px] text-[#034E53]">{idx + 1}</span>
                                                        {c.name} <span className="font-mono text-[10px] font-normal text-[#211C2C]/45">{c.voice_id}</span>
                                                    </div>
                                                    <div className="mt-1 text-[11px] text-[#211C2C]/60">Skor metadata <strong>{c.score}</strong> • {(c.reasons ?? []).join(' • ')}</div>
                                                    <div className="mt-0.5 text-[10px] text-[#211C2C]/45">{c.attributes?.gender ?? '—'} • {c.attributes?.age ?? '—'} • {c.attributes?.language ?? '—'} • rate {c.attributes?.rate ?? '—'}</div>
                                                </div>
                                                <div className="flex flex-wrap gap-1.5">
                                                    <Button size="sm" variant={isCurrent ? 'subtle' : 'primary'} disabled={busy !== null || isCurrent} onClick={() => lockVoice(role, c.voice_row_id)}>
                                                        {busy === role.role + ':' + c.voice_row_id ? <Spinner /> : isCurrent ? <CheckCircle2 className="h-3.5 w-3.5" /> : <Lock className="h-3.5 w-3.5" />} {isCurrent ? 'Terkunci' : 'Kunci Suara'}
                                                    </Button>
                                                    {c.preview_url && (
                                                        <a href={c.preview_url} target="_blank" rel="noreferrer" className="inline-flex h-8 items-center gap-1 rounded-xl border border-[#034E53]/25 bg-white px-2.5 text-xs font-semibold text-[#034E53] hover:bg-[#034E53]/5">
                                                            <Play className="h-3.5 w-3.5" /> Putar Sampel
                                                        </a>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#034E53]/8 pt-2">
                                <div className="text-[10px] text-[#211C2C]/45">Pengaturan awal S {role.settings?.stability} · V {role.settings?.speed} · similarity {role.settings?.similarity_boost}</div>
                                <Button size="sm" variant="ghost" disabled={busy !== null || !liveEnabled} onClick={() => audition(role, role.candidates?.[0] ?? {})} title={!liveEnabled ? 'Audisi berbayar terkunci saat mode live nonaktif' : 'Audisi memakai kredit'}>
                                    <Volume2 className="h-3.5 w-3.5" /> Buat Audisi (berbayar)
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ))}
                {filtered.length === 0 && <Card className="xl:col-span-2"><CardContent className="py-8 text-center text-sm text-[#211C2C]/50">Tidak ada peran pada filter ini.</CardContent></Card>}
            </div>

            <Card className="mt-6">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2"><Mic2 className="h-4 w-4" /> Kandidat Publik Referensi (tidak otomatis ditambahkan)</CardTitle>
                    <CardDescription>Cuplikan publik di bawah bukan bukti suara tersedia di akun. Tambahkan hanya melalui kunci &amp; sinkronisasi akun.</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-3 md:grid-cols-3">
                    {samples.map((s: any) => (
                        <div key={s.voice_id} className="rounded-xl border border-[#034E53]/10 bg-white p-3 text-xs">
                            <div className="font-bold text-[#211C2C]">{s.name}</div>
                            <div className="mt-0.5 font-mono text-[10px] text-[#211C2C]/45">{s.voice_id}</div>
                            <div className="mt-1.5 text-[11px] text-[#211C2C]/65">{s.review}</div>
                            <div className="mt-1 text-[10px] text-[#211C2C]/45">{s.gender} • {s.age} • {s.language} • free={String(s.free_users_allowed)}</div>
                        </div>
                    ))}
                    {samples.length === 0 && <div className="text-sm text-[#211C2C]/50">Tidak ada sampel referensi.</div>}
                </CardContent>
            </Card>
        </AppShell>
    );
}
