import { Head, Link, router } from '@inertiajs/react';
import { Sparkles, Clapperboard, FileText, Clock3, Coins, ShieldCheck, ArrowRight, RefreshCw, CheckCircle2, AlertTriangle } from 'lucide-react';
import { motion } from 'framer-motion';
import { useEffect, useMemo, useRef, useState } from 'react';
import AppShell from '../../layouts/AppShell';
import { Alert, Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, Label, Spinner, Textarea } from '../../components/ui';
import { apiFetch, estimateCreditsForText, estimateNarrative, statusColor, timeAgo, uuid } from '../../lib/utils';

const DRAFT_KEY = 'kriukarta.draft.v1';

export default function Create(props: any) {
    const { projects = [], voiceStatus, rateCeiling, costMargin, episodeCeiling, example, catalog } = props;
    const [judul, setJudul] = useState('');
    const [narasi, setNarasi] = useState('');
    const [draftSavedAt, setDraftSavedAt] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const idemRef = useRef<string>(uuid());
    const [hydrated, setHydrated] = useState(false);

    useEffect(() => {
        try {
            const raw = localStorage.getItem(DRAFT_KEY);
            if (raw) {
                const d = JSON.parse(raw);
                setJudul(typeof d.judul === 'string' ? d.judul : '');
                setNarasi(typeof d.narasi === 'string' ? d.narasi : '');
                if (d.saved_at) setDraftSavedAt(d.saved_at);
            }
        } catch {
            /* ignore corrupted draft */
        }
        setHydrated(true);
    }, []);

    useEffect(() => {
        if (!hydrated) return;
        const t = setTimeout(() => {
            try {
                const saved_at = new Date().toISOString();
                localStorage.setItem(DRAFT_KEY, JSON.stringify({ judul, narasi, saved_at }));
                setDraftSavedAt(saved_at);
            } catch {
                /* storage full/private mode */
            }
        }, 600);
        return () => clearTimeout(t);
    }, [judul, narasi, hydrated]);

    useEffect(() => {
        idemRef.current = uuid();
        setErrors({});
        setGeneralError(null);
    }, [judul, narasi]);

    const stats = useMemo(() => estimateNarrative(narasi), [narasi]);
    const estCredits = useMemo(() => {
        if (voiceStatus?.mode !== 'elevenlabs_live') return 0;
        const chars = Math.max(1, narasi.trim().length);
        return estimateCreditsForText(narasi, rateCeiling || 1, costMargin || 0.1);
    }, [narasi, voiceStatus, rateCeiling, costMargin]);
    const live = voiceStatus?.mode === 'elevenlabs_live';
    const canSubmit = judul.trim().length > 0 && narasi.trim().length > 0 && !busy && judul.trim().length <= 100 && narasi.trim().length <= 6000;

    const submit = async () => {
        if (!canSubmit) return;
        setBusy(true);
        setErrors({});
        setGeneralError(null);
        try {
            const data = await apiFetch('/studio/kriukarta/episodes', {
                method: 'POST',
                headers: { 'Idempotency-Key': idemRef.current },
                body: JSON.stringify({ judul: judul.trim(), narasi: narasi.trim() }),
            });
            router.visit(data.episode_url || `/studio/kriukarta/episodes/${data.project_id}`);
        } catch (e: any) {
            if (e?.data?.errors) setErrors(e.data.errors);
            setGeneralError(e?.data?.message || e?.message || 'Gagal mengirim cerita.');
        } finally {
            setBusy(false);
        }
    };

    const fillExample = () => {
        if (!example) return;
        setJudul(example.judul);
        setNarasi(example.narasi);
    };

    return (
        <AppShell active="/studio/kriukarta">
            <Head title="Buat Video" />
            <motion.div initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.25 }}>
                <div className="mb-5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Studio Harian</p>
                        <h1 className="mt-1 text-2xl font-black tracking-tight text-[#034E53] sm:text-3xl">Tulis cerita, dapatkan episode KRIUKARTA</h1>
                        <p className="mt-1 max-w-2xl text-sm leading-relaxed text-[#211C2C]/70">
                            Cukup isi Judul dan Narasi Cerita. Qwen lokal menyutradarai shot, suara dipilih dari kunci &amp; penguncian admin, lalu video 9:16 dirender otomatis di latar belakang.
                        </p>
                    </div>
                    <Button variant="outline" size="sm" onClick={fillExample}>
                        <Sparkles className="h-4 w-4" /> Isi contoh Payung Hemat
                    </Button>
                </div>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(300px,0.9fr)]">
                    <Card className="overflow-hidden">
                        <CardHeader className="bg-[#034E53]/5">
                            <CardTitle className="flex items-center gap-2"><FileText className="h-4 w-4" /> Dua Kolom Wajib</CardTitle>
                            <CardDescription>Judul maksimal 100 karakter • Narasi maksimal 6.000 karakter • bahasa Indonesia natural atau prosa bebas.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 pt-5">
                            {generalError && <Alert tone="error">{generalError}</Alert>}
                            <div>
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="judul">Judul</Label>
                                    <span className={`text-[11px] ${judul.trim().length > 100 ? 'text-red-700 font-bold' : 'text-[#211C2C]/50'}`}>{judul.trim().length}/100</span>
                                </div>
                                <Input
                                    id="judul"
                                    value={judul}
                                    onChange={(e) => setJudul(e.target.value)}
                                    placeholder="Contoh: Payung Hemat Bu Taktik"
                                    maxLength={120}
                                />
                                {errors.judul && <p className="mt-1 text-xs text-red-700">{errors.judul[0]}</p>}
                            </div>
                            <div>
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="narasi">Narasi Cerita</Label>
                                    <span className={`text-[11px] ${narasi.trim().length > 6000 ? 'text-red-700 font-bold' : 'text-[#211C2C]/50'}`}>{narasi.trim().length}/6.000</span>
                                </div>
                                <Textarea
                                    id="narasi"
                                    value={narasi}
                                    onChange={(e) => setNarasi(e.target.value)}
                                    rows={13}
                                    placeholder="Hujan turun di halte. Bu Taktik membuka payung kecil. Nala bertanya, “Bu, kok bagian tengahnya bolong?” Bu Taktik tertawa, “Biar tahu kapan hujannya berhenti!”"
                                    className="min-h-[260px] resize-y text-[15px]"
                                />
                                {errors.narasi && <p className="mt-1 text-xs text-red-700">{errors.narasi[0]}</p>}
                            </div>
                            {errors.input && <Alert tone="error">{errors.input[0]}</Alert>}
                            {errors.idempotency_key && <Alert tone="error">{errors.idempotency_key[0]}</Alert>}

                            <div className="flex flex-col gap-3 border-t border-[#034E53]/10 pt-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="text-[11px] text-[#211C2C]/55">
                                    {draftSavedAt ? <>Draf tersimpan otomatis di peramban • {new Date(draftSavedAt).toLocaleTimeString('id-ID')}</> : 'Draf akan tersimpan otomatis di peramban ini.'}
                                </div>
                                <Button size="lg" variant="yellow" onClick={submit} disabled={!canSubmit} className="min-w-[190px]">
                                    {busy ? <><Spinner /> Mengirim…</> : <><Clapperboard className="h-5 w-5" /> Buat Video</>}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2"><ShieldCheck className="h-4 w-4" /> Status Suara &amp; Biaya</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div className={`flex items-start gap-2 rounded-xl border px-3 py-2.5 ${live ? 'border-emerald-300 bg-emerald-50 text-emerald-950' : voiceStatus?.local_fallback ? 'border-amber-300 bg-amber-50 text-amber-950' : 'border-red-300 bg-red-50 text-red-950'}`}>
                                    {live ? <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" /> : <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />}
                                    <div>
                                        <div className="font-bold">{voiceStatus?.label}</div>
                                        <div className="mt-0.5 text-xs leading-relaxed opacity-80">
                                            {live
                                                ? 'Suara karakter & narator memakai ElevenLabs dengan reservasi kredit aman.'
                                                : voiceStatus?.local_fallback
                                                    ? 'ElevenLabs belum live; video memakai TTS lokal Piper (Omar/Nina) tanpa kredit. Aktifkan key & izin live untuk suara produksi.'
                                                    : 'Belum ada penyedia suara aktif. Buka Kunci ElevenLabs / Studio Suara.'}
                                        </div>
                                    </div>
                                </div>
                                <div className="grid grid-cols-2 gap-2.5">
                                    <div className="rounded-xl bg-[#034E53]/5 p-3">
                                        <div className="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-[#211C2C]/55"><FileText className="h-3.5 w-3.5" /> Kata</div>
                                        <div className="mt-1 text-xl font-black text-[#034E53]">{stats.words}</div>
                                    </div>
                                    <div className="rounded-xl bg-[#034E53]/5 p-3">
                                        <div className="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-[#211C2C]/55"><Clock3 className="h-3.5 w-3.5" /> Perkiraan durasi</div>
                                        <div className="mt-1 text-xl font-black text-[#034E53]">{stats.durationSec || 0} dtk</div>
                                    </div>
                                    <div className="col-span-2 rounded-xl bg-[#034E53]/5 p-3">
                                        <div className="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-[#211C2C]/55"><Coins className="h-3.5 w-3.5" /> Perkiraan kredit</div>
                                        <div className="mt-1 flex items-baseline justify-between gap-2">
                                            <span className="text-xl font-black text-[#034E53]">{live ? `± ${estCredits.toLocaleString('id-ID')} kredit` : '0 kredit (uji lokal)'}</span>
                                            <span className="text-[10px] text-[#211C2C]/50">plafon/episode {episodeCeiling > 0 ? episodeCeiling : '0 (live terkunci)'}</span>
                                        </div>
                                        <p className="mt-1 text-[11px] leading-relaxed text-[#211C2C]/55">Estimasi konservatif = panjang teks × rate × (1 + {Math.round((costMargin || 0.1) * 100)}%) sebelum reservasi aktual.</p>
                                    </div>
                                </div>
                                <div className="text-[11px] leading-relaxed text-[#211C2C]/60">
                                    Katalog: {catalog?.catalog?.version ? `versi ${catalog.catalog.version}` : 'belum diimpor'} • {catalog?.counts?.total ?? 0} file aset • {catalog?.logical?.properties ?? 0} properti • {catalog?.logical?.backgrounds ?? 0} latar.
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Alur Otomatis</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-2.5 text-xs leading-relaxed text-[#211C2C]/75">
                                    {[
                                        'Validasi dua kolom & pecah segmen (prosa, dialog, angka, Rp).',
                                        'Qwen lokal memilih aktor, lokasi, gerak, emosi, benda, efek, kamera.',
                                        'Casting memakai suara terkunci; reservasi kredit hanya untuk segmen yang perlu disintesis.',
                                        'Renderer CPU menyusun animasi rig 2D, audio mix -16 LUFS, takarir, MP4, sampul, storyboard, dan QC.',
                                    ].map((line, i) => (
                                        <li key={i} className="flex gap-2">
                                            <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#034E53] text-[10px] font-bold text-[#FFF9EB]">{i + 1}</span>
                                            <span>{line}</span>
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <section className="mt-8">
                    <div className="mb-3 flex items-center justify-between">
                        <div>
                            <h2 className="text-lg font-black text-[#034E53]">Episode Terbaru</h2>
                            <p className="text-xs text-[#211C2C]/60">Riwayat proyek &amp; revisi. Klik untuk membuka pemutar, progres, dan unduhan.</p>
                        </div>
                        <Button variant="ghost" size="sm" onClick={() => router.visit('/studio/kriukarta/projects')}>Semua proyek <ArrowRight className="h-3.5 w-3.5" /></Button>
                    </div>
                    {projects.length === 0 ? (
                        <Card>
                            <CardContent className="flex flex-col items-center gap-2 py-10 text-center text-sm text-[#211C2C]/55">
                                <Clapperboard className="h-8 w-8 text-[#034E53]/30" />
                                Belum ada episode. Isi Judul dan Narasi di atas lalu tekan <strong>Buat Video</strong>.
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {projects.map((p: any) => (
                                <Link key={p.id} href={`/studio/kriukarta/episodes/${p.id}`} className="group">
                                    <Card className="h-full overflow-hidden transition group-hover:-translate-y-0.5 group-hover:shadow-md">
                                        <div className="flex gap-3 p-3">
                                            <div className="h-24 w-16 shrink-0 overflow-hidden rounded-lg bg-[#034E53]/10">
                                                {p.poster_url ? <img src={p.poster_url} alt="" className="h-full w-full object-cover" /> : <div className="flex h-full w-full items-center justify-center text-[#034E53]/40"><Clapperboard className="h-6 w-6" /></div>}
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <div className="line-clamp-2 text-sm font-bold text-[#211C2C]">{p.title}</div>
                                                <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                                    <Badge className={statusColor(p.status)}>{p.status_label}</Badge>
                                                    {p.revision_no && <span className="text-[10px] text-[#211C2C]/50">rev {p.revision_no}</span>}
                                                </div>
                                                {p.status !== 'ready' && p.status !== 'cancelled' && (
                                                    <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-[#034E53]/10"><div className="h-full bg-[#034E53]" style={{ width: `${p.progress}%` }} /></div>
                                                )}
                                                <div className="mt-1.5 text-[10px] text-[#211C2C]/50">{timeAgo(p.updated_at)}</div>
                                            </div>
                                        </div>
                                    </Card>
                                </Link>
                            ))}
                        </div>
                    )}
                </section>
            </motion.div>
        </AppShell>
    );
}
