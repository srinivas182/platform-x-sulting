import { Area, Button, Field, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { Link, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';

type Preview = { good: number; sample: { name: string; email: string | null; phone: string | null; company: string | null }[]; bad: { row: number; name: string; why: string }[]; badCount: number; old: number } | null;

export default function Transfer({ people, preview: p }: { people: number; preview: Preview }) {
    const f = useForm<{ file: File | null }>({ file: null });
    const g = useForm({ basis: '', sure: false });
    return (
        <HqLayout title="Import or download" lead={<><Link href="/hq/clients" className="link">Clients</Link>. Both are written in history.</>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <section className="panel p-5 sm:p-7"><h2 className="text-xl">Bring people in</h2>
                    {!p ? <form className="mt-3 space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/transfer/preview', { forceFormData: true, preserveScroll: true }); }}><p>Use a CSV file with the headings <b>Name</b>, <b>Email</b>, <b>Phone</b>, <b>Company</b> and <b>Job</b>. Name and one way to reach them are enough. We check it first and change nothing.</p><Field label="CSV file" type="file" accept=".csv,.txt" required onChange={(e) => f.setData('file', e.target.files?.[0] ?? null)} error={f.errors.file} /><Button type="submit" busy={f.processing} disabled={!f.data.file}>Check the file</Button></form> : (
                        <div className="mt-3 space-y-6">
                            <dl className="grid grid-cols-3 border-y border-line">{[['Ready to add', p.good], ['Already here', p.old], ['Need fixing', p.badCount]].map(([l, n]) => <div key={l} className="py-4"><dd className="font-display text-3xl font-semibold text-navy">{n}</dd><dt className="text-sm text-muted">{l}</dt></div>)}</dl>
                            {p.sample.length > 0 && <div><h3 className="text-base">The first few</h3><ul className="mt-2 divide-y divide-line">{p.sample.map((s, n) => <li key={n} className="py-2">{s.name}{s.company && `, ${s.company}`}<span className="block text-sm break-all text-muted">{s.email ?? s.phone}</span></li>)}</ul></div>}
                            {p.bad.length > 0 && <div><h3 className="text-base">These rows are left out</h3><ul className="mt-2 max-h-60 overflow-y-auto">{p.bad.map((b) => <li key={b.row} className="py-1">Row {b.row}, {b.name}: <span className="text-red">{b.why}</span></li>)}</ul></div>}
                            {p.good > 0 ? <form className="space-y-4 border-t border-line pt-5" onSubmit={(e) => { e.preventDefault(); g.post('/hq/transfer/import', { preserveScroll: true }); }}><Area label="Where do these people come from?" help="For example: clients of our founder since 2019." required rows={2} maxLength={300} value={g.data.basis} onChange={(e) => g.setData('basis', e.target.value)} error={g.errors.basis} /><Tick checked={g.data.sure} onChange={(e) => g.setData('sure', e.target.checked)} error={g.errors.sure}>We may keep their details. I know they cannot receive marketing until they agree.</Tick><div className="flex flex-wrap gap-3"><Button type="submit" busy={g.processing}>Add {p.good} {p.good === 1 ? 'person' : 'people'}</Button><Link href="/hq/transfer" className="btn btn-line">Choose another file</Link></div></form> : <Link href="/hq/transfer" className="btn btn-line">Choose another file</Link>}
                        </div>
                    )}
                </section>
                <section className="panel p-5 sm:p-6"><h2 className="text-xl">Take a copy</h2><p className="mt-2 mb-4">The files hold personal details. Keep them safe and delete them when you are done.</p><div className="grid gap-3"><a className="btn btn-line" href="/hq/transfer/export?what=people"><Download size={18} aria-hidden />Download {people} {people === 1 ? 'person' : 'people'}</a><a className="btn btn-line" href="/hq/transfer/export?what=leads"><Download size={18} aria-hidden />Download all leads</a></div></section>
            </div>
        </HqLayout>
    );
}
