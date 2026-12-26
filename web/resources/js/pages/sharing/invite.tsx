import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Megaphone, Share2, Trophy, Users } from '@/ui/icons';
import { PostKit } from './post-kit';
import { Chips, ShareTabs } from './tabs';

type Post = { key: string; who: string; title: string; about: string; picture: string };
type Who = { key: string; label: string; came: number; joined: number };

/** Fifty posts to invite people. Choose who it is for, choose one, and it opens ready to post. */
export default function Invite({ who, posts }: { who: Who[]; posts: Post[] }) {
    const [kind, setKind] = useState(who[0]?.key ?? '');
    const [open, setOpen] = useState<Post | null>(null);
    const now = who.find((one) => one.key === kind);
    return (
        <>
            <Head title="Invite people" />
            <PageTitle title="Invite people">Choose who you invite, pick a post, and share it. Your own link is in it.</PageTitle>
            <ShareTabs />
            <div className="mb-5 grid gap-4 rounded-2xl border border-[#edf0f5] bg-surface p-4 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] sm:p-5 lg:grid-cols-[1fr_auto] lg:items-center">
                <Chips label="Who do you invite?" items={who.map((one) => ({ key: one.key, label: one.label }))} value={kind} onChange={setKind} />
                {now && <dl className="grid grid-cols-2 gap-3 lg:flex lg:gap-6">{([['Came to look', now.came, Users], ['Joined', now.joined, Trophy]] as const).map(([label, value, Icon]) => <div key={label} className="flex items-center gap-3"><span aria-hidden className="grid size-10 place-items-center rounded-xl bg-action-soft text-action-dark"><Icon size={19} /></span><span><dd className="text-xl leading-none font-bold">{formatNumber(value)}</dd><dt className="mt-1 text-sm text-ink-soft">{label}</dt></span></div>)}</dl>}
            </div>
            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">{posts.filter((one) => one.who === kind).map((one, at) => (
                <li key={one.key} className="group flex flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-[0_6px_20px_#1018260d] transition hover:-translate-y-0.5 hover:shadow-xl">
                    <button type="button" onClick={() => setOpen(one)} aria-label={`Open: ${one.title}`} className="relative block"><img src={one.picture} alt={`${one.title} ${one.about}`} width={540} height={540} loading={at < 5 ? 'eager' : 'lazy'} className="aspect-square w-full bg-canvas object-cover" />{at === 0 && <span className="absolute right-3 bottom-3"><Badge tone="good">A good first one</Badge></span>}</button>
                    <div className="p-3.5"><Button className="w-full" aria-label={`Share ${one.title}`} onClick={() => setOpen(one)}><Share2 size={18} aria-hidden />Share</Button></div>
                </li>
            ))}</ul>
            <div className="mt-5"><Notice><span className="flex gap-3"><Megaphone size={20} aria-hidden className="mt-0.5 shrink-0" /><span>These posts say what Social Real Estate does. Please never promise money for joining or for inviting others: the law in Australia does not allow it.</span></span></Notice></div>
            <Dialog wide title={open ? `Invite ${now?.label.toLowerCase()}` : ''} open={open !== null} onClose={() => setOpen(null)}>{open && <PostKit src={`/share/invite/${open.key}`} name={`social-real-estate-${open.key}`} />}</Dialog>
        </>
    );
}
