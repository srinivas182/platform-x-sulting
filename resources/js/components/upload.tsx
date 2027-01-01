import { Button, Dialog, Field, Tick } from '@/components/ui';
import { useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useState } from 'react';

/** Clients and partners add one file with a plain name. */
export function Send({ to, partner }: { to: string; partner?: boolean }) {
    const [open, setOpen] = useState(false);
    const f = useForm<{ title: string; file: File | null; finding: boolean }>({ title: '', file: null, finding: false });
    return <><Button kind="line" onClick={() => setOpen(true)}><Upload size={18} aria-hidden />Send us a document</Button><Dialog open={open} onClose={() => setOpen(false)} title="Send us a document"><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(to, { preserveScroll: true, forceFormData: true, onSuccess: () => { setOpen(false); f.reset(); } }); }}><Field label="File" help="Up to 20 MB." type="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.ppt,.pptx,.txt,.jpg,.jpeg,.png" onChange={(e) => { const x = e.target.files?.[0] ?? null; f.setData((d) => ({ ...d, file: x, title: d.title || (x?.name.replace(/\.\w+$/, '') ?? '') })); }} error={f.errors.file} /><Field label="What is it?" required maxLength={160} value={f.data.title} onChange={(e) => f.setData('title', e.target.value)} error={f.errors.title} />{partner && <Tick checked={f.data.finding} onChange={(e) => f.setData('finding', e.target.checked)}>This is a finding. Someone must review it before the client sees it.</Tick>}<Button type="submit" busy={f.processing} className="w-full">Send it</Button></form></Dialog></>;
}
