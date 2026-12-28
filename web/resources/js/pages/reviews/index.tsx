import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Face } from '@/pages/site/agent-card';
import { AiTools, type AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Send, Star } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { Average, Complain, ReviewView, Spread, type ReviewCard, type StarNumbers } from './parts';

type Mine = { token: string; how: string; agent: { name: string; slug: string; photo: string | null }; review: (ReviewCard & { status: string; why: string | null }) | null };
type About = ReviewCard & { replyWaits: boolean; complaint: { status: string; answer: string | null } | null };
type Agent = StarNumbers & { show: string; months: { at: string; total: number; average: number | null }[]; open: number; slug: string; reviews: About[]; older: string | null; newer: string | null; homes: { id: number; address: string }[]; asked: number; ai: AiOffer };
type Props = { write: Mine[]; agent: Agent | null; reasons: Record<string, string> };

export default function Reviews({ write, agent, reasons }: Props) {
    const [asking, setAsking] = useState(false);
    return (
        <>
            <Head title="Reviews" />
            <PageTitle title="Reviews" actions={agent ? <><ButtonLink look="line" href={`/agent/${agent.slug}#review`}>See my page</ButtonLink><Button onClick={() => setAsking(true)}><Send size={17} aria-hidden />Ask a past client</Button></> : undefined}>{agent ? 'What people say about you. A short answer helps, also after a hard review.' : 'Agents you sold, bought, rented or visited a home with. Your words help the next person.'}</PageTitle>
            {agent && <ForAgent agent={agent} reasons={reasons} />}
            {(!agent || write.length > 0) && <Card title={agent ? 'Agents you dealt with yourself' : 'Your agents'}>{write.length === 0 ? <Empty title="Nobody yet" icon={Star} action={{ label: 'Find an open home', href: '/search' }}>After you visit, rent or buy a home with an agent, you can say how it was.</Empty> : <ul className="divide-y divide-line *:py-4 *:first:pt-0 *:last:pb-0">{write.map((one) => <Write key={one.token} one={one} />)}</ul>}</Card>}
            {agent && <Dialog title="Ask a past client" open={asking} onClose={() => setAsking(false)}><Invite homes={agent.homes} done={() => setAsking(false)} /></Dialog>}
        </>
    );
}

function Write({ one }: { one: Mine }) {
    return (
        <li>
            <div className="flex flex-wrap items-center gap-3.5"><span><Face name={one.agent.name} photo={one.agent.photo} size="size-13 text-lg" /></span><div className="min-w-0 flex-1"><p className="font-semibold">{one.agent.name}</p><p className="text-ink-soft">{one.how}</p></div>{one.review?.status === 'waiting' && <Badge tone="warn">SRE reads it</Badge>}{one.review?.status === 'off' && <Badge tone="bad">Not on the site</Badge>}<ButtonLink look={one.review ? 'line' : 'action'} href={`/review/${one.token}`} className="max-sm:w-full sm:w-44">{one.review ? 'Change my review' : 'Write a review'}</ButtonLink></div>
            {one.review && <div className="mt-4 rounded-card bg-canvas p-4"><ReviewView one={one.review} agent={one.agent.name.split(' ')[0]} />{one.review.status !== 'live' && one.review.why && <p className="mt-3 font-medium text-bad">{one.review.why}</p>}</div>}
        </li>
    );
}

