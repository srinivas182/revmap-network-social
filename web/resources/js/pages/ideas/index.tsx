import { Head, Link, useForm } from '@inertiajs/react';
import { Bug, Gift, Lightbulb, ShieldAlert } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { formatDateTime, formatNumber, formatDate } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge as Mark, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { ShareDialog } from '@/ui/public/share-dialog';
import { TextArea } from '@/ui/text-area';
import { creditWords, WallChoice, type Thank } from './thanks';

type Kind = 'idea' | 'issue' | 'security';
type Idea = { id: number; kind: Kind; title: string; words: string; step: string; label: string; answer: string | null; picture: boolean; at: string };
type Props = { ideas: Idea[]; thanks: Thank[]; steps: { key: string; label: string }[]; gift: number; wall: boolean; from: string | null };
const kinds = [['idea', 'An idea', Lightbulb], ['issue', 'Something is wrong', Bug], ['security', 'A security problem', ShieldAlert]] as const;

export default function Ideas({ ideas, thanks, steps, gift, wall, from }: Props) {
    const [giving, setGiving] = useState(false);
    return (
        <>
            <Head title="Ideas" />
            <PageTitle title="Ideas" actions={wall ? <ButtonLink href="/thanks" look="line">Recognition wall</ButtonLink> : undefined}>Tell us what would help you, or what is wrong. A person reads every one, and you see each step.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1fr_1.25fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Tell from={from} />
                    {gift > 0 && <Card title="Your AI credits"><p>You have {creditWords(gift)} of your own. Keep them, or give them to your agent or a community group.</p><Button look="line" className="mt-3 w-full" onClick={() => setGiving(true)}><Gift size={18} aria-hidden />Give credits</Button></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {thanks.length > 0 && <Card title="Thank you"><ul>{thanks.map((one) => <Thanked key={one.id} one={one} wall={wall} />)}</ul></Card>}
                    <Card title="What you told us">{ideas.length === 0 ? <Empty title="Nothing yet">Small things count too. When yours goes live, we thank you.</Empty> : <ul>{ideas.map((one) => <Told key={one.id} idea={one} steps={steps} />)}</ul>}</Card>
                </div>
            </div>
            <Dialog title="Give credits" open={giving} onClose={() => setGiving(false)}><Give most={gift} done={() => setGiving(false)} /></Dialog>
        </>
    );
}

function Tell({ from }: { from: string | null }) {
    const form = useForm<{ kind: Kind; title: string; words: string; page: string; picture: File | null }>({ kind: 'idea', title: '', words: '', page: from ?? '', picture: null });
    const { kind } = form.data;
    return (
        <Card title="Tell us">
            <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/ideas', { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                <div role="group" aria-label="What is it?" className="grid gap-2 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">{kinds.map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={kind === key} onClick={() => form.setData('kind', key)} className={`flex min-h-12 items-center gap-2.5 rounded-control border px-3 text-left leading-tight font-medium xl:min-h-15 ${kind === key ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong hover:bg-canvas'}`}><Icon size={20} aria-hidden className="shrink-0" />{label}</button>)}</div>
                {kind === 'security' && <p className="rounded-control bg-action-soft px-4 py-3">Only the few people who look after our systems can read this. Never send a password.</p>}
                <TextField label="In a few words" required maxLength={120} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} />
                <TextArea label={kind === 'idea' ? 'How would it help you?' : 'What did you do, and what happened?'} required rows={4} maxLength={4000} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                <TextField label="On which page?" help="Leave it empty when it is about everything." maxLength={250} value={form.data.page} onChange={(event) => form.setData('page', event.target.value)} error={form.errors.page} />
                <FileField label="Add a picture" help="A screenshot helps. Up to 10 MB." accept="image/jpeg,image/png,image/webp" file={form.data.picture} onChange={(file) => form.setData('picture', file)} error={form.errors.picture} />
                <Button type="submit" busy={form.processing} busyText="Sending" className="min-h-13 w-full">Send</Button>
            </form>
        </Card>
    );
}

export function Steps({ step, steps }: { step: string; steps: { key: string; label: string }[] }) {
    const at = steps.findIndex((one) => one.key === step);
    if (at < 0) return null;
    return <ol aria-label={`Step ${at + 1} of ${steps.length}: ${steps[at]?.label}`} className="mt-3 grid gap-1.5" style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}>{steps.map((one, index) => <li key={one.key} aria-hidden className={`border-t-4 pt-1 text-sm leading-tight ${index <= at ? (step === 'live' ? 'border-chart-3' : 'border-action') : 'border-line'} ${index === at ? 'font-semibold' : 'text-ink-soft'}`}>{one.label}</li>)}</ol>;
}

function Told({ idea, steps }: { idea: Idea; steps: { key: string; label: string }[] }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="border-t border-line py-4 first:border-0 first:pt-0">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="flex min-h-11 w-full items-start justify-between gap-3 text-left"><span className="min-w-0"><strong className="block font-semibold wrap-anywhere">{idea.title}</strong><span className="text-sm text-ink-soft">{kinds.find(([key]) => key === idea.kind)?.[1]}, {formatDateTime(idea.at)}</span></span>{idea.step === 'notnow' && <Mark>Not now</Mark>}</button>
            <Steps step={idea.step} steps={steps} />
            {idea.answer && <p className="mt-3 rounded-control bg-canvas px-4 py-3"><strong>SRE:</strong> {idea.answer}</p>}
            {open && <><p className="mt-3 whitespace-pre-line wrap-anywhere">{idea.words}</p>{idea.picture && <img src={`/ideas/${idea.id}/picture`} alt="What you sent" className="mt-3 max-h-80 rounded-control border border-line" />}</>}
        </li>
    );
}

function Thanked({ one, wall }: { one: Thank; wall: boolean }) {
    const [changing, setChanging] = useState(false);
    const [sharing, setSharing] = useState(false);
    const ask = wall && (one.wall === 'ask' || changing);
    return (
        <li className="border-t border-line py-4 first:border-0 first:pt-0">
            <p className="text-lg font-semibold">{one.message}</p>
            <p className="text-ink-soft">Live since {formatDate(one.on)}{one.credits > 0 && <>, <span className="font-semibold text-good">+{creditWords(one.credits)}</span></>}</p>
            {ask ? <WallChoice key={one.wall} one={one} done={() => setChanging(false)} /> : wall && <><p className="mt-1">{one.wall === 'yes' ? <>On the wall as <Link href={`/thanks/${one.token}`} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">{one.name}</Link></> : 'Your name is not on the wall.'}</p><div className="mt-2 grid grid-cols-2 gap-2">{one.wall === 'yes' && <Button onClick={() => setSharing(true)}>Share</Button>}<Button look="line" className={one.wall === 'yes' ? '' : 'col-span-2'} onClick={() => setChanging(true)}>Change</Button></div></>}
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/thanks/${one.token}`} title={`${one.name ?? ''} helped make Social Real Estate better`} />
        </li>
    );
}

