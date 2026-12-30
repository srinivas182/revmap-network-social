import { Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, Meh, Navigation, Phone, ThumbsDown, ThumbsUp, Webcam } from '@/ui/icons';
import { useState } from 'react';
import { clockDay, clockSpan } from '@/lib/clock';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Toggle } from '@/ui/field';
import { SiteShell } from '@/ui/public/site-shell';
import { TextArea } from '@/ui/text-area';
import { PickTime, type Choices, type Pick } from './pick-time';

type Feedback = { like: string; price: string | null; next: string[]; words: string | null };
type Props = { visit: { token: string; name: string; address: string; home: string; host: string; phone: string | null; start: string; end: string; zone: string; status: 'asked' | 'booked' | 'cancelled'; private: boolean; byVideo: boolean; video: string | null; came: boolean; over: boolean; reason: string | null; directions: string; feedback: Feedback | null; news: boolean | null }; choices: Choices | null };
const line = 'flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';

export default function Visit({ visit, choices }: Props) {
    const [changing, setChanging] = useState(false);
    const [stopping, setStopping] = useState(false);
    const title = visit.status === 'cancelled' ? 'This visit is cancelled' : visit.over ? `Thank you, ${visit.name}` : visit.status === 'asked' ? 'Waiting for a yes' : visit.byVideo ? `See you by video, ${visit.name}` : `See you there, ${visit.name}`;
    return (
        <SiteShell title={title}>
            <div className="mx-auto w-full max-w-xl px-4 py-8">
                <h1 className="mb-4 text-3xl font-bold">{title}</h1>
                {!(visit.over && visit.status === 'booked') && <Card>
                    <Badge tone={visit.status === 'booked' ? 'good' : visit.status === 'asked' ? 'warn' : 'bad'}>{visit.status === 'booked' ? 'Booked' : visit.status === 'asked' ? 'The agent has to say yes' : 'Cancelled'}</Badge>
                    <p className="mt-3 text-2xl font-bold">{clockDay(visit.start, visit.zone)}</p>
                    <p className="text-xl">{clockSpan(visit.start, visit.end, visit.zone)}</p>
                    <p className="mt-3 font-semibold"><Link href={visit.home} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{visit.address}</Link></p>
                    <p className="text-ink-soft">With {visit.host}{visit.byVideo && ', by video'}</p>
                    {visit.video && !visit.over && <a href={visit.video} className="mt-4 flex min-h-13 items-center justify-center gap-2 rounded-control bg-action font-semibold text-white hover:bg-action-dark"><Webcam size={20} aria-hidden />Open the video visit</a>}
                    {visit.reason && <div className="mt-3"><Notice tone="warn">{visit.reason}</Notice></div>}
                    {visit.status !== 'cancelled' && <><div className="mt-5 grid gap-2.5 sm:grid-cols-2">{!visit.byVideo && <a href={visit.directions} target="_blank" rel="noopener" className={line}><Navigation size={18} aria-hidden />Directions</a>}{visit.status === 'booked' && <a href={`/visit/${visit.token}/calendar.ics`} className={line}><CalendarPlus size={18} aria-hidden />My calendar</a>}{visit.phone && <a href={`tel:${visit.phone.replace(/[^\d+]/g, '')}`} className={line}><Phone size={18} aria-hidden />Call the agent</a>}</div>
                        {!visit.over && <div className="mt-5 grid grid-cols-2 gap-2.5 border-t border-line pt-5"><Button disabled={!choices || choices.times.length + choices.slots.length === 0} onClick={() => setChanging(true)}>Change time</Button><Button look="line" onClick={() => setStopping(true)}>Cancel</Button></div>}</>}
                </Card>}
                {visit.over && visit.status === 'booked' && <After visit={visit} />}
                {visit.news !== null && <div id="news" className="mt-4"><Card><div className="flex min-h-11 items-center justify-between gap-3"><span className="font-semibold">News about this home, once a week</span><Toggle on={visit.news} label="News about this home, once a week" onChange={(on) => router.post(`/visit/${visit.token}/news`, { on }, { preserveScroll: true })} /></div><p className="text-sm text-ink-soft">The price and the next open home. It stops by itself when the home is sold or taken off.</p></Card></div>}
            </div>
            <Dialog title="Choose another time" open={changing} onClose={() => setChanging(false)}>{choices && <Change token={visit.token} choices={choices} done={() => setChanging(false)} />}</Dialog>
            <Dialog title="Cancel this visit?" open={stopping} onClose={() => setStopping(false)}><p>We tell the agent. You can book again any time.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setStopping(false)}>Keep it</Button><Button look="danger" onClick={() => router.post(`/visit/${visit.token}/cancel`, {}, { onSuccess: () => setStopping(false) })}>Cancel it</Button></div></Dialog>
        </SiteShell>
    );
}

