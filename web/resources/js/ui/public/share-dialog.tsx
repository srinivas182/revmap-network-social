import { Link, usePage } from '@inertiajs/react';
import { Check, Copy, Ellipsis, Mail, MessageCircle, MessageSquareText, ThumbsUp } from 'lucide-react';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';

const way = 'flex min-h-13 items-center gap-3 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';

/** A signed-in person gets their own link, so SRE knows who brought each visitor. */
/** With ask, the link opens the assistant too, and whoever comes through it stays with this person. */
export function ShareDialog({ open, onClose, path, title, ask = false }: { open: boolean; onClose: () => void; path: string; title: string; ask?: boolean }) {
    return <Dialog title={ask ? 'Share your assistant' : 'Share this page'} open={open} onClose={onClose}><Ways path={path} title={title} end={ask ? '?ask=1' : ''} /></Dialog>;
}

export function Ways({ path, title, end = '' }: { path: string; title: string; end?: string }) {
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    const plain = `${window.location.origin}${path}${end}`;
    const [link, setLink] = useState(signedIn ? null : plain);
    const [own, setOwn] = useState(false);
    const [copied, setCopied] = useState(false);
    useEffect(() => {
        if (signedIn) void postJson<{ link: string }>('/shares', { path, title }).then((answer) => { setOwn(answer !== null); setLink(answer ? answer.link + end : plain); });
    }, [signedIn, path, title, plain, end]);
    if (link === null) return <p className="py-6 text-center text-ink-soft">Making your link</p>;
    const text = encodeURIComponent(`${title}\n${link}`);
    const copy = () => navigator.clipboard.writeText(link).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    return (
        <div className="space-y-4">
            <p className="text-lg font-semibold">{title}</p>
            <div className="grid grid-cols-2 gap-2.5">
                <a className={way} href={`https://wa.me/?text=${text}`} target="_blank" rel="noopener"><MessageCircle size={20} aria-hidden />WhatsApp</a>
                <a className={way} href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}`} target="_blank" rel="noopener"><ThumbsUp size={20} aria-hidden />Facebook</a>
                <a className={way} href={`sms:?&body=${text}`}><MessageSquareText size={20} aria-hidden />Message</a>
                <a className={way} href={`mailto:?subject=${encodeURIComponent(title)}&body=${text}`}><Mail size={20} aria-hidden />Email</a>
            </div>
            <div className="grid gap-2.5">
                <Button onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Link copied' : 'Copy the link'}</span></Button>
                {'share' in navigator && <Button look="line" onClick={() => navigator.share({ title, url: link }).catch(() => undefined)}><Ellipsis size={18} aria-hidden />More ways</Button>}
            </div>
            <p className="text-ink-soft">{signedIn && !own ? 'Anyone with this link can see the page.' : signedIn ? <>This is your own link. See who opened it under <Link href="/shares" className="font-medium text-action-dark underline">My shares</Link>.</> : <><Link href="/login" className="font-medium text-action-dark underline">Sign in</Link> first, and we remember that you shared it.</>}</p>
        </div>
    );
}
