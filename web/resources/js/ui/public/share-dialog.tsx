import { copyText } from '@/lib/copy';
import { Link, usePage } from '@inertiajs/react';
import { Check, Copy, Ellipsis, ImageDown, Mail, MessageCircle, MessageSquareText, ThumbsUp } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';

const way = 'flex min-h-13 w-full items-center gap-3 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';
export type Made = { link: string; ad: string | null; for: number | null; groups: { id: number; name: string }[] };

/** A signed-in person gets their own link, so SRE knows who brought each visitor. */
/** With ask, the link opens the assistant too, and whoever comes through it stays with this person. */
export function ShareDialog({ open, onClose, path, title, ask = false }: { open: boolean; onClose: () => void; path: string; title: string; ask?: boolean }) {
    return <Dialog title={ask ? 'Share your assistant' : 'Share this page'} open={open} onClose={onClose}><Ways path={path} title={title} end={ask ? '?ask=1' : ''} /></Dialog>;
}

/** The first line says that someone may earn. It is part of every message, because the law asks for it. */
export function Ways({ path, title, end = '' }: { path: string; title: string; end?: string }) {
    const page = usePage().props as unknown as { auth: { user: unknown }; earn: boolean };
    const signedIn = page.auth.user !== null;
    const plain = `${window.location.origin}${path}${end}`;
    const [made, setMade] = useState<Made | null>(signedIn ? null : { link: plain, ad: null, for: null, groups: [] });
    const [own, setOwn] = useState(false);
    const [done, setDone] = useState<string | null>(null);
    const get = (choose?: number) => postJson<Made>('/shares', { path, title, ...(choose === undefined ? {} : { for: choose }) }).then((answer) => { setOwn(answer !== null); setMade(answer ? { ...answer, link: answer.link + end } : { link: plain, ad: null, for: null, groups: [] }); });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { if (signedIn) void get(); }, [signedIn, path, title, end]);
    if (made === null) return <p className="py-6 text-center text-ink-soft">Making your link</p>;
    const { link, ad } = made;
    const words = [ad, title, link].filter(Boolean).join('\n');
    // One letter says where the link went, so the member sees what works. Without it the link counts just the same.
    const from = (place: string) => `${link}${signedIn && own ? `${link.includes('?') ? '&' : '?'}p=${place}` : ''}`;
    const text = (place: string) => encodeURIComponent([ad, title, from(place)].filter(Boolean).join('\n'));
    const copy = (what: string, said: string) => copyText(what).then(() => { setDone(said); setTimeout(() => setDone(null), 6000); });
    const home = /^\/property\/.*?(\d+)$/.exec(path)?.[1];
    // The link of a home brings its own picture and words to Facebook. For another page the words are copied.
    const facebook = () => { if (ad && !home) void copy([ad, title, from('f')].join('\n'), 'We copied your words. Paste them on Facebook.'); window.open(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(from('f'))}`, '_blank', 'noopener'); };
    return (
        <div className="space-y-4">
            <p className="text-lg font-semibold">{title}</p>
            <ForWhom made={made} choose={(id) => void get(id)} />
            <div className="grid grid-cols-2 gap-2.5">
                <a className={way} href={`https://wa.me/?text=${text('w')}`} target="_blank" rel="noopener"><MessageCircle size={20} aria-hidden />WhatsApp</a>
                <button type="button" className={way} onClick={facebook}><ThumbsUp size={20} aria-hidden />Facebook</button>
                <a className={way} href={`sms:?&body=${text('m')}`}><MessageSquareText size={20} aria-hidden />Message</a>
                <a className={way} href={`mailto:?subject=${encodeURIComponent(title)}&body=${text('e')}`}><Mail size={20} aria-hidden />Email</a>
            </div>
            <div className="grid gap-2.5">
                <Button onClick={() => copy(link, 'Copied')}>{done === 'Copied' ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{done === 'Copied' ? 'Copied' : 'Copy the link'}</span></Button>
                <Button look="line" onClick={() => copy(words, 'Words')}>{done === 'Words' ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{done === 'Words' ? 'Copied' : 'Copy words and link'}</span></Button>
                {signedIn && page.earn && home && <ButtonLink href={`/share/homes?home=${home}`} look="line"><ImageDown size={18} aria-hidden />Words and pictures for a post</ButtonLink>}
                {'share' in navigator && <Button look="line" onClick={() => navigator.share({ title, text: words }).catch(() => undefined)}><Ellipsis size={18} aria-hidden />More ways</Button>}
            </div>
            {done && done !== 'Copied' && done !== 'Words' && <p role="status" className="font-medium">{done}</p>}
            {ad && ad.length > 3 && <p className="rounded-control bg-canvas px-4 py-3">Your message starts with: <strong className="font-semibold">{ad}</strong></p>}
            <p className="text-ink-soft">{signedIn && !own ? 'Anyone with this link can see the page.' : signedIn ? <>This is your own link. See who opened it under <Link href="/shares" className="font-medium text-action-dark underline">My shares</Link>.</> : <><Link href="/login" className="font-medium text-action-dark underline">Sign in</Link> first, and we remember that you shared it.</>}</p>
        </div>
    );
}

/** Who gets what it may bring. Only for people who support a group. */
export function ForWhom({ made, choose }: { made: Pick<Made, 'for' | 'groups'>; choose: (id: number) => void }) {
    if (made.groups.length === 0) return null;
    const all = [{ id: 0, name: 'Me' }, ...made.groups];
    return <div><p id="for-whom" className="mb-1.5 font-medium">Who do you share for?</p><div role="group" aria-labelledby="for-whom" className={`grid gap-2 ${all.length === 2 ? 'grid-cols-2' : ''}`}>{all.map((one) => { const on = (made.for ?? 0) === one.id; return <button key={one.id} type="button" aria-pressed={on} onClick={() => choose(one.id)} className={`min-h-11 rounded-control border px-3 py-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one.name}</button>; })}</div>{(made.for ?? 0) !== 0 && <p className="mt-2 rounded-control bg-action-soft px-3.5 py-2.5"><strong className="font-semibold">{all.find((one) => one.id === made.for)?.name} gets it all:</strong> people who join and any reward count for the group, not for you. Choose Me to count them for yourself.</p>}</div>;
}
