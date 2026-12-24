import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { describeAction } from '@/lib/activity';
import { formatDateTime } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { SelectField } from '@/ui/field';
import { Conversation, type Batch, type Draft } from './conversation';

type Props = {
    ticket: Batch & { id: number; name: string; about: string; topic: string; isUrgent: boolean; dueAt: string | null; isLate: boolean; isClosed: boolean; staffId: number | null; helped: boolean | null; at: string; seenTo: number };
    person: { id: number | null; email: string | null; phone: string | null; joinedAt: string | null; seenAt: string | null; roles: { label: string; agency: string | null; status: string }[] };
    earlier: { id: number; about: string; at: string; isClosed: boolean }[]; did: { id: number; action: string; subject: string; at: string }[]; staff: Record<string, string>; topics: { key: string; label: string }[]; hasAi: boolean; articles: { title: string; link: string }[];
};

export default function Ticket({ ticket, person, earlier, did, staff, topics, hasAi, articles }: Props) {
    const change = (what: Record<string, string | boolean | null>) => router.put(`/admin/support/${ticket.id}`, what, { preserveScroll: true });
    return (
        <>
            <Head title={ticket.about} />
            <Link href="/admin/support" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Help desk</Link>
            <div className="mb-4 flex flex-wrap items-center gap-2.5"><h1 className="w-full text-2xl font-bold wrap-anywhere sm:w-auto">{ticket.about}</h1><Badge>Request {ticket.id}</Badge>{ticket.isUrgent && <Badge tone="bad">Safety</Badge>}{ticket.isClosed ? <Badge tone="good">Done</Badge> : ticket.dueAt && <Badge tone={ticket.isLate ? 'bad' : 'info'}>{ticket.isLate ? 'Late since' : 'Answer before'} {formatDateTime(ticket.dueAt)}</Badge>}{ticket.helped !== null && <Badge tone={ticket.helped ? 'good' : 'warn'}>{ticket.helped ? 'It helped' : 'It did not help'}</Badge>}</div>
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="flex h-[calc(100dvh-14rem)] min-h-105 min-w-0 flex-col overflow-hidden rounded-card border border-line"><Conversation address={`/admin/support/${ticket.id}`} about={`thread.${ticket.id}`} first={ticket} seenTo={ticket.seenTo} closed={null} canNote tools={(set, words) => <Tools id={ticket.id} hasAi={hasAi} articles={articles} set={set} words={words} />} /></div>
                <div className="grid min-w-0 gap-4">
                    <Card>
                        <div className="grid gap-3.5"><SelectField label="Who looks after it" value={ticket.staffId ?? ''} onChange={(event) => change({ staff: event.target.value || null })} options={[{ value: '', label: 'Nobody yet' }, ...Object.entries(staff).map(([value, label]) => ({ value, label }))]} /><SelectField label="About" value={ticket.topic} onChange={(event) => change({ topic: event.target.value })} options={topics.map((one) => ({ value: one.key, label: one.label }))} /><Button look={ticket.isClosed ? 'line' : 'action'} onClick={() => change({ done: !ticket.isClosed })}><Check size={19} aria-hidden />{ticket.isClosed ? 'Open it again' : 'Mark as done'}</Button></div>
                    </Card>
                    <Card title={ticket.name}>
                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">{([['Email', person.email], ['Phone', person.phone], ['Joined', person.joinedAt && formatDateTime(person.joinedAt)], ['Last here', person.seenAt && formatDateTime(person.seenAt)]] as const).filter(([, value]) => value).map(([label, value]) => <div key={label} className="contents"><dt className="text-ink-soft">{label}</dt><dd className="wrap-anywhere">{value}</dd></div>)}</dl>
                        {person.id === null ? <p className="mt-2 text-ink-soft">No account. Your answer goes by email.</p> : <><ul className="mt-3 flex flex-wrap gap-2">{person.roles.map((one) => <li key={`${one.label}${one.agency}`}><Badge tone={one.status === 'active' ? 'info' : 'warn'}>{one.label}{one.agency && `, ${one.agency}`}</Badge></li>)}</ul><ButtonLink href={`/admin/people/${person.id}`} look="line" className="mt-4 w-full">See everything about them</ButtonLink></>}
                    </Card>
                    {earlier.length > 0 && <Card title="Asked before"><ul>{earlier.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/support/${one.id}`} className="block min-h-11 py-2 hover:text-action-dark"><span className="font-medium">{one.about}</span><span className="block text-sm text-ink-soft">{formatDateTime(one.at)}, {one.isClosed ? 'done' : 'open'}</span></Link></li>)}</ul></Card>}
                    {did.length > 0 && <Card title="What they did last"><ul>{did.map((one) => <li key={one.id} className="border-t border-line py-2 first:border-0 first:pt-0"><p>{describeAction(one.action, one.subject)}</p><p className="text-sm text-ink-soft">{formatDateTime(one.at)}</p></li>)}</ul></Card>}
                </div>
            </div>
        </>
    );
}

function Tools({ id, hasAi, articles, set, words }: { id: number; hasAi: boolean; articles: Props['articles']; set: (draft: Draft) => void; words: string }) {
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const draft = async () => {
        setBusy(true);
        const answer = await postJson<{ text: string | null; problem: string | null }>(`/admin/support/${id}/draft`);
        setBusy(false);
        if (answer?.text) set({ words: answer.text, reply: null });
        setNote(answer?.text ? 'Written by AI from our help pages. Read it before you send it.' : (answer?.problem ?? 'That did not work. Please try again.'));
    };
    if (!hasAi && articles.length === 0) return null;
    return <div className="mb-2"><div className="flex gap-2 overflow-x-auto pb-1">{hasAi && <Button look="line" className="border-action px-4 text-action-dark" busy={busy} busyText="Writing" disabled={words !== ''} onClick={draft}><Sparkles size={18} aria-hidden />Draft it</Button>}{articles.map((one) => <Button key={one.link} look="line" className="px-4 font-medium" onClick={() => set({ words: `${words}${words ? '\n' : ''}${one.link}`, reply: null })}>{one.title}</Button>)}</div>{note && <div className="mt-2"><Notice>{note}</Notice></div>}</div>;
}
