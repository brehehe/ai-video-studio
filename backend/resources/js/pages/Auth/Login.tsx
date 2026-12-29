import { Head, router } from '@inertiajs/react';
import { Lock, Mail, Clapperboard } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, Card, CardContent, Input, Label } from '../../components/ui';

export default function Login() {
    const [email, setEmail] = useState('owner@studio.local');
    const [password, setPassword] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        router.post('/login', { email, password }, {
            onError: (err) => setErrors(err as Record<string, string>),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-[radial-gradient(circle_at_top,#fff3cf_0,#FFF9EB_45%,#e8f1ef_100%)] px-4 py-10">
            <Head title="Masuk" />
            <div className="w-full max-w-md">
                <div className="mb-6 text-center">
                    <div className="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-2xl bg-[#034E53] text-[#FFCB34] shadow-lg">
                        <Clapperboard className="h-8 w-8" />
                    </div>
                    <h1 className="text-2xl font-black tracking-tight text-[#034E53]">KRIUKARTA AUTO STUDIO</h1>
                    <p className="mt-1 text-sm text-[#211C2C]/65">Kotanya kecil, dramanya nggak selesai-selesai.</p>
                </div>
                <Card className="bg-white/90">
                    <CardContent className="pt-6">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <Label htmlFor="email">Email pemilik</Label>
                                <div className="relative">
                                    <Mail className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-[#211C2C]/40" />
                                    <Input id="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="pl-9" autoComplete="username" required />
                                </div>
                                {errors.email && <p className="mt-1 text-xs text-red-700">{errors.email}</p>}
                            </div>
                            <div>
                                <Label htmlFor="password">Kata sandi</Label>
                                <div className="relative">
                                    <Lock className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-[#211C2C]/40" />
                                    <Input id="password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} className="pl-9" autoComplete="current-password" required autoFocus />
                                </div>
                                {errors.password && <p className="mt-1 text-xs text-red-700">{errors.password}</p>}
                            </div>
                            <Button type="submit" size="lg" className="w-full" disabled={busy}>
                                {busy ? 'Memeriksa…' : 'Masuk ke Studio'}
                            </Button>
                        </form>
                        <p className="mt-4 text-center text-[11px] leading-relaxed text-[#211C2C]/50">
                            Panel privat pemilik studio. Semua kunci API dikelola di menu Kunci ElevenLabs dan tidak pernah ditampilkan kembali.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
