import { yearNow } from '@/lib/clock';
import { IsItYou } from './is-it-you';
import { FindAll } from './find-all';
import { MyMenu } from './my-menu';
import { formatMoney, formatNumber } from '@/lib/format';
import { Link, router, usePage } from '@inertiajs/react';
import { Toast } from '@/ui/toast';
import { Globe, ArrowLeftRight, BedDouble, Calculator, Star, Gauge, MapPinned, ChartNoAxesCombined, FileChartColumn, Rocket, Lock, Bell, Lightbulb, CalendarDays, LifeBuoy, Mail, MessageCircle, MessageSquareText, ChartColumn, Inbox, GraduationCap, BookOpenCheck, HandCoins, HeartHandshake, KeyRound, Landmark, Package, Wallet, Activity, ArchiveRestore, FileText, IdCard, Megaphone, Share2, BadgeCheck, Building, Check, ChevronDown, HeartPulse, House, HouseHeart, LogOut, Menu, Palette, Plug, Plus, ShieldAlert, ShieldCheck, Sparkles, Search, Heart, RefreshCw, ToggleRight, Users, UsersRound, PartyPopper, type LucideIcon, ClipboardList, UserSearch, WandSparkles, UserPlus, Tree, Trophy, ListUl, Kanban, Webcam, BookUser, Send, MessagesSquare } from '@/ui/icons';
import { ChatMark } from '@/ui/chat-mark';
import { useId, useState, type ReactNode } from 'react';
import { useNews, type News } from '@/lib/live';
import { fits, groupMenu, tabsFor, type Item } from '@/lib/menu';
import { LiveDialog, type Live } from '@/pages/billing/live-dialog';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { AskSre } from '@/ui/public/ask-sre';
import { roleIcons } from '@/ui/role-tiles';
import { ReasonDialog } from '@/ui/reason-dialog';
import { MomentDialog, type Moment } from '@/pages/moments/moment';
import { ThanksDialog, type Thank } from '@/pages/ideas/thanks';

type Role = { id: string; key: string; label: string; agency: string | null; status: string; approved: boolean };
type Purse = { left: number; used: number; all: number; on: boolean; isMoney: boolean };
type Shared = { auth: { user: { name: string; email: string } | null }; menu: Item[]; myRole: Role | null; myRoles: Role[]; flash: { message: string | null; tone: 'good' | 'bad' | null; live?: Live | null }; myPhoto: string | null; myNews: News | null; trial: string[]; thanked: Thank | null; moment: Moment | null; todo: Record<string, number>; askNews?: number; canFind?: boolean; mailNews?: number | null; roomNews?: number; poweredBy: string; myCredits: Purse | null };

const icons: Record<string, LucideIcon> = { pulse: Activity, refer: UserPlus, social: Share2, rooms: MessagesSquare, contacts: BookUser, campaigns: Send, reviews: Star, video: Webcam, duty: Calculator, compare: ArrowLeftRight, card: HouseHeart, stays: BedDouble, launch: Rocket, workflows: Kanban, moments: PartyPopper, helper: WandSparkles, clients: UserSearch, applications: ClipboardList, tasks: ListUl, market: ChartNoAxesCombined, reports: FileChartColumn, boosts: Rocket, early: Lock, offers: HandCoins, messages: MessageCircle, enquiries: MessageSquareText, sremail: Mail, RefreshCw, support: LifeBuoy, help: LifeBuoy, mail: Mail, visits: CalendarDays, results: ChartColumn, leads: Inbox, schools: GraduationCap, addresses: MapPinned, money: Wallet, subscriptions: RefreshCw, packages: Package, adverts: Megaphone, pages: FileText, profile: IdCard, joined: UserPlus, tree: Tree, invite: Megaphone, top: Trophy, shares: Share2, rewards: HandCoins, earn: HandCoins, groups: HeartHandshake, sellers: KeyRound, ledger: BookOpenCheck, payouts: Landmark, home: House, plug: Plug, switches: ToggleRight, health: HeartPulse, speed: Gauge, regions: MapPinned, backup: ArchiveRestore, activity: Activity, design: Palette, approvals: BadgeCheck, checks: BadgeCheck, listings: Building, feeds: RefreshCw, search: Search, saved: Heart, idea: Lightbulb, ideas: Lightbulb, ai: Sparkles, assistant: ChatMark as LucideIcon, people: Users, team: UsersRound, security: ShieldCheck, shield: ShieldAlert };

