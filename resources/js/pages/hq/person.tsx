import { type Entry, Timeline } from '@/components/crm';
import { LeadRows, type Row } from '@/components/crm-leads';
import { Button, Field, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';

type Props = { person: { id: number; name: string; email: string | null; other_emails: string[]; phone: string | null; job: string | null; may_market: boolean; permission_note: string | null; company: { id: number; name: string } | null }; leads: Row[]; timeline: Entry[] };

export default function Person({ person: p, leads, timeline }: Props) {
    const edit = !!useShared().me?.can.includes('leads.edit');
    const f = useForm({ name: p.name, email: p.email ?? '', phone: p.phone ?? '', job: p.job ?? '', company: p.company?.name ?? '', stop: false });
    return (
        <HqLayout title={p.name} lead={<><Link href="/hq/clients?tab=people" className="link">Clients</Link>{p.company && <>. <Link href={`/hq/clients/companies/${p.company.id}`} className="link">{p.company.name}</Link></>}</>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <div className="min-w-0 space-y-6"><LeadRows leads={leads} /><section className="panel p-5 sm:p-6"><h2 className="mb-5 text-xl">Everything so far</h2><Timeline items={timeline} /></section></div>
                <form className="panel p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/clients/people/${p.id}`, { preserveScroll: true, onSuccess: () => { f.setData('stop', false); f.setDefaults(); } }); }}><h2 className="mb-4 text-lg">Details</h2><fieldset disabled={!edit} className="space-y-4">
                    <Field label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
                    <Field label="Email" type="email" help={p.other_emails.length ? `Also known as ${p.other_emails.join(', ')}` : undefined} value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
                    <Field label="Phone" type="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} error={f.errors.phone} />
                    <Field label="Job" optional value={f.data.job} onChange={(e) => f.setData('job', e.target.value)} error={f.errors.job} />
                    <Field label="Company" optional value={f.data.company} onChange={(e) => f.setData('company', e.target.value)} error={f.errors.company} />
                    <div className="border-t border-line pt-4">{p.may_market ? <Tag tone="good">May receive marketing</Tag> : <Tag>No marketing</Tag>}<p className="mt-2 text-sm text-muted">{p.permission_note ?? 'They have not agreed to marketing. Only they can, on the website.'}</p>{p.may_market && <Tick checked={f.data.stop} onChange={(e) => f.setData('stop', e.target.checked)}>They asked us to stop</Tick>}</div>
                    {edit && <Button type="submit" busy={f.processing} disabled={!f.isDirty} className="w-full">{f.isDirty ? 'Save' : 'Saved'}</Button>}</fieldset></form>
            </div>
        </HqLayout>
    );
}