function Change({ token, choices, done }: { token: string; choices: Choices; done: () => void }) {
    const [pick, setPick] = useState<Pick>(null);
    const form = useForm({});
    const errors = form.errors as Record<string, string>;
    return <><PickTime choices={choices} pick={pick} onPick={setPick} />{(errors.visit ?? errors.at) && <p role="alert" className="mt-3 font-medium text-bad">{errors.visit ?? errors.at}</p>}<Button className="mt-5 min-h-13 w-full" busy={form.processing} disabled={pick === null} onClick={() => { form.transform(() => ({ ...pick })); form.post(`/visit/${token}/change`, { onSuccess: done }); }}>Save the new time</Button></>;
}

function After({ visit }: { visit: Props['visit'] }) {
    const old = visit.feedback;
    const form = useForm<{ like: string; price: string; next: string[]; words: string }>({ like: old?.like ?? '', price: old?.price ?? '', next: old?.next ?? [], words: old?.words ?? '' });
    const [open, setOpen] = useState(old === null);
    if (!open) return <Card><p className="text-xl font-bold">The agent has your answer</p><p className="mt-1 text-ink-soft">{visit.host} can now help you better.</p><div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" onClick={() => setOpen(true)}>Change my answer</Button><Link href="/search" className={line}>See other homes</Link></div></Card>;
    const big = (on: boolean) => `flex min-h-20 flex-col items-center justify-center gap-1.5 rounded-card border-2 font-semibold ${on ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong hover:bg-canvas'}`;
    const chip = (on: boolean) => `min-h-11 rounded-pill border px-4 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`;
    const turn = (key: string) => form.setData('next', form.data.next.includes(key) ? form.data.next.filter((one) => one !== key) : [...form.data.next, key]);
    return (
        <Card>
            <form id="after" className="space-y-6" onSubmit={(event) => { event.preventDefault(); form.post(`/visit/${visit.token}/feedback`, { onSuccess: () => setOpen(false) }); }}>
                <fieldset><legend className="mb-2.5 text-xl font-bold">What did you think of {visit.address}?</legend><div className="grid grid-cols-3 gap-2.5">{([['yes', 'I like it', ThumbsUp], ['maybe', 'Not sure', Meh], ['no', 'Not for me', ThumbsDown]] as const).map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={form.data.like === key} onClick={() => form.setData('like', key)} className={big(form.data.like === key)}><Icon size={26} aria-hidden />{label}</button>)}</div>{form.errors.like && <p role="alert" className="mt-2 font-medium text-bad">{form.errors.like}</p>}</fieldset>
                <fieldset><legend className="mb-2 font-medium">The price feels</legend><div className="flex flex-wrap gap-2">{([['high', 'Too high'], ['right', 'About right'], ['low', 'Low']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={form.data.price === key} onClick={() => form.setData('price', form.data.price === key ? '' : key)} className={chip(form.data.price === key)}>{label}</button>)}</div></fieldset>
                {form.data.like !== 'no' && <fieldset><legend className="mb-2 font-medium">What next?</legend><div className="flex flex-wrap gap-2">{([['visit', 'See it again'], ['contract', 'Send me the contract']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={form.data.next.includes(key)} onClick={() => turn(key)} className={chip(form.data.next.includes(key))}>{label}</button>)}</div></fieldset>}
                <TextArea label="Anything else?" rows={3} maxLength={500} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                <div><Button type="submit" busy={form.processing} className="min-h-13 w-full">Send to the agent</Button><p className="mt-2 text-sm text-ink-soft">Only {visit.host} reads this.</p></div>
            </form>
        </Card>
    );
}
