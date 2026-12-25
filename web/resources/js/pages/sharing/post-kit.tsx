import { Check, Copy, Share2, Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Badge, Notice } from '@/ui/card';
import { ForWhom, type Made } from '@/ui/public/share-dialog';
import { Reel } from '@/ui/reel';
import { TextArea } from '@/ui/text-area';

type Where = 'facebook' | 'instagram' | 'text';
type Shape = 'square' | 'story' | 'wide';
type Kit = Made & { title: string; tag: string | null; reel: boolean; texts: Record<Where, string>; pictures: Record<Shape, string>; ai: AiOffer };
const places = [['facebook', 'Facebook'], ['instagram', 'Instagram'], ['text', 'Message']] as const;
const shapes = [['square', 'Post'], ['story', 'Story'], ['wide', 'Link']] as const;
const chip = (on: boolean) => `min-h-11 rounded-control border px-1 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;

/** Words and a picture, ready to post. The person posts it: nothing goes out from here. */
export function PostKit({ src, name, body = {}, reel }: { src: string; name: string; body?: Record<string, unknown>; reel: string }) {
    const [kit, setKit] = useState<Kit | null | undefined>(undefined);
    const [where, setWhere] = useState<Where>('facebook');
    const [shape, setShape] = useState<Shape>('square');
    const [texts, setTexts] = useState<Partial<Record<Where, string>>>({});
    const [note, setNote] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(0);
    const [copied, setCopied] = useState(false);
    const load = (choose?: number) => postJson<Kit>(src, choose === undefined ? body : { ...body, for: choose }).then((answer) => { setKit(answer); if (answer) setLeft(answer.ai.left); });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { void load(); }, [src]);
    if (kit === undefined) return <p className="py-8 text-center text-ink-soft">Making your post</p>;
    if (kit === null) return <Notice tone="warn">This home is not here any more. Please choose another one.</Notice>;
    const text = texts[where] ?? kit.texts[where];
    const cost = kit.ai.costs['post-draft'] ?? 0;
    // Copied for Facebook or a message, the link says so. Then the member sees which place works.
    const link = { facebook: `${kit.link}?p=f`, instagram: kit.link, text: `${kit.link}?p=m` }[where];
    const whole = [kit.ad, text.trim(), link].filter(Boolean).join('\n\n');
    const write = async () => { setBusy(true); setNote(null); const answer = await postJson<{ text: string; byAi: boolean; left: number | null; problem: string | null }>(`${src}/write`, { where }); setBusy(false); if (answer?.left != null) setLeft(answer.left); if (answer) setTexts((was) => ({ ...was, [where]: answer.text })); setNote(answer === null ? 'That did not work. Please try again.' : answer.problem ? `${answer.problem} This is a simple text.` : answer.byAi ? 'Written by AI. Read it, and change what is not right.' : null); };
    const copy = () => navigator.clipboard.writeText(whole).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    const share = async () => {
        const file = await fetch(kit.pictures[shape]).then((answer) => answer.blob()).then((blob) => new File([blob], 'home.jpg', { type: 'image/jpeg' })).catch(() => null);
        const data = file && navigator.canShare?.({ files: [file] }) ? { text: whole, files: [file] } : { text: whole };
        await navigator.share(data).catch(() => undefined);
    };
    return (
        <div className="max-h-[78dvh] space-y-4 overflow-y-auto px-1 pb-1">
            <div className="flex flex-wrap items-center gap-2.5"><p className="text-lg font-semibold">{kit.title}</p>{kit.tag && <Badge tone="info">{kit.tag}</Badge>}</div>
            <ForWhom made={kit} choose={(choice) => void load(choice)} />
            <div role="group" aria-label="Where" className="grid grid-cols-3 gap-2">{places.map(([key, label]) => <button key={key} type="button" aria-pressed={where === key} onClick={() => { setWhere(key); setNote(null); }} className={chip(where === key)}>{label}</button>)}</div>
            <div>
                {kit.ad && <p className="mb-2 rounded-control bg-canvas px-3.5 py-2.5"><span className="sr-only">First line: </span><strong className="font-semibold">{kit.ad}</strong></p>}
                <TextArea label="Your words" rows={6} maxLength={2000} value={text} onChange={(event) => setTexts((was) => ({ ...was, [where]: event.target.value }))} />
                <p className="mt-2 rounded-control bg-canvas px-3.5 py-2.5 wrap-anywhere">{link}</p>
                <p className="mt-1.5 text-sm text-ink-soft">{kit.ad ? 'The first line and your link are always there. The law asks for the first line.' : 'Your link is always there, so you see who came.'}</p>
            </div>
            {kit.ai.on && <div><Button look="line" className="w-full" busy={busy} busyText="Writing" disabled={left < cost} onClick={write}><Sparkles size={18} aria-hidden />Write it with AI</Button><p className="mt-1.5 text-sm text-ink-soft">Uses {cost} {cost === 1 ? 'credit' : 'credits'}. {left} left.</p></div>}
            {note && <Notice>{note}</Notice>}
            <div className="grid grid-cols-2 gap-2.5"><Button onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : 'Copy'}</span></Button>{'share' in navigator ? <Button look="line" onClick={() => void share()}><Share2 size={18} aria-hidden />Share</Button> : <a href={`https://wa.me/?text=${encodeURIComponent(whole)}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">WhatsApp</a>}</div>
            <div>
                <h3 className="mb-2 font-semibold">Picture</h3>
                <div role="group" aria-label="Shape of the picture" className="grid grid-cols-3 gap-2">{shapes.map(([key, label]) => <button key={key} type="button" aria-pressed={shape === key} onClick={() => setShape(key)} className={chip(shape === key)}>{label}</button>)}</div>
                <img src={kit.pictures[shape]} alt={`${kit.title}, ready to post`} className="mx-auto mt-3 max-h-96 rounded-card border border-line" />
                <a href={kit.pictures[shape]} download={`${name}-${shape}.jpg`} className="mt-3 flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">Save the picture</a>
            </div>
            {kit.reel && <Reel key={`${kit.for}`} src={reel} body={kit.for === null ? body : { ...body, for: kit.for }} name={name} />}
        </div>
    );
}
