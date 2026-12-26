import { Check, Copy, Download, Envelope, FacebookSign, Instagram, Link2, LinkedInSign, MessageSquareText, Sparkles, WhatsApp, XSign, type LucideIcon } from '@/ui/icons';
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
type Post = { words: string; whole: string; link: string; title: string };
type Place = { key: string; label: string; icon: LucideIcon; colour: string; words: Where; shape: Shape; letter: string; fills: boolean; open: (post: Post) => string; steps: string[] };
const safe = encodeURIComponent;

/** Every place, and what it lets a website fill in. Facebook and Instagram take no words from outside: that is their own rule. */
const places: Place[] = [
    { key: 'facebook', label: 'Facebook', icon: FacebookSign, colour: '#0866ff', words: 'facebook', shape: 'wide', letter: 'f', fills: false, open: ({ link }) => `https://www.facebook.com/sharer/sharer.php?u=${safe(link)}`, steps: ['We copy your words, and Facebook opens with the link in it.', 'Press Ctrl and V, or hold and Paste, to put your words in.', 'Press Post.'] },
    { key: 'instagram', label: 'Instagram', icon: Instagram, colour: '#c13584', words: 'instagram', shape: 'square', letter: 'i', fills: false, open: () => 'https://www.instagram.com/', steps: ['We copy your words and save the picture, and Instagram opens.', 'Press Create and choose the picture.', 'Paste your words, then press Share.'] },
    { key: 'whatsapp', label: 'WhatsApp', icon: WhatsApp, colour: '#1fa855', words: 'text', shape: 'square', letter: 'w', fills: true, open: ({ whole }) => `https://wa.me/?text=${safe(whole)}`, steps: ['WhatsApp opens with your words in it.', 'Choose who gets it, and press Send.'] },
    { key: 'linkedin', label: 'LinkedIn', icon: LinkedInSign, colour: '#0a66c2', words: 'facebook', shape: 'wide', letter: 'l', fills: true, open: ({ whole }) => `https://www.linkedin.com/feed/?shareActive=true&text=${safe(whole)}`, steps: ['LinkedIn opens with your words in it.', 'Press Post.'] },
    { key: 'x', label: 'X', icon: XSign, colour: '#0f1419', words: 'text', shape: 'wide', letter: 'x', fills: true, open: ({ whole }) => `https://twitter.com/intent/tweet?text=${safe(whole)}`, steps: ['X opens with your words in it.', 'Press Post.'] },
    { key: 'email', label: 'Email', icon: Envelope, colour: '#0b5fe0', words: 'text', shape: 'wide', letter: 'e', fills: true, open: ({ title, whole }) => `mailto:?subject=${safe(title)}&body=${safe(whole)}`, steps: ['Your email program opens with your words in it.', 'Choose who gets it, and press Send.'] },
    { key: 'text', label: 'Text', icon: MessageSquareText, colour: '#12805c', words: 'text', shape: 'square', letter: 'm', fills: true, open: ({ whole }) => `sms:?&body=${safe(whole)}`, steps: ['Your messages open with your words in it.', 'Choose who gets it, and press Send.'] },
];
const shapes = [['square', 'Post'], ['story', 'Story'], ['wide', 'Link']] as const;

