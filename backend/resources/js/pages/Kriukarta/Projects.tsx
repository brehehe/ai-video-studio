import { Head, Link, router } from '@inertiajs/react';
import { Clapperboard, FolderOpen } from 'lucide-react';
import AppShell from '../../layouts/AppShell';
import { Badge, Card, CardContent, Button } from '../../components/ui';
import { statusColor, timeAgo } from '../../lib/utils';

export default function Projects({ projects }: any) {
    const rows = projects?.data ?? [];
    return (
        <AppShell active="/studio/kriukarta/projects">
            <Head title="Proyek" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-[#034E53]/70">Riwayat</p>
                    <h1 className="text-2xl font-black text-[#034E53]">Proyek &amp; Revisi</h1>
                    <p className="text-sm text-[#211C2C]/65">Semua episode milik tim ini. Buka proyek untuk memutar hasil, melanjutkan, atau membuat revisi baru.</p>
                </div>
                <Button variant="yellow" onClick={() => router.visit('/studio/kriukarta')}><Clapperboard className="h-4 w-4" /> Buat Video Baru</Button>
            </div>
            {rows.length === 0 ? (
                <Card><CardContent className="py-12 text-center text-sm text-[#211C2C]/55"><FolderOpen className="mx-auto mb-2 h-8 w-8 text-[#034E53]/30" /> Belum ada proyek.</CardContent></Card>
            ) : (
                <div className="grid gap-4 md:grid-cols-2">
                    {rows.map((p: any) => (
                        <Card key={p.id} className="overflow-hidden">
                            <CardContent className="flex gap-4">
                                <Link href={`/studio/kriukarta/episodes/${p.id}`} className="block h-32 w-20 shrink-0 overflow-hidden rounded-xl bg-[#034E53]/10">
                                    {p.poster_url ? <img src={p.poster_url} alt="" className="h-full w-full object-cover" /> : <div className="flex h-full items-center justify-center text-[#034E53]/35"><Clapperboard className="h-7 w-7" /></div>}
                                </Link>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Link href={`/studio/kriukarta/episodes/${p.id}`} className="line-clamp-1 font-bold text-[#211C2C] hover:text-[#034E53]">{p.title}</Link>
                                        <Badge className={statusColor(p.status)}>{p.status_label}</Badge>
                                    </div>
                                    <div className="mt-1 text-[11px] text-[#211C2C]/50">Terakhir {timeAgo(p.updated_at)} • {p.revisions?.length ?? 0} revisi ditampilkan</div>
                                    <div className="mt-2 space-y-1">
                                        {(p.revisions ?? []).map((r: any) => (
                                            <Link key={r.id} href={`/studio/kriukarta/episodes/${p.id}?revision=${r.id}`} className="flex items-center justify-between rounded-lg bg-[#034E53]/5 px-2.5 py-1.5 text-[11px] hover:bg-[#034E53]/10">
                                                <span className="font-semibold text-[#034E53]">Rev {r.revision_no} · {r.title}</span>
                                                <span className="text-[#211C2C]/55">{r.status_label}</span>
                                            </Link>
                                        ))}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}
            {projects?.links && projects.links.length > 3 && (
                <div className="mt-4 flex flex-wrap gap-1.5">
                    {projects.links.map((l: any, i: number) => l.url ? (
                        <button key={i} onClick={() => router.visit(l.url)} disabled={!l.url} className={`rounded-lg border px-3 py-1.5 text-xs font-semibold ${l.active ? 'border-[#034E53] bg-[#034E53] text-white' : 'border-[#034E53]/20 bg-white text-[#034E53]'}`} dangerouslySetInnerHTML={{ __html: l.label }} />
                    ) : null)}
                </div>
            )}
        </AppShell>
    );
}
