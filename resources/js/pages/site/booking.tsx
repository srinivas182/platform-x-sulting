import { TimePicker } from '@/components/booking/time-picker';
import { Wide } from '@/components/site/parts';
import { Area, Brackets, Button, ButtonLink, Dialog } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { clock, longDay, ownTime } from '@/lib/times';
import { router, useForm, usePage } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { useEffect, useState } from 'react';

type B = { reference: string; token: string; start: string; mode: string; language: string; with: string; role: string | null; status: 'booked' | 'attended' | 'missed' | 'cancelled'; canChange: boolean; join: string | null };
const title = { booked: 'Your call is booked', attended: 'Thank you for talking to us', missed: 'We missed you', cancelled: 'Your call is cancelled' };

export default function Booking({ booking: b, times }: { booking: B; times?: string[] }) {
    const errors = usePage().props.errors as Record<string, string>;
    const [open, setOpen] = useState<'move' | 'cancel' | null>(null);
    const [start, setStart] = useState('');
    const [busy, setBusy] = useState(false);
    const [mine, setMine] = useState<string | null>(null);
    const f = useForm({ reason: '' });
    useEffect(() => { setMine(ownTime(b.start)); }, [b.start]);
    const move = () => { setOpen('move'); setStart(''); router.reload({ only: ['times'] }); };
    return (
        <SiteLayout>
            <section className="on-dark bg-navy px-4 py-10 sm:px-6 sm:py-16"><div className="mx-auto max-w-2xl"><Brackets><div className="bg-white p-6 text-ink sm:p-9">
                <h1 className="text-3xl sm:text-4xl">{title[b.status]}</h1>
                {b.status === 'cancelled' || b.status === 'missed' ? <><p className="mt-3 mb-6 text-lg">{b.status === 'missed' ? 'These things happen. Choose another time if you still want to talk.' : 'You can choose a new time whenever it suits you.'}</p><ButtonLink href="/book">Choose a new time</ButtonLink></> : (
                    <>
                        <p className="mt-5 font-display text-2xl font-semibold text-navy">{longDay(b.start)}</p><p className="font-display text-2xl font-semibold text-navy">{clock(b.start)}</p><p className="text-muted">South African time{mine && `. That is ${mine}`}</p>
                        <dl className="my-6 divide-y divide-line border-y border-line">{[['With', b.role ? `${b.with}, ${b.role}` : b.with], ['How', b.mode === 'video' ? 'Video call' : 'We will phone you'], ['Language', b.language], ['Reference', b.reference]].map(([k, v]) => <div key={k} className="flex justify-between gap-5 py-3"><dt>{k}</dt><dd className="text-right font-semibold">{v}</dd></div>)}</dl>
                        {b.canChange && <div className="flex flex-wrap gap-3"><a href={`/bookings/${b.token}/meeting.ics`} className="btn btn-main"><CalendarPlus size={19} aria-hidden />Add to my calendar</a>{b.join && <a href={b.join} className="btn btn-line" rel="noopener">Open the video link</a>}<Button kind="line" onClick={move}>Change the time</Button><Button kind="line" onClick={() => setOpen('cancel')}>Cancel the call</Button></div>}
                    </>
                )}
            </div></Brackets><p className="mt-5 text-center text-[#a9b7cd]">Keep this page’s address. Anyone who has it can change this call.</p></div></section>
            <Wide className="max-w-2xl py-12"><h2 className="text-2xl">Three things that help</h2><ul className="mt-4 list-disc space-y-2 pl-5 text-lg"><li>The numbers you already have. A rough guess is fine.</li><li>The one decision you are stuck on.</li><li>Anyone else who should hear the answer.</li></ul></Wide>
            <Dialog open={open === 'move'} onClose={() => setOpen(null)} title="Choose another time" wide>{times ? <><TimePicker times={times} value={start} onPick={setStart} />{errors.start && <p role="alert" className="mt-4 font-medium text-red">{errors.start}</p>}<Button className="mt-6 w-full" disabled={!start} busy={busy} onClick={() => router.post(`/bookings/${b.token}/move`, { start }, { preserveScroll: true, onStart: () => setBusy(true), onSuccess: () => setOpen(null), onError: () => { setStart(''); router.reload({ only: ['times'] }); }, onFinish: () => setBusy(false) })}>{start ? `Move it to ${longDay(start)}, ${clock(start)}` : 'Choose a time above'}</Button></> : <p role="status">Finding open times…</p>}</Dialog>
            <Dialog open={open === 'cancel'} onClose={() => setOpen(null)} title="Cancel this call?"><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/bookings/${b.token}/cancel`, { preserveScroll: true, onSuccess: () => setOpen(null) }); }}><Area label="Would you tell us why?" optional rows={3} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} /><div className="flex flex-wrap gap-3"><Button kind="risk" type="submit" busy={f.processing}>Cancel the call</Button><Button kind="line" onClick={() => setOpen(null)}>Keep it</Button></div></form></Dialog>
        </SiteLayout>
    );
}
