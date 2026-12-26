import { Check, Copy, Download, Envelope, FacebookSign, Instagram, Link2, LinkedInSign, MessageSquareText, PencilLine, Share2, Sparkles, WhatsApp, XSign } from '@/ui/icons';
import { renderSVG } from 'uqr';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Badge, Notice } from '@/ui/card';
import { ForWhom, type Made } from '@/ui/public/share-dialog';
import { Reel } from '@/ui/reel';
import { TextArea } from '@/ui/text-area';
import type { Account } from '../social/parts';
import { PostNow } from '../social/post-now';
import { isPhone, openPlace, shareFile, type Sign } from './networks';

type Shape = 'square' | 'story' | 'wide';
type Kit = Made & { social: Account[] | null; title: string; card: string | null; tag: string | null; reel: boolean; texts: { facebook: string }; posts: Record<string, string>; pictures: Record<Shape, string>; ai: AiOffer };
type Place = Sign & { shape: Shape; letter: string; open: (post: { whole: string; link: string }) => string; said: string };
const safe = encodeURIComponent;

/** One press opens the place with the post in it. Facebook builds the post from the link: our picture, headline and words are in its card. */
const places: Place[] = [
    { key: 'facebook', label: 'Facebook', icon: FacebookSign, colour: '#0866ff', shape: 'wide', letter: 'f', open: ({ link }) => `https://www.facebook.com/sharer/sharer.php?u=${safe(link)}`, said: 'Facebook is open with your picture and link. Press Post.' },
    { key: 'whatsapp', label: 'WhatsApp', icon: WhatsApp, colour: '#1fa855', shape: 'wide', letter: 'w', open: ({ whole }) => `https://wa.me/?text=${safe(whole)}`, said: 'WhatsApp is open with your post. Choose who gets it.' },
    { key: 'instagram', label: 'Instagram', icon: Instagram, colour: '#c13584', shape: 'square', letter: 'i', open: () => '', said: '' },
    { key: 'linkedin', label: 'LinkedIn', icon: LinkedInSign, colour: '#0a66c2', shape: 'wide', letter: 'l', open: ({ whole }) => `https://www.linkedin.com/feed/?shareActive=true&text=${safe(whole)}`, said: 'LinkedIn is open with your post. Press Post.' },
    { key: 'x', label: 'X', icon: XSign, colour: '#0f1419', shape: 'wide', letter: 'x', open: ({ whole }) => `https://twitter.com/intent/tweet?text=${safe(whole)}`, said: 'X is open with your post. Press Post.' },
    { key: 'email', label: 'Email', icon: Envelope, colour: '#0b5fe0', shape: 'wide', letter: 'e', open: () => '', said: '' },
    { key: 'text', label: 'Text', icon: MessageSquareText, colour: '#12805c', shape: 'square', letter: 'm', open: ({ whole }) => `sms:?&body=${safe(whole)}`, said: 'Your message is open. Choose who gets it.' },
];
/** People read their mail in different places. The one they chose last stands first. */
const mails: [string, string, (subject: string, body: string) => string][] = [
    ['gmail', 'Gmail', (subject, body) => `https://mail.google.com/mail/?view=cm&fs=1&su=${safe(subject)}&body=${safe(body)}`],
    ['outlook', 'Outlook', (subject, body) => `https://outlook.live.com/mail/0/deeplink/compose?subject=${safe(subject)}&body=${safe(body)}`],
    ['app', 'My email app', (subject, body) => `mailto:?subject=${safe(subject)}&body=${safe(body)}`],
];
const shapes = [['wide', 'Link'], ['square', 'Post'], ['story', 'Story']] as const;

