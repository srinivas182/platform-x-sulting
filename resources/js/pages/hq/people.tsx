import { Button, cx, Dialog, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime, useShared } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Check, Minus, ShieldCheck, UserPlus } from 'lucide-react';
import { useState } from 'react';

type Role = { id: string; label: string; summary: string; staff: boolean; can: string[] };
type Person = { id: number; name: string; email: string; title: string | null; roles: string[]; suspended: boolean; twoStep: boolean; lastSeen: string | null };
type Invitation = { id: number; name: string; email: string; roles: string[]; expires: string; expired: boolean };
type Props = { people: Person[]; invitations: Invitation[]; roles: Role[]; permissions: { id: string; label: string }[] };

export default function People({ people, invitations, roles, permissions }: Props) {
    const { me } = useShared();
    const [inviting, setInviting] = useState(false);
    const [editing, setEditing] = useState<Person | null>(null);
    const [matrix, setMatrix] = useState(false);
    const names = (ids: string[]) => ids.map((id) => roles.find((r) => r.id === id)?.label ?? id).join(', ');
    return (
        <HqLayout title="People" lead="Who can work in HQ, and what each person can see and do." action={<div className="flex flex-wrap gap-3"><Button kind="line" onClick={() => setMatrix(true)}><ShieldCheck size={19} aria-hidden />Who can do what</Button><Button onClick={() => setInviting(true)}><UserPlus size={19} aria-hidden />Invite someone</Button></div>}>
            {invitations.length > 0 && (
                <section className="panel mb-6 px-5 sm:px-6" aria-labelledby="waiting">
                    <h2 id="waiting" className="pt-5 text-lg">Waiting to join</h2>
                    <ul className="divide-y divide-line">{invitations.map((i) => (
                        <li key={i.id} className="flex flex-wrap items-center gap-x-5 gap-y-3 py-4">
                            <div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{i.name}</p><p className="text-sm break-words text-muted">{i.email}, {names(i.roles)}</p></div>
                            <Tag tone={i.expired ? 'bad' : 'warn'}>{i.expired ? 'Link expired' : `Until ${day(i.expires)}`}</Tag>
                            <div className="flex gap-2"><Button small kind="line" onClick={() => router.post(`/hq/invitations/${i.id}/resend`, {}, { preserveScroll: true })}>Send again</Button><Button small kind="line" onClick={() => router.delete(`/hq/invitations/${i.id}`, { preserveScroll: true })}>Withdraw</Button></div>
                        </li>
                    ))}</ul>
                </section>
            )}
            <ul className="panel divide-y divide-line px-5 sm:px-6">
                {people.map((p) => (
                    <li key={p.id} className="flex flex-wrap items-center gap-x-5 gap-y-3 py-4">
                        <span className={cx('grid size-11 shrink-0 place-items-center rounded-full font-semibold', p.suspended ? 'bg-line text-muted' : 'bg-navy text-white')} aria-hidden>{p.name.split(' ').map((n) => n[0]).slice(0, 2).join('')}</span>
                        <div className="min-w-0 flex-1 basis-52"><p className="font-semibold">{p.name}{p.id === me?.id && <span className="font-normal text-muted"> (you)</span>}</p><p className="text-sm break-words text-muted">{p.title ? `${p.title}, ` : ''}{p.email}</p></div>
                        <div className="basis-52 text-sm"><p className="font-medium">{names(p.roles)}</p><p className="text-muted">{p.lastSeen ? `Last here ${dayTime(p.lastSeen)}` : 'Has not signed in yet'}</p></div>
                        {p.suspended ? <Tag tone="bad">Access removed</Tag> : p.twoStep ? <Tag tone="good">Two-step on</Tag> : <Tag tone="warn">Two-step not set up</Tag>}
                        {p.suspended ? <Button small kind="line" onClick={() => router.post(`/hq/people/${p.id}/restore`, {}, { preserveScroll: true })}>Give access back</Button> : <Button small kind="line" onClick={() => setEditing(p)} aria-label={`Change access for ${p.name}`}>Change</Button>}
                    </li>
                ))}
            </ul>
            <Dialog open={inviting} onClose={() => setInviting(false)} title="Invite someone"><Invite roles={roles} done={() => setInviting(false)} /></Dialog>
            <Dialog open={!!editing} onClose={() => setEditing(null)} title={editing?.name ?? ''}>{editing && <Edit person={editing} roles={roles} self={editing.id === me?.id} done={() => setEditing(null)} />}</Dialog>
            <Dialog wide open={matrix} onClose={() => setMatrix(false)} title="Who can do what"><Matrix roles={roles.filter((r) => r.staff)} permissions={permissions} /></Dialog>
        </HqLayout>
    );
}

