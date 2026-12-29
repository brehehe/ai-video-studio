import { Head } from '@inertiajs/react';
import { KeyRound, Plus, RefreshCw, ShieldOff, RotateCcw, CheckCircle2, AlertTriangle, Eye } from 'lucide-react';
import { useState } from 'react';
import AppShell from '../../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, Label, Spinner } from '../../../components/ui';
import { apiFetch, formatJakarta, timeAgo } from '../../../lib/utils';

function statusBadge(status: string) {
    const map: Record<string, string> = {
        active: 'bg-emerald-100 text-emerald-900 border-emerald-300',
        pending_verification: 'bg-amber-100 text-amber-950 border-amber-300',
        auth_failed: 'bg-red-100 text-red-900 border-red-300',
        disabled: 'bg-stone-200 text-stone-700 border-stone-300',
    };
    return map[status] ?? 'bg-sky-100 text-sky-900 border-sky-300';
}

export default function KeysPage({ keys: initialKeys = [], audits = [], pools = [], ttsLiveEnv, ttsLiveRequested, localFallback }: any) {
    const [keys, setKeys] = useState<any[]>(initialKeys);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [showAdd, setShowAdd] = useState(initialKeys.length === 0);
    const [form, setForm] = useState({ label: '', token: '', environment: 'production', purpose: 'production', priority: 10, internal_cap: '', service_account_user_id: '', provider_key_id: '', enabled: true });
    const [formError, setFormError] = useState<Record<string, string>>({});
    const [rotateId, setRotateId] = useState<string | null>(null);
    const [rotateToken, setRotateToken] = useState('');
    const [editCaps, setEditCaps] = useState<Record<string, string>>({});

    const replaceKey = (fresh: any) => setKeys((list) => list.map((k) => (k.id === fresh.id ? fresh : k)));

    const addKey = async () => {
        setBusy('add');
        setFormError({});
        setError(null);
        setNotice(null);
        try {
            const payload: any = {
                label: form.label.trim(), token: form.token.trim(), environment: form.environment, purpose: form.purpose,
                priority: Number(form.priority) || 10, enabled: !!form.enabled,
            };
            if (form.internal_cap !== '') payload.internal_cap = Number(form.internal_cap);
            if (form.service_account_user_id.trim()) payload.service_account_user_id = form.service_account_user_id.trim();
            if (form.provider_key_id.trim()) payload.provider_key_id = form.provider_key_id.trim();
            const res = await apiFetch('/studio/kriukarta/admin/keys', { method: 'POST', body: JSON.stringify(payload) });
            setKeys((list) => [...list, res.key]);
            setForm({ label: '', token: '', environment: 'production', purpose: 'production', priority: 10, internal_cap: '', service_account_user_id: '', provider_key_id: '', enabled: true });
            setNotice(res.verified ? 'Key ditambahkan dan verifikasi baca-saja berhasil.' : `Key disimpan, tetapi verifikasi belum berhasil${res.problem ? ` (${res.problem})` : ''}. Periksa izin baca/token.`);
        } catch (e: any) {
            if (e?.data?.errors) {
                const errs: Record<string, string> = {};
                Object.entries(e.data.errors).forEach(([k, v]: any) => { errs[k] = Array.isArray(v) ? v[0] : String(v); });
                setFormError(errs);
            } else {
                setError(e?.data?.message || e?.message || 'Gagal menambah key.');
            }
        } finally {
            setBusy(null);
        }
    };

    const act = async (id: string, action: 'verify' | 'sync' | 'disable') => {
        setBusy(id + action);
        setError(null);
        setNotice(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/admin/keys/${id}/${action}`, { method: 'POST', body: JSON.stringify({}) });
            if (res.key) replaceKey(res.key);
            setNotice(res.ok === false ? `Verifikasi gagal: ${res.error}` : 'Aksi selesai.');
        } catch (e: any) {
            if (e?.data?.key) replaceKey(e.data.key);
            setError(e?.data?.error || e?.data?.message || e?.message || 'Aksi gagal.');
        } finally {
            setBusy(null);
        }
    };

    const savePolicy = async (id: string) => {
        setBusy(id + 'policy');
        setError(null);
        try {
            const raw = editCaps[id];
            const body: any = {};
            if (raw !== undefined) body.internal_cap = raw === '' ? null : Number(raw);
            const res = await apiFetch(`/studio/kriukarta/admin/keys/${id}`, { method: 'PATCH', body: JSON.stringify(body) });
            replaceKey(res.key);
            setEditCaps((m) => { const n = { ...m }; delete n[id]; return n; });
            setNotice('Kebijakan key diperbarui.');
        } catch (e: any) {
            setError(e?.data?.message || e?.message || 'Gagal memperbarui.');
        } finally { setBusy(null); }
    };

    const toggleEnabled = async (key: any) => {
        setBusy(key.id + 'toggle');
        setError(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/admin/keys/${key.id}`, { method: 'PATCH', body: JSON.stringify({ enabled: !key.enabled }) });
            replaceKey(res.key);
        } catch (e: any) {
            setError(e?.data?.message || e?.message || 'Gagal mengubah status.');
        } finally { setBusy(null); }
    };

    const rotate = async (id: string) => {
        setBusy(id + 'rotate');
        setError(null);
        try {
            const res = await apiFetch(`/studio/kriukarta/admin/keys/${id}/rotate`, { method: 'POST', body: JSON.stringify({ token: rotateToken.trim() }) });
            replaceKey(res.key);
            setRotateToken('');
            setRotateId(null);
            setNotice('Key berhasil dirotasi setelah verifikasi baca-saja.');
        } catch (e: any) {
            setError(e?.data?.message || Object.values(e?.data?.errors ?? {}).flat().join(' ') || e?.message || 'Rotasi gagal.');
        } finally { setBusy(null); }
    };

    return (
        <AppShell active="/studio/kriukarta/admin/keys">
            <Head title="Kunci ElevenLabs" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Administrator</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Koneksi ElevenLabs</h1>
                    <p className="text-sm text-[#211C2C]/65">Kelola banyak API key, prioritas, plafon lokal, dan enkripsi AES-256-GCM. Rahasia tidak pernah ditampilkan kembali.</p>
                </div>
                <Button variant="yellow" onClick={() => setShowAdd((v) => !v)}><Plus className="h-4 w-4" /> {showAdd ? 'Tutup Form' : 'Tambah Key'}</Button>
            </div>

            <div className="mb-4 grid gap-3 md:grid-cols-3">
                <Card><CardContent className="py-3 text-xs"><div className="font-bold text-[#034E53]">Mode Live (env)</div><div className="mt-1">{ttsLiveEnv ? 'Diizinkan oleh KRIUKARTA_TTS_LIVE=true' : 'Terkunci: KRIUKARTA_TTS_LIVE=false'}</div></CardContent></Card>
                <Card><CardContent className="py-3 text-xs"><div className="font-bold text-[#034E53]">Aktivasi Admin</div><div className="mt-1">{ttsLiveRequested ? 'Produksi live diminta aktif' : 'Belum diaktifkan di Operasi'}</div></CardContent></Card>
                <Card><CardContent className="py-3 text-xs"><div className="font-bold text-[#034E53]">Fallback Lokal</div><div className="mt-1">{localFallback ? 'Aktif (Piper, tanpa kredit)' : 'Nonaktif'}</div></CardContent></Card>
            </div>

            {error && <Alert tone="error" className="mb-4">{error}</Alert>}
            {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}

            {showAdd && (
                <Card className="mb-5">
                    <CardHeader><CardTitle className="flex items-center gap-2"><KeyRound className="h-4 w-4" /> Tambah Satu Rahasia</CardTitle><CardDescription>Token akan diuji dengan panggilan GET baca-saja (user, subscription, models, opsional service account). Tidak ada sintesis berbayar otomatis.</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 md:grid-cols-2">
                        <div><Label>Label</Label><Input value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} placeholder="Key produksi 1" maxLength={80} />{formError.label && <p className="mt-1 text-xs text-red-700">{formError.label}</p>}</div>
                        <div><Label>API Key (write-only)</Label><Input type="password" autoComplete="new-password" value={form.token} onChange={(e) => setForm({ ...form, token: e.target.value })} placeholder="sk_..." />{formError.token && <p className="mt-1 text-xs text-red-700">{formError.token}</p>}</div>
                        <div><Label>Lingkungan</Label><select className="h-10 w-full rounded-xl border border-[#034E53]/25 bg-white px-3 text-sm" value={form.environment} onChange={(e) => setForm({ ...form, environment: e.target.value })}><option value="production">production</option><option value="staging">staging</option><option value="test">test</option></select></div>
                        <div><Label>Tujuan</Label><Input value={form.purpose} onChange={(e) => setForm({ ...form, purpose: e.target.value })} placeholder="production" /></div>
                        <div><Label>Prioritas (kecil lebih dulu)</Label><Input type="number" min={1} max={100} value={form.priority} onChange={(e) => setForm({ ...form, priority: Number(e.target.value) })} />{formError.priority && <p className="mt-1 text-xs text-red-700">{formError.priority}</p>}</div>
                        <div><Label>Plafon internal (kredit)</Label><Input type="number" min={1} value={form.internal_cap} onChange={(e) => setForm({ ...form, internal_cap: e.target.value })} placeholder="wajib bila limit provider tidak terbaca" />{formError.internal_cap && <p className="mt-1 text-xs text-red-700">{formError.internal_cap}</p>}</div>
                        <div><Label>Service Account User ID (opsional)</Label><Input value={form.service_account_user_id} onChange={(e) => setForm({ ...form, service_account_user_id: e.target.value })} placeholder="untuk baca limit key akun layanan" />{formError.service_account_user_id && <p className="mt-1 text-xs text-red-700">{formError.service_account_user_id}</p>}</div>
                        <div><Label>Provider Key ID (opsional)</Label><Input value={form.provider_key_id} onChange={(e) => setForm({ ...form, provider_key_id: e.target.value })} placeholder="key_id dari service account" />{formError.provider_key_id && <p className="mt-1 text-xs text-red-700">{formError.provider_key_id}</p>}</div>
                        <div className="flex items-center gap-2 md:col-span-2">
                            <input id="enabled" type="checkbox" checked={form.enabled} onChange={(e) => setForm({ ...form, enabled: e.target.checked })} className="h-4 w-4" />
                            <label htmlFor="enabled" className="text-sm">Aktifkan key ini setelah ditambahkan</label>
                        </div>
                        <div className="md:col-span-2 flex justify-end">
                            <Button onClick={addKey} disabled={busy === 'add' || !form.label.trim() || !form.token.trim()}>{busy === 'add' ? <><Spinner /> Memeriksa…</> : <><KeyRound className="h-4 w-4" /> Simpan &amp; Verifikasi Baca-Saja</>}</Button>
                        </div>
                    </CardContent>
                </Card>
            )}

            <Card className="mb-5">
                <CardHeader><CardTitle>Daftar Key ({keys.length})</CardTitle><CardDescription>Hanya empat karakter terakhir yang ditampilkan. Saldo paket dihitung sekali per workspace/pool.</CardDescription></CardHeader>
                <CardContent className="space-y-3">
                    {keys.length === 0 && <div className="rounded-xl border border-dashed border-[#034E53]/25 p-6 text-center text-sm text-[#211C2C]/55">Belum ada API key. Tambahkan satu key untuk sinkronisasi suara ElevenLabs.</div>}
                    {keys.map((k: any) => (
                        <div key={k.id} className="rounded-2xl border border-[#034E53]/12 bg-white p-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold text-[#211C2C]">{k.label}</span>
                                        <code className="rounded bg-[#034E53]/8 px-2 py-0.5 text-xs text-[#034E53]">••••{k.masked_suffix}</code>
                                        <Badge className={statusBadge(k.status)}>{k.status}</Badge>
                                        {!k.enabled && <Badge className="border-stone-300 bg-stone-100 text-stone-700">nonaktif</Badge>}
                                        {k.environment && <span className="text-[11px] text-[#211C2C]/50">{k.environment} • prioritas {k.priority}</span>}
                                    </div>
                                    <div className="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-[#211C2C]/60">
                                        <span>Workspace: <strong>{k.workspace ?? '—'}</strong></span>
                                        <span>Plafon lokal: <strong>{k.internal_cap ?? '—'}</strong></span>
                                        <span>Limit provider: <strong>{k.own_limit ?? 'tidak diketahui'}</strong> / pakai <strong>{k.own_used ?? '—'}</strong></span>
                                        <span>Sisa tersedia: <strong>{k.availability?.available != null ? Number(k.availability.available).toLocaleString('id-ID') : '—'}</strong>{k.availability?.unknown ? ' (unknown)' : ''}</span>
                                        <span>Sinkron: {k.sync_at ? `${timeAgo(k.sync_at)} (${formatJakarta(k.sync_at)})` : 'belum'}</span>
                                    </div>
                                    {(k.problem || k.cooldown_until) && (
                                        <div className="mt-1.5 text-[11px] text-amber-800">
                                            {k.problem && <>Masalah: <strong>{k.problem}</strong> </>}
                                            {k.cooldown_until && <>• Cooldown sampai {formatJakarta(k.cooldown_until)}</>}
                                        </div>
                                    )}
                                    {k.service_account_user_id && <div className="mt-1 text-[11px] text-[#211C2C]/45">SA: {k.service_account_user_id} • key id: {k.provider_key_id ?? '—'}</div>}
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <Button size="sm" variant="outline" onClick={() => act(k.id, 'verify')} disabled={busy !== null}>{busy === k.id + 'verify' ? <Spinner /> : <Eye className="h-3.5 w-3.5" />} Uji Baca</Button>
                                    <Button size="sm" variant="outline" onClick={() => act(k.id, 'sync')} disabled={busy !== null}>{busy === k.id + 'sync' ? <Spinner /> : <RefreshCw className="h-3.5 w-3.5" />} Sync</Button>
                                    <Button size="sm" variant="ghost" onClick={() => toggleEnabled(k)} disabled={busy !== null}>{k.enabled ? 'Nonaktifkan' : 'Aktifkan'}</Button>
                                    <Button size="sm" variant="ghost" onClick={() => { setRotateId(rotateId === k.id ? null : k.id); setRotateToken(''); }} disabled={busy !== null}><RotateCcw className="h-3.5 w-3.5" /> Putar Kunci</Button>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <Input
                                    type="number" min={1} placeholder="Plafon lokal baru"
                                    value={editCaps[k.id] ?? (k.internal_cap ?? '')}
                                    onChange={(e) => setEditCaps((m) => ({ ...m, [k.id]: e.target.value }))}
                                    className="h-8 w-40 text-xs"
                                />
                                <Button size="sm" variant="subtle" onClick={() => savePolicy(k.id)} disabled={busy !== null || editCaps[k.id] === undefined}>Simpan Plafon</Button>
                            </div>
                            {rotateId === k.id && (
                                <div className="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3">
                                    <div className="mb-2 text-xs font-semibold text-amber-950">Ganti rahasia dengan key baru. Key baru diverifikasi baca-saja lebih dulu; rahasia lama tidak ditampilkan.</div>
                                    <div className="flex flex-wrap gap-2">
                                        <Input type="password" autoComplete="new-password" value={rotateToken} onChange={(e) => setRotateToken(e.target.value)} placeholder="API key baru" className="min-w-[240px] flex-1" />
                                        <Button size="sm" variant="yellow" onClick={() => rotate(k.id)} disabled={busy !== null || rotateToken.trim().length < 12}>{busy === k.id + 'rotate' ? <Spinner /> : null} Verifikasi &amp; Putar</Button>
                                    </div>
                                </div>
                            )}
                        </div>
                    ))}
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Pool / Workspace ({pools.length})</CardTitle></CardHeader>
                    <CardContent className="space-y-2 text-xs">
                        {pools.length === 0 && <div className="text-[#211C2C]/50">Pool muncul setelah key berhasil diverifikasi.</div>}
                        {pools.map((p: any) => (
                            <div key={p.id} className="rounded-xl border border-[#034E53]/10 bg-white p-3">
                                <div className="font-mono text-[11px] font-semibold text-[#034E53]">{p.workspace}</div>
                                <div className="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-[#211C2C]/60">
                                    <span>Paket: {p.plan_limit ?? '—'} / terpakai {p.plan_used ?? '—'}</span>
                                    <span>Unit: {p.unit}</span><span>Status: {p.status}</span><span>Reset: {formatJakarta(p.reset_at)}</span>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Audit Perubahan</CardTitle><CardDescription>Tanpa rahasia; hanya label, suffix, dan metadata aman.</CardDescription></CardHeader>
                    <CardContent className="max-h-80 space-y-1.5 overflow-auto text-[11px]">
                        {audits.length === 0 && <div className="text-[#211C2C]/50">Belum ada audit.</div>}
                        {audits.map((a: any) => (
                            <div key={a.id} className="rounded-lg border border-[#034E53]/8 bg-white px-2.5 py-1.5">
                                <span className="font-semibold text-[#034E53]">{a.stage}</span> <span className="text-[#211C2C]/45">• {formatJakarta(a.created_at)}</span>
                                <div className="mt-0.5 break-all text-[#211C2C]/60">{JSON.stringify(a.fields)}</div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </AppShell>
    );
}
