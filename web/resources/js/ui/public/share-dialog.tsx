import { copyText } from '@/lib/copy';
import { Link, usePage } from '@inertiajs/react';
import { Check, Copy, Download, Ellipsis, FacebookSign, ImageDown, LinkedInSign, Mail, MessageSquareText, PeopleFull, PinterestSign, Printer, WhatsApp, XSign } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { Qr, saveQr } from '@/ui/qr';
import { useEffect, useState, type ReactNode } from 'react';
import { postJson, sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';

const way = 'flex min-h-13 w-full items-center gap-3 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';
export type Made = { id?: number; link: string; ad: string | null; for: number | null; groups: { id: number; name: string }[] };

/** What people see of a home when the link arrives. */
export type ShareCard = { photo: string | null; price: string; line: string };

/** A signed-in person gets their own link, so SRE knows who brought each visitor. */
/** With ask, the link opens the assistant too, and whoever comes through it stays with this person. */
export function ShareDialog({ open, onClose, path, title, ask = false, onWay, card }: { card?: ShareCard; open: boolean; onClose: () => void; path: string; title: string; ask?: boolean; onWay?: (way: string) => void }) {
    return <Dialog title={ask ? 'Share your assistant' : path.startsWith('/property/') ? 'Share this property' : 'Share this page'} open={open} onClose={onClose}><Ways path={path} title={title} end={ask ? '?ask=1' : ''} onWay={onWay} card={card} /></Dialog>;
}

/** The first line says that someone may earn. It is part of every message, because the law asks for it. */
export function Ways({ path, title, end = '', onWay, card }: { card?: ShareCard; path: string; title: string; end?: string; onWay?: (way: string) => void }) {
    const page = usePage().props as unknown as { auth: { user: unknown }; earn: boolean };
    const signedIn = page.auth.user !== null;
    const plain = `${window.location.origin}${path}${end}`;
    const [made, setMade] = useState<Made | null>(signedIn ? null : { link: plain, ad: null, for: null, groups: [] });
    const [own, setOwn] = useState(false);
    const [done, setDone] = useState<string | null>(null);
    const [member, setMember] = useState(false);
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
    const open = (address: string) => window.open(address, '_blank', 'noopener,width=700,height=640');
    const photo = document.querySelector<HTMLMetaElement>('meta[property="og:image"]')?.content ?? '';
    const print = made.id ? `/shares/${made.id}/print` : null;
    const ways: { key: string; label: string; icon: ReactNode; colour: string; go?: () => void; href?: string }[] = [
        { key: 'email', label: 'Email', icon: <Mail size={22} />, colour: '#2f9e4f', href: `mailto:?subject=${encodeURIComponent(title)}&body=${text('e')}` },
        { key: 'print', label: 'Print', icon: <Printer size={22} />, colour: '#6f42c1', go: () => { if (print) window.open(print, '_blank', 'noopener'); else window.print(); } },
        { key: 'facebook', label: 'Facebook', icon: <FacebookSign size={22} />, colour: '#1877f2', go: facebook },
        { key: 'linkedin', label: 'LinkedIn', icon: <LinkedInSign size={20} />, colour: '#0a66c2', go: () => open(`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(from('l'))}`) },
        { key: 'pinterest', label: 'Pinterest', icon: <PinterestSign size={22} />, colour: '#bd081c', go: () => open(`https://www.pinterest.com/pin/create/button/?url=${encodeURIComponent(from('p'))}&description=${encodeURIComponent([ad, title].filter(Boolean).join(' '))}${photo ? `&media=${encodeURIComponent(photo)}` : ''}`) },
        { key: 'whatsapp', label: 'WhatsApp', icon: <WhatsApp size={22} />, colour: '#1fa855', href: `https://wa.me/?text=${text('w')}` },
        { key: 'x', label: 'X', icon: <XSign size={20} />, colour: '#000000', go: () => open(`https://twitter.com/intent/tweet?text=${encodeURIComponent([ad, title].filter(Boolean).join('\n'))}&url=${encodeURIComponent(from('x'))}`) },
        { key: 'member', label: 'SRE Contacts', icon: <PeopleFull size={22} />, colour: '#1fa855', go: () => setMember(!member) },
    ];
    return (
        <div className="space-y-4">
            {card ? <div className="flex items-stretch gap-3.5 overflow-hidden rounded-card border border-line"><div className="relative w-32 shrink-0 bg-canvas sm:w-40">{card.photo && <img src={card.photo} alt="" className="absolute inset-0 size-full object-cover" />}</div><div className="min-w-0 flex-1 py-3 pr-3"><img src="/brand/email-logo.png" alt="Social Real Estate" className="mb-1.5 h-6 w-auto" /><strong className="block text-lg leading-tight">{card.price}</strong><span className="block font-medium wrap-anywhere">{title}</span>{card.line && <span className="block text-sm text-ink-soft">{card.line}</span>}</div></div> : <p className="text-lg font-semibold">{title}</p>}
            <ForWhom made={made} choose={(id) => void get(id)} />
            <ul className="grid grid-cols-4 gap-x-2 gap-y-3.5">{ways.map((one) => { const inside = <><span aria-hidden className="grid size-13 place-items-center rounded-pill text-white transition group-hover:scale-105" style={{ background: one.colour }}>{one.icon}</span><span className="mt-1.5 block text-center text-sm leading-tight">{one.label}</span></>; const look = 'group flex w-full flex-col items-center rounded-control'; return <li key={one.key}>{one.href ? <a href={one.href} target={one.key === 'email' ? undefined : '_blank'} rel="noopener" onClick={() => onWay?.(one.key)} className={look}>{inside}</a> : <button type="button" onClick={() => { onWay?.(one.key); one.go?.(); }} aria-expanded={one.key === 'member' ? member : undefined} className={look}>{inside}</button>}</li>; })}</ul>
            {member && (signedIn ? <ToMember words={[ad, title, from('s')].filter(Boolean).join('\n')} done={() => { setMember(false); setDone('Sent. The answer comes in your messages.'); }} /> : <p className="rounded-control bg-canvas px-4 py-3"><Link href="/login" className="font-medium text-action-dark underline">Sign in</Link> first, then send it to a member of SRE.</p>)}
            <div className="flex items-center gap-2 rounded-control border border-line p-2 pl-3.5"><span className="min-w-0 flex-1 truncate text-ink-soft">{link}</span><Button className="shrink-0 px-4" onClick={() => { onWay?.('link'); void copy(link, 'Copied'); }}>{done === 'Copied' ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{done === 'Copied' ? 'Copied' : 'Copy link'}</span></Button></div>
            <div className="grid justify-items-center gap-2 border-y border-line py-4 text-center"><Qr link={from('q')} label={`QR code for ${title}`} className="size-36" /><p className="max-w-full truncate text-sm text-ink-soft">{link.replace(/^https?:\/\//, '')}</p><Button look="line" onClick={() => { onWay?.('qr'); void saveQr(from('q'), title, title); }}><Download size={18} aria-hidden />Download QR</Button></div>
            <div className="grid gap-2.5 sm:grid-cols-2">
                <a className={way} onClick={() => onWay?.('sms')} href={`sms:?&body=${text('m')}`}><MessageSquareText size={20} aria-hidden />Text message</a>
                <button type="button" className={way} onClick={() => { onWay?.('link'); void copy(words, 'Words'); }}>{done === 'Words' ? <Check size={20} aria-hidden /> : <Copy size={20} aria-hidden />}<span aria-live="polite">{done === 'Words' ? 'Copied' : 'Copy words and link'}</span></button>
                {signedIn && page.earn && home && <ButtonLink href={`/share/homes?home=${home}`} look="line"><ImageDown size={18} aria-hidden />Words and pictures</ButtonLink>}
                {'share' in navigator && <Button look="line" onClick={() => navigator.share({ title, text: words }).catch(() => undefined)}><Ellipsis size={18} aria-hidden />More ways</Button>}
            </div>
            {done && done !== 'Copied' && done !== 'Words' && <p role="status" className="font-medium">{done}</p>}
            {ad && ad.length > 3 && <p className="rounded-control bg-canvas px-4 py-3">Your message starts with: <strong className="font-semibold">{ad}</strong></p>}
            <p className="text-ink-soft">{signedIn && !own ? 'Anyone with this link can see the page.' : signedIn ? <>This is your own link. See who opened it under <Link href="/shares" className="font-medium text-action-dark underline">My shares</Link>.</> : <><Link href="/login" className="font-medium text-action-dark underline">Sign in</Link> first, and we remember that you shared it.</>}</p>
        </div>
    );
}

type Member = { id: number; name: string; more?: string | null };

/** To somebody on SRE, as a message. Nobody sees a number or an email. */
function ToMember({ words, done }: { words: string; done: () => void }) {
    const [find, setFind] = useState('');
    const [who, setWho] = useState<Member | null>(null);
    const [wrong, setWrong] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const send = async () => { if (!who) return; setBusy(true); setWrong(null); const sent = await sendForm(`/messages/people/${who.id}`, { words: words.slice(0, 600) }); setBusy(false); if (sent.ok) done(); else setWrong(Object.values(sent.errors)[0] ?? 'That did not work. Please try again.'); };
    return (
        <div className="rounded-card border border-line p-4">
            {who ? <><p>Send it to <strong className="font-semibold">{who.name}</strong> as a message?</p><div className="mt-3 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setWho(null)}>Somebody else</Button><Button busy={busy} onClick={() => void send()}>Send</Button></div></> : <PlaceBox<Member> label="Send to a member of SRE" placeholder="Their name or member code" none="Nobody found. Try the whole name." value={find} onChange={setFind} address="/mail/people" words={(one) => (one.more ? `${one.name}, ${one.more}` : one.name)} onPick={(one) => { setWho(one); setFind(''); }} />}
            {wrong && <p role="alert" className="mt-2 text-sm font-medium text-bad">{wrong}</p>}
        </div>
    );
}

/** Who gets what it may bring. Only for people who support a group. */
export function ForWhom({ made, choose }: { made: Pick<Made, 'for' | 'groups'>; choose: (id: number) => void }) {
    if (made.groups.length === 0) return null;
    const all = [{ id: 0, name: 'Me' }, ...made.groups];
    return <div><p id="for-whom" className="mb-1.5 font-medium">Who do you share for?</p><div role="group" aria-labelledby="for-whom" className={`grid gap-2 ${all.length === 2 ? 'grid-cols-2' : ''}`}>{all.map((one) => { const on = (made.for ?? 0) === one.id; return <button key={one.id} type="button" aria-pressed={on} onClick={() => choose(one.id)} className={`min-h-11 rounded-control border px-3 py-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one.name}</button>; })}</div>{(made.for ?? 0) !== 0 && <p className="mt-2 rounded-control bg-action-soft px-3.5 py-2.5"><strong className="font-semibold">{all.find((one) => one.id === made.for)?.name} gets it all:</strong> people who join and any reward count for the group, not for you. Choose Me to count them for yourself.</p>}</div>;
}
