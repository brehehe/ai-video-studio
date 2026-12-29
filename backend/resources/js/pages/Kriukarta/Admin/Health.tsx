import { Head, Link } from '@inertiajs/react';
import { Activity, RefreshCw, RotateCcw, AlertTriangle, CheckCircle2, XCircle, ShieldCheck, Terminal, Clock } from 'lucide-react';
import { useState } from 'react';
import AppShell from '../../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Spinner } from '../../../components/ui';
import { apiFetch, formatJakarta, statusColor, timeAgo } from '../../../lib/utils';

export default function Health({ report, settings }: any) {
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [localSettings, setLocalSettings] = useState(settings);

    const toggleSetting = async (key: 'tts_live_enabled' | 'local_fallback_enabled', value: boolean) => {
        setBusy(key); setError(null); setNotice(null);
        try {
            const nextVal = key === 'tts_live_enabled' ? !localSettings.tts_live_requested : !localSettings.local_fallback;
            const res = await apiFetch('/studio/kriukarta/admin/health/settings', { method: 'POST', body: JSON.stringify({ [key]: nextVal }) });
            setLocalSettings({ ...localSettings, tts_live_requested: res.settings.tts_live_requested, local_fallback: res.settings.local_fallback });
            setNotice('Pengaturan produksi diperbarui.');
        } catch (e: any) {
            setError(e?.data?.message || e?.data?.error || e?.message || 'Gagal memperbarui pengaturan.');
            if (value) {
                // keep UI consistent
            }
        } finally { setBusy(null); }
    };

    const resume = async (revisionId: string) => {
        setBusy(revisionId); setError(null); setNotice(null);
        try {
            await apiFetch(`/studio/kriukarta/revisions/${revisionId}/resume`, { method: 'POST', body: JSON.stringify({}) });
            setNotice('Revisi dilanjutkan dan masuk antrean.');
            window.location.reload();
        } catch (e: any) {
            setError(e?.data?.message || e?.message || 'Gagal melanjutkan revisi.');
        } finally { setBusy(null); }
    };

    return (
        <AppShell active="/studio/kriukarta/admin/health">
            <Head title="Operasi & Kesehatan" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Administrator</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Operasi &amp; Kesehatan Sistem</h1>
                    <p className="text-sm text-[#211C2C]/65">Pemeriksaan Qwen, FFmpeg, worker, Redis, PostgreSQL, katalog, storage, antrean, proyek tertahan, dan log tersensor.</p>
                </div>
                <Button variant="outline" size="sm" onClick={() => window.location.reload()}><RefreshCw className="h-4 w-4" /> Muat Ulang Pemeriksaan</Button>
            </div>

            {error && <Alert tone="error" className="mb-4">{error}</Alert>}
            {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}

            <Alert tone={report.ok ? 'success' : 'error'} className="mb-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span><strong>{report.ok ? 'Sistem siap untuk produksi.' : 'Ada pemeriksaan wajib yang gagal.'}</strong> Diperiksa {formatJakarta(report.generated_at)} • failed jobs: {report.failed_jobs} • proyek tertahan: {report.stuck?.length ?? 0}</span>
                    <span className="text-[11px] opacity-70">Antrean: {Object.entries(report.queues ?? {}).map(([k, v]) => `${k}=${v}`).join(' • ')}</span>
                </div>
            </Alert>

            <div className="mb-5 grid gap-3 md:grid-cols-2">
                {(report.checks ?? []).map((c: any) => (
                    <div key={c.key} className={`rounded-2xl border bg-white p-4 ${c.ok ? 'border-emerald-200' : c.required ? 'border-red-300' : 'border-amber-300'}`}>
                        <div className="flex items-start justify-between gap-2">
                            <div className="flex items-center gap-2 font-bold text-[#211C2C]">
                                {c.ok ? <CheckCircle2 className="h-4 w-4 text-emerald-600" /> : c.required ? <XCircle className="h-4 w-4 text-red-600" /> : <AlertTriangle className="h-4 w-4 text-amber-600" />}
                                {c.label}
                            </div>
                            <Badge className={c.ok ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : c.required ? 'border-red-300 bg-red-50 text-red-900' : 'border-amber-300 bg-amber-50 text-amber-950'}>{c.ok ? 'OK' : c.required ? 'GAGAL' : 'PERINGATAN'}</Badge>
                        </div>
                        <div className="mt-2 break-words text-xs leading-relaxed text-[#211C2C]/65">{c.detail}</div>
                    </div>
                ))}
            </div>

            <div className="mb-5 grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><ShieldCheck className="h-4 w-4" /> Aktivasi Produksi &amp; Kebijakan</CardTitle><CardDescription>Produksi live membutuhkan izin env KRIUKARTA_TTS_LIVE=true dan aktivasi admin. Fallback lokal adalah mode uji tanpa kredit.</CardDescription></CardHeader>
                    <CardContent className="space-y-3 text-xs">
                        <div className="rounded-xl border border-[#034E53]/10 bg-white p-3">
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <div className="font-bold text-[#211C2C]">Produksi ElevenLabs (live)</div>
                                    <div className="mt-0.5 text-[#211C2C]/55">Env {localSettings.tts_live_env ? 'mengizinkan' : 'mengunci (KRIUKARTA_TTS_LIVE=false)'} • admin {localSettings.tts_live_requested ? 'aktif' : 'nonaktif'} • plafon episode {localSettings.episode_credit_ceiling || 0} • rate ceiling {localSettings.rate_ceiling}</div>
                                </div>
                                <Button size="sm" variant={localSettings.tts_live_requested ? 'outline' : 'yellow'} onClick={() => toggleSetting('tts_live_enabled', !localSettings.tts_live_requested)} disabled={busy !== null || (!localSettings.tts_live_env && !localSettings.tts_live_requested)}>
                                    {busy === 'tts_live_enabled' ? <Spinner /> : null}{localSettings.tts_live_requested ? 'Matikan Live' : 'Aktifkan Live'}
                                </Button>
                            </div>
                            {!localSettings.tts_live_env && <div className="mt-2 text-[11px] text-amber-800">Untuk keamanan biaya, ubah <code>KRIUKARTA_TTS_LIVE=true</code> di .env setelah plafon kredit &amp; key siap, lalu aktifkan di sini.</div>}
                        </div>
                        <div className="flex items-center justify-between gap-2 rounded-xl border border-[#034E53]/10 bg-white p-3">
                            <div>
                                <div className="font-bold text-[#211C2C]">Fallback TTS lokal (Piper Omar/Nina)</div>
                                <div className="mt-0.5 text-[#211C2C]/55">Dipakai hanya bila live tidak aktif; jelas berlabel mode uji dan tanpa kredit ElevenLabs.</div>
                            </div>
                            <Button size="sm" variant={localSettings.local_fallback ? 'outline' : 'yellow'} onClick={() => toggleSetting('local_fallback_enabled', !localSettings.local_fallback)} disabled={busy !== null}>
                                {busy === 'local_fallback_enabled' ? <Spinner /> : null}{localSettings.local_fallback ? 'Matikan Fallback' : 'Aktifkan Fallback'}
                            </Button>
                        </div>
                        <div className="text-[11px] text-[#211C2C]/50">Perencana: {localSettings.planner} • model: {localSettings.model} • plafon: episode {localSettings.episode_credit_ceiling}, margin {Math.round((0.1) * 100)}%</div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Terminal className="h-4 w-4" /> Log Tersensor (15 baris terakhir)</CardTitle><CardDescription>Token, header, dan string panjang disamarkan sebelum ditampilkan.</CardDescription></CardHeader>
                    <CardContent>
                        {!report.logs?.length ? <div className="text-xs text-[#211C2C]/50">Belum ada log.</div> : (
                            <pre className="max-h-56 overflow-auto rounded-xl bg-[#211C2C] p-3 text-[10px] leading-relaxed text-[#FFF9EB]/85">{report.logs.join('\n')}</pre>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle className="flex items-center gap-2"><Activity className="h-4 w-4" /> Proyek Tertahan / Menunggu ({report.stuck?.length ?? 0})</CardTitle><CardDescription>Proyek aktif tanpa pembaruan &gt; 10 menit atau berstatus menunggu/gagal. Melanjutkan tidak akan mengulang POST TTS yang ambigu.</CardDescription></CardHeader>
                <CardContent className="space-y-2">
                    {(report.stuck ?? []).length === 0 && <div className="py-4 text-sm text-[#211C2C]/50">Tidak ada proyek tertahan.</div>}
                    {(report.stuck ?? []).map((r: any) => (
                        <div key={r.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#034E53]/10 bg-white p-3 text-xs">
                            <div>
                                <div className="flex flex-wrap items-center gap-1.5"><Link href={`/studio/kriukarta/episodes/${r.project_id}?revision=${r.id}`} className="font-bold text-[#034E53] hover:underline">{r.title}</Link><Badge className={statusColor(r.status)}>{r.status}</Badge><span className="text-[#211C2C]/45">Rev {r.revision_no} • {r.progress}%</span></div>
                                <div className="mt-1 text-[11px] text-[#211C2C]/55">{r.error_code ? `Kode: ${r.error_code} • ` : ''}Diperbarui {timeAgo(r.updated_at)} ({formatJakarta(r.updated_at)})</div>
                            </div>
                            <div className="flex gap-1.5">
                                <Link href={`/studio/kriukarta/episodes/${r.project_id}?revision=${r.id}`} className="inline-flex h-8 items-center rounded-xl border border-[#034E53]/20 px-3 text-xs font-semibold text-[#034E53] hover:bg-[#034E53]/5">Buka</Link>
                                <Button size="sm" variant="primary" onClick={() => resume(r.id)} disabled={busy !== null}>{busy === r.id ? <Spinner /> : <RotateCcw className="h-3.5 w-3.5" />} Lanjutkan</Button>
                            </div>
                        </div>
                    ))}
                </CardContent>
            </Card>
        </AppShell>
    );
}
