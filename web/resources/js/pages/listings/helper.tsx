import { Check, Copy, Share2, Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SavedTime } from '@/ui/saved-time';
import { TextArea } from '@/ui/text-area';

type Now = { path: string | null; days: number | null; saves: number; all: number; week: number; waiting: number; booked: number; came: number; liked: number; live: boolean; ideas: { title: string; detail: string; action: string; href: string }[]; weeks: { at: string; total: number }[]; ai: AiOffer };
type Reply = { text: string | null; left: number | null; problem: string | null; byAi?: boolean };

/** How one home does, in the order a buyer moves: saved, asked, booked, came, likes it. */
export function Helper({ id }: { id: number }) {
    const [now, setNow] = useState<Now | null>(null);
    const [sum, setSum] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [posting, setPosting] = useState(false);
    useEffect(() => {
        const stop = new AbortController();
        fetch(`/listings/${id}/helper`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setNow((await answer.json()) as Now); }).catch(() => undefined);
        return () => stop.abort();
    }, [id]);
    if (!now?.live) return null;
    const cost = now.ai.costs['home-summary'] ?? 0;
    const sumUp = async () => { setBusy(true); const answer = await postJson<Reply>(`/listings/${id}/helper/sum`); setBusy(false); setSum(answer?.text ?? answer?.problem ?? 'That did not work. Please try again.'); };
    const path = [['Saved it', now.saves], ['Asked', now.all], ['Booked', now.booked], ['Came', now.came], ['Like it', now.liked]] as const;
    const most = Math.max(1, ...path.map(([, value]) => value));
    return (
        <Card title="How this home does" note={now.days === null ? undefined : `${now.days} ${now.days === 1 ? 'day' : 'days'} on the market`}>
            <div className="grid gap-5 md:grid-cols-2">
                <dl className="grid content-start gap-2.5">{path.map(([label, value]) => <div key={label} className="grid grid-cols-[5rem_1fr_2.5rem] items-center gap-3"><dt>{label}</dt><dd aria-hidden className="h-5 rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(6, (value / most) * 100)}%` }} /></dd><dd className="text-right font-semibold">{formatNumber(value)}</dd></div>)}</dl>
                <ColumnChart title="Questions by week" name="Questions" height={170} labels={now.weeks.map((one) => formatDay(one.at))} values={now.weeks.map((one) => one.total)} />
            </div>
            {now.ideas.length > 0 && <><h3 className="mt-5 font-semibold">What helps most now</h3><ol className="mt-1">{now.ideas.map((one) => <li key={one.title} className="flex items-center gap-3 border-t border-line py-3 first:border-0"><div className="min-w-0 flex-1"><p className="font-semibold">{one.title}</p><p className="text-ink-soft">{one.detail}</p></div><ButtonLink href={one.href} look="line" className="w-24 shrink-0 px-2">{one.action}</ButtonLink></li>)}</ol></>}
            {sum && <div className="mt-4 grid gap-3"><Notice><span className="block whitespace-pre-line">{sum}</span></Notice><SavedTime tool="home" /></div>}
            <div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button onClick={() => setPosting(true)}><Share2 size={18} aria-hidden />Write a post</Button>{now.ai.on && !sum && <Button look="line" busy={busy} busyText="Reading" disabled={now.ai.left < cost} onClick={sumUp}><Sparkles size={18} aria-hidden />Sum it up ({cost} {cost === 1 ? 'credit' : 'credits'})</Button>}</div>
            <Dialog title="Write a post" open={posting} onClose={() => setPosting(false)}><Post id={id} path={now.path} ai={now.ai} /></Dialog>
        </Card>
    );
}

const places = [['facebook', 'Facebook'], ['instagram', 'Instagram'], ['text', 'Text']] as const;

/** We write, a person reads and changes it, and only that person posts it. */
function Post({ id, path, ai }: { id: number; path: string | null; ai: AiOffer }) {
    const [where, setWhere] = useState<(typeof places)[number][0]>('facebook');
    const [text, setText] = useState('');
    const [note, setNote] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(ai.left);
    const [link, setLink] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    useEffect(() => { if (path) void postJson<{ link: string }>('/shares', { path, title: 'My home' }).then((answer) => setLink(answer?.link ?? `${window.location.origin}${path}`)); }, [path]);
    const cost = ai.costs['post-draft'] ?? 0;
    const write = async () => { setBusy(true); const answer = await postJson<Reply>(`/listings/${id}/helper/post`, { where }); setBusy(false); if (answer?.left != null) setLeft(answer.left); if (answer?.text) setText(answer.text); setNote(answer?.problem && answer.text ? 'The AI did not answer now, so this is a simple start from your listing. No credit was used.' : answer?.problem ?? (answer?.byAi ? 'Written by AI. Read it and change anything that is not right.' : answer?.text ? 'A simple start from your listing. Change it as you like.' : 'That did not work. Please try again.')); };
    const whole = [text.trim(), link].filter(Boolean).join('\n\n');
    const copy = () => navigator.clipboard.writeText(whole).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    return (
        <div className="max-h-[74dvh] space-y-4 overflow-y-auto px-1 pb-1">
            <div role="group" aria-label="Where" className="grid grid-cols-3 gap-2">{places.map(([key, label]) => <button key={key} type="button" aria-pressed={where === key} onClick={() => setWhere(key)} className={`min-h-11 rounded-control border px-1 font-medium ${where === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
            <div><Button look={text ? 'line' : 'action'} className="min-h-13 w-full" busy={busy} busyText="Writing" disabled={ai.on && left < cost} onClick={write}>{ai.on && <Sparkles size={18} aria-hidden />}{text ? 'Write another one' : 'Write it for me'}</Button>{ai.on && <p className="mt-1.5 text-sm text-ink-soft">Uses {cost} {cost === 1 ? 'credit' : 'credits'}. {left} left.</p>}</div>
            <TextArea label="Your post" rows={7} maxLength={2000} help={link ? `Your own link goes under it, so you see who came: ${link}` : 'Publish the home first, and your own link goes under the post.'} value={text} onChange={(event) => setText(event.target.value)} />
            {note && <Notice>{note}</Notice>}
            {text.trim() !== '' && <><div className="grid grid-cols-2 gap-2.5"><Button onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : 'Copy'}</span></Button>{'share' in navigator ? <Button look="line" onClick={() => navigator.share({ text: whole }).catch(() => undefined)}><Share2 size={18} aria-hidden />Share</Button> : <a href={`https://wa.me/?text=${encodeURIComponent(whole)}`} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">WhatsApp</a>}</div><SavedTime tool="post" /></>}
        </div>
    );
}
