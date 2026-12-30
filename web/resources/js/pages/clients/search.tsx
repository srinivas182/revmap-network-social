import { Head, router, useForm } from '@inertiajs/react';
import { FileText, Phone } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { HomeLine, type Brief, type Pick } from './parts';

type Props = { search: Brief; picks: Pick[]; agent: { name: string; photo: string | null; phone: string | null; slug: string | null } };
const choices = [['yes', 'I like it'], ['maybe', 'Maybe'], ['no', 'No']] as const;

export default function Search({ search, picks, agent }: Props) {
    const [leaving, setLeaving] = useState(false);
    const isOpen = ['new', 'open'].includes(search.status);
    const count = (answer: string | null) => picks.filter((one) => one.answer === answer).length;
    return (
        <>
            <Head title="My search" />
            <PageTitle title="My search">{search.wishWords}</PageTitle>
            {!isOpen && <div className="mb-4"><Notice tone={search.status === 'bought' ? 'good' : 'info'}>{search.status === 'bought' ? 'You found your home. Congratulations!' : 'This search has ended.'}</Notice></div>}
            {search.paper.state === 'waits' && isOpen && <Agree search={search} agent={agent.name} />}
            <KpiGrid items={[{ label: 'Homes for you', value: String(picks.length), note: `${picks.filter((one) => !one.seen).length} new`, tone: 'plain' }, { label: 'You like', value: String(count('yes')), note: `${count('maybe')} maybe`, tone: count('yes') ? 'good' : 'plain' }, { label: 'Waits for you', value: String(count(null)), note: 'Say what you think', tone: count(null) ? 'warn' : 'good' }]} />
            <div className="grid gap-4 xl:grid-cols-[1.6fr_1fr] xl:items-start xl:gap-5">
                <section aria-label="Homes" className="grid min-w-0 gap-3.5">{picks.length === 0 ? <Card><Empty title="No homes yet">{agent.name} looks for you. We tell you when the first one is here.</Empty></Card> : picks.map((one) => <Home key={one.id} one={one} search={search.id} agent={agent.name.split(' ')[0] ?? ''} isOpen={isOpen} />)}</section>
                <div className="grid gap-4 xl:gap-5">
                    <Card title="Your agent"><div className="flex items-center gap-3">{agent.photo && <img src={agent.photo} alt="" className="size-14 rounded-pill object-cover" />}<p className="text-lg font-semibold">{agent.name}</p></div><div className="mt-4 grid gap-2">{agent.phone && <ButtonLink plain href={`tel:${agent.phone.replace(/[^\d+]/g, '')}`}><Phone size={18} aria-hidden />Call {agent.phone}</ButtonLink>}{agent.slug && <ButtonLink look="line" href={`/agent/${agent.slug}`}>See the profile</ButtonLink>}</div></Card>
                    {search.words && <Card title="What you look for"><p>{search.words}</p><p className="mt-2 text-ink-soft">Is this not right any more? Tell your agent.</p></Card>}
                    {search.paper.agreed && <Card title="Your agreement"><p>{search.paper.agreed.name} said yes on {formatDateTime(search.paper.agreed.at)}.{search.paper.until && ` Good until ${formatDay(search.paper.until)}.`}</p><ButtonLink look="line" plain className="mt-3 w-full" href={`/my-search/${search.id}/paper`}>Read it</ButtonLink></Card>}
                    {isOpen && <Button look="line" onClick={() => setLeaving(true)}>End this search</Button>}
                </div>
            </div>
            <Dialog title="End this search?" open={leaving} onClose={() => setLeaving(false)}><p>{agent.name} stops looking for you here. Your agreement can still ask something of you, so read it first or call them.</p><Button look="danger" className="mt-4 w-full" onClick={() => router.post(`/my-search/${search.id}/leave`, {}, { onSuccess: () => setLeaving(false) })}>End it</Button></Dialog>
        </>
    );
}

function Home({ one, search, agent, isOpen }: { one: Pick; search: number; agent: string; isOpen: boolean }) {
    const form = useForm<{ answer: string; reply: string }>({ answer: one.answer ?? '', reply: one.reply ?? '' });
    const isNew = form.data.answer !== (one.answer ?? '') || form.data.reply !== (one.reply ?? '');
    // One press is the answer. The reason can follow.
    const say = (answer: string) => { form.setData('answer', answer); router.post(`/my-search/${search}/homes/${one.id}`, { answer, reply: form.data.reply }, { preserveScroll: true, preserveState: true }); };
    return (
        <Card>
            {!one.seen && <p className="mb-2"><Badge tone="info">New</Badge></p>}
            <HomeLine {...one} />
            {one.note && <p className="mt-3 rounded-control bg-canvas px-3.5 py-2.5"><strong>{agent}:</strong> {one.note}</p>}
            {isOpen ? <form className="mt-3 border-t border-line pt-3" onSubmit={(event) => { event.preventDefault(); form.post(`/my-search/${search}/homes/${one.id}`, { preserveScroll: true, preserveState: true }); }}>
                <fieldset><legend className="sr-only">What do you think?</legend><div className="grid grid-cols-3 gap-2">{choices.map(([value, label]) => <label key={value} className="flex min-h-12 cursor-pointer items-center justify-center rounded-control border border-line-strong px-2 text-center font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name={`answer-${one.id}`} className="sr-only" checked={form.data.answer === value} onChange={() => say(value)} />{label}</label>)}</div></fieldset>
                {form.data.answer !== '' && <div className="mt-3 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end"><TextField label="Why? You can leave it empty" maxLength={500} value={form.data.reply} onChange={(event) => form.setData('reply', event.target.value)} error={form.errors.reply} />{isNew && <Button type="submit" className="min-h-12" busy={form.processing}>Send</Button>}</div>}
            </form> : one.answer && <p className="mt-3 text-ink-soft">You said: {choices.find(([value]) => value === one.answer)?.[1]}</p>}
        </Card>
    );
}

function Agree({ search, agent }: { search: Brief; agent: string }) {
    const form = useForm({ name: '', sure: false });
    return (
        <Card title={`${agent} sent you an agreement`} className="mb-5">
            <p>It says what they may do for you, what you pay and until when. Read all of it. You do not have to say yes today, and you can ask a lawyer first.</p>
            {search.paper.until && <p className="mt-1 text-ink-soft">Good until {formatDay(search.paper.until)}.</p>}
            <ButtonLink look="line" plain className="mt-3 w-full sm:w-auto" href={`/my-search/${search.id}/paper`}><FileText size={18} aria-hidden />Read the agreement</ButtonLink>
            <form className="mt-4 grid gap-3 border-t border-line pt-4" onSubmit={(event) => { event.preventDefault(); form.post(`/my-search/${search.id}/agree`, { preserveScroll: true }); }}>
                <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" className="size-6 accent-[var(--color-action)]" checked={form.data.sure} onChange={(event) => form.setData('sure', event.target.checked)} />I read it and I say yes to it</label>{form.errors.sure && <p role="alert" className="font-medium text-bad">{form.errors.sure}</p>}
                <div className="max-w-md"><TextField label="Your full name" required maxLength={80} autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /></div>
                <Button type="submit" className="sm:w-60" busy={form.processing} disabled={!form.data.sure}>Say yes</Button>
            </form>
        </Card>
    );
}
