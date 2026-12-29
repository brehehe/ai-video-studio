import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from '../lib/utils';

const buttonVariants = cva(
    'inline-flex items-center justify-center gap-2 rounded-xl text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#034E53] focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50',
    {
        variants: {
            variant: {
                primary: 'bg-[#034E53] text-[#FFF9EB] hover:bg-[#02393d] shadow-sm',
                yellow: 'bg-[#FFCB34] text-[#211C2C] hover:bg-[#f2b91f] shadow-sm',
                outline: 'border border-[#034E53]/30 bg-white/70 text-[#211C2C] hover:bg-[#034E53]/5',
                ghost: 'text-[#211C2C] hover:bg-[#034E53]/10',
                danger: 'bg-red-700 text-white hover:bg-red-800',
                subtle: 'bg-[#034E53]/10 text-[#034E53] hover:bg-[#034E53]/15',
            },
            size: {
                sm: 'h-8 px-3 text-xs',
                md: 'h-10 px-4',
                lg: 'h-12 px-6 text-base',
                icon: 'h-9 w-9 p-0',
            },
        },
        defaultVariants: { variant: 'primary', size: 'md' },
    },
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {}

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
    ({ className, variant, size, ...props }, ref) => (
        <button ref={ref} className={cn(buttonVariants({ variant, size }), className)} {...props} />
    ),
);
Button.displayName = 'Button';

export function Card({ className, children, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return (
        <div className={cn('rounded-2xl border border-[#034E53]/15 bg-white/85 shadow-sm backdrop-blur-sm', className)} {...props}>
            {children}
        </div>
    );
}

export function CardHeader({ className, children, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('flex flex-col gap-1 border-b border-[#034E53]/10 px-5 py-4', className)} {...props}>{children}</div>;
}

export function CardTitle({ className, children, ...props }: React.HTMLAttributes<HTMLHeadingElement>) {
    return <h2 className={cn('text-base font-bold text-[#034E53]', className)} {...props}>{children}</h2>;
}

export function CardDescription({ className, children, ...props }: React.HTMLAttributes<HTMLParagraphElement>) {
    return <p className={cn('text-xs leading-relaxed text-[#211C2C]/70', className)} {...props}>{children}</p>;
}

export function CardContent({ className, children, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('px-5 py-4', className)} {...props}>{children}</div>;
}

export const Input = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement>>(
    ({ className, ...props }, ref) => (
        <input
            ref={ref}
            className={cn('h-10 w-full rounded-xl border border-[#034E53]/25 bg-white px-3 text-sm text-[#211C2C] shadow-inner outline-none placeholder:text-[#211C2C]/40 focus:border-[#034E53] focus:ring-2 focus:ring-[#034E53]/15 disabled:opacity-60', className)}
            {...props}
        />
    ),
);
Input.displayName = 'Input';

export const Textarea = React.forwardRef<HTMLTextAreaElement, React.TextareaHTMLAttributes<HTMLTextAreaElement>>(
    ({ className, ...props }, ref) => (
        <textarea
            ref={ref}
            className={cn('w-full rounded-xl border border-[#034E53]/25 bg-white px-3 py-2.5 text-sm leading-relaxed text-[#211C2C] shadow-inner outline-none placeholder:text-[#211C2C]/40 focus:border-[#034E53] focus:ring-2 focus:ring-[#034E53]/15 disabled:opacity-60', className)}
            {...props}
        />
    ),
);
Textarea.displayName = 'Textarea';

export function Badge({ className, children, ...props }: React.HTMLAttributes<HTMLSpanElement>) {
    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full border border-transparent px-2.5 py-0.5 text-[11px] font-semibold', className)} {...props}>
            {children}
        </span>
    );
}

export function Progress({ value, className }: { value: number; className?: string }) {
    return (
        <div className={cn('h-2.5 w-full overflow-hidden rounded-full bg-[#034E53]/10', className)} role="progressbar" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100}>
            <div className="h-full rounded-full bg-gradient-to-r from-[#034E53] to-[#18ada2] transition-all duration-500" style={{ width: `${Math.max(0, Math.min(100, value))}%` }} />
        </div>
    );
}

export function Label({ className, children, ...props }: React.LabelHTMLAttributes<HTMLLabelElement>) {
    return <label className={cn('mb-1.5 block text-xs font-bold uppercase tracking-wide text-[#034E53]', className)} {...props}>{children}</label>;
}

export function Alert({ tone = 'info', className, children }: { tone?: 'info' | 'warning' | 'error' | 'success'; className?: string; children: React.ReactNode }) {
    const tones: Record<string, string> = {
        info: 'border-sky-300 bg-sky-50 text-sky-950',
        warning: 'border-amber-300 bg-amber-50 text-amber-950',
        error: 'border-red-300 bg-red-50 text-red-950',
        success: 'border-emerald-300 bg-emerald-50 text-emerald-950',
    };
    return <div className={cn('rounded-xl border px-4 py-3 text-sm leading-relaxed', tones[tone], className)}>{children}</div>;
}

export function Spinner({ className }: { className?: string }) {
    return <span className={cn('inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent', className)} aria-hidden />;
}
