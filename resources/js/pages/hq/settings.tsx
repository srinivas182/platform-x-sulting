import { Area, Button, Dialog, Field, Tag, Select } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime, rand, useShared } from '@/lib/shared';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Change = { id: number; shown: string; starts: string; future: boolean; by: string; reason: string | null };
type Setting = { key: string; group: string; label: string; help: string; type: string; money: boolean; value: string | number; shown: string; set: boolean; sample: boolean; history: Change[] };

export default function Settings({ settings }: { settings: Setting[] }) {
    const { me } = useShared();
    const [open, setOpen] = useState<Setting | null>(null);
    const edit = me?.can.includes('settings.edit');
    const val = (k: string) => Number(settings.find((s) => s.key === k)?.value ?? 0);
    const waiting = settings.filter((s) => s.sample).length;
    return (
        <HqLayout title="Settings" lead="Changes start today or on a date you choose. Work already done keeps the terms it had.">
            {['Company', 'Proposals and invoices', 'Share and Earn'].map((group) => (
                <section key={group} className="mb-8" aria-labelledby={group}>
                    <div className="mb-3 flex flex-wrap items-center gap-3"><h2 id={group} className="text-xl">{group}</h2>{group === 'Share and Earn' && waiting > 0 && <Tag tone="warn">{waiting} waiting for approval</Tag>}</div>
                    <div className={group !== 'Share and Earn' ? '' : 'grid items-start gap-6 xl:grid-cols-[1.7fr_1fr]'}>
                        <ul className="panel divide-y divide-line px-5 sm:px-6">{settings.filter((s) => s.group === group).map((s) => {
                            const next = s.history.find((h) => h.future);
                            return (
                                <li key={s.key} className="flex flex-wrap items-center gap-x-5 gap-y-2 py-4">
                                    <div className="min-w-0 flex-1 basis-60"><h3 className="font-sans text-base">{s.label}</h3><p className="text-sm text-muted">{s.help}</p>{next && <p className="mt-1 text-sm font-medium text-blue">Changes to {next.shown} on {day(next.starts)}</p>}</div>
                                    <span className={s.type === 'notes' || s.shown === 'Empty' ? 'max-w-xs whitespace-pre-line text-muted' : s.set ? 'font-display text-lg font-semibold text-navy' : 'text-muted'}>{s.shown}</span>
                                    {s.sample && s.set && <Tag tone="warn">Sample</Tag>}
                                    {edit && <Button small kind="line" onClick={() => setOpen(s)} aria-label={`${s.sample ? 'Review' : 'Change'} ${s.label}`}>{s.sample ? (s.set ? 'Review' : 'Set') : 'Change'}</Button>}
                                </li>
                            );
                        })}</ul>
                        {group === 'Share and Earn' && <Example rate={val('affiliate.rate')} cap={val('affiliate.cap')} close={val('agent.close_rate')} full={val('agent.full_rate')} />}
                    </div>
                </section>
            ))}
            <Dialog open={!!open} onClose={() => setOpen(null)} title={open?.label ?? ''}>{open && <Edit key={open.key} s={open} done={() => setOpen(null)} />}</Dialog>
        </HqLayout>
    );
}

/** Lets the owner feel what the numbers mean before approving them. */
function Example({ rate, cap, close, full }: { rate: number; cap: number; close: number; full: number }) {
    const [paid, setPaid] = useState(100000);
    const affiliate = Math.min((paid * rate) / 100, cap || Infinity);
    return (
        <section className="panel p-5 sm:p-6" aria-labelledby="eg">
            <h3 id="eg" className="text-lg">What this means in rand</h3>
            <label htmlFor="paid" className="mt-4 block">When a client has paid <b className="font-display">{rand(paid)}</b></label>
            <input id="paid" type="range" min={10000} max={500000} step={10000} value={paid} onChange={(e) => setPaid(Number(e.target.value))} aria-valuetext={rand(paid)} className="mt-2 h-8 w-full accent-blue" />
            <dl className="mt-3 divide-y divide-line" aria-live="polite">
                {[['Affiliate who referred them', affiliate, cap > 0 && (paid * rate) / 100 > cap ? 'Stopped at the limit' : ''], ['Agent who closed them', (paid * close) / 100, ''], ['Agent who found and closed them', (paid * full) / 100, 'Instead of the two above']].map(([l, v, n]) => <div key={l as string} className="flex justify-between gap-4 py-3"><dt>{l}{n && <span className="block text-sm text-muted">{n}</span>}</dt><dd className="font-display font-semibold">{rand(v as number)}</dd></div>)}
            </dl>
            <p className="mt-3 text-sm text-muted">If the client has not paid, nobody earns.</p>
        </section>
    );
}

function Edit({ s, done }: { s: Setting; done: () => void }) {
    const f = useForm({ value: s.set ? String(s.value) : '', starts_on: '', reason: '' });
    const changed = !s.set || f.data.value !== String(s.value);
    const unit = ['days', 'months', 'minutes'].includes(s.type) ? s.type : s.type === 'percent' ? '%' : undefined;
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/settings/${s.key}`, { preserveScroll: true, onSuccess: done }); }}>
            {s.type === 'switch' ? <Select label="New value" help={s.help} value={f.data.value || 'off'} onChange={(e) => f.setData('value', e.target.value)} error={f.errors.value}><option value="off">Off</option><option value="on">On</option></Select> : s.type === 'notes' ? <Area label="New value" help={s.help} autoFocus rows={4} maxLength={400} value={f.data.value} onChange={(e) => f.setData('value', e.target.value)} error={f.errors.value} /> : <Field label="New value" help={s.help} autoFocus required={!['optional', 'vat'].includes(s.type)} inputMode={['text', 'email', 'optional'].includes(s.type) ? undefined : 'decimal'} before={s.type === 'money' ? 'R' : undefined} after={unit} value={f.data.value} onChange={(e) => f.setData('value', s.type === 'money' ? e.target.value.replace(/[\s,]/g, '') : e.target.value)} error={f.errors.value} />}
            {s.money && <Field label="Start on" help="Leave empty to start now." optional type="date" value={f.data.starts_on} onChange={(e) => f.setData('starts_on', e.target.value)} error={f.errors.starts_on} />}
            {s.money && <Field label="Why" optional={!changed} help="Kept in the history." value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} />}
            <Button type="submit" busy={f.processing} className="w-full">{s.sample ? (changed ? 'Save and approve' : `Approve ${s.shown}`) : 'Save'}</Button>
            {s.history.length > 0 && <div className="border-t border-line pt-4"><h3 className="text-base">Earlier values</h3><ul className="mt-2 space-y-2 text-sm">{s.history.slice(0, 6).map((h) => <li key={h.id}><b>{h.shown}</b> from {dayTime(h.starts)}, {h.by}{h.reason && <span className="text-muted">. {h.reason}</span>}</li>)}</ul></div>}
        </form>
    );
}