function RolePicker({ roles, value, onChange, error }: { roles: Role[]; value: string[]; onChange: (v: string[]) => void; error?: string }) {
    return (
        <fieldset aria-describedby={error ? 'roles-e' : undefined}>
            <legend className="mb-1.5 font-semibold">What they do</legend>
            <div className="space-y-2">{roles.filter((r) => r.staff).map((r) => {
                const on = value.includes(r.id);
                return (
                    <label key={r.id} className={cx('flex cursor-pointer items-start gap-3 rounded-ctl border-[1.5px] px-3.5 py-2.5', on ? 'border-blue bg-blue-wash' : 'border-line hover:border-field')}>
                        <input type="checkbox" className="mt-1 size-4.5 accent-blue" checked={on} onChange={() => onChange(on ? value.filter((v) => v !== r.id) : [...value, r.id])} />
                        <span><span className="block font-semibold">{r.label}</span><span className="text-sm text-muted">{r.summary}</span></span>
                    </label>
                );
            })}</div>
            {error && <p id="roles-e" className="mt-1.5 text-sm font-medium text-red">{error}</p>}
        </fieldset>
    );
}

function Invite({ roles, done }: { roles: Role[]; done: () => void }) {
    const f = useForm({ name: '', email: '', roles: [] as string[] });
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/people/invite', { preserveScroll: true, onSuccess: done }); }}>
            <Field label="Name" required autoFocus value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
            <Field label="Work email" type="email" required value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
            <RolePicker roles={roles} value={f.data.roles} onChange={(v) => f.setData('roles', v)} error={f.errors.roles} />
            <Button type="submit" busy={f.processing} className="w-full">Send the invitation</Button>
        </form>
    );
}

function Edit({ person, roles, self, done }: { person: Person; roles: Role[]; self: boolean; done: () => void }) {
    const f = useForm({ job_title: person.title ?? '', roles: person.roles });
    const [sure, setSure] = useState(false);
    const errors = f.errors as Record<string, string | undefined>;
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/people/${person.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {errors.person && <p role="alert" className="rounded-ctl bg-red-wash px-4 py-3 font-medium text-red">{errors.person}</p>}
            <Field label="Job title" optional value={f.data.job_title} onChange={(e) => f.setData('job_title', e.target.value)} error={f.errors.job_title} />
            <RolePicker roles={roles} value={f.data.roles} onChange={(v) => f.setData('roles', v)} error={f.errors.roles} />
            <Button type="submit" busy={f.processing} className="w-full">Save</Button>
            {!self && (
                <div className="border-t border-line pt-5">
                    {sure ? (
                        <div className="space-y-3"><p><b>Remove access for {person.name}?</b> They are signed out everywhere straight away. Their work and history stay. You can give access back later.</p>
                            <div className="flex flex-wrap gap-3"><Button kind="risk" onClick={() => f.post(`/hq/people/${person.id}/suspend`, { preserveScroll: true, onSuccess: done })}>Remove access</Button><Button kind="line" onClick={() => setSure(false)}>Keep access</Button></div></div>
                    ) : <button type="button" className="min-h-11 font-semibold text-red underline underline-offset-3" onClick={() => setSure(true)}>Remove this person’s access</button>}
                </div>
            )}
        </form>
    );
}

function Matrix({ roles, permissions }: { roles: Role[]; permissions: { id: string; label: string }[] }) {
    return (
        <div>
            <p className="mb-4 text-muted">The server checks these on every click. Partners, agents, affiliates and clients never enter HQ. They get their own portals.</p>
            <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Access table">
                <table className="w-full min-w-[620px] border-collapse text-sm">
                    <thead><tr><th className="py-2 pr-3 text-left">Can</th>{roles.map((r) => <th key={r.id} className="px-2 py-2 text-center">{r.id === 'admin' ? 'Administrator' : r.label}</th>)}</tr></thead>
                    <tbody>{permissions.map((p) => <tr key={p.id} className="border-t border-line"><th scope="row" className="py-2.5 pr-3 text-left font-normal">{p.label}</th>{roles.map((r) => <td key={r.id} className="px-2 text-center">{r.can.includes(p.id) ? <Check className="mx-auto text-green" size={19} aria-label="Yes" /> : <Minus className="mx-auto text-field" size={17} aria-label="No" />}</td>)}</tr>)}</tbody>
                </table>
            </div>
        </div>
    );
}
