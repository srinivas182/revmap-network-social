import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Phone, PhoneCall, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { SavedTime } from '@/ui/saved-time';
import { TextArea } from '@/ui/text-area';
import { ago, Heat, type LeadCard } from './parts';

type Full = Pick<LeadCard, 'id' | 'name' | 'about' | 'heat' | 'score' | 'at' | 'late'> & { phone: string; message: string | null; reasons: string[]; reminder: string | null; prep: { wants: string[]; ask: string[]; offer: string } };
type Props = { left: number; done: number; skipped: number[]; ai: AiOffer; lead: Full | null; next: Pick<LeadCard, 'id' | 'name' | 'about' | 'heat' | 'score'>[] };

export default function Calls({ left, done, skipped, ai, lead, next }: Props) {
    const all = left + done;
    return (
        <>
            <Head title="Call list" />
            <Link href="/leads" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Leads</Link>
            <PageTitle title={left === 0 ? 'Nobody waits for a call' : `${left} ${left === 1 ? 'person' : 'people'} to call`}>{left === 0 ? 'New people appear here by themselves.' : 'The one who matters most is first.'}</PageTitle>
            {all > 0 && <div className="mb-5 flex items-center gap-4"><div role="progressbar" aria-label="Calls done today" aria-valuemin={0} aria-valuemax={all} aria-valuenow={done} className="h-2.5 flex-1 overflow-hidden rounded-pill bg-line"><div className="h-full rounded-pill bg-good" style={{ width: `${Math.round((done / all) * 100)}%` }} /></div><p className="font-medium">{done} done today</p></div>}
            {lead ? <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <One key={lead.id} lead={lead} ai={ai} skipped={skipped} mayskip={next.length > 0} />
                {next.length > 0 && <Card title="After this"><ol>{next.map((one) => <li key={one.id} className="flex min-h-16 items-center gap-3 border-t border-line py-2 first:border-0"><div className="min-w-0 flex-1"><p className="font-semibold wrap-anywhere">{one.name}</p><p className="truncate text-ink-soft">{one.about}</p></div><Heat lead={one} /></li>)}</ol></Card>}
            </div> : <Card><div className="mx-auto max-w-md py-6 text-center"><PhoneCall size={40} aria-hidden className="mx-auto text-good" /><p className="mt-3 text-xl font-bold">{done > 0 ? `You made ${done} ${done === 1 ? 'call' : 'calls'} today` : 'All clear'}</p><div className="mt-5 grid gap-4 text-left">{done > 0 && <SavedTime tool="calls" />}<ButtonLink href="/leads">Open all leads</ButtonLink></div></div></Card>}
        </>
    );
}

function One({ lead, ai, skipped, mayskip }: { lead: Full; ai: AiOffer; skipped: number[]; mayskip: boolean }) {
    const [called, setCalled] = useState(false);
    const [words, setWords] = useState('');
    const [sending, setSending] = useState(false);
    const [text, setText] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [credits, setCredits] = useState(ai.left);
    const cost = ai.costs['call-prep'] ?? 0;
    const prepare = async () => { setBusy(true); const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>(`/leads/${lead.id}/ai`, { how: 'call' }); setBusy(false); if (answer?.left != null) setCredits(answer.left); setText(answer?.text ?? null); setProblem(answer?.text ? null : (answer?.problem ?? 'That did not work. Please try again.')); };
    const save = (how: 'spoke' | 'message' | 'none') => router.post(`/leads/${lead.id}/called`, { how, words, skip: skipped.join(',') }, { onStart: () => setSending(true), onFinish: () => setSending(false) });
    return (
        <Card>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1"><h2 className="text-2xl font-bold wrap-anywhere">{lead.name}</h2><Heat lead={lead} />{lead.reminder ? <Badge tone="warn">{lead.reminder}</Badge> : <Badge tone={lead.late ? 'bad' : 'info'}>Waits {ago(lead.at)}</Badge>}</div>
            <p className="mt-1 text-lg">{lead.about}</p>
            {lead.reasons.length > 0 && <p className="mt-1 text-ink-soft">First because: {lead.reasons.map((one) => one.toLowerCase()).join(', ')}.</p>}
            {lead.message && <blockquote className="mt-3 max-h-40 overflow-y-auto border-l-4 border-line-strong pl-4 text-lg whitespace-pre-line wrap-anywhere">{lead.message}</blockquote>}
            {text ? <div className="mt-4"><Notice><span className="block whitespace-pre-line">{text}</span><span className="mt-1.5 block text-sm">Written by AI from their message.</span></Notice></div> : <dl className="mt-4 grid gap-3 rounded-control bg-canvas p-4 sm:grid-cols-3">
                <div><dt className="font-semibold">They want</dt><dd>{lead.prep.wants.length > 0 ? lead.prep.wants.join(', ') : 'An answer'}</dd></div>
                <div><dt className="font-semibold">Ask</dt><dd><ul className="grid gap-1">{lead.prep.ask.map((one) => <li key={one}>{one}</li>)}</ul></dd></div>
                <div><dt className="font-semibold">Then</dt><dd>{lead.prep.offer}</dd></div>
            </dl>}
            {ai.on && lead.message && !text && <Button look="line" className="mt-2.5 w-full" busy={busy} busyText="Reading" disabled={credits < cost} onClick={prepare}><Sparkles size={18} aria-hidden />Read it for me ({cost} {cost === 1 ? 'credit' : 'credits'})</Button>}
            {problem && <div className="mt-2.5"><Notice tone="warn">{problem}</Notice></div>}
            {!called ? <div className="mt-4 grid grid-cols-[1fr_auto] gap-2.5"><a href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} onClick={() => setTimeout(() => setCalled(true), 600)} className="flex min-h-14 items-center justify-center gap-2 rounded-control bg-action px-4 text-lg font-semibold text-white hover:bg-action-dark"><Phone size={20} aria-hidden />Call {lead.phone}</a>{mayskip && <Button look="line" className="min-h-14 w-24 px-2" onClick={() => router.get('/leads/calls', { skip: [...skipped, lead.id].join(',') })}>Later</Button>}</div> : <div className="mt-4 border-t border-line pt-4">
                <TextArea label="How did it go?" help="You can leave it empty." rows={2} maxLength={2000} value={words} onChange={(event) => setWords(event.target.value)} />
                <div className="mt-3 grid grid-cols-3 gap-2.5"><Button className="min-h-13 px-2" disabled={sending} onClick={() => save('spoke')}>We spoke</Button><Button look="line" className="min-h-13 px-2" disabled={sending} onClick={() => save('message')}>Voicemail</Button><Button look="line" className="min-h-13 px-2" disabled={sending} onClick={() => save('none')}>No answer</Button></div>
                <p className="mt-2 text-sm text-ink-soft">With no answer or a voicemail, we remind you tomorrow at 10.</p>
            </div>}
        </Card>
    );
}
