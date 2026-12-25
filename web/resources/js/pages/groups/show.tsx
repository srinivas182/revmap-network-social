import { Link, router } from '@inertiajs/react';
import { BadgeCheck, ExternalLink, Share2 } from 'lucide-react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { Cover, Raised, type GroupCard } from './parts';

type Props = { group: GroupCard & { cause: string; since: string | null; abn: string; legal: string; give: string | null }; supporters: { total: number; names: string[] }; numbers: { links: number; people: number; sold: number }; homes: Home[]; me: { role: string; isShown: boolean } | null; signedIn: boolean };

export default function GroupPage({ group, supporters, numbers, homes, me, signedIn }: Props) {
    const [sharing, setSharing] = useState(false);
    const [helping, setHelping] = useState(false);
    const [shown, setShown] = useState(me?.isShown ?? false);
    const [busy, setBusy] = useState(false);
    const send = (on: boolean) => router.post(`/groups/${group.id}/support`, { on, shown }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setHelping(false); } });
    return (
        <SiteShell title={group.name}>
            <div className={`${wide} grid gap-6 py-6 lg:grid-cols-[1.35fr_1fr] lg:items-start lg:gap-10 lg:py-10`}>
                <div className="min-w-0"><Cover picture={group.picture} name={group.name} className="aspect-3/2 rounded-card" /></div>
                <div className="min-w-0">
                    <h1 className="text-3xl font-bold sm:text-4xl">{group.name}</h1>
                    <p className="mt-1 flex items-center gap-1.5 text-ink-soft"><BadgeCheck size={20} aria-hidden className="shrink-0 text-good" />{group.suburb ? `${group.suburb}. ` : ''}Checked by SRE</p>
                    <div className="mt-5"><Raised raised={group.raised} goal={group.goal} aim={group.aim} big /></div>
                    <dl className="mt-5 grid grid-cols-3 gap-2.5 text-center">{([['People help', supporters.total], ['Homes and pages shared', numbers.links], ['People came', numbers.people]] as const).map(([label, value]) => <div key={label} className="flex flex-col-reverse justify-end rounded-control bg-canvas px-2 py-3"><dt className="text-sm text-ink-soft">{label}</dt><dd className="text-xl font-bold">{formatNumber(value)}</dd></div>)}</dl>
                    <div className="mt-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">{me === null ? <Button className="min-h-12" onClick={() => setHelping(true)}>Help this group</Button> : <ButtonLink href="/share" className="min-h-12">Share a home for it</ButtonLink>}<Button look="line" className="min-h-12" onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share this page</Button></div>
                    {group.give && <a href={group.give} target="_blank" rel="noopener nofollow" className="mt-2.5 flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">Give directly on their website<ExternalLink size={18} aria-hidden /></a>}
                    {me && <p className="mt-3 text-ink-soft">{me.role === 'manager' ? <>You look after this group. <Link href={`/group?id=${group.id}`} className="font-medium text-action-dark underline">Open it</Link></> : <>You help this group. <button type="button" onClick={() => setHelping(true)} className="min-h-11 font-medium text-action-dark underline">Change</button></>}</p>}
                </div>
            </div>
            <div className={`${wide} grid gap-8 pb-10 lg:grid-cols-[1.35fr_1fr] lg:gap-10`}>
                <section><h2 className="text-2xl font-bold">What it is for</h2><p className="mt-3 max-w-3xl text-lg whitespace-pre-line">{group.cause}</p></section>
                <section><h2 className="text-2xl font-bold">How it raises money</h2><p className="mt-3">Members share homes from Social Real Estate with people they know. When that leads to a result, a part of what Social Real Estate earns goes to the group. Buyers pay nothing extra.</p>{numbers.sold > 0 && <p className="mt-3">{numbers.sold === 1 ? '1 sold home' : `${formatNumber(numbers.sold)} sold homes`} helped too, because the seller picked this group.</p>}<p className="mt-3">Money goes only to the bank account of {group.legal}, ABN {group.abn}, and two of its managers must agree.</p></section>
                {supporters.names.length > 0 && <section className="lg:col-span-2"><h2 className="text-2xl font-bold">Thank you</h2><ul className="mt-3 flex flex-wrap gap-2">{supporters.names.map((name, at) => <li key={at} className="rounded-pill bg-canvas px-4 py-2">{name}</li>)}{supporters.total > supporters.names.length && <li className="rounded-pill bg-canvas px-4 py-2">and {formatNumber(supporters.total - supporters.names.length)} more</li>}</ul></section>}
            </div>
            {homes.length > 0 && <Section title="Homes shared for this group" grey><HomeGrid homes={homes} saved={[]} /></Section>}
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/groups/${group.slug}`} title={`Help ${group.name}`} />
            <Dialog title={me ? 'You help this group' : `Help ${group.name}`} open={helping} onClose={() => setHelping(false)}>
                {!signedIn ? <div className="grid gap-4"><p>Join for free, so we know that what you share counts for the group.</p><div className="grid grid-cols-2 gap-2.5"><ButtonLink href="/login" look="line">Sign in</ButtonLink><ButtonLink href="/join">Join</ButtonLink></div></div> : <div className="grid gap-4"><p>When you share a home, what it earns goes to the group, not to you. You can choose Me each time you share.</p><label className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5"><input type="checkbox" checked={shown} onChange={(event) => setShown(event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>Show my first name on this page.</span></label>{me ? <div className="grid grid-cols-2 gap-2.5"><Button look="line" busy={busy} onClick={() => send(false)}>Stop helping</Button><Button busy={busy} onClick={() => send(true)}>Save</Button></div> : <Button busy={busy} onClick={() => send(true)}>Yes, I help</Button>}</div>}
            </Dialog>
        </SiteShell>
    );
}
