import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function csrfToken(): string {
    const meta = document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null;
    return meta?.content ?? '';
}

export async function apiFetch<T = any>(url: string, options: RequestInit = {}): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
        ...(options.headers as Record<string, string> | undefined),
    };
    if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
        headers['Content-Type'] = 'application/json';
    }
    const res = await fetch(url, { ...options, headers, credentials: 'same-origin' });
    const text = await res.text();
    let data: any = null;
    try {
        data = text ? JSON.parse(text) : null;
    } catch {
        data = { message: text };
    }
    if (!res.ok) {
        const err: any = new Error(data?.message || data?.error || `HTTP ${res.status}`);
        err.status = res.status;
        err.data = data;
        throw err;
    }
    return data as T;
}

export function uuid(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

export function formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined) return '—';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function formatJakarta(iso: string | null | undefined): string {
    if (!iso) return '—';
    try {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            timeZoneName: 'short',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

export function timeAgo(iso: string | null | undefined): string {
    if (!iso) return '—';
    const diff = Math.max(0, Date.now() - new Date(iso).getTime());
    const m = Math.floor(diff / 60000);
    if (m < 1) return 'baru saja';
    if (m < 60) return `${m} menit lalu`;
    const h = Math.floor(m / 60);
    if (h < 24) return `${h} jam lalu`;
    return `${Math.floor(h / 24)} hari lalu`;
}

export function estimateNarrative(text: string): { chars: number; words: number; durationSec: number; sentences: number } {
    const trimmed = text.trim();
    const words = trimmed ? trimmed.split(/\s+/).length : 0;
    const sentences = trimmed ? (trimmed.match(/[.!?…]+/g) || []).length || 1 : 0;
    // ~2.3 words/second + short dramatic pauses (~0.25s per sentence) + lead/tail
    const durationSec = words === 0 ? 0 : Math.max(2, Math.round((words / 2.3 + sentences * 0.25 + 0.8) * 10) / 10);
    return { chars: trimmed.length, words, sentences, durationSec };
}

export function estimateCreditsForText(text: string, rate: number, margin: number): number {
    const trimmed = text.trim();
    if (!trimmed) return 0;
    return Math.max(1, Math.ceil(trimmed.length * rate * (1 + margin)));
}

export const STATUS_ORDER = [
    'queued', 'validating', 'planning', 'casting', 'budgeting', 'synthesizing', 'timing',
    'animating', 'mixing', 'encoding', 'verifying', 'ready',
];

export function statusColor(status: string): string {
    if (status === 'ready') return 'bg-emerald-100 text-emerald-900 border-emerald-300';
    if (status === 'failed') return 'bg-red-100 text-red-900 border-red-300';
    if (status === 'cancelled') return 'bg-stone-200 text-stone-700 border-stone-300';
    if (status.startsWith('waiting')) return 'bg-amber-100 text-amber-950 border-amber-300';
    if (status === 'retry_scheduled') return 'bg-orange-100 text-orange-900 border-orange-300';
    return 'bg-sky-100 text-sky-900 border-sky-300';
}
