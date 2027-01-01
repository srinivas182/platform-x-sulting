import { type Entry, type Opt, Timeline } from '@/components/crm';
import { LeadRows, type Row } from '@/components/crm-leads';
import { Area, Button, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';

type Props = { company: { id: number; name: string; domain: string | null; town: string | null; size: string | null; sector_id: number | null; is_public_sector: boolean; billing_address: string | null; vat_number: string | null }; sectors: Opt[]; sizes: Record<string, string>; people: { id: number; name: string; job: string | null; email: string | null; phone: string | null }[]; leads: Row[]; timeline: Entry[]; locked: boolean };

export default function Company({ company: c, sectors, sizes, people, leads, timeline, locked }: Props) {
    const edit = !!useShared().me?.can.includes('leads.edit');
    const f = useForm({ name: c.name, domain: c.domain ?? '', town: c.town ?? '', size: c.size ?? '', sector_id: c.sector_id ?? ('' as number | ''), is_public_sector: c.is_public_sector, billing_address: c.billing_address ?? '', vat_number: c.vat_number ?? '' });
    return (
        <HqLayout title={c.name} lead={<Link href="/hq/clients" className="link">Clients</Link>} action={c.is_public_sector && <Tag tone="warn">Public sector. No referral rewards</Tag>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <div className="min-w-0 space-y-6"><LeadRows leads={leads} who /><section className="panel p-5 sm:p-6"><h2 className="mb-5 text-xl">Everything so far</h2><Timeline items={timeline} /></section></div>
                <div className="space-y-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">People</h2>{people.length ? <ul className="mt-2 divide-y divide-line">{people.map((p) => <li key={p.id} className="py-3"><Link href={`/hq/clients/people/${p.id}`} className="link">{p.name}</Link>{p.job && <p className="text-sm">{p.job}</p>}<p className="text-sm break-all text-muted">{[p.email, p.phone].filter(Boolean).join(', ')}</p></li>)}</ul> : <p className="mt-2 text-muted">Nobody yet. Open a person and type this company’s name.</p>}</section>
                    <form className="panel p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/clients/companies/${c.id}`, { preserveScroll: true, onSuccess: () => f.setDefaults() }); }}><h2 className="mb-4 text-lg">Details</h2><fieldset disabled={!edit} className="space-y-4">
                        <Field label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
                        <Select label="Size" value={f.data.size} onChange={(e) => f.setData('size', e.target.value)}><option value="">Not known</option>{Object.entries(sizes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
                        <Select label="Sector" value={f.data.sector_id} onChange={(e) => f.setData('sector_id', e.target.value ? Number(e.target.value) : '')}><option value="">Not known</option>{sectors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                        <Field label="Town" optional value={f.data.town} onChange={(e) => f.setData('town', e.target.value)} error={f.errors.town} />
                        <Field label="Web address" optional placeholder="example.co.za" value={f.data.domain} onChange={(e) => f.setData('domain', e.target.value)} error={f.errors.domain} />
                        <Area label="Address for invoices" optional rows={3} maxLength={400} value={f.data.billing_address} onChange={(e) => f.setData('billing_address', e.target.value)} error={f.errors.billing_address} />
                        <Field label="Their VAT number" optional inputMode="numeric" value={f.data.vat_number} onChange={(e) => f.setData('vat_number', e.target.value.replace(/\D/g, ''))} error={f.errors.vat_number} />
                        <Tick checked={f.data.is_public_sector} disabled={locked} onChange={(e) => f.setData('is_public_sector', e.target.checked)}>Government or public sector{locked && <span className="block text-sm text-muted">Set by its gov.za address</span>}</Tick>
                        {edit && <Button type="submit" busy={f.processing} disabled={!f.isDirty} className="w-full">{f.isDirty ? 'Save' : 'Saved'}</Button>}</fieldset></form>
                </div>
            </div>
        </HqLayout>
    );
}
