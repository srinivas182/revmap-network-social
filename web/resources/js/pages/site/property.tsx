import { Link, router, usePage } from '@inertiajs/react';
import { Bath, BedDouble, Bell, CalendarDays, CalendarPlus, CarFront, ChevronLeft, CirclePlay, GraduationCap, Heart, HeartHandshake, House, KeyRound, LayoutGrid, List, Lock, MapPin, Navigation, PanelsTopLeft, Phone, Share2, SquareDashed, UserRound, type LucideIcon } from '@/ui/icons';
import { useState, type ReactNode } from 'react';
import { formatMoney } from '@/lib/format';
import type { MapSpec } from '@/lib/map';
import { postJson } from '@/lib/post-json';
import { helps } from '@/pages/groups/gift';
import { leftWords, useLeft } from '@/pages/offers/parts';
import { HomeGrid } from '@/pages/search/home-card';
import { landSize, type Card } from '@/pages/search/types';
import { Button } from '@/ui/button';
import { AdvertBox, AdvertStrip, type Advert } from '@/ui/public/advert';
import { BookDialog } from '@/ui/public/book';
import { ReportHome } from '@/ui/public/report-home';
import { AskDialog } from '@/ui/public/ask';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Section, SiteShell } from '@/ui/public/site-shell';
import { Face } from './agent-card';
import { Gallery, type Photo } from './gallery';
import { SchoolsPart, type SchoolsNear } from './schools';
import PlaceMap from './place-map';

type Player = { frame: string | null; link: string } | null;
type Props = {
    home: Card; market: 'buy' | 'rent' | 'sold' | 'let';
    page: { slug: string; ended: boolean; description: string | null; features: string[]; building: number | null; media: (Photo & { kind: string })[]; video: Player; tour: Player; visits: { id: number; start: string; end: string }[]; auction: string | null; bond: number | null; available: string | null; soldOn: string | null; byOwner: boolean; phone: string | null };
    agent: { name: string; slug: string; photo: string | null } | null; agency: { name: string; slug: string; logo: string | null; colour: string | null } | null; place: { lat: number; lng: number } | null; map: MapSpec | null;
    viewing: { open: boolean; private: boolean }; schools: SchoolsNear; suburb: { slug: string; name: string; state: string }; adverts: Record<string, Advert | undefined>; more: Card[]; similar: Card[]; alerts: boolean; saved: number[];
    early: string | null;
    rent: boolean;
    offers: { round: number; endsAt: string; now: string; takes: boolean; count: number | null; best: number | null; mine: string | null; isMine: boolean } | null;
    gift: { name: string; slug: string; raised: number | null; cents: number; status: string } | null;
};
const zones: Record<string, string> = { QLD: 'Australia/Brisbane', WA: 'Australia/Perth', SA: 'Australia/Adelaide', NT: 'Australia/Darwin', TAS: 'Australia/Hobart' };
const words = { buy: 'Buy', rent: 'Rent', sold: 'Sold', let: 'Let' };

