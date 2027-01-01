import { type Entry, Timeline } from '@/components/crm';
import { LeadRows, type Row } from '@/components/crm-leads';
import { Button, Field, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, useShared } from '@/lib/shared';
import { Link, useForm, usePage } from '@inertiajs/react';

type Props = { person: { id: number; name: string; email: string | null; other_emails: string[]; phone: string | null; job: string | null; may_market: boolean; permission_note: string | null; may_whatsapp: boolean; whatsapp_note: string | null; company: { id: number; name: string } | null }; permissions: { id: number; channel: string; given: boolean; note: string | null; by: string; when: string }[]; leads: Row[]; timeline: Entry[] };

export default function Person({ person: p, permissions, leads, timeline }: Props) {
    const can = useShared().me?.can ?? [];
    const edit = can.includes('leads.edit');
    const f = useForm({ name: p.name, email: p.email ?? '', phone: p.phone ?? '', job: p.job ?? '', company: p.company?.name ?? '', stop: false, stop_whatsapp: false });
    return (
        <HqLayout title={p.name} lead={<><Link href="/hq/clients?tab=people" className="link">Clients</Link>{p.company && <>. <Link href={`/hq/clients/companies/${p.company.id}`} className="link">{p.company.name}</Link></>}</>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <div className="min-w-0 space-y-6"><LeadRows leads={leads} /><section className="panel p-5 sm:p-6"><h2 className="mb-5 text-xl">Everything so far</h2><Timeline items={timeline} /></section></div>
                <div className="space-y-6"><form className="panel p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/clients/people/${p.id}`, { preserveScroll: true, onSuccess: () => { f.setData((d) => ({ ...d, stop: false, stop_whatsapp: false })); f.setDefaults(); } }); }}><h2 className="mb-4 text-lg">Details</h2><fieldset disabled={!edit} className="space-y-4">
                    <Field label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
                    <Field label="Email" type="email" help={p.other_emails.length ? `Also known as ${p.other_emails.join(', ')}` : undefined} value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
                    <Field label="Phone" type="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} error={f.errors.phone} />
                    <Field label="Job" optional value={f.data.job} onChange={(e) => f.setData('job', e.target.value)} error={f.errors.job} />
                    <Field label="Company" optional value={f.data.company} onChange={(e) => f.setData('company', e.target.value)} error={f.errors.company} />
                    <div className="border-t border-line pt-4">{p.may_market ? <Tag tone="good">May receive marketing</Tag> : <Tag>No marketing</Tag>}<p className="mt-2 text-sm text-muted">{p.permission_note ?? 'They have not agreed to marketing. Only they can, on the website.'}</p>{p.may_market && <Tick checked={f.data.stop} onChange={(e) => f.setData('stop', e.target.checked)}>They asked us to stop</Tick>}</div>
                    <div className="border-t border-line pt-4">{p.may_whatsapp ? <Tag tone="good">May receive WhatsApp</Tag> : <Tag>No WhatsApp</Tag>}<p className="mt-2 text-sm text-muted">{p.whatsapp_note ?? 'They have not agreed to WhatsApp messages from us.'}</p>{p.may_whatsapp && <Tick checked={f.data.stop_whatsapp} onChange={(e) => f.setData('stop_whatsapp', e.target.checked)}>They asked us to stop WhatsApp</Tick>}</div>
                    {edit && <Button type="submit" busy={f.processing} disabled={!f.isDirty} className="w-full">{f.isDirty ? 'Save' : 'Saved'}</Button>}</fieldset></form>{edit && p.email && <Invite id={p.id} ok={p.may_market} />}{permissions.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="mb-3 text-lg">Record of permission</h2><ol className="divide-y divide-line">{permissions.map((e) => <li key={e.id} className="py-3"><b>{e.given ? 'Yes' : 'No'} to {e.channel === 'email' ? 'marketing email' : 'WhatsApp'}</b><span className="block text-sm text-muted">{dayTime(e.when)}, by {e.by}</span>{e.note && <span className="block text-sm">{e.note}</span>}</li>)}</ol></section>}{can.includes('privacy.manage') && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Their information</h2><p className="mt-1 mb-3 text-muted">Did they ask to see, correct or delete it?</p><Link className="btn btn-line btn-sm" href={`/hq/privacy?new=1&person=${p.id}&name=${encodeURIComponent(p.name)}`}>Start a request</Link></section>}</div>
            </div>
        </HqLayout>
    );
}

function Invite({ id, ok }: { id: number; ok: boolean }) {
    const error = (usePage().props.errors as Record<string, string>).invite;
    const f = useForm({ asked: false });
    return <form className="panel p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/clients/people/${id}/share`, { preserveScroll: true }); }}><h2 className="text-lg">Share and Earn</h2><p className="mt-1 mb-3 text-muted">Send them their private page with ready cards and their own link.</p>{!ok && <Tick checked={f.data.asked} onChange={(e) => f.setData('asked', e.target.checked)}>They asked me for this</Tick>}{error && <p role="alert" className="mb-2 font-medium text-red">{error}</p>}<Button type="submit" kind="line" small busy={f.processing} disabled={!ok && !f.data.asked}>Send their page</Button></form>;
}
