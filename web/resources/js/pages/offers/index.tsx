import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { stages, when, type Stage } from './parts';

type Row = { id: number; address: string; zone: string; stage: Stage; endsAt: string; count: number; best: number | null };
type Mine = { round: number; address: string; zone: string; status: string; stage: Stage; price: number; endsAt: string };
type Props = { sells: boolean; open: boolean; mayAct: boolean; homes: Record<string, string>; plans: { home: number; address: string; at: string }[]; rounds: Row[]; mine: Mine[] };

const mineWords = (one: Mine) => one.status === 'chosen' ? { label: 'The seller says yes', tone: 'good' as const } : one.status === 'back' ? { label: 'Taken back', tone: 'plain' as const } : one.status === 'out' ? { label: 'Ended', tone: 'plain' as const } : one.stage === 'takes' ? { label: 'The seller has it', tone: 'info' as const } : { label: one.stage === 'choosing' ? 'The seller chooses' : 'Another offer was chosen', tone: 'warn' as const };

export default function Offers({ sells, open, mayAct, homes, plans, rounds, mine }: Props) {
    const [adding, setAdding] = useState(false);
    const live = rounds.filter((one) => ['soon', 'takes', 'choosing', 'agreed'].includes(one.stage));
    const old = rounds.filter((one) => !['soon', 'takes', 'choosing', 'agreed'].includes(one.stage));
    const offers = live.reduce((sum, one) => sum + one.count, 0);
    const list = (rows: Row[]) => <ul>{rows.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><Link href={`/offers/${one.id}`} className="inline-flex min-h-11 items-center font-semibold hover:underline">{one.address}</Link><p className="text-ink-soft">{one.count === 1 ? '1 offer' : `${formatNumber(one.count)} offers`}{one.best !== null && `, highest ${formatMoney(one.best)}`}. {one.stage === 'takes' || one.stage === 'soon' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</p></div><Badge tone={stages[one.stage].tone}>{stages[one.stage].label}</Badge><ButtonLink href={`/offers/${one.id}`} look={one.stage === 'choosing' && one.count > 0 ? 'action' : 'line'} className="max-sm:w-full sm:w-28">{one.stage === 'choosing' && one.count > 0 ? 'Choose' : 'Open'}</ButtonLink></li>)}</ul>;
    return (
        <>
            <Head title="Offers" />
            <PageTitle title="Offers" actions={sells && open && mayAct ? <Button onClick={() => setAdding(true)} disabled={Object.keys(homes).length === 0}><Plus size={19} aria-hidden />Take offers</Button> : undefined}>{sells ? 'The same rules and the same time for every buyer.' : 'Every offer you made, and where it stands.'}</PageTitle>
            {!open && <div className="mb-4"><Notice>Offers are not open yet. SRE opens them after a lawyer has read the steps.</Notice></div>}
            {sells && <>
                <KpiGrid items={[{ label: 'Homes that take offers', value: formatNumber(live.filter((one) => one.stage === 'takes').length), note: 'Now', tone: 'plain' }, { label: 'Offers', value: formatNumber(offers), note: live.length === 1 ? 'For 1 home' : `For ${formatNumber(live.length)} homes`, tone: 'plain' }, { label: 'To choose', value: formatNumber(live.filter((one) => one.stage === 'choosing' && one.count > 0).length), note: 'Offers have closed', tone: live.some((one) => one.stage === 'choosing' && one.count > 0) ? 'warn' : 'good' }, { label: 'Contracts to sign', value: formatNumber(live.filter((one) => one.stage === 'agreed').length), note: 'The seller said yes', tone: 'plain' }]} />
                <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                    <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="Now">{live.length === 0 ? <Empty title="No home takes offers now">Choose a home and a day. Buyers see it on its page at once.</Empty> : list(live)}</Card>{plans.length > 0 && <Card title="Drafts" note="buyers see nothing yet"><ul>{plans.map((one) => <li key={one.home} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><span><strong className="block font-semibold">{one.address}</strong><span className="text-ink-soft">Saved {formatDateTime(one.at)}</span></span><ButtonLink look="line" href={`/offers/setup/${one.home}`}>Go on</ButtonLink></li>)}</ul></Card>}{old.length > 0 && <Card title="Before">{list(old)}</Card>}</div>
                    <Card title="Offers for each home">{live.some((one) => one.count > 0) ? <RankBars items={live.filter((one) => one.count > 0).sort((a, b) => b.count - a.count).slice(0, 8).map((one) => ({ label: one.address.split(',')[0] ?? one.address, value: one.count }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
                </div>
            </>}
            {(mine.length > 0 || !sells) && <div className={sells ? 'mt-4 lg:mt-5' : ''}><Card title={sells ? 'Offers I made myself' : undefined}>{mine.length === 0 ? <Empty title="You made no offers yet">When a home takes offers, you see Make an offer on its page.</Empty> : <ul>{mine.map((one) => { const words = mineWords(one); return <li key={one.round} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><Link href={`/offers/${one.round}`} className="inline-flex min-h-11 items-center font-semibold hover:underline">{one.address}</Link><p className="text-ink-soft">{formatMoney(one.price)}. {one.stage === 'takes' || one.stage === 'soon' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</p></div><Badge tone={words.tone}>{words.label}</Badge><ButtonLink href={`/offers/${one.round}`} look="line" className="max-sm:w-full sm:w-28">Open</ButtonLink></li>; })}</ul>}</Card></div>}
            <Dialog title="For which home?" open={adding} onClose={() => setAdding(false)}><ul>{Object.entries(homes).map(([id, address]) => <li key={id} className="border-t border-line first:border-0"><Link href={`/offers/setup/${id}`} className="flex min-h-13 items-center justify-between gap-3 py-2 font-medium hover:text-action-dark"><span>{address}</span><ChevronRight size={18} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul></Dialog>
        </>
    );
}
