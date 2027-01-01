import { useShared } from '@/lib/shared';
import { Link } from '@inertiajs/react';
import { Check, CircleAlert, X } from 'lucide-react';
import { type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes, useEffect, useId, useRef, useState } from 'react';

type Kind = 'main' | 'line' | 'clear' | 'risk';
export const cx = (...c: (string | false | undefined)[]) => c.filter(Boolean).join(' ');

export function Button({ kind = 'main', small, busy, className, children, ...rest }: ButtonHTMLAttributes<HTMLButtonElement> & { kind?: Kind; small?: boolean; busy?: boolean }) {
    return (
        <button type="button" {...rest} disabled={rest.disabled || busy} aria-busy={busy || undefined} className={cx('btn', `btn-${kind}`, small && 'btn-sm', className)}>
            {busy ? 'Please wait…' : children}
        </button>
    );
}

export function ButtonLink({ kind = 'main', small, href, className, children }: { kind?: Kind; small?: boolean; href: string; className?: string; children: ReactNode }) {
    const c = cx('btn', `btn-${kind}`, small && 'btn-sm', className);
    return /^(#|mailto:|https?:)/.test(href) ? <a href={href} className={c}>{children}</a> : <Link href={href} className={c}>{children}</Link>;
}

type Common = { label: string; help?: ReactNode; error?: string; optional?: boolean };
function Wrap({ id, label, help, error, optional, children }: Common & { id: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="mb-1 block font-semibold">{label}{optional && <span className="font-normal text-muted"> (optional)</span>}</label>
            {help && <p id={`${id}-h`} className="mb-1.5 text-sm text-muted">{help}</p>}
            {children}
            {error && <p id={`${id}-e`} className="mt-1.5 flex gap-1.5 text-sm font-medium text-red"><CircleAlert size={17} className="mt-0.5 shrink-0" aria-hidden />{error}</p>}
        </div>
    );
}
const aria = (id: string, p: Common) => ({ id, 'aria-invalid': !!p.error, 'aria-describedby': cx(p.help ? `${id}-h` : '', p.error ? `${id}-e` : '') || undefined });

export function Field({ label, help, error, optional, before, after, className, ...rest }: Common & InputHTMLAttributes<HTMLInputElement> & { before?: string; after?: string }) {
    const auto = useId();
    const p = { label, help, error, optional };
    const id = rest.id ?? auto;
    return (
        <Wrap id={id} {...p}>
            <span className="relative block">
                {before && <span className="absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" aria-hidden>{before}</span>}
                <input {...rest} {...aria(id, p)} className={cx('field', before && 'pl-8', after && (after.length < 3 ? 'pr-9' : 'pr-20'), className)} />
                {after && <span className="absolute top-1/2 right-3.5 -translate-y-1/2 text-muted" aria-hidden>{after}</span>}
            </span>
        </Wrap>
    );
}

export function Area({ label, help, error, optional, ...rest }: Common & TextareaHTMLAttributes<HTMLTextAreaElement>) {
    const auto = useId();
    const p = { label, help, error, optional };
    const id = rest.id ?? auto;
    return <Wrap id={id} {...p}><textarea rows={4} {...rest} {...aria(id, p)} className="field" /></Wrap>;
}

export function Select({ label, help, error, optional, children, ...rest }: Common & SelectHTMLAttributes<HTMLSelectElement>) {
    const auto = useId();
    const p = { label, help, error, optional };
    const id = rest.id ?? auto;
    return <Wrap id={id} {...p}><select {...rest} {...aria(id, p)} className="field pr-9">{children}</select></Wrap>;
}

export function Tick({ children, error, ...rest }: InputHTMLAttributes<HTMLInputElement> & { children: ReactNode; error?: string }) {
    const id = useId();
    return (
        <div>
            <label htmlFor={id} className="flex min-h-11 items-start gap-3 py-2">
                <input id={id} type="checkbox" {...rest} aria-invalid={!!error} aria-describedby={error ? `${id}-e` : undefined} className="mt-0.5 size-5 shrink-0 accent-blue" />
                <span>{children}</span>
            </label>
            {error && <p id={`${id}-e`} className="text-sm font-medium text-red">{error}</p>}
        </div>
    );
}

const tones = { plain: 'bg-[#e9eef6] text-[#33435e]', good: 'bg-green-wash text-green', warn: 'bg-gold-wash text-gold-deep', bad: 'bg-red-wash text-red', info: 'bg-blue-wash text-blue' };
export function Tag({ tone = 'plain', children }: { tone?: keyof typeof tones; children: ReactNode }) {
    return <span className={cx('tag', tones[tone])}>{children}</span>;
}

export function Brackets({ children, className }: { children: ReactNode; className?: string }) {
    return <div className={cx('brackets', className)}><i /><i /><i /><i />{children}</div>;
}

export function Logo({ on = 'dark', className = 'h-10' }: { on?: 'dark' | 'light'; className?: string }) {
    const { brand } = useShared();
    return <img src={on === 'dark' ? brand.onDark : brand.onLight} alt={brand.name} width={163} height={40} className={cx('w-auto', className)} />;
}

/** "your" with "our" in gold, as agreed for the brand. */
export function Slogan({ className }: { className?: string }) {
    const { brand } = useShared();
    return <span className={cx('font-display font-medium', className)}>{brand.slogan.split(/(your)/i).map((p, i) => (/^your$/i.test(p) ? <span key={i}>{p[0]}<span className="text-gold">{p.slice(1)}</span></span> : p))}</span>;
}

export function Dialog({ open, onClose, title, children, wide }: { open: boolean; onClose: () => void; title: string; children: ReactNode; wide?: boolean }) {
    const ref = useRef<HTMLDialogElement>(null);
    const id = useId();
    useEffect(() => {
        const d = ref.current;
        if (!d) return;
        if (open && !d.open) d.showModal();
        if (!open && d.open) d.close();
    }, [open]);
    return (
        <dialog ref={ref} aria-labelledby={id} onClose={onClose} className={cx('m-auto max-h-[92dvh] w-[calc(100%-2rem)] rounded-box p-0 text-ink', wide ? 'max-w-3xl' : 'max-w-lg')}>
            {open && (
                <div className="p-5 sm:p-7">
                    <div className="mb-5 flex items-start justify-between gap-4">
                        <h2 id={id} className="text-xl">{title}</h2>
                        <button type="button" onClick={onClose} className="-m-2 grid size-11 shrink-0 place-items-center rounded-ctl hover:bg-wash" aria-label="Close"><X size={22} /></button>
                    </div>
                    {children}
                </div>
            )}
        </dialog>
    );
}

/** One place for "it worked" and "it did not". Errors stay until closed. */
export function Notice() {
    const { flash } = useShared();
    const [hidden, setHidden] = useState(0);
    const text = flash.error ?? flash.success;
    useEffect(() => {
        if (!flash.success || flash.error) return;
        const t = setTimeout(() => setHidden(flash.at), 7000);
        return () => clearTimeout(t);
    }, [flash.at, flash.success, flash.error]);
    return (
        <div aria-live={flash.error ? 'assertive' : 'polite'} className="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex justify-center">
            {text && hidden !== flash.at && (
                <div className={cx('on-dark pointer-events-auto flex max-w-xl items-start gap-3 rounded-box px-4 py-3 text-white shadow-lg', flash.error ? 'bg-red' : 'bg-navy')}>
                    {flash.error ? <CircleAlert className="mt-0.5 shrink-0" size={20} aria-hidden /> : <Check className="mt-0.5 shrink-0 text-gold" size={20} aria-hidden />}
                    <span>{text}</span>
                    <button type="button" aria-label="Close message" onClick={() => setHidden(flash.at)} className="-my-2 -mr-2 grid size-10 shrink-0 place-items-center"><X size={18} /></button>
                </div>
            )}
        </div>
    );
}

export function Empty({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
    return <div className="panel px-6 py-12 text-center"><h2 className="text-lg">{title}</h2><p className="mx-auto mt-2 max-w-md text-muted">{children}</p>{action && <div className="mt-5">{action}</div>}</div>;
}
