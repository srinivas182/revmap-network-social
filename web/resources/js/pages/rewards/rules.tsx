import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatMoney } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ReasonDialog } from '@/ui/reason-dialog';

type Rule = { id: number; name: string; version: number; status: 'draft' | 'live' | 'ended'; note: string | null; triedAt: string | null; liveAt: string | null; endedAt: string | null; words: string[]; earned: number };

export const RuleBadge = ({ status }: { status: Rule['status'] }) => <Badge tone={status === 'live' ? 'good' : status === 'draft' ? 'warn' : 'plain'}>{{ live: 'Live', draft: 'Draft', ended: 'Ended' }[status]}</Badge>;

export default function Rules({ rules, advice, isOn }: { rules: Rule[]; advice: string | null; isOn: boolean }) {
    const [stop, setStop] = useState<Rule | null>(null);
    const [old, setOld] = useState(false);
    const shown = rules.filter((one) => old || one.status !== 'ended');
    const ended = rules.length - rules.filter((one) => one.status !== 'ended').length;
    return (
        <>
            <Head title="Reward rules" />
            <Link href="/admin/rewards" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Rewards</Link>
            <PageTitle title="Reward rules" actions={<ButtonLink href="/admin/rewards/rules/new"><Plus size={19} aria-hidden />New rule</ButtonLink>}>Who earns, how much, and when. A change is a new version, so what people earned keeps its own rule.</PageTitle>
            <div className="mb-4 grid gap-2.5">
                {!advice && <Notice tone="warn">No rule can start yet. First get written legal advice about paying people for introductions, and write in the settings who gave it. <Link href="/admin/modules" className="font-semibold underline">Open settings</Link></Notice>}
                {advice && <Notice tone="good">Approved by: {advice}</Notice>}
                {!isOn && rules.some((one) => one.status === 'live') && <Notice tone="warn">The switch “Rewards” is Off, so nothing is counted. <Link href="/admin/modules" className="font-semibold underline">Open switches</Link></Notice>}
            </div>
            {rules.length === 0 ? <Card><Empty title="No rules yet">Start with three drafts from the business plan: the listing fee, the social fee and local adverts. Nothing starts until you say so.</Empty><div className="flex justify-center pb-4"><Button onClick={() => router.post('/admin/rewards/rules/starters')}>Make the three drafts</Button></div></Card> : (
                <ul className="grid gap-4 lg:grid-cols-2 lg:gap-5">{shown.map((one) => (
                    <li key={one.id} className="flex min-w-0 flex-col rounded-card border border-line bg-surface p-4 sm:p-5">
                        <div className="flex items-start justify-between gap-3"><h2 className="text-lg font-semibold wrap-anywhere">{one.name}</h2><RuleBadge status={one.status} /></div>
                        <p className="text-ink-soft">Version {one.version}{one.status === 'live' && one.liveAt && `, live since ${formatDateTime(one.liveAt)}`}{one.status === 'ended' && one.endedAt && `, ended ${formatDateTime(one.endedAt)}`}{one.earned > 0 && `. Earned with it: ${formatMoney(one.earned)}`}</p>
                        {one.note && <div className="mt-3"><Notice tone="warn">{one.note}</Notice></div>}
                        <ul className="mt-3 mb-4 list-disc space-y-1 pl-5">{one.words.map((words) => <li key={words}>{words}</li>)}</ul>
                        <div className="mt-auto grid grid-cols-2 gap-2.5"><ButtonLink href={`/admin/rewards/rules/${one.id}`} look="line">{one.status === 'draft' ? 'Edit and try' : 'Open'}</ButtonLink>{one.status === 'live' && <Button look="line" onClick={() => setStop(one)}>Stop</Button>}{one.status === 'draft' && <Button look="line" onClick={() => router.delete(`/admin/rewards/rules/${one.id}`)}>Delete</Button>}</div>
                    </li>
                ))}</ul>
            )}
            {ended > 0 && <Button look="line" className="mt-4" aria-expanded={old} onClick={() => setOld(!old)}>{old ? 'Hide ended rules' : `Show ended rules (${ended})`}</Button>}
            <ReasonDialog title={stop ? 'Stop this rule' : null} text={`New payments earn nothing with “${stop?.name ?? ''}”. What people earned before stays theirs.`} action={`/admin/rewards/rules/${stop?.id ?? 0}/stop`} danger onClose={() => setStop(null)} />
        </>
    );
}