export default function Property(props: Props) {
    const { home, market, page, agent, agency, place, map, viewing, schools, suburb, adverts, more, similar, alerts, gift, offers, early, rent } = props;
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    const [saved, setSaved] = useState(props.saved.includes(home.id));
    const [sharing, setSharing] = useState(false);
    const [asking, setAsking] = useState(false);
    const [booking, setBooking] = useState<{ first: number | null } | null>(null);
    const mayBook = viewing.private || (viewing.open && page.visits.length > 0);
    const mayAsk = (usePage().props as unknown as { leads: boolean }).leads && (agent !== null || agency !== null || page.byOwner);
    const reports = (usePage().props as unknown as { reports: boolean }).reports;
    const zone = zones[suburb.state] ?? 'Australia/Melbourne';
    const day = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(iso));
    const hour = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    const date = (plain: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${plain}T00:00:00Z`));
    const save = async () => { if (!signedIn) { router.visit('/login'); return; } setSaved(!saved); await postJson(`/saved/homes/${home.id}`, { on: !saved }); };
    const photos = page.media.filter((one) => one.kind === 'photo');
    const plans = page.media.filter((one) => one.kind === 'floorplan' && one.urls !== null);
    const facts = ([[BedDouble, home.beds, home.beds === 1 ? 'bed' : 'beds'], [Bath, home.baths, home.baths === 1 ? 'bath' : 'baths'], [CarFront, home.cars, home.cars === 1 ? 'car' : 'cars'], [SquareDashed, home.land ? landSize(home.land) : null, 'land'], [PanelsTopLeft, page.building ? `${page.building.toLocaleString('en-AU')} m²` : null, 'building']] as [LucideIcon, string | number | null, string][]).filter(([, value]) => value);
    const extra: [string, string][] = [...(page.bond ? [['Bond', `$${page.bond.toLocaleString('en-AU')}`] as [string, string]] : []), ...(page.available ? [['Available from', date(page.available)] as [string, string]] : []), ...(page.auction ? [['Auction', `${day(page.auction)}, ${hour(page.auction)}`] as [string, string]] : []), ...(page.soldOn && page.ended ? [[market === 'let' ? 'Let on' : 'Sold on', date(page.soldOn)] as [string, string]] : [])];
    const tabs = ([['details', 'Details', List, true], ['features', 'Features', LayoutGrid, page.features.length > 0], ['inspection', 'Inspection', CalendarDays, page.visits.length > 0 || viewing.private], ['schools', 'Schools', GraduationCap, schools.zoned.length + schools.near.length > 0], ['video', 'Video', CirclePlay, page.video !== null || page.tour !== null], ['map', 'Map', MapPin, place !== null], ['plan', 'Floor plan', PanelsTopLeft, plans.length > 0], ['agent', page.byOwner ? 'Owner' : 'Agent', UserRound, true]] as [string, string, LucideIcon, boolean][]).filter(([, , , shown]) => shown);
    const strip = agency?.colour ? { backgroundColor: agency.colour } : undefined;
    const phone = page.phone?.replace(/[^\d+]/g, '');
    const act = 'flex min-h-11 items-center gap-2 rounded-control px-2.5 font-medium hover:bg-canvas';
    return (
        <SiteShell title={home.address}>
            <div style={strip} className="grid h-14 grid-cols-[1fr_auto_1fr] items-center bg-strip px-2 text-white md:h-18 md:px-[4%]"><button type="button" aria-label="Back" onClick={() => (window.history.length > 1 ? window.history.back() : router.visit('/search'))} className="grid size-11 place-items-center"><ChevronLeft size={26} aria-hidden /></button>{agency ? <Link href={`/agency/${agency.slug}`} className="grid min-h-11 place-items-center text-lg font-semibold hover:underline">{agency.logo ? <img src={agency.logo} alt={agency.name} className="h-10 w-auto md:h-12" /> : agency.name}</Link> : <span className="text-lg font-semibold">{home.agency}</span>}</div>
            <div className="mx-auto w-full max-w-[1240px] px-4">
                <div className="flex flex-wrap items-center justify-between gap-x-4 py-2">
                    <nav aria-label="Where you are" className="max-md:hidden"><ol className="flex flex-wrap items-center gap-1.5 text-ink-soft"><li><Link href={`/search?market=${market}`} className="hover:underline">{words[market]}</Link> &gt;</li><li><Link href={`/suburb/${suburb.slug}`} className="hover:underline">{suburb.name}</Link> &gt;</li><li aria-current="page" className="font-medium text-ink">{home.address}</li></ol></nav>
                    <div className="flex max-md:w-full max-md:justify-between">{!early && <button type="button" onClick={() => setSharing(true)} className={act}><Share2 size={19} aria-hidden />Share</button>}<button type="button" aria-pressed={saved} onClick={save} className={act}><Heart size={19} aria-hidden className={saved ? 'text-search' : ''} />{saved ? 'Saved' : 'Save'}</button>{alerts && <Link href={`/search?market=${market === 'sold' ? 'buy' : market === 'let' ? 'rent' : market}&places=${suburb.slug}`} className={act}><Bell size={19} aria-hidden />Alerts</Link>}</div>
                </div>
                {early && <p className="mb-3 flex items-center gap-3 rounded-card bg-action-soft px-4 py-3 font-medium text-action-dark"><Lock size={20} aria-hidden className="shrink-0" />Early Access. Everyone sees this home from {day(early)}. Please keep it to yourself until then.</p>}
                <Gallery photos={photos} name={home.address} />
                <div className="mt-3"><AdvertStrip advert={adverts[1]} /></div>
                <nav aria-label="On this page" className="sticky top-0 z-20 -mx-4 mt-2 flex overflow-x-auto border-b border-line bg-surface px-4 py-1.5 [scrollbar-width:none]">{tabs.map(([key, label, Icon]) => <a key={key} href={`#${key}`} className="flex min-h-11 items-center gap-2 rounded-control px-3 whitespace-nowrap hover:bg-canvas"><Icon size={18} aria-hidden />{label}</a>)}</nav>

                <div className="grid gap-8 py-6 lg:grid-cols-[1fr_20rem] lg:gap-12">
                    <div className="min-w-0 divide-y divide-line *:py-6 *:first:pt-0">
                        <section id="details" className="scroll-mt-20">
                            {home.status !== 'active' && <p className="mb-2 w-fit rounded-pill bg-action-soft px-3.5 py-1 font-semibold text-action-dark">{home.statusLabel}</p>}
                            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-2xl font-bold sm:text-3xl">{home.kind && <span className="flex items-center gap-2 text-xl font-semibold"><House size={24} aria-hidden />{home.kind}</span>}{home.price}</p>
                            <h1 className="mt-1 text-xl font-semibold">{home.address}</h1>
                            <ul className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-lg">{facts.map(([Icon, value, label]) => <li key={label} className="flex items-center gap-2"><Icon size={21} aria-hidden className="text-ink-soft" />{value} {label}</li>)}</ul>
                            {extra.length > 0 && <dl className="mt-4 flex flex-wrap gap-2.5">{extra.map(([label, value]) => <div key={label} className="rounded-control bg-canvas px-4 py-2"><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-semibold">{value}</dd></div>)}</dl>}
                            {offers && (offers.takes || offers.isMine) && <div className="mt-5 lg:hidden"><OfferLink offers={offers} /></div>}
                            {rent && <div className="mt-5 lg:hidden"><ApplyLink id={home.id} /></div>}
                            {gift && <Link href={`/groups/${gift.slug}`} className="mt-5 flex min-h-14 items-center gap-3 rounded-card border border-line-strong px-4 py-3 hover:bg-canvas"><HeartHandshake size={26} aria-hidden className="shrink-0 text-good" /><span>{gift.status === 'given' ? `This home gave ${formatMoney(gift.cents)} to ${gift.name}.` : gift.status === 'pending' ? `Sold. ${formatMoney(gift.cents)} is on its way to ${gift.name}.` : helps(gift.name, gift.raised)}</span></Link>}
                            {!page.ended && !early && <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-card border border-[#a9dcc2] bg-good-soft p-4"><p><strong className="block">Know someone who would love this home?</strong>{home.bonus ? <>Bonus on this home: <strong>${home.bonus.toLocaleString('en-AU')}</strong> (<abbr title="Socialiser Network Bonus" className="no-underline">SNB</abbr>).</> : 'Share it with them.'}</p><Button look="line" onClick={() => setSharing(true)}>Share this home</Button></div>}
                        </section>
                        {page.features.length > 0 && <Part id="features" title="All Available Features"><ul className="flex flex-wrap gap-2">{page.features.map((one) => <li key={one} className="rounded-control border border-line-strong px-3.5 py-2">{one}</li>)}</ul></Part>}
                        {page.description && <Part title="Property Description"><Description title={home.headline} text={page.description} /></Part>}
                        {(page.visits.length > 0 || viewing.private) && <Part id="inspection" title="Inspection"><ul className="flex flex-wrap gap-3">{page.visits.map((one) => <li key={one.start} className="flex items-center gap-3 rounded-control border border-line-strong py-2 pr-2 pl-4"><span><strong className="block">{day(one.start)}</strong>{hour(one.start)} to {hour(one.end)}</span><button type="button" onClick={() => calendar(home.address, one)} aria-label={`Put ${day(one.start)} in my calendar`} className="grid size-11 place-items-center rounded-control text-action-dark hover:bg-canvas"><CalendarPlus size={21} aria-hidden /></button>{viewing.open && <Button className="px-4" aria-label={`Book ${day(one.start)}, ${hour(one.start)}`} onClick={() => setBooking({ first: one.id })}>Book</Button>}</li>)}</ul>{viewing.private && <Button look="line" className="mt-3 max-sm:w-full" onClick={() => setBooking({ first: null })}>{page.visits.length > 0 ? 'Ask for another time' : 'Ask for a private visit'}</Button>}</Part>}
                        {adverts[2] && <div><AdvertStrip advert={adverts[2]} green /></div>}
                        {schools.zoned.length + schools.near.length > 0 && <Part id="schools" title="Nearby Schools" action={suburb.state === 'VIC' && <Official href="https://www.findmyschool.vic.gov.au/">Vic Gov - Find my School</Official>}><SchoolsPart {...schools} /></Part>}
                        {(page.video || page.tour) && <Part id="video" title={page.video ? 'Property Video' : 'Walk-through'}><div className="grid gap-4"><Watch player={page.video} label="Play the video" picture={photos[1]?.urls?.m ?? photos[0]?.urls?.m} /><Watch player={page.tour} label="Walk through the home" picture={photos[2]?.urls?.m ?? photos[0]?.urls?.m} /></div></Part>}
                        {place && <Part id="map" title="Location Map" action={<span className="flex flex-wrap justify-end gap-2">{suburb.state === 'VIC' && <Official href="https://mapshare.vic.gov.au/vicplan/">Vic Gov - VicPlan / Mapshare</Official>}<a href={`https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lng}`} target="_blank" rel="noopener" className="flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Directions</a></span>}>{map ? <PlaceMap map={map} place={place} name={home.address} /> : <p className="text-ink-soft">{home.address}</p>}</Part>}
                        {plans.length > 0 && <Part id="plan" title="Floor Plan"><Plans plans={plans} /></Part>}
                        {reports && <div><ReportHome id={home.id} /></div>}
                    </div>
                    <aside id="agent" className="h-fit scroll-mt-20 space-y-5 lg:sticky lg:top-20">
                        <div className="overflow-hidden rounded-2xl border border-line shadow-md"><div style={strip} className="grid h-16 place-items-center bg-strip px-3 font-semibold text-white">{agency?.logo ? <img src={agency.logo} alt="" className="h-10 w-auto" /> : home.agency}</div><div className="p-5 text-center">{page.byOwner ? <span className="mx-auto grid size-20 place-items-center rounded-pill bg-action-soft text-action-dark"><KeyRound size={34} aria-hidden /></span> : <Face name={agent?.name ?? home.agent ?? home.agency} photo={agent?.photo ?? null} />}<p className="mt-2.5 text-xl font-bold">{agent ? <Link href={`/agent/${agent.slug}`} className="inline-flex min-h-11 items-center hover:underline">{agent.name}</Link> : page.byOwner ? 'The owner' : (home.agent ?? home.agency)}</p><p className="text-ink-soft">{page.byOwner ? 'SRE checked that the home is theirs' : home.agency}</p><div className="mt-4 grid gap-2.5">{offers && (offers.takes || offers.isMine) && <OfferLink offers={offers} />}{rent && <ApplyLink id={home.id} />}{mayAsk && <Button look={offers?.takes || rent ? 'line' : 'action'} className="min-h-12" onClick={() => setAsking(true)}>Send Enquiry</Button>}{phone && <a href={`tel:${phone}`} className={`flex min-h-12 items-center justify-center gap-2 rounded-control px-5 font-semibold ${mayAsk ? 'border border-line-strong hover:bg-canvas' : 'bg-action text-white hover:bg-action-dark'}`}><Phone size={18} aria-hidden />Call {page.phone}</a>}{agent && <Link href={`/agent/${agent.slug}`} className="flex min-h-12 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">See all their homes</Link>}</div></div></div>
                        <AdvertBox advert={adverts[3]} /><AdvertBox advert={adverts[4]} />
                    </aside>
                </div>
            </div>
            {more.length > 0 && <Section grey title="More Properties by Agency"><HomeGrid large homes={more.slice(0, 2)} saved={props.saved} /></Section>}
            {similar.length > 0 && <Section title="Homes like this one"><HomeGrid large homes={similar.slice(0, 2)} saved={props.saved} /></Section>}
            {mayAsk && <><div className="h-20 lg:hidden" /><div data-dock className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-[1fr_auto] gap-2.5 border-t border-line bg-surface p-3 lg:hidden"><Button className="min-h-12" onClick={() => setAsking(true)}>Send Enquiry</Button>{phone && <a href={`tel:${phone}`} aria-label={`Call ${page.phone}`} className="grid min-h-12 w-14 place-items-center rounded-control border border-line-strong"><Phone size={21} aria-hidden /></a>}</div><AskDialog open={asking} onClose={() => setAsking(false)} title={home.address} kind="home" id={home.id} rental={market === 'rent' || market === 'let'} /></>}
            {mayBook && <BookDialog home={home.id} address={home.address} first={booking?.first ?? null} open={booking !== null} onClose={() => setBooking(null)} />}
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/property/${page.slug}`} title={home.address} />
        </SiteShell>
    );
}

const ApplyLink = ({ id }: { id: number }) => <Link href={`/apply/${id}`} className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark">Apply for this rental</Link>;

function OfferLink({ offers }: { offers: NonNullable<Props['offers']> }) {
    const left = useLeft(offers.endsAt, offers.now);
    return <div className="grid gap-2 rounded-card border border-action bg-action-soft p-4 text-center"><p><strong className="block text-lg tabular-nums">{offers.takes ? `Offers close in ${leftWords(left)}` : 'Offers are closed'}</strong>{offers.count !== null && <span>{offers.count === 0 ? 'No offers yet' : offers.count === 1 ? '1 offer' : `${offers.count} offers`}{offers.best !== null && `, highest ${formatMoney(offers.best)}`}</span>}</p><Link href={`/offers/${offers.round}`} className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark">{offers.isMine ? 'See my offer' : 'Make an offer'}</Link></div>;
}

/** The government's own page, in a new tab. */
const Official = ({ href, children }: { href: string; children: string }) => <a href={href} target="_blank" rel="noopener" className="flex min-h-11 items-center rounded-control bg-action px-4 font-medium text-white hover:bg-action-dark lg:min-h-9">{children}</a>;

function Part({ id, title, action, children }: { id?: string; title: string; action?: ReactNode; children: ReactNode }) {
    return <section id={id} className="scroll-mt-20"><div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-xl font-bold">{title}</h2>{action}</div>{children}</section>;
}

function Description({ title, text }: { title: string | null; text: string }) {
    const [all, setAll] = useState(false);
    const long = text.length > 700;
    return <>{title && <h3 className="mb-1.5 text-lg font-semibold">{title}</h3>}<p className={`text-lg whitespace-pre-line ${long && !all ? 'line-clamp-8' : ''}`}>{text}</p>{long && <button type="button" onClick={() => setAll(!all)} aria-expanded={all} className="min-h-11 font-semibold text-action-dark hover:underline">{all ? 'Show less' : 'Show more ..'}</button>}</>;
}

/** The other company's player loads only after a press, so it cannot follow people who do not watch. */
function Watch({ player, label, picture }: { player: Player; label: string; picture?: string }) {
    const [on, setOn] = useState(false);
    if (!player) return null;
    if (!player.frame) return <a href={player.link} target="_blank" rel="noopener nofollow" className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas"><CirclePlay size={20} aria-hidden />{label}</a>;
    if (on) return <iframe src={player.frame} title={label} allow="autoplay; fullscreen; picture-in-picture; xr-spatial-tracking" allowFullScreen className="aspect-video w-full rounded-card" />;
    return <button type="button" onClick={() => setOn(true)} className="relative block aspect-video w-full overflow-hidden rounded-card bg-strip">{picture && <img src={picture} alt="" loading="lazy" className="size-full object-cover opacity-80" />}<span className="absolute inset-0 grid place-content-center justify-items-center gap-2 font-semibold text-white [text-shadow:0_1px_6px_#000]"><CirclePlay size={64} aria-hidden />{label}</span></button>;
}

function Plans({ plans }: { plans: Photo[] }) {
    return <div className="grid gap-4">{plans.map((one, index) => <a key={one.id} href={one.urls?.l} target="_blank" rel="noopener" className="block rounded-card border border-line p-3"><img src={one.urls?.l} alt={one.caption ?? `Floor plan ${index + 1}. Opens large`} loading="lazy" className="mx-auto max-h-[40rem] object-contain" /></a>)}</div>;
}

/** A small file that every calendar can open. */
function calendar(address: string, visit: { start: string; end: string }) {
    const at = (iso: string) => new Date(iso).toISOString().replace(/[-:]|\.\d{3}/g, '');
    const text = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Social Real Estate//EN', 'BEGIN:VEVENT', `UID:${at(visit.start)}-${window.location.pathname.split('-').pop()}@socialrealestate.ai`, `DTSTAMP:${at(new Date().toISOString())}`, `DTSTART:${at(visit.start)}`, `DTEND:${at(visit.end)}`, `SUMMARY:Open home`, `LOCATION:${address.replace(/([,;])/g, '\\$1')}`, `URL:${window.location.href}`, 'END:VEVENT', 'END:VCALENDAR'].join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([text], { type: 'text/calendar' }));
    link.download = 'open-home.ics';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