/** Ready to share as it is: press a place, and it opens with the post in it. Changing the words is for who wants to. */
export function PostKit({ src, name, body = {}, reel }: { src: string; name: string; body?: Record<string, unknown>; reel?: string }) {
    const [kit, setKit] = useState<Kit | null | undefined>(undefined);
    const [shape, setShape] = useState<Shape>('wide');
    const [said, setSaid] = useState<string | null>(null);
    const [own, setOwn] = useState<string | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(0);
    const [copied, setCopied] = useState('');
    const [more, setMore] = useState<'instagram' | 'email' | null>(null);
    const [look, setLook] = useState('facebook');
    const load = (choose?: number) => postJson<Kit>(src, choose === undefined ? body : { ...body, for: choose }).then((answer) => { setKit(answer); if (answer) setLeft(answer.ai.left); });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { void load(); }, [src]);
    if (kit === undefined) return <p className="py-8 text-center text-ink-soft">Making your post</p>;
    if (kit === null) return <Notice tone="warn">This one is not here any more. Please choose another.</Notice>;
    const cost = kit.ai.costs['post-draft'] ?? 0;
    // One letter says which place works, and the name of the post chooses the card that the place shows.
    const link = (letter = '') => { const end = new URLSearchParams({ ...(letter && { p: letter }), ...(kit.card && { c: kit.card }) }).toString(); return kit.link + (end && `?${end}`); };
    const mark = (text: string) => (kit.ad === null ? text : kit.ad.length < 4 ? `${kit.ad} · ${text}` : `${kit.ad}\n\n${text}`);
    // The ready post of a place, or the person's own words with the link and the mark.
    const whole = (place: string, letter = '') => (own === null ? (kit.posts[place] ?? '') : place === 'email' ? `Hi,\n\n${own.trim()}\n\n{link}${kit.ad ? `\n\n${kit.ad}` : ''}` : mark(`${own.trim()}${place === 'instagram' ? '' : '\n\n{link}'}`)).replace('{link}', link(letter));
    const copy = (what: string, which: string) => navigator.clipboard.writeText(what).then(() => { setCopied(which); setTimeout(() => setCopied(''), 2500); }, () => setNote('Your browser did not let us copy.'));
    const phone = async (picture: Shape, place: string, letter = '') => { if (!(await shareFile(kit.pictures[picture], whole(place, letter), name))) setNote('Your phone did not open its share window. Press a place below.'); };
    const share = (place: Place) => {
        setNote(null);
        setShape(place.shape);
        setLook(place.key);
        if (place.key === 'instagram' && isPhone()) { void phone('square', 'instagram'); return; }
        if (place.key === 'email' && isPhone()) { openPlace(mails[2]?.[2](kit.posts.subject ?? kit.title, whole('email', 'e')) ?? ''); return; }
        if (place.key === 'instagram' || place.key === 'email') { setSaid(null); setMore(more === place.key ? null : place.key); return; }
        setMore(null);
        // Own words cannot travel to Facebook by themselves. They are copied, for who wants to add them.
        if (place.key === 'facebook' && own !== null) void copy(whole('facebook', 'f'), 'words');
        openPlace(place.open({ whole: whole(place.key, place.letter), link: link(place.letter) }));
        setSaid(place.key === 'facebook' && own !== null ? 'Facebook is open with your picture and link. Your own words are copied: paste them if you like, and press Post.' : place.said);
    };
    const mail = (open: (subject: string, body: string) => string) => { openPlace(open(kit.posts.subject ?? kit.title, whole('email', 'e'))); setMore(null); setSaid('Your email is ready, with a subject. Type who gets it, and press Send.'); };
    const write = async () => { setBusy(true); setNote(null); const answer = await postJson<{ text: string; byAi: boolean; left: number | null; problem: string | null }>(`${src}/write`, { where: 'facebook' }); setBusy(false); if (answer?.left != null) setLeft(answer.left); if (answer) setOwn(answer.text); setNote(answer === null ? 'That did not work. Please try again.' : answer.problem ? `${answer.problem} This is a simple text.` : answer.byAi ? 'Written by AI. Read it, and change what is not right.' : null); };
    const here = `${window.location.origin}${window.location.pathname}?${src.startsWith('/share/invite/') ? 'post' : 'home'}=${src.split('/').pop()}`;
    return (
        <div className="grid gap-6 lg:grid-cols-[1.05fr_1fr]">
            <div className="min-w-0">
                <div className="overflow-hidden rounded-2xl border border-line bg-surface shadow-[0_6px_24px_#10182614]">
                    <img src={kit.pictures[shape]} alt={`${kit.title}, ready to share`} className={`mx-auto w-auto bg-canvas ${shape === 'wide' ? '' : 'max-h-96'}`} />
                    <p className="max-h-56 overflow-y-auto border-t border-line px-4 py-3 whitespace-pre-line wrap-anywhere">{whole(look)}</p>
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2"><div role="group" aria-label="Shape of the picture" className="flex flex-1 rounded-control bg-canvas p-1">{shapes.map(([key, label]) => <button key={key} type="button" aria-pressed={shape === key} onClick={() => setShape(key)} className={`min-h-10 flex-1 rounded-lg px-3 font-medium lg:min-h-8 ${shape === key ? 'bg-surface text-action-dark shadow-sm' : 'text-ink-soft'}`}>{label}</button>)}</div><a href={kit.pictures[shape]} download={`${name}-${shape}.jpg`} className="flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas lg:min-h-10"><Download size={17} aria-hidden />Save the picture</a></div>
            </div>
            <div className="min-w-0 space-y-4 max-lg:-order-1">
                <div><div className="flex flex-wrap items-center gap-2.5"><p className="text-lg font-bold">{kit.title}</p>{kit.tag && <Badge tone="info">{kit.tag}</Badge>}</div><p className="text-ink-soft">Ready to go. Press a place, and it opens with your post in it.</p></div>
                <ForWhom made={kit} choose={(choice) => void load(choice)} />
                {isPhone() && <Button className="min-h-13 w-full text-lg" onClick={() => void phone('square', 'whatsapp', 'w')}><Share2 size={20} aria-hidden />Share the picture and words</Button>}
                <div role="group" aria-label="Share on" className="grid grid-cols-2 gap-2">{places.map((one) => <button key={one.key} type="button" aria-expanded={one.key === 'instagram' || one.key === 'email' ? more === one.key : undefined} onClick={() => share(one)} className={`flex min-h-12 items-center gap-3 rounded-control px-4 font-semibold text-white transition hover:brightness-110 ${one.key === 'facebook' ? 'col-span-2 min-h-13 justify-center text-lg' : ''}`} style={{ background: one.colour }}><one.icon size={21} aria-hidden />{one.key === 'facebook' ? 'Share on Facebook' : one.label}</button>)}</div>
                {kit.social && <PostNow src={src} accounts={kit.social} body={{ ...body, ...(kit.for === null ? {} : { for: kit.for }), own }} />}
                {more === 'email' && <div className="rounded-2xl bg-canvas p-4"><p className="mb-2.5"><strong className="block">Where do you read your email?</strong>It opens with the subject and the letter written. You only type who gets it.</p><div className="grid grid-cols-3 gap-2">{mails.map(([key, label, open]) => <Button key={key} look="line" className="px-2" onClick={() => mail(open)}>{label}</Button>)}</div></div>}
                {more === 'instagram' && <div className="flex items-center gap-4 rounded-2xl bg-canvas p-4"><div role="img" aria-label="QR code that opens this post on your phone" className="size-28 shrink-0 overflow-hidden rounded-control bg-white [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: renderSVG(here, { border: 1 }) }} /><p><strong className="block">Instagram takes posts from a phone</strong>Scan this with your phone. This post opens there, and one press sends the picture to Instagram.</p></div>}
                {said && <p role="status" className="flex gap-2.5 rounded-control bg-good-soft px-4 py-3 font-medium text-good"><Check size={20} aria-hidden className="mt-0.5 shrink-0" /><span>{said} We count who comes, under My shares.</span></p>}
                {note && <Notice>{note}</Notice>}
                <div className="grid grid-cols-2 gap-2"><Button look="line" className="px-2" onClick={() => void copy(link(), 'link')}>{copied === 'link' ? <Check size={18} aria-hidden /> : <Link2 size={18} aria-hidden />}<span aria-live="polite">{copied === 'link' ? 'Copied' : 'Copy the link'}</span></Button><Button look="line" className="px-2" onClick={() => void copy(whole('facebook'), 'words')}>{copied === 'words' ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied === 'words' ? 'Copied' : 'Copy the post'}</span></Button></div>
                <details className="rounded-2xl border border-line"><summary className="flex min-h-12 cursor-pointer items-center gap-2.5 px-4 font-semibold"><PencilLine size={18} aria-hidden />Use my own words</summary><div className="space-y-2.5 px-4 pb-4">
                    {kit.ad && <p className="rounded-control bg-canvas px-3.5 py-2.5 text-sm"><strong className="font-semibold">{kit.ad}</strong><span className="block text-ink-soft">This stays on every post while you can earn from it. The law asks for it.</span></p>}
                    <TextArea label="Your words" rows={5} maxLength={2000} value={own ?? kit.texts.facebook} onChange={(event) => setOwn(event.target.value)} />
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">{kit.ai.on && <><Button look="line" busy={busy} busyText="Writing" disabled={left < cost} onClick={write}><Sparkles size={17} aria-hidden />Write it with AI</Button><span className="text-sm text-ink-soft">{cost} {cost === 1 ? 'credit' : 'credits'}, {left} left</span></>}{own !== null && <button type="button" onClick={() => setOwn(null)} className="min-h-11 font-semibold text-action-dark hover:underline">Back to the ready words</button>}</div>
                </div></details>
                {kit.reel && reel && <Reel key={`${kit.for}`} src={reel} body={kit.for === null ? body : { ...body, for: kit.for }} name={name} />}
            </div>
        </div>
    );
}
