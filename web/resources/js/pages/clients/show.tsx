import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, FileCheck2, FileText, Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { answers, HomeLine, wishData, wishSend, WishFields, type Brief, type Pick } from './parts';

type Client = Brief & { email: string; phone: string | null; mayShare: boolean };
type Props = { client: Client; picks: Pick[]; chosen: number[]; matches: Home[]; total: number; page: number; news: number[]; needsPaper: boolean };
type Open = 'wish' | 'other' | 'paper' | 'end' | { home: Home } | { note: Pick } | null;

export default function Show({ client, picks, chosen, matches, total, page, news, needsPaper }: Props) {
    const [open, setOpen] = useState<Open>(null);
    const close = () => setOpen(null);
    const isOpen = ['new', 'open'].includes(client.status);
    const count = (answer: string | null) => picks.filter((one) => one.answer === answer).length;
    const fresh = matches.filter((one) => !chosen.includes(one.id));
    const first = client.name.split(' ')[0];
    return (
        <>
            <Head title={client.name} />
            <Link href="/clients" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My clients</Link>
            <PageTitle title={client.name} actions={isOpen ? <><Button look="line" className="sm:w-40" onClick={() => setOpen('wish')}>Change the brief</Button><Button look="line" className="sm:w-40" onClick={() => setOpen('end')}>Bought or ended</Button></> : <Button onClick={() => router.post(`/clients/${client.id}/end`, { how: 'open' })}>Open again</Button>}>{client.wishWords}</PageTitle>
            {!isOpen && <div className="mb-4"><Notice tone={client.status === 'bought' ? 'good' : 'info'}>{client.status === 'bought' ? `${first} bought a home.` : 'This search has ended.'} {first} can still read the page.</Notice></div>}
            {client.status === 'new' && <div className="mb-4"><Notice><span className="flex flex-wrap items-center justify-between gap-3"><span>{first} has not opened the page yet. We sent the invitation to {client.email}.</span><Button look="line" className="px-3.5" onClick={() => router.post(`/clients/${client.id}/again`, {}, { preserveScroll: true })}>Send again</Button></span></Notice></div>}
            {isOpen && !client.mayShare && <div className="mb-4"><Notice tone="warn"><span className="flex flex-wrap items-center justify-between gap-3"><span>{client.paper.state === 'waits' ? `${first} has your agreement and has not said yes yet.` : client.paper.state === 'over' ? 'Your agreement has run out. Add a new one.' : `Add your agreement first. When ${first} says yes, you can share homes.`}</span>{client.paper.state !== 'waits' && <Button className="px-3.5" onClick={() => setOpen('paper')}>Add my agreement</Button>}</span></Notice></div>}
            <KpiGrid items={[
                { label: 'Homes that fit', value: formatNumber(total), note: news.length ? `${news.length} new` : 'On the site now', tone: news.length ? 'info' : 'plain' }, { label: 'Shared', value: formatNumber(picks.length), note: `${picks.filter((one) => one.seen).length} seen by ${first}`, tone: 'plain' },
                { label: 'Liked', value: formatNumber(count('yes')), note: `${count('maybe')} maybe`, tone: count('yes') ? 'good' : 'plain' }, { label: 'No answer yet', value: formatNumber(count(null)), note: 'Give them a call', tone: count(null) > 2 ? 'warn' : 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    <Card title={`What ${first} sees`} note="the liked ones first">
                        {picks.length === 0 ? <Empty title="Nothing shared yet">Choose a home from the list, or add one from another place.</Empty> : <ul className="grid gap-4">{picks.map((one) => <li key={one.id} className="border-t border-line pt-4 first:border-0 first:pt-0">
                            <HomeLine {...one} />
                            {one.note && <p className="mt-2 rounded-control bg-canvas px-3.5 py-2.5"><span className="text-ink-soft">You: </span>{one.note}</p>}
                            {one.answer ? <p className="mt-2 flex flex-wrap items-center gap-2"><Badge tone={answers[one.answer].tone}>{answers[one.answer].label}</Badge>{one.reply && <span>“{one.reply}”</span>}{one.answeredAt && <span className="text-sm text-ink-soft">{formatDateTime(one.answeredAt)}</span>}</p> : <p className="mt-2 text-ink-soft">{one.seen ? 'Seen, no answer yet' : 'Not seen yet'}</p>}
                            {isOpen && <div className="mt-2 flex gap-2"><Button look="line" className="flex-1 sm:w-32 sm:flex-none" onClick={() => setOpen({ note: one })}>{one.note ? 'Change note' : 'Add a note'}</Button><Button look="line" className="flex-1 sm:w-32 sm:flex-none" onClick={() => router.delete(`/clients/${client.id}/homes/${one.id}`, { preserveScroll: true })}>Take off</Button></div>}
                        </li>)}</ul>}
                        {isOpen && <Button look="line" className="mt-4 w-full" disabled={!client.mayShare} onClick={() => setOpen('other')}><Plus size={18} aria-hidden />Add a home by link or address</Button>}
                    </Card>
                    <PaperCard client={client} needed={needsPaper} open={() => setOpen('paper')} canAdd={isOpen} />
                </div>
                {isOpen && <Card title="Homes that fit" note={`${formatNumber(total)} now`}>
                    {fresh.length === 0 ? <Empty title={total === 0 ? 'No home fits today' : 'All of these are shared'}>We tell you each morning when a new one comes.</Empty> : <ul className="grid gap-3">{fresh.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line pt-3 first:border-0 first:pt-0">
                        {one.photos[0] ? <img src={one.photos[0]} alt="" loading="lazy" className="size-18 shrink-0 rounded-control object-cover" /> : <span className="size-18 shrink-0 rounded-control bg-canvas" />}
                        <div className="min-w-0 flex-1"><Link href={`/property/${one.slug}`} className="block font-semibold hover:underline">{one.address}</Link><span className="block text-ink-soft">{one.price}</span>{(one.mark || news.includes(one.id)) && <span className="mt-1 flex flex-wrap gap-1.5">{news.includes(one.id) && <Badge tone="info">New</Badge>}{one.mark && <Badge>{one.mark}</Badge>}</span>}</div>
                        <Button look="line" className="w-20 px-2" disabled={!client.mayShare} aria-label={`Share ${one.address}`} onClick={() => setOpen({ home: one })}>Share</Button>
                    </li>)}</ul>}
                    {(page > 1 || total > page * 24) && <div className="mt-4 grid grid-cols-2 gap-2">{page > 1 ? <ButtonLink look="line" href={`/clients/${client.id}?page=${page - 1}`}>Before</ButtonLink> : <span />}{total > page * 24 && <ButtonLink look="line" href={`/clients/${client.id}?page=${page + 1}`}>More</ButtonLink>}</div>}
                </Card>}
            </div>
            <Dialog title="What they look for" open={open === 'wish'} onClose={close}><Change client={client} done={close} /></Dialog>
            <Dialog title="Share a home" open={open !== null && typeof open === 'object' && 'home' in open} onClose={close}>{open !== null && typeof open === 'object' && 'home' in open && <Share key={open.home.id} client={client.id} home={open.home} done={close} />}</Dialog>
            <Dialog title="Add a home" open={open === 'other'} onClose={close}><Other client={client.id} done={close} /></Dialog>
            <Dialog title="Your note" open={open !== null && typeof open === 'object' && 'note' in open} onClose={close}>{open !== null && typeof open === 'object' && 'note' in open && <Note key={open.note.id} client={client.id} pick={open.note} done={close} />}</Dialog>
            <Dialog title="Your agreement" open={open === 'paper'} onClose={close}><AddPaper client={client.id} name={first ?? ''} done={close} /></Dialog>
            <Dialog title="How did it go?" open={open === 'end'} onClose={close}><div className="grid gap-2.5"><Button onClick={() => router.post(`/clients/${client.id}/end`, { how: 'bought' }, { onSuccess: close })}><Check size={18} aria-hidden />{first} bought a home</Button><Button look="line" onClick={() => router.post(`/clients/${client.id}/end`, { how: 'ended' }, { onSuccess: close })}>We stopped looking</Button></div></Dialog>
        </>
    );
}

function PaperCard({ client, needed, open, canAdd }: { client: Client; needed: boolean; open: () => void; canAdd: boolean }) {
    const { state, name, until, agreed } = client.paper;
    return (
        <Card title="Agreement">
            {state === 'none' ? <p className="text-ink-soft">{needed ? 'Your client says yes to your own agreement before you share homes.' : 'You can add your own agreement here.'}</p> : <div className="flex items-start gap-3">{state === 'agreed' ? <FileCheck2 size={26} aria-hidden className="shrink-0 text-good" /> : <FileText size={26} aria-hidden className="shrink-0 text-ink-soft" />}<div className="min-w-0 wrap-anywhere"><p className="font-semibold">{name}</p><p className={state === 'over' ? 'font-medium text-bad' : 'text-ink-soft'}>{agreed ? `${agreed.name} said yes on ${formatDateTime(agreed.at)}. ` : 'Waits for a yes. '}{until && (state === 'over' ? `It ran out on ${formatDay(until)}.` : `Good until ${formatDay(until)}.`)}</p></div></div>}
            <div className="mt-4 grid gap-2 sm:grid-cols-2">{state !== 'none' && <ButtonLink look="line" plain href={`/clients/${client.id}/paper`}>Open it</ButtonLink>}{canAdd && <Button look="line" onClick={open}>{state === 'none' ? 'Add my agreement' : 'Add a new one'}</Button>}</div>
        </Card>
    );
}

function Change({ client, done }: { client: Client; done: () => void }) {
    const form = useForm(wishData(client.wish, client.places, client.words));
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => wishSend(now) as unknown as typeof now); form.put(`/clients/${client.id}`, { preserveScroll: true, onSuccess: done }); }}><WishFields data={form.data} places={client.places} errors={form.errors} set={(change) => form.setData((now) => ({ ...now, ...change }))} /><Button type="submit" busy={form.processing}>Save</Button></form>;
}

