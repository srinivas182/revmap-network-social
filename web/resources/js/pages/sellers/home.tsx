import { Hook } from '@/ui/public/hook';
import { Head, Link, router } from '@inertiajs/react';
import { House, Lock, Plus } from '@/ui/icons';
import type { ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { KpiGrid } from '@/ui/kpi';
import { dollars, rentWords, steps, type Numbers, type SoldHome } from './parts';

type CardRow = { id: number; address: string; category: string; beds: number | null; baths: number | null; cars: number | null; hope: number | null; isRental: boolean; rent: number | null; isYear: boolean; photo: string | null; home: number | null; way: string | null; step: string; answers: number };
type Home = SoldHome & { agent: string | null; numbers: Numbers | null };

type Invite = { token: string; address: string; from: string; pays: boolean };

export default function MyHome({ cards, homes, months, invites }: { invites: Invite[]; cards: CardRow[]; homes: Home[]; months: number | null }) {
    const live = homes.filter((one) => one.numbers !== null);
    const sum = (key: keyof Numbers) => live.reduce((total, one) => total + (one.numbers?.[key] ?? 0), 0);
    const waiting = cards.filter((one) => one.home === null || !homes.some((home) => home.id === one.home));
    const pay = homes.find((one) => one.askedToPay);
    if (cards.length === 0 && homes.length === 0) return <>{invites.length > 0 && <div className="mx-auto max-w-3xl"><Invites list={invites} /></div>}<Start months={months} /></>;
    return (
        <>
            <Head title="Sell my home" />
            <PageTitle title="Sell my home" actions={<ButtonLink href="/sell/cards/new" look="line"><Plus size={18} aria-hidden />Add a home</ButtonLink>}>Everything about your home, for sale or for rent, in one place.</PageTitle>
            <Invites list={invites} />
            {pay && <div className="mb-4 lg:mb-5"><Card title="Ready to go live"><p>{pay.agent ?? 'Your agent'} has {pay.address} ready. Choose a package and pay, and people can see it at once.</p><ButtonLink href={`/publish?homes=${pay.id}`} className="mt-4 w-full sm:w-60">Choose a package</ButtonLink></Card></div>}
            {live.length > 0 && <KpiGrid items={[{ label: 'People looked', value: formatNumber(sum('people')), note: 'In 7 days', tone: 'plain' }, { label: 'Asked', value: formatNumber(sum('questions')), note: 'In 7 days', tone: 'plain' }, { label: 'Visits booked', value: formatNumber(sum('booked')), note: `${formatNumber(sum('came'))} came`, tone: sum('booked') > 0 ? 'good' : 'plain' }, { label: 'Saved', value: formatNumber(sum('saves')), note: 'By buyers', tone: 'plain' }]} />}
            <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3 lg:gap-5">
                {homes.map((one) => <li key={`h${one.id}`}><Tile href={`/sell/homes/${one.id}`} photo={one.photo} title={one.address} badge={<Badge tone={one.isLive || one.isEnded ? 'good' : 'info'}>{one.isDraft ? 'Being prepared' : one.statusLabel}</Badge>} detail={`${one.price}. ${one.isRental ? `For rent${one.agent ? `, with ${one.agent}` : ''}` : one.byOwner ? 'You sell it yourself' : one.agent ? `With ${one.agent}` : ''}`} action={one.isLive ? 'See it live' : 'Open'} /></li>)}
                {waiting.map((one) => { const [label, tone, action] = steps[one.step] ?? ['Private', 'plain' as const, 'Open']; return <li key={`c${one.id}`}><Tile href={`/sell/cards/${one.id}`} photo={one.photo} title={one.address} badge={<Badge tone={tone}>{one.step === 'answers' ? `${one.answers} ${one.answers === 1 ? 'answer' : 'answers'}` : label}</Badge>} detail={[one.category, one.beds && `${one.beds} bed`, one.isRental ? `for rent${one.rent ? `, you hope for ${rentWords(one.rent, one.isYear)}` : ''}` : one.hope && `you hope for ${dollars(one.hope)}`].filter(Boolean).join(', ')} action={action} /></li>; })}
            </ul>
        </>
    );
}

/** An agent invited them, and they have not pressed the button in the email yet. */
const Invites = ({ list }: { list: Invite[] }) => (list.length === 0 ? null : <div className="mb-4 grid gap-4 lg:mb-5">{list.map((one) => <Card key={one.token} title={`${one.from} invites you`}><p><strong className="font-semibold">{one.address}</strong>. {one.pays ? 'Your agent has it ready, and says that you pay for the package. Open it, choose the package, and see the whole price before you pay.' : 'Open it, and follow who looks, asks and visits.'}</p><Button className="mt-4 w-full sm:w-60" onClick={() => router.post(`/sell/join/${one.token}`)}>{one.pays ? 'Open and choose the package' : 'Open my home'}</Button></Card>)}</div>);

const Tile = ({ href, photo, title, badge, detail, action }: { href: string; photo: string | null; title: string; badge: ReactNode; detail: string; action: string }) => (
    <div className="flex h-full flex-col overflow-hidden rounded-card border border-line bg-surface"><Link href={href} className="block" tabIndex={-1} aria-hidden>{photo ? <img src={photo} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" /> : <span className="grid aspect-3/2 place-items-center bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-ink-soft"><House size={48} aria-hidden /></span>}</Link><div className="flex flex-1 flex-col p-4"><div className="mb-2">{badge}</div><h2 className="text-lg font-semibold wrap-anywhere">{title}</h2><p className="mb-4 text-ink-soft">{detail}</p><ButtonLink href={href} className="mt-auto w-full" aria-label={`${action}: ${title}`}>{action}</ButtonLink></div></div>
);

function Start({ months }: { months: number | null }) {
    const plan = [['Add your home', 'A private card. Only you see it.'], ['Show it is yours', 'One paper, such as a rates notice.'], ['Compare', 'Ask up to 3 agents, for a sale or to rent it out. Or sell it yourself where that is open.'], ['Follow it live', 'Who looks, asks and visits, and a report each Monday.']];
    return (
        <div className="mx-auto max-w-3xl">
            <Head title="Sell my home" />
            <PageTitle title="Sell your home your way">You see the whole cost before you choose.</PageTitle>
            <Card><ol className="grid gap-5 sm:grid-cols-2">{plan.map(([title, text], index) => <li key={title} className="flex gap-3.5"><span className="grid size-10 shrink-0 place-items-center rounded-pill bg-action font-bold text-white">{index + 1}</span><span><strong className="block text-lg font-semibold">{title}</strong><span className="text-ink-soft">{text}</span></span></li>)}</ol><ButtonLink href="/sell/cards/new" className="mt-7 min-h-13 w-full text-lg">Add my home</ButtonLink><p className="mt-3 flex items-center justify-center gap-2 text-ink-soft"><Lock size={17} aria-hidden />Free, and nobody else sees it.</p></Card>
            {months !== null && <Hook title="Not sold yet? You do not pay again" className="mt-4">Pay for the package yourself, and it is good for {months} months, also with another agent, until your home is sold.</Hook>}
            <div className="mt-4"><Notice>Do you have an agent already? Ask them to invite you, and your home appears here.</Notice></div>
        </div>
    );
}
