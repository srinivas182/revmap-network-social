import { Head, router, useForm } from '@inertiajs/react';
import { BadgeCheck, Mail, Phone } from '@/ui/icons';
import { useState, type ReactNode } from 'react';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import type { Tone } from '@/ui/tone';
import { dollars, rentWords, weeksWords } from './parts';

type Ask = { paid: string | null; id: number; status: string; agent: string | null; address: string; category: string; beds: number | null; baths: number | null; cars: number | null; land: number | null; when: string; isRental: boolean; rent: number | null; isYear: boolean; freeOn: string | null; weeks: number | null; contact: { name: string; email: string; phone: string | null } | null; message: string | null; percent: number | null; fixed: number | null; marketing: number | null; answer: string | null; days: number | null; staysUntil: string | null; leave: string | null; reason: string | null; home: number | null; at: string };
const states: Record<string, [string, Tone]> = { asked: ['Answer them', 'warn'], answered: ['They compare', 'info'], chosen: ['They chose you', 'good'], no: ['You said no', 'plain'], closed: ['They chose another way', 'plain'], ended: ['Ended', 'plain'] };
const whens: Record<string, string> = { now: 'Wants to sell now', soon: 'In a few months', later: 'Later', unsure: 'Does not know when yet' };

export default function SellerAsks({ asks, numbers, chosen }: { asks: Ask[]; numbers: { waiting: number; answered: number; asked: number; won: number }; chosen: number | null }) {
    const [answering, setAnswering] = useState<Ask | null>(null);
    const [refusing, setRefusing] = useState<Ask | null>(null);
    const [ending, setEnding] = useState<{ ask: Ask; ok: boolean } | null>(null);
    return (
        <>
            <Head title="Sellers" />
            <PageTitle title="Owners who ask you">They compare up to 3 agents. A fast and clear answer helps.</PageTitle>
            <KpiGrid items={[{ label: 'Wait for you', value: formatNumber(numbers.waiting), note: numbers.waiting > 0 ? 'Answer today' : 'Nothing waits', tone: numbers.waiting > 0 ? 'warn' : 'good' }, { label: 'They compare', value: formatNumber(numbers.answered), note: 'You answered', tone: 'plain' }, { label: 'Asked you', value: formatNumber(numbers.asked), note: 'In 12 months', tone: 'plain' }, { label: 'Chose you', value: formatNumber(numbers.won), note: numbers.asked > 0 ? `${Math.round((numbers.won / numbers.asked) * 100)}% of them` : 'In 12 months', tone: numbers.won > 0 ? 'good' : 'plain' }]} />
            {asks.length === 0 ? <Card><Empty title="No owner has asked yet">A full agent page and live homes help owners to find you. <a href="/profile" className="font-medium text-action-dark underline">Check your page</a></Empty></Card> : <ul className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">{asks.map((one) => { const [label, tone] = states[one.status] ?? ['', 'plain' as Tone]; return <li key={one.id} className={one.id === chosen ? 'rounded-card ring-2 ring-action' : ''}><Card>
                <div className="flex items-start justify-between gap-3"><h2 className="text-lg font-semibold wrap-anywhere">{one.address}</h2><Badge tone={tone}>{label}</Badge></div>
                <p className="text-ink-soft">{[one.category, one.beds && `${one.beds} bed`, one.baths && `${one.baths} bath`, one.cars && `${one.cars} car`, one.land && `${formatNumber(one.land)} m²`].filter(Boolean).join(', ')}. {!one.isRental && `${whens[one.when]}.`}</p>
                {one.isRental && <p className="mt-1 flex flex-wrap items-center gap-2"><Badge tone="info">To rent out</Badge><span>{one.rent !== null && `Hopes for ${rentWords(one.rent, one.isYear)}. `}{one.freeOn ? `Free from ${formatDate(one.freeOn)}.` : 'The day it is free is open.'}</span></p>}
                {one.agent && <p className="text-ink-soft">Asked {one.agent}</p>}
                {one.paid && <p className="mt-3 flex items-center gap-2 rounded-control bg-good-soft px-4 py-3"><BadgeCheck size={20} aria-hidden className="shrink-0 text-good" /><span><strong className="font-semibold">Seller Paid.</strong> The owner bought the {one.paid} package. You pay SRE nothing for this home.</span></p>}
                {one.contact && <div className="mt-3 rounded-control bg-canvas px-4 py-3"><p className="font-semibold">{one.contact.name}</p><p className="flex flex-wrap gap-x-5">{one.contact.phone && <a href={`tel:${one.contact.phone}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark"><Phone size={17} aria-hidden />{one.contact.phone}</a>}<a href={`mailto:${one.contact.email}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark wrap-anywhere"><Mail size={17} aria-hidden />{one.contact.email}</a></p></div>}
                {one.message && <p className="mt-3">“{one.message}”</p>}
                {one.isRental && one.weeks !== null && <p className="mt-3">You said: <strong className="font-semibold">{weeksWords(one.weeks)}{one.percent ? `, ${one.percent}% of the rent to look after it` : ''}{one.marketing ? `, ${dollars(one.marketing)} for marketing` : ''}</strong>{one.staysUntil ? `, until ${formatDate(one.staysUntil)}` : one.days ? `, for ${one.days} days` : ''}.</p>}
                {!one.isRental && (one.percent ?? one.fixed) !== null && <p className="mt-3">You said: <strong className="font-semibold">{one.fixed !== null ? dollars(one.fixed) : `${one.percent}%`}{one.marketing ? ` and ${dollars(one.marketing)} for marketing` : ''}</strong>{one.staysUntil ? `, until ${formatDate(one.staysUntil)}` : one.days ? `, for ${one.days} days` : ''}.</p>}
                {one.leave && <div className="mt-3"><Notice tone="warn">They ask to end: {one.leave}</Notice></div>}
                {one.reason && <p className="mt-3 text-ink-soft">{one.reason}</p>}
                <p className="mt-2 text-sm text-ink-soft">{formatDateTime(one.at)}</p>
                {one.leave ? <Two left={<Button look="line" onClick={() => setEnding({ ask: one, ok: false })}>Say no</Button>} right={<Button onClick={() => setEnding({ ask: one, ok: true })}>End it</Button>} /> : ['asked', 'answered'].includes(one.status) ? <Two left={<Button look="line" onClick={() => setRefusing(one)}>I cannot help</Button>} right={<Button onClick={() => setAnswering(one)}>{one.status === 'asked' ? 'Answer' : 'Change it'}</Button>} /> : one.status === 'chosen' ? <Two left={<Button look="line" onClick={() => setEnding({ ask: one, ok: true })}>End it</Button>} right={<ButtonLink href={`/listings/${one.home}`}>Open the home</ButtonLink>} /> : null}
            </Card></li>; })}</ul>}
            <Dialog title="What do you charge?" open={answering !== null} onClose={() => setAnswering(null)}>{answering && (answering.isRental ? <RentAnswer ask={answering} done={() => setAnswering(null)} /> : <Answer ask={answering} done={() => setAnswering(null)} />)}</Dialog>
            <Dialog title="Say no kindly" open={refusing !== null} onClose={() => setRefusing(null)}>{refusing && <Words key={refusing.id} button="Send" label="Why? They read it." send={(reason, options) => router.post(`/sellers/asks/${refusing.id}/refuse`, { reason }, options)} done={() => setRefusing(null)} />}</Dialog>
            <Dialog title={ending?.ok ? 'End with this owner?' : 'Say no'} open={ending !== null} onClose={() => setEnding(null)}>{ending && <><p className="mb-4">{ending.ok ? 'The home comes off the site, and the owner can choose again. Your leads stay with you.' : 'Your agreement goes on. Say why, so they understand.'}</p><Words key={`${ending.ask.id}${ending.ok}`} button={ending.ok ? 'End it' : 'Send'} label="Words for the owner" send={(reason, options) => router.post(`/sellers/asks/${ending.ask.id}/release`, { ok: ending.ok, reason }, options)} done={() => setEnding(null)} /></>}</Dialog>
        </>
    );
}

