import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Badge, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Megaphone, Trophy, Users } from '@/ui/icons';
import { QuickShare } from './networks';
import { PostKit } from './post-kit';
import { Chips, ShareTabs } from './tabs';

type Post = { key: string; who: string; title: string; about: string; picture: string; reason: string; isNew: boolean };
type Who = { key: string; label: string; came: number; joined: number };

/** Posts to invite people. Choose who it is for, choose one, and it opens ready to post. */
export default function Invite({ who, posts, first, reasons }: { who: Who[]; posts: Post[]; first: string; reasons: Record<string, string> }) {
    // A code on the computer brings the same post to the phone.
    const [open, setOpen] = useState<Post | null>(null);
    const [kind, setKind] = useState(first);
    const [reason, setReason] = useState('');
    const wanted = useRef(posts);
    useEffect(() => { const one = wanted.current.find((post) => post.key === new URLSearchParams(window.location.search).get('post')); if (one) { setOpen(one); setKind(one.who); } }, []);
    const now = who.find((one) => one.key === kind);
    const theirs = posts.filter((one) => one.who === kind);
    const shown = theirs.filter((one) => reason === '' || one.reason === reason);
    return (
        <>
            <Head title="Invite people" />
            <PageTitle title="Invite people">Press Facebook, WhatsApp or another sign under a post. It opens with the picture, the words and your own link.</PageTitle>
            <ShareTabs />
            <div className="mb-5 grid gap-4 rounded-2xl border border-[#edf0f5] bg-surface p-4 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] sm:p-5 lg:grid-cols-[1fr_auto] lg:items-center">
                <Chips label="Who do you invite?" items={who.map((one) => ({ key: one.key, label: one.label }))} value={kind} onChange={(key) => { setKind(key); setReason(''); }} />
                {now && <dl className="grid grid-cols-2 gap-3 lg:flex lg:gap-6">{([['Came to look', now.came, Users], ['Joined', now.joined, Trophy]] as const).map(([label, value, Icon]) => <div key={label} className="flex items-center gap-3"><span aria-hidden className="grid size-10 place-items-center rounded-xl bg-action-soft text-action-dark"><Icon size={19} /></span><span><dd className="text-xl leading-none font-bold">{formatNumber(value)}</dd><dt className="mt-1 text-sm text-ink-soft">{label}</dt></span></div>)}</dl>}
            </div>
            <div className="mb-4"><Chips label="What is it about?" items={[{ key: '', label: `All ${theirs.length}` }, ...Object.entries(reasons).filter(([key]) => theirs.some((one) => one.reason === key)).map(([key, label]) => ({ key, label }))]} value={reason} onChange={setReason} /></div>
            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">{shown.map((one, at) => (
                <li key={one.key} className="group flex flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-[0_6px_20px_#1018260d] transition hover:-translate-y-0.5 hover:shadow-xl">
                    <button type="button" onClick={() => setOpen(one)} aria-label={`Open: ${one.title}`} className="relative block"><img src={one.picture} alt={`${one.title} ${one.about}`} width={540} height={540} loading={at < 5 ? 'eager' : 'lazy'} className="aspect-square w-full bg-canvas object-cover" />{at === 0 && <span className="absolute right-3 top-3"><Badge tone="good">A good first one</Badge></span>}{one.isNew && at > 0 && <span className="absolute right-3 top-3"><Badge tone="info">New</Badge></span>}</button>
                    <div className="p-3"><QuickShare src={`/share/invite/${one.key}`} title={one.title} name={`social-real-estate-${one.key}`} onMore={() => setOpen(one)} /></div>
                </li>
            ))}</ul>
            <div className="mt-5"><Notice><span className="flex gap-3"><Megaphone size={20} aria-hidden className="mt-0.5 shrink-0" /><span>These posts say what Social Real Estate does. Please never promise money for joining or for inviting others: the law in Australia does not allow it.</span></span></Notice></div>
            <Dialog wide title={open ? `Invite ${now?.label.toLowerCase()}` : ''} open={open !== null} onClose={() => setOpen(null)}>{open && <PostKit src={`/share/invite/${open.key}`} name={`social-real-estate-${open.key}`} />}</Dialog>
        </>
    );
}
