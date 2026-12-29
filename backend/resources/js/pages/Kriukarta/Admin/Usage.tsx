import { Head } from '@inertiajs/react';
import { Gauge, RefreshCw, AlertTriangle, Coins, Clock3, Database } from 'lucide-react';
import AppShell from '../../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle } from '../../../components/ui';
import { formatJakarta, timeAgo } from '../../../lib/utils';

export default function Usage({ overview, policy, timezone }: any) {
    const { pools = [], keys = [], reservations = [], snapshots = [] } = overview ?? {};
    const live = policy?.tts_live_env && policy?.tts_live_requested;

    return (
        <AppShell active="/studio/kriukarta/admin/usage">
            <Head title="Kuota & Pemakaian" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Administrator</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Kuota, Ledger &amp; Reservasi</h1>
                    <p className="text-sm text-[#211C2C]/65">Saldo paket ditampilkan sekali per workspace. Zona waktu tampilan {timezone}; server menyimpan UTC.</p>
                </div>
                <Button variant="outline" size="sm" onClick={() => window.location.reload()}><RefreshCw className="h-4 w-4" /> Muat Ulang</Button>
            </div>

            <Alert tone={live ? 'success' : 'warning'} className="mb-4">
                {live
                    ? 'Produksi live ElevenLabs aktif: reservasi atomik dibuat sebelum setiap POST sintesis.'
                    : `Produksi live terkunci (env=${policy?.tts_live_env ? 'true' : 'false'}, admin=${policy?.tts_live_requested ? 'true' : 'false'}). Plafon episode=${policy?.episode_credit_ceiling ?? 0}, rate ceiling=${policy?.rate_ceiling}, margin=${Math.round((policy?.cost_margin ?? 0.1) * 100)}%, snapshot segar=${policy?.fresh_seconds ?? 60} dtk.`}
            </Alert>

            <div className="mb-5 grid gap-4 lg:grid-cols-2">
                {pools.length === 0 && (
                    <Card className="lg:col-span-2"><CardContent className="py-10 text-center text-sm text-[#211C2C]/55"><Gauge className="mx-auto mb-2 h-8 w-8 text-[#034E53]/30" /> Belum ada pool workspace. Tambahkan API key lalu verifikasi baca-saja di menu Kunci ElevenLabs.</CardContent></Card>
                )}
                {pools.map((p: any) => {
                    const pct = p.plan_limit && p.plan_used !== null ? Math.min(100, Math.round((Number(p.plan_used) / Number(p.plan_limit)) * 100)) : null;
                    const warn = pct !== null && pct >= 80;
                    return (
                        <Card key={p.id} className={warn ? 'border-amber-300' : ''}>
                            <CardHeader>
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <CardTitle className="flex items-center gap-2"><Coins className="h-4 w-4" /> {p.tier ?? 'Paket kredit'}</CardTitle>
                                        <CardDescription className="mt-1 break-all font-mono text-[10px]">{p.workspace}</CardDescription>
                                    </div>
                                    <Badge className={p.status === 'active' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-amber-300 bg-amber-50 text-amber-950'}>{p.status}</Badge>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-3 text-xs">
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <div className="rounded-xl bg-[#034E53]/5 p-2.5"><div className="text-[10px] text-[#211C2C]/50">Batas paket</div><div className="text-lg font-black text-[#034E53]">{p.plan_limit ?? '—'}</div></div>
                                    <div className="rounded-xl bg-[#034E53]/5 p-2.5"><div className="text-[10px] text-[#211C2C]/50">Terpakai</div><div className="text-lg font-black text-[#034E53]">{p.plan_used ?? '—'}</div></div>
                                    <div className="rounded-xl bg-[#034E53]/5 p-2.5"><div className="text-[10px] text-[#211C2C]/50">Tertahan</div><div className="text-lg font-black text-[#034E53]">{Number(p.held ?? 0).toFixed(0)}</div></div>
                                    <div className="rounded-xl bg-[#034E53]/5 p-2.5"><div className="text-[10px] text-[#211C2C]/50">Ambigu</div><div className="text-lg font-black text-amber-700">{Number(p.ambiguous ?? 0).toFixed(0)}</div></div>
                                </div>
                                {pct !== null && (
                                    <div>
                                        <div className="mb-1 flex justify-between text-[11px]"><span>Pemakaian paket</span><span>{pct}%</span></div>
                                        <div className="h-2 w-full overflow-hidden rounded-full bg-[#034E53]/10"><div className={`h-full ${warn ? 'bg-amber-500' : 'bg-[#034E53]'}`} style={{ width: `${pct}%` }} /></div>
                                    </div>
                                )}
                                <div className="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-[#211C2C]/60">
                                    <span>Safety floor: <strong>{p.safety_floor}</strong></span>
                                    <span>Reset paket: <strong>{formatJakarta(p.reset_at)}</strong></span>
                                    <span>Sync: <strong>{timeAgo(p.sync_at)}</strong> {p.fresh ? '(segar)' : '(kedaluwarsa)'}</span>
                                    <span>Periode: <strong>{p.period_id}</strong></span>
                                    <span>Rate model: <strong>{p.meta?.rate ?? '—'}</strong></span>
                                </div>
                            </CardContent>
                        </Card>
                    );
                })}
            </div>

            <Card className="mb-5">
                <CardHeader><CardTitle>Batas Per Key</CardTitle><CardDescription>Empat sumber ditampilkan terpisah: paket, limit provider key (bila terbaca), plafon lokal, dan estimasi tersedia.</CardDescription></CardHeader>
                <CardContent className="overflow-x-auto">
                    <table className="w-full min-w-[760px] text-left text-xs">
                        <thead className="text-[10px] uppercase tracking-wide text-[#211C2C]/50">
                            <tr><th className="py-2">Key</th><th>Status</th><th className="text-right">Limit provider</th><th className="text-right">Pakai provider</th><th className="text-right">Plafon lokal</th><th className="text-right">Sisa pool</th><th className="text-right">Sisa key</th><th className="text-right">Tersedia</th></tr>
                        </thead>
                        <tbody>
                            {keys.map((k: any) => (
                                <tr key={k.id} className="border-t border-[#034E53]/8">
                                    <td className="py-2 font-semibold">{k.label} <code className="text-[10px] text-[#211C2C]/50">••••{k.masked_suffix}</code><div className="text-[10px] font-normal text-[#211C2C]/45">prioritas {k.priority}{k.problem ? ` • ${k.problem}` : ''}</div></td>
                                    <td><Badge className={k.status === 'active' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-amber-300 bg-amber-50 text-amber-950'}>{k.status}</Badge></td>
                                    <td className="text-right">{k.own_limit ?? 'unknown'}</td>
                                    <td className="text-right">{k.own_used ?? 'unknown'}</td>
                                    <td className="text-right">{k.internal_cap ?? '—'}</td>
                                    <td className="text-right">{k.availability?.pool_available != null ? Number(k.availability.pool_available).toFixed(1) : 'unknown'}</td>
                                    <td className="text-right">{k.availability?.provider_key_available != null ? Number(k.availability.provider_key_available).toFixed(1) : 'unknown'} {k.availability?.local_available != null && <span className="text-[#211C2C]/45">(lokal {Number(k.availability.local_available).toFixed(1)})</span>}</td>
                                    <td className="text-right font-bold text-[#034E53]">{k.availability?.available != null ? Number(k.availability.available).toFixed(1) : 'unknown'}</td>
                                </tr>
                            ))}
                            {keys.length === 0 && <tr><td colSpan={8} className="py-6 text-center text-[#211C2C]/50">Belum ada key.</td></tr>}
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Database className="h-4 w-4" /> Reservasi Terbaru</CardTitle><CardDescription>Hold dihitung sampai confirmed (tercermin di snapshot) atau rejected/released.</CardDescription></CardHeader>
                    <CardContent className="max-h-96 space-y-2 overflow-auto text-[11px]">
                        {reservations.length === 0 && <div className="text-[#211C2C]/50">Belum ada reservasi.</div>}
                        {reservations.map((r: any) => (
                            <div key={r.id} className="rounded-xl border border-[#034E53]/10 bg-white p-2.5">
                                <div className="flex flex-wrap items-center justify-between gap-1">
                                    <Badge className={r.state === 'confirmed' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : r.state === 'rejected' || r.state === 'released' ? 'border-stone-300 bg-stone-100 text-stone-600' : 'border-amber-300 bg-amber-50 text-amber-950'}>{r.state}</Badge>
                                    <span className="font-mono text-[10px] text-[#211C2C]/45">{r.id.slice(0, 8)}… • {formatJakarta(r.created_at)}</span>
                                </div>
                                <div className="mt-1 text-[#211C2C]/65">Estimasi {Number(r.estimated).toFixed(2)} {r.unit} • aktual {r.actual !== null ? Number(r.actual).toFixed(2) : '—'} • {r.purpose} • periode {r.period_id}</div>
                                <div className="mt-0.5 break-all font-mono text-[10px] text-[#211C2C]/40">{r.operation_id}</div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Clock3 className="h-4 w-4" /> Snapshot Terbaru</CardTitle><CardDescription>Respons provider disanitasi; tanpa header/body mentah.</CardDescription></CardHeader>
                    <CardContent className="max-h-96 space-y-2 overflow-auto text-[11px]">
                        {snapshots.map((s: any) => (
                            <div key={s.id} className="rounded-xl border border-[#034E53]/10 bg-white p-2.5">
                                <div className="flex flex-wrap justify-between gap-1"><span className="font-semibold text-[#034E53]">{s.scope} • {s.source}</span><span className="text-[#211C2C]/45">{formatJakarta(s.observed_at)}</span></div>
                                <div className="mt-1 text-[#211C2C]/65">limit {s.observed_limit ?? 'unknown'} • usage {s.observed_usage ?? 'unknown'} • {s.limit_kind} • reset {formatJakarta(s.reset_at)}</div>
                            </div>
                        ))}
                        {snapshots.length === 0 && <div className="text-[#211C2C]/50">Belum ada snapshot.</div>}
                    </CardContent>
                </Card>
            </div>
        </AppShell>
    );
}