/** Words and a picture, ready to post. The person posts it: nothing goes out from here. */
export function PostKit({ src, name, body = {}, reel }: { src: string; name: string; body?: Record<string, unknown>; reel?: string }) {
    const [kit, setKit] = useState<Kit | null | undefined>(undefined);
    const [at, setAt] = useState('facebook');
    const [shape, setShape] = useState<Shape>('wide');
    const [sent, setSent] = useState(false);
    const [texts, setTexts] = useState<Partial<Record<Where, string>>>({});
    const [note, setNote] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(0);
    const [copied, setCopied] = useState(false);
    const load = (choose?: number) => postJson<Kit>(src, choose === undefined ? body : { ...body, for: choose }).then((answer) => { setKit(answer); if (answer) setLeft(answer.ai.left); });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { void load(); }, [src]);
    if (kit === undefined) return <p className="py-8 text-center text-ink-soft">Making your post</p>;
    if (kit === null) return <Notice tone="warn">This one is not here any more. Please choose another.</Notice>;
    const place = places.find((one) => one.key === at) ?? (places[0] as Place);
    const where = place.words;
    const text = texts[where] ?? kit.texts[where];
    const cost = kit.ai.costs['post-draft'] ?? 0;
    // The letter in the link says which place works.
    const link = `${kit.link}?p=${place.letter}`;
    const whole = [kit.ad, text.trim(), link].filter(Boolean).join('\n\n');
    const write = async () => { setBusy(true); setNote(null); const answer = await postJson<{ text: string; byAi: boolean; left: number | null; problem: string | null }>(`${src}/write`, { where }); setBusy(false); if (answer?.left != null) setLeft(answer.left); if (answer) setTexts((was) => ({ ...was, [where]: answer.text })); setNote(answer === null ? 'That did not work. Please try again.' : answer.problem ? `${answer.problem} This is a simple text.` : answer.byAi ? 'Written by AI. Read it, and change what is not right.' : null); };
    const copy = () => navigator.clipboard.writeText(whole).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); }, () => setNote('Your browser did not let us copy. Select the words and copy them yourself.'));
    const post = () => {
        // The words are copied for every place, so nothing is lost when an app opens empty.
        void copy();
        if (place.key === 'instagram') { const save = document.createElement('a'); save.href = kit.pictures.square; save.download = `${name}-square.jpg`; save.click(); }
        const address = place.open({ words: text, whole, link, title: kit.title });
        if (address.startsWith('https')) window.open(address, '_blank', 'noopener,width=720,height=760'); else window.location.assign(address);
        setSent(true);
    };
    // On a phone its own share window takes the words and the picture together, for any app.
    const phone = async () => {
        const file = await fetch(kit.pictures[shape]).then((answer) => answer.blob()).then((blob) => new File([blob], `${name}.jpg`, { type: 'image/jpeg' })).catch(() => null);
        await navigator.share(file && navigator.canShare?.({ files: [file] }) ? { text: whole, files: [file] } : { text: whole }).catch(() => undefined);
    };
    const isPhone = 'share' in navigator && /Android|iPhone|iPad/.test(navigator.userAgent);
    const Sign = place.icon;
    return (
        <div>
            <div role="group" aria-label="Where do you share it?" className="mb-5 grid grid-cols-4 gap-2 sm:grid-cols-7">{places.map((one) => <button key={one.key} type="button" aria-pressed={at === one.key} onClick={() => { setAt(one.key); setShape(one.shape); setNote(null); setSent(false); }} className={`flex min-h-16 flex-col items-center justify-center gap-1 rounded-xl border text-sm font-medium transition ${at === one.key ? 'border-action bg-action-soft ring-1 ring-action' : 'border-line hover:bg-canvas'}`}><one.icon size={24} aria-hidden /><span>{one.label}</span></button>)}</div>
            <div className="grid gap-6 lg:grid-cols-[1fr_1.05fr]">
                <div className="min-w-0">
                    <div className="overflow-hidden rounded-2xl border border-line bg-surface shadow-[0_6px_24px_#10182614]">
                        <p className="flex items-center gap-2 border-b border-line px-4 py-2.5 text-sm font-semibold text-ink-soft"><Sign size={16} aria-hidden />How it looks</p>
                        <p className="line-clamp-6 px-4 py-3 whitespace-pre-line wrap-anywhere">{[kit.ad, text.trim()].filter(Boolean).join('\n\n')}</p>
                        <img src={kit.pictures[shape]} alt={`${kit.title}, ready to post`} className="mx-auto max-h-96 w-auto bg-canvas" />
                    </div>
                    <div className="mt-3 flex flex-wrap items-center gap-2"><div role="group" aria-label="Shape of the picture" className="flex flex-1 rounded-control bg-canvas p-1">{shapes.map(([key, label]) => <button key={key} type="button" aria-pressed={shape === key} onClick={() => setShape(key)} className={`min-h-10 flex-1 rounded-lg px-3 font-medium lg:min-h-8 ${shape === key ? 'bg-surface text-action-dark shadow-sm' : 'text-ink-soft'}`}>{label}</button>)}</div><a href={kit.pictures[shape]} download={`${name}-${shape}.jpg`} className="flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas lg:min-h-10"><Download size={17} aria-hidden />Save the picture</a></div>
                </div>
                <div className="min-w-0 space-y-4">
                    <div className="flex flex-wrap items-center gap-2.5"><p className="text-lg font-bold">{kit.title}</p>{kit.tag && <Badge tone="info">{kit.tag}</Badge>}</div>
                    <ForWhom made={kit} choose={(choice) => void load(choice)} />
                    <div>
                        {kit.ad && <p className="mb-2 rounded-control bg-canvas px-3.5 py-2.5 text-sm"><strong className="font-semibold">{kit.ad}</strong><span className="block text-ink-soft">This line always comes first. The law asks for it.</span></p>}
                        <TextArea label="Your words" rows={5} maxLength={2000} value={text} onChange={(event) => setTexts((was) => ({ ...was, [where]: event.target.value }))} />
                        {kit.ai.on && <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"><Button look="line" busy={busy} busyText="Writing" disabled={left < cost} onClick={write}><Sparkles size={17} aria-hidden />Write it with AI</Button><span className="text-sm text-ink-soft">{cost} {cost === 1 ? 'credit' : 'credits'}, {left} left</span></div>}
                    </div>
                    {note && <Notice>{note}</Notice>}
                    <ol className="space-y-2 rounded-2xl bg-canvas p-4">{place.steps.map((step, index) => <li key={step} className="flex gap-3"><span aria-hidden className="grid size-6 shrink-0 place-items-center rounded-pill text-sm font-bold text-white" style={{ background: place.colour }}>{index + 1}</span><span>{step}</span></li>)}</ol>
                    <button type="button" onClick={isPhone && !place.fills ? () => void phone() : post} className="flex min-h-13 w-full items-center justify-center gap-2.5 rounded-control px-5 text-lg font-bold text-white transition hover:brightness-110" style={{ background: place.colour }}><Sign size={21} aria-hidden />{sent ? `Open ${place.label} again` : `Share on ${place.label}`}</button>
                    {sent && <p role="status" className="rounded-control bg-good-soft px-4 py-3 font-medium text-good">{place.fills ? `${place.label} is open. See who came under My shares.` : `Your words are copied. In ${place.label}, paste them and post.`}</p>}
                    <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : 'Copy the words'}</span></Button><Button look="line" onClick={() => navigator.clipboard.writeText(link).then(() => setNote('Your link is copied.'))}><Link2 size={18} aria-hidden />Copy the link</Button></div>
                    {kit.reel && reel && <Reel key={`${kit.for}`} src={reel} body={kit.for === null ? body : { ...body, for: kit.for }} name={name} />}
                </div>
            </div>
        </div>
    );
}
