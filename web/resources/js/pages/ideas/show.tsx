import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { formatDateTime, formatDate } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { creditWords } from './thanks';

type Told = { id: number; kind: string; title: string; words: string; page: string | null; device: string | null; picture: boolean; who: string; whoId: number | null; role: string; at: string };
type Props = { idea: Told & { step: string; label: string; answer: string | null; size: string | null; liveOn: string | null; isPrivate: boolean }; same: Told[]; close: { id: number; title: string; step: string; byAi: boolean }[]; thanks: { id: number; name: string; credits: number; wall: string; seen: boolean }[]; steps: { key: string; label: string }[]; sizes: { key: string; label: string; credits: number }[]; today: string; signature: string };
const ready = ['Your idea made Social Real Estate better for everyone. Thank you.', 'You looked closely, and now it works for everyone. Thank you.', 'People like you build this place with us. Thank you.'];

export default function Show({ idea, same, close, thanks, steps, sizes, today, signature }: Props) {
    const isLive = idea.step === 'live';
    return (
        <>
            <Head title={idea.title} />
            <Link href="/admin/ideas" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Ideas and issues</Link>
            <PageTitle title={idea.title}>{idea.label}{same.length > 0 && `, ${same.length + 1} people told us`}</PageTitle>
            {idea.isPrivate && <div className="mb-4"><Notice tone="bad">Private. Only people who may open Platform health can read this. Do not copy it into a chat or an email.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="The first report"><Report one={idea} /></Card>
                    {same.length > 0 && <Card title="The same, from others"><ul>{same.map((one) => <li key={one.id} className="border-t border-line py-4 first:border-0 first:pt-0"><p className="mb-1 font-semibold">{one.title}</p><Report one={one} /></li>)}</ul></Card>}
                    {!isLive && close.length > 0 && <Card title="Is it one of these?"><ul>{close.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0"><span className="min-w-0 flex-1 basis-56"><Link href={`/admin/ideas/${one.id}`} className="flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.title}</Link><span className="text-ink-soft">{one.step}{one.byAi && ', AI thinks so'}</span></span><Button look="line" className="w-36" onClick={() => router.post(`/admin/ideas/${idea.id}/same`, { other: one.id })}>It is the same</Button></li>)}</ul></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {isLive ? <Card title="Thanked" note={idea.liveOn ? `live since ${formatDate(idea.liveOn)}` : undefined}><ul>{thanks.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.name}</strong><span className="text-ink-soft">{one.seen ? 'Saw it' : 'Has not seen it yet'}, {one.wall === 'yes' ? 'on the wall' : one.wall === 'no' ? 'not on the wall' : 'has not chosen'}</span></span><span className="font-semibold">{one.credits > 0 ? `+${creditWords(one.credits)}` : 'Thank-you'}</span></li>)}</ul></Card>
                        : <><Move id={idea.id} now={idea.step} answer={idea.answer} steps={steps} /><Live id={idea.id} sizes={sizes} today={today} others={same.length} signature={signature} /></>}
                </div>
            </div>
        </>
    );
}

function Report({ one }: { one: Told }) {
    return (
        <>
            <p className="text-ink-soft">{one.whoId ? <Link href={`/admin/people/${one.whoId}`} className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">{one.who}</Link> : one.who}, {one.role}, {formatDateTime(one.at)}</p>
            <p className="mt-2 whitespace-pre-line wrap-anywhere">{one.words}</p>
            <p className="mt-2 text-sm text-ink-soft">{[one.page && `Page: ${one.page}`, one.device].filter(Boolean).join('. ')}</p>
            {one.picture && <a href={`/admin/ideas/${one.id}/picture`} target="_blank" rel="noopener"><img src={`/admin/ideas/${one.id}/picture`} alt="What they sent. Opens large" className="mt-3 max-h-96 rounded-control border border-line" /></a>}
        </>
    );
}

function Move({ id, now, answer, steps }: { id: number; now: string; answer: string | null; steps: { key: string; label: string }[] }) {
    const form = useForm({ step: now === 'new' ? 'looking' : now, answer: answer ?? '' });
    return (
        <Card title="Where is it?">
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/ideas/${id}/step`, { preserveScroll: true }); }}>
                <div role="group" aria-label="Step" className="grid grid-cols-2 gap-2">{steps.map((one) => <button key={one.key} type="button" aria-pressed={form.data.step === one.key} onClick={() => form.setData('step', one.key)} className={`min-h-11 rounded-control border font-medium ${form.data.step === one.key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{one.label}</button>)}</div>
                <TextArea label="A word to them" help={form.data.step === 'notnow' ? 'Say why. They get it by email.' : form.data.step === 'planned' ? 'They get it by email.' : 'They see it on their page.'} required={form.data.step === 'notnow'} rows={3} maxLength={600} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} />
                <Button type="submit" look="line" busy={form.processing} className="w-full">Save</Button>
            </form>
        </Card>
    );
}

function Live({ id, sizes, today, others, signature }: { id: number; sizes: { key: string; label: string; credits: number }[]; today: string; others: number; signature: string }) {
    const form = useForm({ size: 'small', message: ready[0] ?? '', on: today });
    const at = ready.indexOf(form.data.message);
    return (
        <Card title="It is live">
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/ideas/${id}/live`, { preserveScroll: true }); }}>
                <div><p className="mb-2 font-medium">How big was it?</p><div role="group" aria-label="How big was it?" className="grid grid-cols-3 gap-2">{sizes.map((one) => <button key={one.key} type="button" aria-pressed={form.data.size === one.key} onClick={() => form.setData('size', one.key)} className={`min-h-15 rounded-control border leading-tight font-medium ${form.data.size === one.key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{one.label}<span className="block text-sm">{one.credits} credits</span></button>)}</div></div>
                <div><TextArea label="Thank-you" help="Everyone can read this on the wall. Do not say what it was about." required rows={3} maxLength={300} value={form.data.message} onChange={(event) => form.setData('message', event.target.value)} error={form.errors.message} /><button type="button" onClick={() => form.setData('message', ready[(at + 1) % ready.length] ?? '')} className="min-h-11 font-medium text-action-dark hover:underline">Other words</button></div>
                <TextField label="Live since" type="date" max={today} value={form.data.on} onChange={(event) => form.setData('on', event.target.value)} error={form.errors.on} />
                <p className="rounded-control bg-canvas px-4 py-3">The first person gets the credits{others > 0 && `, and ${others === 1 ? 'the other one gets' : `the other ${others} get`} a thank-you`}. The email is signed by: {signature}.</p>
                <Button type="submit" busy={form.processing} busyText="Thanking them" className="min-h-13 w-full">Thank them now</Button>
            </form>
        </Card>
    );
}
