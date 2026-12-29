import { copyText } from '@/lib/copy';
import { Head } from '@inertiajs/react';
import { Check, ChevronRight, Copy, Sparkles } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SignLine, type Sign } from '@/ui/helper-signs';
import { TextArea } from '@/ui/text-area';

type Topic = { key: string; title: string; help: string };
type Answer = { text: string; byAi: boolean; mayAi: boolean; isLetter: boolean; links: { label: string; href: string }[]; left: number | null; problem: string | null };
type Props = { signs: Sign[]; topics: Topic[]; firstName: string; ai: { on: boolean; left: number; cost: number } };

export default function Helper({ signs, topics, firstName, ai }: Props) {
    const [open, setOpen] = useState<Topic | null>(null);
    const [left, setLeft] = useState(ai.left);
    return (
        <>
            <Head title="My helper" />
            <PageTitle title={signs.length === 0 ? `All good, ${firstName}` : `${signs.length} ${signs.length === 1 ? 'thing' : 'things'} to look at, ${firstName}`}>Your helper looks at your homes, people and messages, says what to do next, and writes the words for you. It reads only your own numbers. You decide what happens.</PageTitle>
            <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                {topics.length > 0 && <Card title="I can do this for you" className="xl:order-2"><ul>{topics.map((one) => <li key={one.key} className="border-t border-line first:border-0"><button type="button" onClick={() => setOpen(one)} className="flex min-h-16 w-full items-center gap-3.5 py-3 text-left hover:text-action-dark"><span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Sparkles size={20} /></span><span className="min-w-0 flex-1 wrap-anywhere"><strong className="block font-semibold">{one.title}</strong><span className="block text-sm text-ink-soft">{one.help}</span></span><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></button></li>)}</ul></Card>}
                <Card title="What I noticed" className="min-w-0">{signs.length === 0 ? <div className="flex flex-col items-center py-8 text-center"><span aria-hidden className="grid size-16 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-lg font-semibold">Nothing needs you now</p><p className="mt-1 max-w-sm text-ink-soft">I look again each time you open this page.</p></div> : <ul>{signs.map((one) => <SignLine key={one.key} sign={one} />)}</ul>}</Card>
            </div>
            <Dialog title={open?.title ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && <Help key={open.key} topic={open} ai={{ ...ai, left }} onLeft={setLeft} />}</Dialog>
        </>
    );
}

/** Our own words are there at once. AI is a second step that a person chooses. */
function Help({ topic, ai, onLeft }: { topic: Topic; ai: Props['ai']; onLeft: (left: number) => void }) {
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const [words, setWords] = useState('');
    const [copied, setCopied] = useState(false);
    const [told, setTold] = useState(false);
    const ask = async () => {
        setBusy(true);
        const got = await postJson<Answer>('/helper/make', { topic: topic.key, ai: true });
        setBusy(false);
        setFailed(got === null);
        if (got === null) return;
        setAnswer(got); setWords(got.text); setTold(false);
        if (got.left !== null) onLeft(got.left);
    };
    // The dialog opens with an answer, not with one more button.
    useEffect(() => {
        let on = true;
        void postJson<Answer>('/helper/make', { topic: topic.key, ai: false }).then((got) => { if (!on) return; setFailed(got === null); setAnswer(got); setWords(got?.text ?? ''); });
        return () => { on = false; };
    }, [topic.key]);
    const copy = () => void copyText(words).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    const vote = (helped: boolean) => { setTold(true); void postJson('/helper/vote', { topic: topic.key, helped, byAi: answer?.byAi ?? false }); };
    if (failed && !answer) return <Notice tone="bad">That did not work. Close this and try again.</Notice>;
    if (!answer) return <p role="status" className="py-6 text-center text-ink-soft">Looking at your numbers</p>;
    return (
        <div className="grid gap-4">
            {answer.byAi && <p><Badge tone="info"><Sparkles size={15} aria-hidden />Written by AI</Badge></p>}
            {answer.isLetter ? <TextArea label="Your message" rows={9} value={words} onChange={(event) => setWords(event.target.value)} /> : <div className="max-h-[50vh] overflow-y-auto leading-relaxed whitespace-pre-line wrap-anywhere">{answer.text}</div>}
            {answer.problem && <Notice tone="warn">{answer.problem}</Notice>}
            {failed && <Notice tone="bad">That did not work. Please try again.</Notice>}
            <div className="grid gap-2 sm:grid-cols-2">
                {answer.isLetter && <Button onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : 'Copy it'}</span></Button>}
                {answer.links.map((one) => <ButtonLink key={one.href} href={one.href} look="line">{one.label}</ButtonLink>)}
                {answer.mayAi && ai.on && !answer.byAi && <Button look="line" busy={busy} busyText="Writing" disabled={ai.left < ai.cost} onClick={() => void ask()}><Sparkles size={18} aria-hidden />Better words with AI</Button>}
            </div>
            {answer.mayAi && ai.on && <p className="text-sm text-ink-soft">{answer.byAi ? 'Read it before you use it.' : `AI uses ${ai.cost} ${ai.cost === 1 ? 'credit' : 'credits'}.`} {ai.left} left.</p>}
            <div className="flex min-h-11 items-center justify-between gap-3 border-t border-line pt-3">{told ? <p role="status">Thank you.</p> : <><p>Did this help?</p><span className="flex gap-2"><Button look="line" className="w-20 px-2" onClick={() => vote(true)}>Yes</Button><Button look="line" className="w-20 px-2" onClick={() => vote(false)}>No</Button></span></>}</div>
        </div>
    );
}
