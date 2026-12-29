import { Link, router, usePage } from '@inertiajs/react';
import { Clapperboard, FolderOpen, Image, KeyRound, Mic2, Activity, Gauge, LogOut, Menu, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '../components/ui';
import { cn } from '../lib/utils';

type NavItem = { href: string; label: string; icon: any; admin?: boolean };

const navItems: NavItem[] = [
    { href: '/studio/kriukarta', label: 'Buat Video', icon: Clapperboard },
    { href: '/studio/kriukarta/projects', label: 'Proyek', icon: FolderOpen },
    { href: '/studio/kriukarta/admin/assets', label: 'Aset', icon: Image, admin: true },
    { href: '/studio/kriukarta/admin/voices', label: 'Studio Suara', icon: Mic2, admin: true },
    { href: '/studio/kriukarta/admin/keys', label: 'Kunci ElevenLabs', icon: KeyRound, admin: true },
    { href: '/studio/kriukarta/admin/usage', label: 'Kuota', icon: Gauge, admin: true },
    { href: '/studio/kriukarta/admin/health', label: 'Operasi', icon: Activity, admin: true },
];

export default function AppShell({ children, active }: { children: ReactNode; active?: string }) {
    const page = usePage<any>();
    const { auth, flash, kriukarta } = page.props ?? {};
    const isAdmin = !!auth?.isAdmin;
    const [open, setOpen] = useState(false);
    const url = page.url || '';
    const isActive = (href: string) => {
        if (href === '/studio/kriukarta') return url === href || url.startsWith('/studio/kriukarta/episodes');
        return url.startsWith(href);
    };

    return (
        <div className="min-h-screen bg-[radial-gradient(circle_at_top_left,#fff3cf_0,#FFF9EB_38%,#f6f1e2_100%)]">
            <header className="sticky top-0 z-40 border-b border-[#034E53]/15 bg-[#FFF9EB]/95 backdrop-blur">
                <div className="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
                    <Link href="/studio/kriukarta" className="flex items-center gap-2 shrink-0">
                        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#034E53] text-[#FFCB34] font-black text-lg">K</span>
                        <span className="leading-tight">
                            <span className="block text-sm font-black tracking-tight text-[#034E53]">KRIUKARTA</span>
                            <span className="block text-[10px] font-semibold uppercase tracking-widest text-[#211C2C]/60">Auto Studio</span>
                        </span>
                    </Link>
                    <nav className="ml-3 hidden flex-1 items-center gap-1 lg:flex">
                        {navItems.filter((i) => !i.admin || isAdmin).map((item) => {
                            const Icon = item.icon;
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold transition',
                                        isActive(item.href) ? 'bg-[#034E53] text-[#FFF9EB]' : 'text-[#211C2C]/75 hover:bg-[#034E53]/10 hover:text-[#034E53]',
                                    )}
                                >
                                    <Icon className="h-3.5 w-3.5" />
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>
                    <div className="ml-auto flex items-center gap-2">
                        {kriukarta?.tts_label && (
                            <span className="hidden rounded-full border border-[#034E53]/20 bg-white/70 px-2.5 py-1 text-[10px] font-semibold text-[#034E53] xl:inline">
                                {kriukarta.tts_label}
                            </span>
                        )}
                        <span className="hidden text-right text-[11px] leading-tight text-[#211C2C]/70 md:block">
                            <span className="block font-semibold text-[#211C2C]">{auth?.user?.name}</span>
                            <span>{auth?.user?.email}</span>
                        </span>
                        <Button variant="ghost" size="icon" title="Keluar" onClick={() => router.post('/logout')}>
                            <LogOut className="h-4 w-4" />
                        </Button>
                        <Button variant="outline" size="icon" className="lg:hidden" onClick={() => setOpen((v) => !v)} aria-label="Menu">
                            {open ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}
                        </Button>
                    </div>
                </div>
                {open && (
                    <div className="border-t border-[#034E53]/10 bg-[#FFF9EB] px-4 py-2 lg:hidden">
                        <div className="grid grid-cols-2 gap-1">
                            {navItems.filter((i) => !i.admin || isAdmin).map((item) => (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    onClick={() => setOpen(false)}
                                    className={cn('rounded-lg px-3 py-2 text-xs font-semibold', isActive(item.href) ? 'bg-[#034E53] text-[#FFF9EB]' : 'text-[#211C2C]/80 hover:bg-[#034E53]/10')}
                                >
                                    {item.label}
                                </Link>
                            ))}
                        </div>
                    </div>
                )}
            </header>
            <main className="mx-auto w-full max-w-6xl px-4 py-6">
                {flash?.success && (
                    <div className="mb-4 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-950">{flash.success}</div>
                )}
                {flash?.error && (
                    <div className="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-950">{flash.error}</div>
                )}
                {children}
            </main>
            <footer className="mx-auto max-w-6xl px-4 pb-8 pt-4 text-center text-[11px] text-[#211C2C]/45">
                Kriukarta Auto Studio • {kriukarta?.width ?? 720}×{kriukarta?.height ?? 1280} @ {kriukarta?.fps ?? 24} fps • Qwen lokal • ElevenLabs multi-key • FFmpeg
            </footer>
        </div>
    );
}
