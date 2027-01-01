import { Button, Dialog, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Bot, CreditCard, Mail, MessageCircle } from 'lucide-react';
import { useState } from 'react';

type F = { name: string; label: string; help: string; secret: boolean; placeholder: string; saved: boolean; value: string; optional?: boolean };
type P = { id: string; label: string; purpose: string; without: string; fields: F[]; status: 'off' | 'on' | 'problem' | 'untested'; message: string | null; tested: string | null };
const icons: Record<string, typeof Mail> = { email: Mail, whatsapp: MessageCircle, paystack: CreditCard, claude: Bot };

export default function Integrations({ providers }: { providers: P[] }) {
    const [open, setOpen] = useState<string | null>(null);
    const [testing, setTesting] = useState<string | null>(null);
    const current = providers.find((p) => p.id === open);
    return (
        <HqLayout title="Integrations" lead="Connect outside services here. Each one is tested as you save it. Keys are encrypted and never shown again.">
            <ul className="grid gap-5 md:grid-cols-2">
                {providers.map((p) => {
                    const Icon = icons[p.id];
                    return (
                        <li key={p.id} className="panel flex flex-col p-5 sm:p-6">
                            <div className="flex items-center gap-3"><Icon size={24} className="text-blue" aria-hidden /><h2 className="text-lg">{p.label}</h2><span className="ml-auto">{p.status === 'on' ? <Tag tone="good">Working</Tag> : p.status === 'off' ? <Tag>Not connected</Tag> : <Tag tone="bad">Needs attention</Tag>}</span></div>
                            <p className="mt-3">{p.purpose}</p>
                            {p.status === 'off' ? <p className="mt-2 text-sm text-muted">Without it: {p.without.charAt(0).toLowerCase() + p.without.slice(1)}</p> : <p className={`mt-2 text-sm ${p.status === 'problem' ? 'font-medium text-red' : 'text-muted'}`}>{p.message} {p.tested && `Tested ${dayTime(p.tested)}.`}</p>}
                            <div className="mt-auto flex flex-wrap gap-3 pt-5">
                                <Button small kind="line" onClick={() => setOpen(p.id)}>{p.status === 'off' ? `Connect ${p.label}` : 'Change details'}</Button>
                                {p.status !== 'off' && <Button small kind="line" busy={testing === p.id} onClick={() => { setTesting(p.id); router.post(`/hq/integrations/${p.id}/test`, {}, { preserveScroll: true, onFinish: () => setTesting(null) }); }}>Test now</Button>}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <Dialog open={!!current} onClose={() => setOpen(null)} title={current ? `Connect ${current.label}` : ''}>{current && <Form key={current.id} p={current} done={() => setOpen(null)} />}</Dialog>
        </HqLayout>
    );
}

function Form({ p, done }: { p: P; done: () => void }) {
    const f = useForm<Record<string, string>>(Object.fromEntries(p.fields.map((x) => [x.name, x.value])));
    const [sure, setSure] = useState(false);
    return (
        <form className="space-y-5" autoComplete="off" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/integrations/${p.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {p.fields.map((x) => <Field key={x.name} label={x.label} help={x.saved && x.secret ? 'One is saved. Leave empty to keep it.' : x.help} type={x.secret ? 'password' : 'text'} autoComplete={x.secret ? 'new-password' : 'off'} placeholder={x.placeholder} optional={x.optional} required={!x.optional && !(x.secret && x.saved)} value={f.data[x.name] ?? ''} onChange={(e) => f.setData(x.name, e.target.value)} error={f.errors[x.name]} />)}
            <Button type="submit" busy={f.processing} className="w-full">Save and test</Button>
            {p.status !== 'off' && (sure ? <div className="space-y-3 border-t border-line pt-5"><p><b>Disconnect {p.label}?</b> Its keys are deleted. {p.without}</p><div className="flex gap-3"><Button kind="risk" onClick={() => router.delete(`/hq/integrations/${p.id}`, { onSuccess: done })}>Disconnect</Button><Button kind="line" onClick={() => setSure(false)}>Keep it</Button></div></div> : <button type="button" onClick={() => setSure(true)} className="min-h-11 font-semibold text-red underline underline-offset-3">Disconnect {p.label}</button>)}
        </form>
    );
}