function Share({ client, home, done }: { client: number; home: Home; done: () => void }) {
    const form = useForm<{ home: number; note: string }>({ home: home.id, note: '' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/clients/${client}/homes`, { preserveScroll: true, onSuccess: done }); }}><p><strong className="block">{home.address}</strong><span className="text-ink-soft">{home.price}</span></p><TextArea label="Why this one?" rows={3} maxLength={1000} help="Your client reads it. You can leave it empty." value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.home ?? form.errors.note} /><Button type="submit" busy={form.processing}>Share it</Button></form>;
}

function Other({ client, done }: { client: number; done: () => void }) {
    const form = useForm({ link: '', address: '', price: '', facts: '', note: '' });
    const text = (key: 'link' | 'address' | 'price' | 'facts') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const here = /\/property\/[a-z0-9-]+-\d+/.test(form.data.link) && typeof window !== 'undefined' && form.data.link.startsWith(window.location.origin);
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/clients/${client}/homes`, { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Link" type="url" placeholder="https://" help={here ? 'This home is here. We fill in the rest.' : 'From this site, or another one'} {...text('link')} />
            {!here && <><TextField label="Address" required maxLength={160} {...text('address')} /><div className="grid gap-4 sm:grid-cols-2"><TextField label="Price" maxLength={60} {...text('price')} /><TextField label="Beds, baths, land" maxLength={120} {...text('facts')} /></div></>}
            <TextArea label="Why this one?" rows={3} maxLength={1000} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} />
            <Button type="submit" busy={form.processing}>Share it</Button>
        </form>
    );
}

function Note({ client, pick, done }: { client: number; pick: Pick; done: () => void }) {
    const form = useForm({ note: pick.note ?? '' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.put(`/clients/${client}/homes/${pick.id}`, { preserveScroll: true, onSuccess: done }); }}><TextArea label="Note for your client" rows={4} maxLength={1000} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} /><Button type="submit" busy={form.processing}>Save</Button></form>;
}

function AddPaper({ client, name, done }: { client: number; name: string; done: () => void }) {
    const form = useForm<{ paper: File | null; until: string }>({ paper: null, until: '' });
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/clients/${client}/paper`, { forceFormData: true, preserveScroll: true, onSuccess: done }); }}>
            <p className="text-ink-soft">Use the agreement your state asks for. We show it to {name} and keep the yes. We do not write or check it.</p>
            <FileField label="Agreement" help="PDF, up to 10 MB" accept="application/pdf" file={form.data.paper} onChange={(file) => form.setData('paper', file)} error={form.errors.paper} />
            <TextField future label="Good until" type="date" value={form.data.until} onChange={(event) => form.setData('until', event.target.value)} error={form.errors.until} />
            <Button type="submit" busy={form.processing} busyText={sending(form.progress)} disabled={!form.data.paper}>Send to {name}</Button>
        </form>
    );
}
