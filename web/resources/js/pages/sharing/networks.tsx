import { useState, useSyncExternalStore } from 'react';
import { postJson } from '@/lib/post-json';
import { Ellipsis, FacebookSign, LinkedInSign, Share2, WhatsApp, XSign, type LucideIcon } from '@/ui/icons';

export type Sign = { key: string; label: string; icon: LucideIcon; colour: string };
/** The places that open with the post in them. The server makes the link and sends the person on, so one press is enough. */
const quick: Sign[] = [{ key: 'facebook', label: 'Facebook', icon: FacebookSign, colour: '#0866ff' }, { key: 'whatsapp', label: 'WhatsApp', icon: WhatsApp, colour: '#1fa855' }, { key: 'linkedin', label: 'LinkedIn', icon: LinkedInSign, colour: '#0a66c2' }, { key: 'x', label: 'X', icon: XSign, colour: '#0f1419' }];

/** A small window on a computer, so the person comes back to their page. An app or a tab on a phone. */
export const openPlace = (address: string) => { if (/^https?:/.test(address)) window.open(address, '_blank', 'noopener,width=760,height=780'); else window.location.assign(address); };
export const isPhone = () => typeof navigator !== 'undefined' && 'share' in navigator && /Android|iPhone|iPad/.test(navigator.userAgent);

/** The server does not know the phone, so the first drawing leaves the phone's button out. */
const nothing = () => () => undefined;
const useIsPhone = () => useSyncExternalStore(nothing, isPhone, () => false);

/** The share window of the phone takes the picture and the words together, for any app. False when the phone did not open it. */
export async function shareFile(picture: string, words: string, name: string): Promise<boolean> {
    const file = await fetch(picture).then((answer) => answer.blob()).then((blob) => new File([blob], `${name}.jpg`, { type: 'image/jpeg' })).catch(() => null);
    return navigator.share(file && navigator.canShare?.({ files: [file] }) ? { text: words, files: [file] } : { text: words }).then(() => true, (problem: Error) => problem.name === 'AbortError');
}

type Quick = { link: string; card: string | null; posts: Record<string, string>; pictures: { square: string } };

/** Under a picture: one press and it is in Facebook, WhatsApp, LinkedIn or X. The three dots open the rest. */
export function QuickShare({ src, title, body = {}, name, onMore }: { src: string; title: string; body?: Record<string, string>; name: string; onMore: () => void }) {
    const [busy, setBusy] = useState(false);
    const onPhone = useIsPhone();
    const end = new URLSearchParams(body).toString();
    const phone = async () => {
        setBusy(true);
        const kit = await postJson<Quick>(src, body);
const words = kit && (kit.posts.whatsapp ?? '').replace('{link}', `${kit.link}${kit.card ? `?c=${kit.card}` : ''}`);
        const isDone = kit && words ? await shareFile(kit.pictures.square, words, name) : false;
        setBusy(false);
        if (!isDone) onMore();
    };
    const round = 'grid min-h-11 flex-1 place-items-center rounded-control transition';
    return (
        <div className="grid gap-2">
            {onPhone && <button type="button" aria-label={`Share ${title}`} aria-busy={busy} onClick={() => void phone()} className="flex min-h-12 items-center justify-center gap-2 rounded-control bg-action font-semibold text-white"><Share2 size={18} aria-hidden />{busy ? 'Opening' : 'Share'}</button>}
            <div className="flex gap-1.5">
                {quick.map((one) => <a key={one.key} href={`${src}/to/${one.key}${end && `?${end}`}`} target="_blank" rel="noopener" onClick={(event) => { if (!isPhone()) { event.preventDefault(); openPlace(event.currentTarget.href); } }} aria-label={`Share ${title} on ${one.label}`} title={one.label} className={`${round} text-white hover:brightness-110`} style={{ background: one.colour }}><one.icon size={22} aria-hidden /></a>)}
                <button type="button" onClick={onMore} aria-label={`More ways to share ${title}`} title="More: Instagram, email, your own words" className={`${round} border border-line-strong hover:bg-canvas`}><Ellipsis size={20} aria-hidden /></button>
            </div>
        </div>
    );
}