const isHere = (url: string, href: string) => {
    const [path = '', asked = ''] = url.split('?');
    const [page = '', wants] = href.split('?');
    // A line such as /admin/invoices?kind=early is one of several with the same page.
    if (wants !== undefined) { const now = new URLSearchParams(asked); return path === page && [...new URLSearchParams(wants)].every(([key, value]) => now.get(key) === value); }
    return href === '/admin' || href === '/dashboard' ? path === href : path === href || path.startsWith(`${href}/`);
};
const signOut = () => router.post('/sign-out');

export function AppLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage<Shared>();
    const [more, setMore] = useState(false);
    const [switching, setSwitching] = useState(false);
    const home = props.myRole?.key === 'admin' ? '/admin' : '/dashboard';
    const user = props.auth.user;
    const tabs = tabsFor(props.myRole?.key ?? '', props.menu);
    // A new page brings its own numbers. In between, the live line does.
    const [fresh, setFresh] = useState<{ page: News | null; alerts: number; chats: number } | null>(null);
    const count = fresh && fresh.page === props.myNews ? fresh : { alerts: props.myNews?.alerts ?? 0, chats: props.myNews?.chats ?? 0 };
    useNews(props.myNews ? 'alerts' : null, async () => {
        const answer = await fetch('/alerts/count', { headers: { Accept: 'application/json' } }).catch(() => null);
        if (answer?.ok) setFresh({ page: props.myNews, ...((await answer.json()) as { alerts: number; chats: number }) });
    }, 60);
    const waits = (item: Item) => (item.icon === 'messages' ? Math.max(0, count.chats - (props.askNews ?? 0)) : item.icon === 'enquiries' ? (props.askNews ?? 0) : item.href === '/mail' ? (props.mailNews ?? 0) : item.icon === 'rooms' ? (props.roomNews ?? 0) : (props.todo?.[item.href] ?? 0));
    const dot = (item: Item) => (waits(item) > 0 ? <span className="grid h-6 min-w-6 place-items-center rounded-pill bg-search px-1.5 text-sm font-semibold text-white">{waits(item) > 99 ? '99+' : waits(item)}<span className="sr-only"> to do</span></span> : null);
    // An idea is often about the page someone was on.
    const to = (item: Item) => (item.icon === 'idea' && !isHere(url, item.href) ? `${item.href}?from=${encodeURIComponent(url.split('?')[0] ?? '')}` : item.href);
    // The network tree is under the network, so the longest address that fits is the page someone is on.
    const here = props.menu.filter((item) => isHere(url, item.href)).sort((a, b) => b.href.length - a.href.length)[0];

    const unfinished = props.myRoles.filter((role) => ['todo', 'more', 'refused'].includes(role.status) && role.id !== props.myRole?.id).length;
    return (
        <div className="min-h-dvh bg-canvas lg:grid lg:grid-cols-[262px_1fr]">
            <a href="#main" className="sr-only z-50 rounded-control bg-surface p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">Skip to the page</a>

            <nav aria-label="Main" className="hidden bg-side text-white lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col">
                <a href="/" title="Open the website" className="flex h-18 shrink-0 items-center gap-3 px-5 text-lg font-semibold"><img src="/brand/mark.webp" alt="" width="36" height="32" className="h-8 w-auto" />Social Real Estate</a>
                <div data-menu className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2.5 pb-3"><MenuList key={url.split('?')[0]} role={props.myRole?.key ?? ''} menu={props.menu} here={here} waits={waits} draw={(item) => {
                    const Icon = icons[item.icon] ?? House;
                    const active = item.href === here?.href;
                    return <Link href={to(item)} ref={active ? show : undefined} prefetch={item.icon !== 'idea'} aria-current={active ? 'page' : undefined} className={`relative flex min-h-10 items-center gap-3 rounded-control px-3 transition-[padding,background-color] ${active ? 'bg-action font-semibold before:absolute before:left-0 before:h-3/5 before:w-[3px] before:rounded-r before:bg-white' : 'hover:bg-side-active hover:pl-4'}`}><Icon size={19} aria-hidden /><span className="flex-1">{item.label}</span>{dot(item)}</Link>;
                }} dark /></div>
                <div className="shrink-0 border-t border-white/10 p-2.5">{props.myCredits && <Credits {...props.myCredits} dark />}<button type="button" onClick={signOut} className="flex min-h-10 w-full items-center gap-3 rounded-control px-3 hover:bg-side-active"><LogOut size={19} aria-hidden />Sign out</button></div>
            </nav>

            <div className="flex min-h-dvh min-w-0 flex-col">
                <header className="flex h-16 shrink-0 items-center gap-2 border-b border-line bg-surface px-4 sm:gap-3 lg:h-18 lg:px-7">
                    <Link href={home} className="grid min-h-11 min-w-11 place-items-center lg:hidden"><img src="/brand/mark.webp" alt="Home" width="36" height="32" className="h-8 w-auto" /></Link>
                    <p className="min-w-0 flex-1 leading-tight"><strong className="block truncate font-semibold">Hey {user?.name.split(' ')[0]}!</strong><span className="block truncate text-ink-soft">{[props.myRole?.label, props.myRole?.agency].filter(Boolean).join(', ')}</span></p>
                    {props.canFind && <FindAll menu={props.menu} />}
                    <a href="/" aria-label="Open the website" className="group relative grid size-11 shrink-0 place-items-center rounded-control hover:bg-canvas max-sm:hidden"><img src="/brand/mark.webp" alt="" width="30" height="27" className="h-6.5 w-auto" /><span aria-hidden className="pointer-events-none absolute top-full z-20 mt-1 rounded-control bg-ink px-2.5 py-1 text-sm font-medium whitespace-nowrap text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">Open the website</span></a>
                    <Link href="/alerts" aria-label={count.alerts > 0 ? `Alerts, ${count.alerts} new` : 'Alerts'} className="relative grid size-11 shrink-0 place-items-center rounded-control hover:bg-canvas"><Bell size={22} aria-hidden />{count.alerts > 0 && <span aria-hidden className="absolute top-0.5 right-0 grid h-5.5 min-w-5.5 place-items-center rounded-pill bg-search px-1 text-sm font-semibold text-white">{count.alerts > 99 ? '99+' : count.alerts}</span>}</Link>
                    <button type="button" onClick={() => setSwitching(true)} className="flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-control border border-line-strong font-medium hover:bg-canvas sm:px-3"><Users size={20} aria-hidden className="shrink-0" /><span className="sr-only">Login As, now </span><span className="truncate max-sm:sr-only">{props.myRole?.label}</span><ChevronDown size={18} aria-hidden className="shrink-0 max-sm:hidden" /></button>
                    <MyMenu face={<>{props.myPhoto ? <img src={props.myPhoto} alt="" className="size-full object-cover" /> : user?.name.split(' ').slice(0, 2).map((part) => part[0]).join('').toUpperCase()}</>} name={user?.name ?? ''} signOut={signOut} />
                </header>
                {props.trial.length > 0 && <Trial labels={props.trial} />}
                <main id="main" tabIndex={-1} className="mx-auto w-full max-w-[1760px] flex-1 px-4 pt-5 pb-40 outline-none lg:px-7 lg:pb-24">{children}</main>
                {/* On a computer always in sight. On a phone the short menu has that place, so the line ends the page. */}
                <footer className="page-line border-t border-line bg-surface px-4 py-2 text-sm text-ink-soft max-lg:-mt-36 max-lg:pr-24 lg:text-center max-lg:mb-26 lg:sticky lg:bottom-0 lg:z-10">© {yearNow()} All rights reserved. Powered by <strong className="font-semibold text-ink">{props.poweredBy}</strong></footer>
            </div>

            <nav aria-label="Short menu" className="fixed inset-x-0 bottom-0 z-20 flex border-t *:flex-1 border-line bg-surface pb-[env(safe-area-inset-bottom)] lg:hidden">
                {tabs.map((item) => {
                    const Icon = icons[item.icon] ?? House;
                    const active = item.href === here?.href;
                    return <Link key={item.href} href={item.href} aria-current={active ? 'page' : undefined} aria-label={item.label} className={`flex min-h-16 flex-col items-center justify-center gap-1 text-sm ${active ? 'font-semibold text-action-dark' : 'text-ink-soft'}`}><span className="relative"><Icon size={22} aria-hidden /><span className="absolute -top-2.5 left-3.5">{dot(item)}</span></span>{item.href.startsWith('/host/') ? item.label : (shortName[item.icon] ?? item.label)}</Link>;
                })}
                <button type="button" onClick={() => setMore(true)} className={`flex min-h-16 flex-col items-center justify-center gap-1 text-sm ${here && !tabs.includes(here) ? 'font-semibold text-action-dark' : 'text-ink-soft'}`}><Menu size={22} aria-hidden />More</button>
            </nav>

            <AskSre menu />

            <Dialog title="Menu" open={more} onClose={() => setMore(false)}>
                {props.myCredits && <Credits {...props.myCredits} />}
                <MenuList role={props.myRole?.key ?? ''} menu={props.menu} here={here} waits={waits} draw={(item) => {
                    const Icon = icons[item.icon] ?? House;
                    return <Link href={to(item)} onClick={() => setMore(false)} aria-current={item.href === here?.href ? 'page' : undefined} className="flex min-h-13 min-w-0 items-center gap-2 rounded-control border border-line px-2.5 leading-tight font-medium aria-[current]:border-action aria-[current]:bg-action-soft"><Icon size={20} aria-hidden className="shrink-0 text-action-dark" /><span className="min-w-0 flex-1">{item.label}</span>{dot(item)}</Link>;
                }} />
                <a href="/" className="mb-2.5 flex min-h-13 w-full items-center justify-center gap-3 rounded-control border border-line-strong font-semibold"><Globe size={21} aria-hidden />Open the website</a>
                <button type="button" onClick={signOut} className="flex min-h-13 w-full items-center justify-center gap-3 rounded-control border border-line-strong font-semibold"><LogOut size={21} aria-hidden />Sign out</button>
            </Dialog>

            <Dialog title="Login As" open={switching} onClose={() => setSwitching(false)}>
                <ul className="space-y-2">{props.myRoles.filter((role) => role.approved || role.status === 'waiting' || role.status === 'paused' || role.status === 'stopped' || role.id === props.myRole?.id).map((role) => (
                    <li key={role.id}><button type="button" disabled={role.status === 'stopped'} onClick={() => router.post('/roles/switch', { id: role.id }, { onSuccess: () => setSwitching(false) })} aria-current={role.id === props.myRole?.id ? 'true' : undefined} className={`flex min-h-15 w-full items-center gap-3 rounded-control border px-4 text-left disabled:opacity-60 ${role.id === props.myRole?.id ? 'border-action bg-action-soft' : 'border-line hover:bg-canvas'}`}>
                        <RoleSign name={role.key} />
                        <span className="min-w-0 flex-1"><strong className="block font-semibold">{role.label}</strong><span className="block truncate text-ink-soft">{role.approved ? role.agency ?? 'Ready to use' : ({ waiting: 'We are checking it', paused: 'Needs your new licence', stopped: 'Paused by SRE', refused: 'Not approved' }[role.status] ?? 'Needs your details')}</span></span>
                        {role.id === props.myRole?.id && <Check size={20} aria-hidden className="text-action-dark" />}
                    </button></li>
                ))}</ul>
                <Link href="/roles" onClick={() => setSwitching(false)} className="mt-3 flex min-h-13 items-center gap-3 px-4 font-semibold text-action-dark hover:underline"><Plus size={20} aria-hidden /><span>My roles, or add one{unfinished > 0 && <span className="block font-normal text-ink-soft">{unfinished === 1 ? 'One role is started and not finished' : `${unfinished} roles are started and not finished`}</span>}</span></Link>
            </Dialog>

            {/* Good news waits on the dashboard. It never opens over a form that someone is filling in. */}
            {/^\/(dashboard|admin)?([?#]|$)/.test(url) && (props.thanked ? <ThanksDialog fresh={props.thanked} /> : <MomentDialog fresh={props.moment} />)}
            <IsItYou />
            {props.flash.live && <LiveDialog key={url} live={props.flash.live} />}
            <Toast message={props.flash.message} tone={props.flash.tone} visit={url} />
        </div>
    );
}

/** The page you are on is always in sight, also when it is far down the menu. */
const show = (line: HTMLAnchorElement | null) => {
    const menu = line?.closest<HTMLElement>('[data-menu]');
    if (line && menu && (line.offsetTop < menu.scrollTop + 60 || line.offsetTop > menu.scrollTop + menu.clientHeight - 90)) menu.scrollTop = line.offsetTop - menu.clientHeight / 2;
};

function MenuList({ role, menu, draw, here, waits, dark = false }: { role: string; menu: Item[]; here?: Item; waits: (item: Item) => number; draw: (item: Item) => ReactNode; dark?: boolean }) {
    const [find, setFind] = useState('');
    const id = useId();
    const words = find.trim().toLowerCase();
    // One part at a time is open, at first the one with this page. So the whole menu fits on the screen.
    const [open, setOpen] = useState<string | null>(() => (here ? (groupMenu(role, menu).find((part) => part.items.includes(here))?.title ?? null) : null));
    const parts = groupMenu(role, words === '' ? menu : menu.filter((item) => fits(item, words)));
    return (
        <>
            {menu.length > 14 && <form role="search" autoComplete="off" onSubmit={(event) => event.preventDefault()} className={`relative mb-2 ${dark ? 'pt-1' : ''}`}><Search size={18} aria-hidden className={`pointer-events-none absolute left-3 ${dark ? 'top-4.5' : 'top-1/2 -translate-y-1/2'} ${dark ? 'text-white/70' : 'text-ink-soft'}`} /><input type="search" name="find-a-page" autoComplete="off" data-lpignore="true" aria-label="Find a page" placeholder="Find a page" value={find} onChange={(event) => setFind(event.target.value)} className={`min-h-11 w-full rounded-control pr-3 pl-10 ${dark ? 'border border-white/35 bg-transparent text-white placeholder:text-white/70 focus:outline-2 focus:-outline-offset-2 focus:outline-white' : 'border border-line-strong bg-surface'}`} /></form>}
            {parts.length === 0 && <p className="px-3 py-2">No page has that name.</p>}
            {parts.map((part) => {
                const folds = part.title !== '' && words === '' && parts.length > 2;
                const isOpen = !folds || open === part.title;
                const list = `${id}-${part.title}`;
                // A closed part still says that something in it waits.
                const inside = isOpen ? 0 : part.items.reduce((sum, item) => sum + waits(item), 0);
                return (
                    <div key={part.title} className={dark ? (part.title ? 'mb-1' : 'mb-3') : 'mb-3'}>
                        {folds && <button type="button" aria-expanded={isOpen} aria-controls={list} onClick={() => setOpen(isOpen ? null : part.title)} className={`flex min-h-11 w-full items-center gap-2 rounded-control px-3 text-left font-semibold ${dark ? 'hover:bg-side-active' : 'border border-line bg-canvas'}`}><span className="flex-1">{part.title}</span>{inside > 0 && <span className="grid h-5.5 min-w-5.5 place-items-center rounded-pill bg-search px-1.5 text-sm font-semibold text-white">{inside > 99 ? '99+' : inside}<span className="sr-only"> to do</span></span>}<ChevronDown size={18} aria-hidden className={`transition ${isOpen ? 'rotate-180' : ''}`} /></button>}
                        <ul id={list} hidden={!isOpen} className={dark ? `space-y-0.5 ${folds ? 'pt-0.5 pb-2 pl-2' : ''}` : `grid grid-cols-2 gap-2 ${folds ? 'pt-2' : ''}`}>{part.items.map((item) => <li key={item.href} className="grid min-w-0">{draw(item)}</li>)}</ul>
                    </div>
                );
            })}
        </>
    );
}

/** How much AI is left this month. One press shows who used it, and how to get more. */
/** Always there, so everyone knows what they have. HQ sees what the free help costs this month. */
function Credits({ left, used, all, on, isMoney, dark = false }: Purse & { dark?: boolean }) {
    const part = all === 0 ? 0 : isMoney ? Math.min(100, (used / all) * 100) : Math.max(left > 0 ? 2 : 0, (left / all) * 100);
    return (
        <Link href={isMoney ? '/admin/ai' : '/ai-credits'} className={`mb-1.5 block rounded-xl p-3 ${dark ? 'bg-white/8 hover:bg-white/14' : 'border border-line bg-canvas'}`}>
            <span className="flex items-center gap-2 text-sm font-semibold"><Sparkles size={16} aria-hidden className={dark ? 'text-[#ffc55c]' : 'text-action-dark'} /><span className="flex-1">{isMoney ? 'AI this month' : 'AI credits'}</span><span>{isMoney ? `US${formatMoney(used)}` : `${formatNumber(left)} left`}</span></span>
            <span aria-hidden className={`mt-2 block h-1.5 overflow-hidden rounded-pill ${dark ? 'bg-white/20' : 'bg-line'}`}><span className="block h-full rounded-pill bg-linear-to-r from-[#0d6efd] to-[#38bdf8]" style={{ width: `${part}%` }} /></span>
            <span className={`mt-1.5 block text-sm ${dark ? 'text-white/70' : 'text-ink-soft'}`}>{!on ? (isMoney ? 'Add the Anthropic key to start' : 'AI starts soon. They wait for you') : isMoney ? `of US${formatMoney(all)} for free help` : `${formatNumber(all)} received, ${formatNumber(used)} used`}</span>
        </Link>
    );
}

function RoleSign({ name }: { name: string }) {
    const Icon = roleIcons[name] ?? Users;
    return <span className="grid size-10 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Icon size={19} aria-hidden /></span>;
}

function Trial({ labels }: { labels: string[] }) {
    const [open, setOpen] = useState(false);
    return (
        <div role="status" className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-commercial bg-warn-soft px-4 py-2.5 text-warn lg:px-7">
            <p className="min-w-0 flex-1 basis-56"><strong>Only you see this:</strong> {labels.join(', ')}</p>
            <div className="grid grid-cols-2 gap-2.5 max-sm:w-full"><Button look="line" className="px-4" onClick={() => router.delete('/admin/trial')}>Stop</Button><Button className="px-4" onClick={() => setOpen(true)}>Give everyone</Button></div>
            <ReasonDialog title={open ? 'Give everyone the new values' : null} text={labels.join(', ')} action="/admin/trial" method="put" onClose={() => setOpen(false)} />
        </div>
    );
}

const shortName: Record<string, string> = { compare: 'Assess', card: 'My card', stays: 'Stays', early: 'Early', messages: 'Messages', enquiries: 'Enquiries', sremail: 'Mail', support: 'Help desk', help: 'Help', mail: 'Emails', visits: 'Visits', leads: 'Leads', schools: 'Schools', addresses: 'Addresses', money: 'Billing', subscriptions: 'Plan', packages: 'Packages', adverts: 'Adverts', pages: 'Pages', profile: 'My page', shares: 'Shares', rewards: 'Rewards', earn: 'Share', groups: 'My group', sellers: 'Sell home', ledger: 'Ledger', payouts: 'Payments', home: 'Home', plug: 'Services', switches: 'Switches', health: 'Health', speed: 'Speed', regions: 'Regions', team: 'Team', people: 'People', approvals: 'To decide', checks: 'Checks', listings: 'Listings', feeds: 'CRM', idea: 'Ideas', ideas: 'Ideas', ai: 'AI', assistant: 'Assistant', search: 'Search', saved: 'Saved', security: 'Security', shield: 'Attacks' };