const Two = ({ left, right }: { left: ReactNode; right: ReactNode }) => <div className="mt-4 grid grid-cols-2 gap-2.5">{left}{right}</div>;

function Words({ label, button, send, done }: { label: string; button: string; send: (reason: string | null, options: { preserveScroll: true; onStart: () => void; onFinish: () => void; onSuccess: () => void }) => void; done: () => void }) {
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState(false);
    return <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); send(words.trim() || null, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: done }); }}><TextArea label={label} rows={3} maxLength={300} value={words} onChange={(event) => setWords(event.target.value)} /><Button type="submit" busy={busy}>{button}</Button></form>;
}

function Answer({ ask, done }: { ask: Ask; done: () => void }) {
    const form = useForm({ way: ask.fixed !== null ? 'fixed' : 'percent', percent: ask.percent === null ? '' : String(ask.percent), fixed: ask.fixed === null ? '' : String(ask.fixed), marketing: ask.marketing === null ? '' : String(ask.marketing), days: ask.days === null ? '' : String(ask.days), answer: ask.answer ?? '' });
    const { data, errors } = form;
    return (
        <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/sellers/asks/${ask.id}/answer`, { preserveScroll: true, onSuccess: done }); }}>
            <div role="group" aria-label="How you charge" className="grid grid-cols-2 gap-2">{([['percent', 'Part of the price'], ['fixed', 'One amount']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={data.way === key} onClick={() => form.setData('way', key)} className={`min-h-11 rounded-control border px-2 font-medium ${data.way === key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface'}`}>{label}</button>)}</div>
            <div className="grid grid-cols-2 gap-4">{data.way === 'percent' ? <TextField label="Your part (%)" inputMode="decimal" placeholder="2.0" value={data.percent} onChange={(event) => form.setData('percent', event.target.value)} error={errors.percent} /> : <TextField label="Your fee ($)" inputMode="numeric" value={data.fixed} onChange={(event) => form.setData('fixed', event.target.value.replace(/\D/g, ''))} error={errors.fixed} />}<TextField required label="Marketing ($)" inputMode="numeric" value={data.marketing} onChange={(event) => form.setData('marketing', event.target.value.replace(/\D/g, ''))} error={errors.marketing} /></div>
            <TextField required label="How many days do they stay with you?" help="0 means that they can end any day." inputMode="numeric" value={data.days} onChange={(event) => form.setData('days', event.target.value.replace(/\D/g, ''))} error={errors.days} />
            <TextArea label="Why you?" rows={4} maxLength={1000} value={data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={errors.answer} />
            <p className="text-sm text-ink-soft">With GST. The owner sees the whole sum beside the others. Do not say what the home is worth here.</p>
            <Button type="submit" busy={form.processing}>Send to the owner</Button>
        </form>
    );
}

/** For a home that the owner rents out: weeks of rent for a tenant, and a part of the rent for looking after it. */
function RentAnswer({ ask, done }: { ask: Ask; done: () => void }) {
    const form = useForm({ weeks: ask.weeks === null ? '' : String(ask.weeks), percent: ask.percent === null ? '' : String(ask.percent), marketing: ask.marketing === null ? '' : String(ask.marketing), days: ask.days === null ? '' : String(ask.days), answer: ask.answer ?? '' });
    const { data, errors } = form;
    const week = ask.rent === null ? null : ask.isYear ? ask.rent / 52 : ask.rent;
    const sum = week === null || data.weeks === '' ? null : week * Number(data.weeks) + (week * 52 * Number(data.percent || 0)) / 100 + Number(data.marketing || 0);
    return (
        <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/sellers/asks/${ask.id}/answer`, { preserveScroll: true, onSuccess: done }); }}>
            <div className="grid items-start gap-4 sm:grid-cols-2"><TextField required label="To find a tenant (weeks of rent)" help="Such as 1 or 1.5" inputMode="decimal" value={data.weeks} onChange={(event) => form.setData('weeks', event.target.value)} error={errors.weeks} /><TextField label="To look after it (% of the rent)" help="Leave it empty when you only find the tenant" inputMode="decimal" value={data.percent} onChange={(event) => form.setData('percent', event.target.value)} error={errors.percent} /></div>
            <div className="grid items-start gap-4 sm:grid-cols-2"><TextField required label="Marketing ($)" help="0 when there is none" inputMode="numeric" value={data.marketing} onChange={(event) => form.setData('marketing', event.target.value.replace(/\D/g, ''))} error={errors.marketing} /><TextField required label="How many days do they stay with you?" help="0 means that they can end any day" inputMode="numeric" value={data.days} onChange={(event) => form.setData('days', event.target.value.replace(/\D/g, ''))} error={errors.days} /></div>
            <TextArea label="Why you?" rows={4} maxLength={1000} value={data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={errors.answer} />
            {sum !== null && Number.isFinite(sum) && <p aria-live="polite" className="rounded-control bg-action-soft px-4 py-3">The owner sees: <strong>{dollars(sum)}</strong> in the first year.</p>}
            <p className="text-sm text-ink-soft">With GST. You pay the package at SRE when you list the home. The owner pays SRE nothing.</p>
            <Button type="submit" busy={form.processing}>Send to the owner</Button>
        </form>
    );
}