type Friend = { kind: string; id: number; name: string; detail: string };
function Give({ most, done }: { most: number; done: () => void }) {
    const [typed, setTyped] = useState('');
    const [found, setFound] = useState<Friend[] | null>(null);
    const [to, setTo] = useState<Friend | null>(null);
    const form = useForm({ credits: String(most) });
    const errors = form.errors as Record<string, string>;
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => {
            if (typed.trim().length < 2) { setFound(null); return; }
            fetch(`/ideas/friends?q=${encodeURIComponent(typed)}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setFound(((await answer.json()) as { friends: Friend[] }).friends); }).catch(() => undefined);
        }, 300);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [typed]);
    if (!to) return <div className="min-h-60 space-y-3"><TextField label="Agent or community group" placeholder="Type a name" value={typed} onChange={(event) => setTyped(event.target.value)} />{found?.length === 0 && <p role="status">Nobody with that name. Check the spelling.</p>}<ul className="grid gap-2">{(found ?? []).map((one) => <li key={one.kind + one.id}><button type="button" onClick={() => setTo(one)} className="flex min-h-14 w-full flex-col justify-center rounded-control border border-line-strong px-4 py-1.5 text-left hover:bg-canvas"><strong className="font-semibold">{one.name}</strong><span className="text-ink-soft">{one.detail}</span></button></li>)}</ul></div>;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ credits: Number(now.credits), kind: to.kind, id: to.id, name: to.name })); form.post('/ideas/give', { preserveScroll: true, onSuccess: done }); }}>
            <p>To <strong>{to.name}</strong>, {to.detail}. This cannot be undone.</p>
            {to.kind === 'group' && <p className="rounded-control bg-canvas px-4 py-3">Groups can use credits when their AI tools open. Until then the credits wait for them.</p>}
            <TextField required label="How many?" help={`You have ${formatNumber(most)}.`} inputMode="numeric" value={form.data.credits} onChange={(event) => form.setData('credits', event.target.value.replace(/\D/g, ''))} error={errors.credits ?? errors.id} />
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setTo(null)}>Back</Button><Button type="submit" busy={form.processing} disabled={form.data.credits === ''}>Give them</Button></div>
        </form>
    );
}
