import { Head, router } from '@inertiajs/react';
import { Image as ImageIcon, RefreshCw, Search, CheckCircle2, XCircle, FileAudio, FileText } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import AppShell from '../../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, Spinner } from '../../../components/ui';
import { apiFetch, formatBytes } from '../../../lib/utils';

export default function Assets({ summary, check, assets = [], extensions = [], q = '', kind = '', kinds = {} }: any) {
    const [query, setQuery] = useState(q);
    const [selectedKind, setSelectedKind] = useState(kind);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const logical = summary?.logical ?? {};
    const counts = summary?.counts ?? {};

    const search = (e: FormEvent) => {
        e.preventDefault();
        router.get('/studio/kriukarta/admin/assets', { q: query, kind: selectedKind }, { preserveState: true, preserveScroll: true });
    };

    const reindex = async () => {
        setBusy(true); setError(null); setNotice(null);
        try {
            const res = await apiFetch('/studio/kriukarta/admin/assets/reindex', { method: 'POST', body: JSON.stringify({}) });
            setNotice(`Reindex selesai: ${res.result.assets} file, ${res.result.characters} karakter. Pemeriksaan: ${res.check?.ok ? 'LOLOS' : 'GAGAL'}.`);
            window.location.reload();
        } catch (e: any) {
            setError(e?.data?.message || e?.message || 'Reindex gagal.');
        } finally { setBusy(false); }
    };

    return (
        <AppShell active="/studio/kriukarta/admin/assets">
            <Head title="Katalog Aset" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Administrator</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Katalog Aset KRIUKARTA</h1>
                    <p className="text-sm text-[#211C2C]/65">Versi {summary?.catalog?.version ?? '—'} • {counts.total ?? 0} file terindeks • manifest SHA-256 {String(summary?.catalog?.manifest_hash ?? '').slice(0, 16)}…</p>
                </div>
                <Button variant="outline" size="sm" onClick={reindex} disabled={busy}>{busy ? <Spinner /> : <RefreshCw className="h-4 w-4" />} Reindex Aman (idempoten)</Button>
            </div>

            {error && <Alert tone="error" className="mb-4">{error}</Alert>}
            {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}

            <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {[
                    ['File total', counts.total ?? 0, '6.979 termasuk manifest'],
                    ['Warga', logical.people ?? 0, '25 tokoh manusia'],
                    ['Satwa', logical.pets ?? 0, '5 hewan'],
                    ['Properti', logical.props ?? 0, '350 benda × png/svg'],
                    ['Efek', logical.effects ?? 0, '50 efek komik'],
                    ['Latar', logical.backgrounds ?? 0, `${logical.locations ?? 54} lokasi × ${logical.weathers ?? 6}`],
                ].map(([label, value, sub]) => (
                    <Card key={String(label)}><CardContent className="py-3"><div className="text-[10px] font-bold uppercase tracking-wide text-[#211C2C]/45">{label}</div><div className="mt-0.5 text-xl font-black text-[#034E53]">{value}</div><div className="text-[10px] text-[#211C2C]/45">{sub}</div></CardContent></Card>
                ))}
            </div>

            {extensions.length > 0 && (
                <Card className="mb-4">
                    <CardHeader>
                        <CardTitle>Aset Ekstensi Otomatis ({extensions.length})</CardTitle>
                        <CardDescription>Dibuat prosedural dari naskah (mis. keluarga payung multi-kondisi &amp; permen) memakai warna/garis aset asli; tersimpan di storage privat per tim.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
                            {extensions.map((e: any) => (
                                <a key={e.id} href={e.url} target="_blank" rel="noreferrer" className="overflow-hidden rounded-xl border border-[#034E53]/10 bg-white transition hover:border-[#034E53]/40">
                                    <div className="flex h-24 items-center justify-center bg-[#034E53]/5 p-1">
                                        <img src={e.url} alt={e.label} className="h-full w-full object-contain" loading="lazy" />
                                    </div>
                                    <div className="p-2 text-[10px]">
                                        <div className="truncate font-bold text-[#211C2C]">{e.label || e.state}</div>
                                        <div className="truncate font-mono text-[#211C2C]/45">{e.family}/{e.state}</div>
                                    </div>
                                </a>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            )}

            <div className="mb-4 grid gap-4 lg:grid-cols-[1.1fr_0.9fr]">
                <Card>
                    <CardHeader><CardTitle>Cari &amp; Jelajahi Aset</CardTitle><CardDescription>Pencarian slug/nama/logical_id. Hanya menampilkan hingga 120 hasil pertama; gunakan filter jenis.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={search} className="flex flex-wrap gap-2">
                            <div className="relative min-w-[200px] flex-1">
                                <Search className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-[#211C2C]/35" />
                                <Input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="jebri, payung, halte, ceria-01…" className="pl-9" />
                            </div>
                            <select value={selectedKind} onChange={(e) => setSelectedKind(e.target.value)} className="h-10 rounded-xl border border-[#034E53]/25 bg-white px-3 text-xs">
                                <option value="">Semua jenis ({Object.keys(kinds).length})</option>
                                {Object.entries(kinds).map(([k, n]) => <option key={k} value={k}>{k} ({String(n)})</option>)}
                            </select>
                            <Button type="submit">Cari</Button>
                        </form>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Pemeriksaan Keutuhan</CardTitle><CardDescription>{check?.ok ? 'Semua pemeriksaan lolos.' : 'Ada pemeriksaan yang gagal.'}</CardDescription></CardHeader>
                    <CardContent className="max-h-64 space-y-1 overflow-auto text-[11px]">
                        {Object.entries(check?.checks ?? {}).map(([name, row]: any) => (
                            <div key={name} className="flex items-center justify-between gap-2 rounded-lg border border-[#034E53]/8 bg-white px-2.5 py-1.5">
                                <span className="flex items-center gap-1.5 font-semibold text-[#211C2C]/75">{row.ok ? <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" /> : <XCircle className="h-3.5 w-3.5 text-red-600" />}{name}</span>
                                <span className="text-[#211C2C]/50">exp {String(row.expected).slice(0, 14)} • act {String(row.actual).slice(0, 14)}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle>Hasil ({assets.length})</CardTitle><CardDescription>Klik file media untuk membuka pratinjau di tab baru (terautentikasi).</CardDescription></CardHeader>
                <CardContent>
                    {assets.length === 0 ? (
                        <div className="py-10 text-center text-sm text-[#211C2C]/50">Tidak ada aset yang cocok{q ? ` untuk “${q}”` : ''}.</div>
                    ) : (
                        <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            {assets.map((a: any) => (
                                <div key={a.id} className="overflow-hidden rounded-xl border border-[#034E53]/10 bg-white">
                                    <div className="flex h-32 items-center justify-center bg-[#034E53]/5">
                                        {a.url && ['png', 'jpg', 'jpeg', 'webp'].includes(a.ext) ? (
                                            <a href={a.url} target="_blank" rel="noreferrer" className="block h-full w-full"><img src={a.url} alt={a.logical_id} className="h-full w-full object-contain p-1" loading="lazy" /></a>
                                        ) : a.url && ['wav', 'mp3'].includes(a.ext) ? (
                                            <div className="w-full px-2.5"><FileAudio className="mx-auto mb-1 h-6 w-6 text-[#034E53]/40" /><audio controls preload="none" src={a.url} className="h-8 w-full" /></div>
                                        ) : a.url && a.ext === 'svg' ? (
                                            <a href={a.url} target="_blank" rel="noreferrer" className="block h-full w-full"><img src={a.url} alt={a.logical_id} className="h-full w-full object-contain p-1" loading="lazy" /></a>
                                        ) : (
                                            <FileText className="h-8 w-8 text-[#034E53]/25" />
                                        )}
                                    </div>
                                    <div className="space-y-1 p-2.5 text-[11px]">
                                        <div className="flex items-center gap-1.5">
                                            <Badge className="border-[#034E53]/20 bg-[#034E53]/5 text-[#034E53]">{a.kind}</Badge>
                                            <span className="text-[#211C2C]/45">{a.ext} • {formatBytes(a.bytes)}</span>
                                        </div>
                                        <div className="break-all font-semibold text-[#211C2C]">{a.logical_id}</div>
                                        <div className="break-all text-[10px] text-[#211C2C]/45">{a.relative_path}</div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppShell>
    );
}