function ForAgent({ agent, reasons }: { agent: Agent; reasons: Record<string, string> }) {
    const wrote = agent.months.reduce((sum, one) => sum + one.total, 0);
    const chip = (on: boolean) => `min-h-11 rounded-control border px-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <>
            <KpiGrid items={[
                { label: 'My stars', value: agent.average === null ? 'None yet' : agent.average.toFixed(1), note: agent.count === 0 ? 'Ask a past client' : `From ${agent.count} ${agent.count === 1 ? 'person' : 'people'}`, tone: agent.average !== null && agent.average >= 4 ? 'good' : 'plain' },
                { label: 'Waiting for an answer', value: formatNumber(agent.open), note: agent.open ? 'Answer these first' : 'All answered', tone: agent.open ? 'warn' : 'good', href: '/reviews?show=open' },
                { label: 'Would choose me again', value: agent.again === null ? 'None yet' : `${agent.again}%`, note: 'Of those who said', tone: 'plain' },
                { label: 'People we asked', value: formatNumber(agent.asked), note: `${formatNumber(wrote)} wrote in 12 months`, tone: 'plain' },
            ]} />
            <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card title="What they say">
                    <div role="group" aria-label="Show" className="grid grid-cols-3 gap-2">{([['all', 'All'], ['open', 'No answer yet'], ['hard', '3 stars or less']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={agent.show === key} onClick={() => router.get('/reviews', { show: key }, { preserveScroll: true })} className={chip(agent.show === key)}>{label}</button>)}</div>
                    {agent.reviews.length === 0 ? <Empty title="Nothing here" icon={Star}>{agent.count === 0 ? 'We ask your sellers and buyers by ourselves after each sale. You can also ask a past client.' : 'Choose All to see the others.'}</Empty> : <ul className="mt-5 divide-y divide-line *:py-5 *:first:pt-0 *:last:pb-0">{agent.reviews.map((one) => <li key={one.id}><Answer key={`${one.id}${one.reply}`} one={one} offer={agent.ai} reasons={reasons} /></li>)}</ul>}
                    {(agent.older || agent.newer) && <div className="mt-4 grid grid-cols-2 gap-2.5">{agent.newer ? <ButtonLink href={agent.newer} look="line">Back</ButtonLink> : <span />}{agent.older && <ButtonLink href={agent.older} look="line">Next</ButtonLink>}</div>}
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="My stars">{agent.count === 0 ? <p className="text-ink-soft">Your first review shows here.</p> : <div className="space-y-5"><Average numbers={agent} /><Spread spread={agent.spread} count={agent.count} /></div>}</Card>
                    {wrote > 0 && <Card title="Reviews each month" note="last 12 months"><ColumnChart title="Reviews each month" name="Reviews" labels={agent.months.map((one) => new Intl.DateTimeFormat('en-AU', { month: 'short', timeZone: 'UTC' }).format(new Date(`${one.at}T00:00:00Z`)))} values={agent.months.map((one) => one.total)} /></Card>}
                    {agent.good.length > 0 && <Card title="What people like"><RankBars items={agent.good.map((one) => ({ label: one.label, value: one.total }))} /></Card>}
                </div>
            </div>
        </>
    );
}

function Answer({ one, offer, reasons }: { one: About; offer: AiOffer; reasons: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [left, setLeft] = useState(offer.left);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const form = useForm({ reply: one.reply ?? '' });
    const draft = async () => {
        if (!offer.on) { form.setData('reply', `Thank you, ${one.name.split(' ')[0]}. ${one.stars > 3 ? 'It was a pleasure to help you.' : 'I am sorry that it felt this way. Please call me, I would like to put it right.'}`); return; }
        setBusy(true);
        const got = await postJson<{ text: string | null; left: number | null; problem: string | null }>(`/reviews/${one.id}/draft`);
        setBusy(false);
        if (got?.text) form.setData('reply', got.text);
        if (got?.left !== null && got?.left !== undefined) setLeft(got.left);
        setProblem(got?.text ? null : (got?.problem ?? 'That did not work. Please try again.'));
    };
    return (
        <ReviewView one={{ ...one, reply: open ? null : one.reply }} agent="You">
            {one.replyWaits && <p className="mt-2"><Badge tone="warn">SRE reads your answer first</Badge></p>}
            {one.complaint && <p className="mt-2 rounded-control bg-canvas px-4 py-3">{one.complaint.status === 'open' ? 'You reported this review. A person at SRE looks at it.' : `SRE: ${one.complaint.answer}`}</p>}
            {open ? (
                <form className="mt-4 space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(`/reviews/${one.id}/reply`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                    <TextArea required label="Your answer" help="Everyone can read it." rows={4} maxLength={800} value={form.data.reply} onChange={(event) => form.setData('reply', event.target.value)} error={form.errors.reply ?? problem ?? undefined} />
                    <AiTools offer={{ ...offer, costs: { 'reply-draft': offer.costs['lead-reply'] ?? 1 } }} task="reply" hasText={false} busy={busy} left={left} draft={draft} improve={() => undefined} undo={null} />
                    <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setOpen(false)}>Back</Button><Button type="submit" busy={form.processing}>Post my answer</Button></div>
                </form>
            ) : <div className="mt-2 flex flex-wrap items-center gap-x-5"><button type="button" onClick={() => setOpen(true)} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.reply ? 'Change my answer' : 'Answer'}</button>{one.complaint?.status !== 'open' && <Complain id={one.id} reasons={reasons} label="Something is wrong" />}</div>}
        </ReviewView>
    );
}

function Invite({ homes, done }: { homes: { id: number; address: string }[]; done: () => void }) {
    const form = useForm<{ home: number | ''; name: string; email: string; was: string }>({ home: homes[0]?.id ?? '', name: '', email: '', was: 'owner' });
    if (homes.length === 0) return <p>First you need a home on SRE that is sold or let. Then you can ask the people of that sale.</p>;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/reviews/invite', { preserveScroll: true, onSuccess: done }); }}>
            <p>For a client who is not on SRE. We send one email and one reminder. The review says that you asked for it.</p>
            <label className="block font-medium">Which home?<select value={form.data.home} onChange={(event) => form.setData('home', Number(event.target.value))} className="mt-1.5 min-h-12 w-full rounded-control border border-line-strong bg-surface px-3 font-normal">{homes.map((one) => <option key={one.id} value={one.id}>{one.address}</option>)}</select></label>
            <fieldset><legend className="font-medium">They were</legend><div className="mt-1.5 grid grid-cols-2 gap-2">{([['owner', 'The owner'], ['buyer', 'The buyer or renter']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={form.data.was === key} onClick={() => form.setData('was', key)} className={`min-h-11 rounded-control border px-2 font-medium ${form.data.was === key ? 'border-action bg-action text-white' : 'border-line-strong'}`}>{label}</button>)}</div></fieldset>
            <TextField label="Their name" required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
            <TextField label="Their email" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
            <Button type="submit" busy={form.processing} busyText="Sending" className="w-full">Ask them</Button>
        </form>
    );
}
