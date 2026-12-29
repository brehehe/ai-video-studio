import { Head, useForm } from '@inertiajs/react';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({ email: '', password: '' });
    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };
    return (
        <div className="min-h-screen flex items-center justify-center bg-slate-950 text-slate-100 px-4">
            <Head title="Masuk" />
            <form onSubmit={submit} className="w-full max-w-sm rounded-2xl border border-slate-800 bg-slate-900/70 p-7 shadow-2xl">
                <div className="mb-1 text-xs font-semibold uppercase tracking-[0.2em] text-amber-300">AI Video Studio V6.2</div>
                <h1 className="mb-6 text-2xl font-bold">Buat Animasi 2D & 3D</h1>
                <label className="mb-1 block text-sm text-slate-400">Email</label>
                <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} autoFocus
                    className="mb-4 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 outline-none focus:border-amber-400" />
                <label className="mb-1 block text-sm text-slate-400">Kata sandi</label>
                <input type="password" value={data.password} onChange={(e) => setData('password', e.target.value)}
                    className="mb-4 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 outline-none focus:border-amber-400" />
                {errors.email && <div className="mb-3 rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-300">{errors.email}</div>}
                <button disabled={processing} className="w-full rounded-lg bg-amber-400 px-4 py-2.5 font-semibold text-slate-950 hover:bg-amber-300 disabled:opacity-50">
                    {processing ? 'Memeriksa…' : 'Masuk'}
                </button>
            </form>
        </div>
    );
}
