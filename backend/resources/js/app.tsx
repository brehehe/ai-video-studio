import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';

createInertiaApp({
    title: (title) => (title ? `${title} — Kriukarta Auto Studio` : 'Kriukarta Auto Studio'),
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.tsx');
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Halaman tidak ditemukan: ${name}`);
        }
        return loader().then((mod: any) => mod.default as ComponentType);
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#FFCB34',
    },
});
