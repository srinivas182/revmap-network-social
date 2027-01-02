import { Link, router, usePage } from '@inertiajs/react';
import { Calculator, FileText, SquarePen, Bath, BedDouble, Bell, CalendarPlus, ChevronDown, CircleDollarSign, CarFront, ChevronLeft, GraduationCap, Heart, HeartFull, HeartHandshake, House, KeyRound, GridNine, Lines, Lock, Mail, MapPin, MessageCircle, Navigation, PanelsTopLeft, Phone, Send, Share2, SquareDashed, Tour3d, UserRound, VideoBox, type LucideIcon } from '@/ui/icons';
import { usePulse } from '@/lib/pulse';
import { InviteFriend } from '@/pages/boosts/invite-friend';
import { useEffect, useRef, useState, type ReactNode, type RefObject } from 'react';
import { formatMoney } from '@/lib/format';
import { priceOf } from '@/lib/price';
import type { MapSpec } from '@/lib/map';
import { postJson } from '@/lib/post-json';
import { helps } from '@/pages/groups/gift';
import { CampaignSign, leftWords, LiveSteps, useLeft, waitWords, when, type Activity, type Waits } from '@/pages/offers/parts';
import { Documents, useDocuments } from '@/pages/papers/public';
import { HomeGrid } from '@/pages/search/home-card';
import { SaveHome } from '@/pages/search/save-home';
import { FeatureSign } from '@/ui/feature-sign';
import { Dialog } from '@/ui/dialog';
import { say } from '@/ui/toast';
import { landSize, type Card } from '@/pages/search/types';
import { CostToBuy } from '@/pages/tools/cost-to-buy';
import { Button } from '@/ui/button';
import { Banner, type SiteBanner } from '@/ui/public/banner';
import { AdvertBox, AdvertStrip, type Advert } from '@/ui/public/advert';
import { BookDialog } from '@/ui/public/book';
import { ReportHome } from '@/ui/public/report-home';
import { AskDialog } from '@/ui/public/ask';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Section, SiteShell } from '@/ui/public/site-shell';
import { StarLine, type StarCount } from '@/ui/public/stars';
import { Face } from './agent-card';
import { Gallery, type Photo } from './gallery';
import { SchoolsPart, type SchoolsNear } from './schools';
import PlaceMap from './place-map';
import { Watch, type Player } from './watch';

type Props = {
    home: Card; market: 'buy' | 'rent' | 'sold' | 'let';
    page: { isNew: boolean | null; slug: string; ended: boolean; description: string | null; features: string[]; groups: { label: string; items: string[] }[]; rooms: { label: string; value: string }[]; building: number | null; media: (Photo & { kind: string })[]; video: Player; tour: Player; visits: { id: number; start: string; end: string }[]; auction: string | null; bond: number | null; available: string | null; soldOn: string | null; byOwner: boolean; guide: { link: string; on: string } | null; phone: string | null };
    /** Nothing about who sells it, as the package is Basic. */ isBasic: boolean;
    agent: { id: number; name: string; slug: string; photo: string | null } | null; agency: { name: string; slug: string; logo: string | null; colour: string | null } | null; place: { lat: number; lng: number } | null; area: { lat: number; lng: number } | null; map: MapSpec | null;
    viewing: { open: boolean; private: boolean; hidden: boolean; soon: boolean; planned: number }; schools: SchoolsNear; suburb: { slug: string; name: string; state: string }; adverts: Record<string, Advert | undefined>; banners: Record<string, SiteBanner | undefined>; more: Card[]; similar: Card[]; alerts: boolean; saved: number[];
    early: string | null; guest: { invite: boolean; left: number; mark: string | null } | null;
    stars: { of: StarCount } | null;
    others: { name: string; slug: string; photo: string | null; stars: StarCount }[];
    rent: boolean;
    /** A home that people buy to live in or to rent out, not a shop or a piece of land. */
    costs: boolean;
    offers: { chosen: boolean; paused: number | null; round: number; endsAt: string; now: string; takes: boolean; zone: string; startsAt: string | null; hasClock: boolean; count: number | null; best: number | null; firm: number | null; values: number[] | null; label: string | null; waits: Waits | null; endless: boolean; watchOnly: boolean; registered: boolean; price: string; activity: Activity[]; mine: string | null; isMine: boolean } | null;
    gift: { name: string; slug: string; raised: number | null; cents: number; status: string } | null;
};
const zones: Record<string, string> = { QLD: 'Australia/Brisbane', WA: 'Australia/Perth', SA: 'Australia/Adelaide', NT: 'Australia/Darwin', TAS: 'Australia/Hobart' };
/** The official school finder of each state, as on the website before. */
const finders: Record<string, [string, string] | undefined> = {
    VIC: ['Vic Gov - Find my School', 'https://www.findmyschool.vic.gov.au/'], NSW: ['NSW Public Schools Finder', 'https://schoolfinder.education.nsw.gov.au/'], SA: ['SA GOV - Find a School', 'https://www.education.sa.gov.au/parents-and-families/enrol-school-or-preschool/find-a-school-zone-or-preschool-catchment-area'],
    ACT: ['ACT GOV - Find a School', 'https://www.act.gov.au/education-and-training/find-a-school-and-enrol/find-a-school-in-your-priority-enrolment-area'], WA: ['WA GOV - Find a Public School', 'https://www.det.wa.edu.au/schoolsonline/home.do'], TAS: ['TAS GOV - Find a School', 'https://www.decyp.tas.gov.au/learning/find-your-local-school/'], NT: ['NT GOV - Find a School', 'https://directory.ntschools.net/#/schools'],
};
const words = { buy: 'Buy', rent: 'Rent', sold: 'Sold', let: 'Let' };

export default function Property(props: Props) {
    const { home, market, page, agent, agency, place, area, map, viewing, schools, suburb, adverts, banners, more, similar, alerts, gift, offers, early, guest, rent, stars, others, costs, isBasic } = props;
    const offerShows = offers !== null && (offers.takes || offers.isMine || offers.watchOnly || offers.startsAt !== null);
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    const documents = useDocuments(home.id, (usePage().props as unknown as { papers?: boolean }).papers === true && !early);
    const pulse = usePulse(home.id);
    const [saved, setSaved] = useState(props.saved.includes(home.id));
    const [keeping, setKeeping] = useState(false);
    const [sharing, setSharing] = useState(false);
    const [asking, setAsking] = useState<false | true | 'visit'>(false);
    const [booking, setBooking] = useState<{ first: number | null } | null>(null);
    const planned = viewing.planned;
    const isOpen = market === 'buy' || market === 'rent';
    const mayBook = viewing.private || (viewing.open && viewing.planned > 0);
    const mayAsk = (usePage().props as unknown as { leads: boolean }).leads && (agent !== null || agency !== null || page.byOwner || isBasic);
    // “Enquire” on the card of a Featured home comes straight to the form.
    useEffect(() => {
        if (!mayAsk || window.location.hash !== '#enquire') return;
        const timer = setTimeout(() => { setAsking(true); window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search); }, 0);
        return () => clearTimeout(timer);
    }, [mayAsk]);
    const hasMail = typeof (usePage().props as unknown as { mailNews?: number | null }).mailNews === 'number';
    const { tools } = usePage().props as unknown as { tools: { sums: boolean; checks: boolean } };
    const amount = priceOf(home.price);
    const reports = (usePage().props as unknown as { reports: boolean }).reports;
    const zone = zones[suburb.state] ?? 'Australia/Melbourne';
    const day = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(iso));
    const hour = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    const date = (plain: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${plain}T00:00:00Z`));
    const save = async () => { if (!signedIn) { router.visit('/login'); return; } if (!saved) { setKeeping(true); return; } const answer = await postJson(`/saved/homes/${home.id}`, { on: false }); if (answer === null) { say('That did not work. Please try again.', 'bad'); return; } setSaved(false); say('Taken out of your saved homes.'); };
    const photos = page.media.filter((one) => one.kind === 'photo');
    const plans = page.media.filter((one) => one.kind === 'floorplan' && one.urls !== null);
    const facts = ([[BedDouble, home.beds, home.beds === 1 ? 'bed' : 'beds'], [Bath, home.baths, home.baths === 1 ? 'bath' : 'baths'], [CarFront, home.cars, home.cars === 1 ? 'car' : 'cars'], [SquareDashed, home.land ? landSize(home.land) : null, 'land'], [PanelsTopLeft, page.building ? `${page.building.toLocaleString('en-AU')} m²` : null, 'building']] as [LucideIcon, string | number | null, string][]).filter(([, value]) => value);
    const extra: [string, string][] = [...page.rooms.map((one): [string, string] => [one.label, one.value]), ...(page.bond ? [['Bond', `$${page.bond.toLocaleString('en-AU')}`] as [string, string]] : []), ...(page.available ? [['Available from', date(page.available)] as [string, string]] : []), ...(page.auction ? [['Auction', `${day(page.auction)}, ${hour(page.auction)}`] as [string, string]] : []), ...(page.soldOn && page.ended ? [[market === 'let' ? 'Let on' : 'Sold on', date(page.soldOn)] as [string, string]] : [])];
    // The same signs, in the same order, as on the website before. The $ opens the price guide of the agent.
    const tabs = ([['plan', 'Floor plan', PanelsTopLeft, plans.length > 0], ['guide', 'Agent price guide', CircleDollarSign, page.guide !== null], ['map', 'Map', MapPin, place !== null || area !== null], ['video', 'Video', VideoBox, page.video !== null], ['tour', 'Virtual tour', Tour3d, page.tour !== null], ['description', 'Description', Lines, page.description !== null], ['features', 'Features', GridNine, page.features.length > 0], ['schools', 'Schools', GraduationCap, true], ['agent', page.byOwner ? 'Owner' : 'Agent', UserRound, true]] as [string, string, LucideIcon, boolean][]).filter(([, , , shown]) => shown);
    const row = useRef<HTMLDivElement>(null);
    const { passed, here } = useWhere(row, tabs.map(([key]) => key).join());
    const finder = finders[suburb.state];
    const strip = agency?.colour ? { backgroundColor: agency.colour } : undefined;
    const phone = page.phone?.replace(/[^\d+]/g, '');
    const other = 'flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas';
    const act = 'flex min-h-11 items-center gap-2 rounded-control px-2.5 font-medium hover:bg-canvas';
    const wide = 'mx-auto w-full max-w-[1064px] px-4 xl:max-w-[1240px] 2xl:max-w-[1440px]';
    return (
        <SiteShell title={home.address}>
            {!isBasic && <div style={strip} className="grid h-14 grid-cols-[1fr_auto_1fr] items-center bg-strip px-2 text-white md:h-18 md:px-[4%]"><button type="button" aria-label="Back" onClick={() => (window.history.length > 1 ? window.history.back() : router.visit('/search'))} className="grid size-11 place-items-center"><ChevronLeft size={26} aria-hidden /></button>{agency ? <Link href={`/agency/${agency.slug}`} className="grid min-h-11 place-items-center text-lg font-semibold hover:underline">{agency.logo ? <img src={agency.logo} alt={agency.name} className="h-10 w-auto md:h-12" /> : agency.name}</Link> : <span className="text-lg font-semibold">{home.agency}</span>}</div>}
            <div className={wide}>
                <div className="flex flex-wrap items-center justify-between gap-x-4 py-2">
                    <nav aria-label="Where you are" className="max-md:hidden"><ol className="flex flex-wrap items-center gap-1.5 text-ink-soft"><li><Link href={`/search?market=${market}`} className="hover:underline">{words[market]}</Link> &gt;</li><li><Link href={`/search?market=${market}&places=${suburb.state.toLowerCase()}`} className="hover:underline">{suburb.state}</Link> &gt;</li><li><Link href={`/suburb/${suburb.slug}`} className="hover:underline">{suburb.name}</Link> &gt;</li>{home.kind && <li>{home.kind} &gt;</li>}<li aria-current="page" className="font-medium text-ink">{home.address}</li></ol></nav>
                    <div className="flex max-md:w-full max-md:justify-between">{!early && <button type="button" onClick={() => setSharing(true)} className={act}><Share2 size={19} aria-hidden />Share</button>}<button type="button" aria-pressed={saved} onClick={save} className={act}>{saved ? <HeartFull size={19} aria-hidden className="text-search" /> : <Heart size={19} aria-hidden />}{saved ? 'Saved' : 'Save'}</button>{alerts && <Link href={`/search?market=${market === 'sold' ? 'buy' : market === 'let' ? 'rent' : market}&places=${suburb.slug}`} className={act}><Bell size={19} aria-hidden />Alerts</Link>}</div>
                </div>
                {early && <p className="mb-3 flex items-center gap-3 rounded-card bg-action-soft px-4 py-3 font-medium text-action-dark"><Lock size={20} aria-hidden className="shrink-0" />Early Access. Everyone sees this home from {day(early)}. Please keep it to yourself until then.</p>}
                {guest?.invite && <div className="mb-3"><InviteFriend home={home.id} left={guest.left} /></div>}
            </div>
            {!isBasic && <><div className="bg-canvas">
                <div className={wide}>
                    <Gallery mark={guest?.mark} onLook={pulse} photos={photos} name={home.address} plans={plans} video={page.video} tour={page.tour} map={map} place={place} tile={adverts[5]} last={adverts[6]} saved={saved} onSave={save} onAsk={mayAsk ? () => setAsking(true) : null} />
                </div>
            </div>
            <div ref={row} className="border-b border-line bg-canvas max-lg:sticky max-lg:top-0 max-lg:z-20"><div className={`${wide} py-1.5 md:py-2.5`}><Signs tabs={tabs} here={here} id={home.id} /></div></div></>}
            <div className={wide}>
                <div className="grid gap-8 py-6 lg:grid-cols-[1fr_20rem] lg:gap-12">
                    <div className={`min-w-0 divide-y divide-line *:py-6 *:first:pt-0 ${isBasic ? 'flex flex-col *:order-5 [&>#details]:order-1 [&>#map]:order-2 [&>#description]:order-3 [&>#features]:order-4' : ''}`}>
                        <section id="details" className="scroll-mt-20">
                            {isBasic && <div className="mb-5"><Gallery plain mark={guest?.mark} onLook={pulse} photos={photos} name={home.address} plans={plans} video={page.video} tour={page.tour} map={map} place={place} tile={adverts[5]} last={adverts[6]} saved={saved} onSave={save} onAsk={mayAsk ? () => setAsking(true) : null} /></div>}
                            {home.status !== 'active' && <p className="mb-2 w-fit rounded-pill bg-action-soft px-3.5 py-1 font-semibold text-action-dark">{home.statusLabel}</p>}
                            {isBasic && <><h1 className="text-2xl font-bold">{home.address}</h1><ul className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-lg">{facts.map(([Icon, value, label]) => <li key={label} className="flex items-center gap-2"><Icon size={21} aria-hidden className="text-ink-soft" />{value} {label}</li>)}{home.kind && <li className="flex items-center gap-2"><House size={20} aria-hidden className="text-ink-soft" />{home.kind}</li>}</ul><p className="mt-3 text-2xl font-bold">{home.price}</p>{page.guide && <a href={page.guide.link} target="_blank" rel="noopener" className="mr-6 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={18} aria-hidden />Price guide</a>}</>}
                            {!isBasic && <><p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-2xl font-bold">{home.kind && <span className="flex items-center gap-2 text-2xl font-bold"><House size={26} aria-hidden />{home.kind}</span>}{home.price}</p><h1 className="mt-1 text-xl font-semibold">{home.address}</h1><p className="text-ink-soft lg:hidden">Property No. {home.id}</p><ul className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-lg">{facts.map(([Icon, value, label]) => <li key={label} className="flex items-center gap-2"><Icon size={21} aria-hidden className="text-ink-soft" />{value} {label}</li>)}</ul></>}
                            {extra.length > 0 && <dl className="mt-4 flex flex-wrap gap-2.5">{extra.map(([label, value]) => <div key={label} className="rounded-control bg-canvas px-4 py-2"><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-semibold">{value}</dd></div>)}</dl>}
                            {costs && tools.sums && !early && <a href="#cost" className="mt-3 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Calculator size={18} aria-hidden />See the cost to buy this home</a>}
                            
                            {rent && <div className="mt-5 lg:hidden"><ApplyLink id={home.id} /></div>}
                            {gift && <Link href={`/groups/${gift.slug}`} className="mt-5 flex min-h-14 items-center gap-3 rounded-card border border-line-strong px-4 py-3 hover:bg-canvas"><HeartHandshake size={26} aria-hidden className="shrink-0 text-good" /><span>{gift.status === 'given' ? `This home gave ${formatMoney(gift.cents)} to ${gift.name}.` : gift.status === 'pending' ? `Sold. ${formatMoney(gift.cents)} is on its way to ${gift.name}.` : helps(gift.name, gift.raised)}</span></Link>}
                            {!page.ended && !early && <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-card border border-[#a9dcc2] bg-good-soft p-4"><p><strong className="block">Know someone who would love this home?</strong>{home.bonus ? <>Bonus on this home: <strong>${home.bonus.toLocaleString('en-AU')}</strong> (<abbr title="Socialiser Network Bonus" className="no-underline">SNB</abbr>).</> : 'Share it with them.'}</p><Button look="line" onClick={() => setSharing(true)}>Share this home</Button></div>}
                        </section>
                        {offers && offerShows && <section id="offer" aria-label="Property offer" className="scroll-mt-20"><CampaignSign campaign={{ ...offers, price: undefined }}><div className="sm:mx-auto sm:max-w-sm"><OfferButton offers={offers} /></div></CampaignSign>{(offers.activity.length > 0 || offers.count !== null) && <div className="mt-4 rounded-card border border-line p-4"><LiveSteps steps={offers.activity} zone={offers.zone} /></div>}</section>}
                        {page.features.length > 0 && <Part id="features" title="All Available Features">{isBasic ? <PlainFeatures all={page.features} /> : page.groups.map(({ label: group, items: some }) => <div key={group} className="mt-3 first:mt-0"><h3 className="mb-1.5 flex items-center gap-2 font-semibold"><FeatureSign name={group} size={19} className="text-[#2f8cf0]" />{group}</h3><ul className="flex flex-wrap gap-2">{some.map((one) => <li key={one} className="flex items-center gap-2 rounded-control border border-line bg-surface px-3 py-1.5 font-medium text-ink"><FeatureSign name={one} size={17} className="text-[#2f8cf0]" />{one}</li>)}</ul></div>)}</Part>}
                        {page.description && <Part id="description" title="Property Description"><Description title={home.headline} text={page.description} /></Part>}
                        {documents && <Part id="documents" title="Documents"><Documents home={home.id} all={documents} /></Part>}
                        {page.guide && <Part id="guide" title="Agent Price Guide"><a href={page.guide.link} target="_blank" rel="noopener" className="flex min-h-13 items-center justify-center gap-2.5 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas sm:w-fit"><FileText size={20} aria-hidden className="text-bad" />Property Price Statement PDF</a><p className="mt-2 text-ink-soft">From the agent, {date(page.guide.on)}. The final price can be different.</p></Part>}
                        {costs && tools.sums && !early && <Part id="cost" title="Cost to Buy This Home"><CostToBuy isNew={page.isNew} state={suburb.state} price={amount?.sum ?? null} note={amount && !amount.isExact ? `Counted with $${amount.sum.toLocaleString('en-AU')}.` : undefined} /></Part>}
                        {viewing.soon && <Part id="inspection" title="Inspection"><div className="rounded-card border border-line-strong p-4"><strong className="block text-lg">Coming soon</strong><p className="text-ink-soft">The inspection days show when the home is open to everyone. Members with Early Access see them now. <Link href="/early" className="font-medium text-action-dark underline">Early Access</Link></p></div></Part>}
                        {!viewing.soon && planned === 0 && isOpen && (viewing.private || mayAsk) && <Part id="inspection" title="Inspection"><div className="flex flex-wrap items-center justify-between gap-4 rounded-card border border-line-strong p-4"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">No open inspection is planned</strong><span className="text-ink-soft">{viewing.private ? 'Choose a time that suits you. The agent says yes first.' : 'Tell the agent when you have time.'}</span></p><Button className="min-h-12 px-6 max-sm:w-full" onClick={() => (viewing.private ? setBooking({ first: null }) : setAsking('visit'))}><CalendarPlus size={19} aria-hidden />Book a private inspection</Button></div></Part>}
                        {viewing.hidden && planned > 0 && mayBook && <Part id="inspection" title="Inspection"><div className="flex flex-wrap items-center justify-between gap-4 rounded-card border border-line-strong p-4"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{planned > 1 ? `${planned} inspections are planned` : 'An inspection is planned'}</strong><span className="text-ink-soft">{signedIn ? 'Press the button to see the times and book.' : 'Sign in once, and you see the times of this home and of all other homes. It is free.'}</span></p><Button className="min-h-12 px-6 max-sm:w-full" onClick={() => setBooking({ first: null })}><CalendarPlus size={19} aria-hidden />View inspections</Button></div></Part>}
                        {!viewing.hidden && page.visits.length > 0 && <Part id="inspection" title="Inspection"><ul className="flex flex-wrap gap-3">{page.visits.map((one) => <li key={one.start} className="flex items-center gap-3 rounded-control border border-line-strong py-2 pr-2 pl-4"><span><strong className="block">{day(one.start)}</strong>{hour(one.start)} to {hour(one.end)}</span><button type="button" onClick={() => calendar(home.address, one)} aria-label={`Put ${day(one.start)} in my calendar`} className="grid size-11 place-items-center rounded-control text-action-dark hover:bg-canvas"><CalendarPlus size={21} aria-hidden /></button>{viewing.open && <Button className="px-4" aria-label={`Book ${day(one.start)}, ${hour(one.start)}`} onClick={() => setBooking({ first: one.id })}>Book</Button>}</li>)}</ul>{viewing.private && <Button look="line" className="mt-3 max-sm:w-full" onClick={() => setBooking({ first: null })}>Ask for another time</Button>}</Part>}
                        {adverts[2] ? <div><AdvertStrip advert={adverts[2]} green /></div> : banners.middle && <div><Banner banner={banners.middle} /></div>}
                        <Part id="schools" title="Nearby Schools" action={finder && <Official href={finder[1]}>{finder[0]}</Official>}>{schools.zoned.length + schools.near.length > 0 ? <SchoolsPart {...schools} /> : <p className="text-ink-soft">No schools on file for this address yet.{finder && ' The official finder has them.'}</p>}</Part>
                        {page.video && <Part id="video" title="Property Video"><p className="mb-3 text-ink-soft">Watch a walkthrough video of the property.</p><Watch onPlay={() => pulse('video')} player={page.video} label="Play the video" picture={photos[1]?.urls?.m ?? photos[0]?.urls?.m} /></Part>}
                        {page.tour && <Part id="tour" title="Virtual Tour"><p className="mb-3 text-ink-soft">Walk through the home in 3D.</p><Watch onPlay={() => pulse('tour')} player={page.tour} label="Walk through the home" picture={photos[2]?.urls?.m ?? photos[0]?.urls?.m} /></Part>}
                        {(place ?? area) && <Part id="map" title="Location Map" action={<span className="flex flex-wrap justify-end gap-2">{suburb.state === 'VIC' && <Official href="https://mapshare.vic.gov.au/vicplan/">Vic Gov - VicPlan / Mapshare</Official>}{place && <a href={`https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lng}`} target="_blank" rel="noopener" className="flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Directions</a>}</span>}><p className="mb-3 text-ink-soft">{place ? 'Find the exact location of the property on the map.' : `The map shows ${suburb.name}. The address of this home is not shown here. Ask the agent for it.`}</p>{map ? <PlaceMap map={map} place={place ? { ...place, exact: true } : { lat: area?.lat ?? 0, lng: area?.lng ?? 0, exact: false }} name={home.address} /> : <p className="text-ink-soft">{home.address}</p>}</Part>}
                        {plans.length > 0 && <Part id="plan" title="Floor Plan"><Plans plans={plans} /></Part>}
                        {banners.floor && <div><Banner banner={banners.floor} /></div>}
                        {adverts[1] && <div><AdvertStrip advert={adverts[1]} /></div>}
                        {(reports || tools.checks) && <div className="flex flex-wrap items-center gap-x-6">{tools.checks && !page.ended && <Link href={`/home-check/${home.id}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><SquarePen size={18} aria-hidden />Rate this home, only for you</Link>}{reports && <ReportHome id={home.id} />}</div>}
                    </div>
                    <aside id="agent" className="h-fit scroll-mt-20 space-y-5 lg:sticky lg:top-20">
                        <div className="overflow-hidden rounded-2xl border border-line shadow-md">{!isBasic && <div style={strip} className="grid h-16 place-items-center bg-strip px-3 font-semibold text-white">{agency?.logo ? <img src={agency.logo} alt="" className="h-10 w-auto" /> : home.agency}</div>}<div className="p-5 text-center">{isBasic ? <><p className="text-xl font-bold">{page.byOwner ? 'For sale by owner' : 'Ask about this home'}</p><p className="text-ink-soft">Your question goes to the seller</p></> : <>{page.byOwner ? <span className="mx-auto grid size-20 place-items-center rounded-pill bg-action-soft text-action-dark"><KeyRound size={34} aria-hidden /></span> : <Face name={agent?.name ?? home.agent ?? home.agency} photo={agent?.photo ?? null} />}<p className="mt-2.5 text-xl font-bold">{agent ? <Link href={`/agent/${agent.slug}`} className="inline-flex min-h-11 items-center hover:underline">{agent.name}</Link> : page.byOwner ? 'The owner' : (home.agent ?? home.agency)}</p><p className="text-ink-soft">{page.byOwner ? 'SRE checked that the home is theirs' : home.agency}</p>{agent && stars && <Link href={`/agent/${agent.slug}#review`} className="inline-flex min-h-11 items-center hover:underline"><StarLine stars={stars.of} /></Link>}</>}<div className="mt-4 grid gap-2.5">{offers && offerShows && <OfferLink offers={offers} />}{rent && <ApplyLink id={home.id} />}{mayAsk && <Button look={isBasic ? 'action' : 'line'} className="min-h-12" onClick={() => setAsking(true)}><Send size={17} aria-hidden />Send Enquiry</Button>}{isBasic && <Button look="line" className="min-h-12" onClick={save}>{saved ? <HeartFull size={18} aria-hidden className="text-search" /> : <Heart size={18} aria-hidden />}{saved ? 'Saved' : 'Save property'}</Button>}
                            {(!isBasic || viewing.planned > 0 || viewing.private) && <details className="group text-left"><summary className="flex min-h-11 cursor-pointer list-none items-center justify-between font-semibold [&::-webkit-details-marker]:hidden">Other ways to enquire<ChevronDown size={18} aria-hidden className="text-action transition-transform group-open:rotate-180" /></summary><div className="grid gap-2.5 pt-1.5">{phone && <a onClick={() => pulse('call')} href={`tel:${phone}`} className={other}><Phone size={18} aria-hidden />Call {page.phone}</a>}{(viewing.planned > 0 || viewing.private) && <a href="#inspection" className={other}><CalendarPlus size={18} aria-hidden />View Inspections</a>}{agent && hasMail && <Link href={`/mail?to=${agent.id}&about=${encodeURIComponent(home.address)}`} className={other}><Mail size={18} aria-hidden />Email {agent.name.split(' ')[0]}</Link>}{agent && mayAsk && <Link href={`/messages?to=${agent.id}`} className={other}><MessageCircle size={18} aria-hidden />Chat with {agent.name.split(' ')[0]}</Link>}{agent && <Link href={`/agent/${agent.slug}`} className={other}><UserRound size={18} aria-hidden />See all their homes</Link>}</div></details>}</div></div>{others.length > 0 && <ul className="border-t border-line">{others.map((one) => <li key={one.slug} className="border-b border-line last:border-0"><Link href={`/agent/${one.slug}`} className="flex items-center gap-3.5 px-5 py-4 hover:bg-canvas"><span><Face name={one.name} photo={one.photo} size="size-13 text-lg" /></span><span className="min-w-0"><strong className="block text-lg">{one.name}</strong>{stars ? <StarLine stars={one.stars} className="justify-start" /> : <span className="text-ink-soft">{home.agency}</span>}</span></Link></li>)}</ul>}</div>
                        <AdvertBox advert={adverts[3]} /><AdvertBox advert={adverts[4]} />{(!adverts[3] || !adverts[4]) && <Banner square banner={banners.side} />}
                    </aside>
                </div>
            </div>
            {more.length > 0 && <Section grey title="More Properties by Agency"><HomeGrid large homes={more.slice(0, 2)} saved={props.saved} /></Section>}
            {similar.length > 0 && <Section title="Homes like this one"><HomeGrid large homes={similar.slice(0, 2)} saved={props.saved} /></Section>}
            {/* On a computer the signs come back at the bottom once the first row is out of sight, and rest above the footer. */}
            <div data-signs data-dock={passed ? 'always' : undefined} hidden={!passed} className="sticky bottom-0 z-20 border-t border-line bg-surface max-lg:hidden"><div className={`${wide} py-2`}><Signs tabs={tabs} here={here} id={home.id} /></div></div>
            {mayAsk && <><div className="h-20 lg:hidden" /><div data-dock className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-[1fr_auto] gap-2.5 border-t border-line bg-surface p-3 lg:hidden"><Button className="min-h-12" onClick={() => setAsking(true)}>Send Enquiry</Button>{phone && <a onClick={() => pulse('call')} href={`tel:${phone}`} aria-label={`Call ${page.phone}`} className="grid min-h-12 w-14 place-items-center rounded-control border border-line-strong"><Phone size={21} aria-hidden /></a>}</div><AskDialog key={String(asking)} want={asking === 'visit' ? 'visit' : undefined} open={asking !== false} onClose={() => setAsking(false)} title={home.address} kind="home" id={home.id} rental={market === 'rent' || market === 'let'} /></>}
            {mayBook && <BookDialog home={home.id} address={home.address} first={booking?.first ?? null} open={booking !== null} onClose={() => setBooking(null)} />}
            <Dialog title="Save Property" open={keeping} onClose={() => setKeeping(false)}><SaveHome id={home.id} onClose={() => setKeeping(false)} onDone={(folder) => { setKeeping(false); setSaved(true); pulse('save'); say(`Saved in ${folder}.`, 'good', { text: 'See it', href: '/saved' }); }} /></Dialog>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/property/${page.slug}`} title={home.address} card={{ photo: photos[0]?.urls?.m ?? null, price: home.price, line: facts.slice(0, 3).map(([, value, label]) => `${value} ${label}`).join(', ') }} onWay={(way) => pulse('share', way)} />
        </SiteShell>
    );
}

type Tab = [string, string, LucideIcon, boolean];

/** The signs that jump to a part of the page, with the number of the home. */
function Signs({ tabs, here, id }: { tabs: Tab[]; here: string | null; id: number }) {
    return <nav aria-label="On this page" className="flex items-center overflow-x-auto [scrollbar-width:none] sm:gap-0.5">{tabs.map(([key, label, Icon]) => <a key={key} href={`#${key}`} title={label} aria-label={label} aria-current={here === key ? 'location' : undefined} className={`grid h-11 min-w-9 flex-1 place-items-center rounded-control sm:w-11 sm:flex-none lg:size-10 ${here === key ? 'bg-action-soft text-action-dark' : 'hover:bg-line'}`}><Icon size={23} aria-hidden /></a>)}<p className="ml-auto pl-4 whitespace-nowrap max-lg:hidden">Property No. <strong className="font-semibold">{id}</strong></p></nav>;
}

/** Whether the first row of signs is above the window, and which part someone reads now. */
function useWhere(row: RefObject<HTMLDivElement | null>, keys: string) {
    const [passed, setPassed] = useState(false);
    const [here, setHere] = useState<string | null>(null);
    useEffect(() => {
        const first = new IntersectionObserver(([entry]) => setPassed(entry !== undefined && !entry.isIntersecting && entry.boundingClientRect.top < 0));
        if (row.current) first.observe(row.current);
        const parts = new IntersectionObserver((entries) => entries.forEach((one) => setHere((now) => (one.isIntersecting ? one.target.id : now === one.target.id ? null : now))), { rootMargin: '-25% 0px -65% 0px' });
        // The agent stands beside the page on a computer, so it is never the part that someone reads.
        keys.split(',').filter((key) => key !== 'agent').forEach((key) => { const part = document.getElementById(key); if (part) parts.observe(part); });
        return () => { first.disconnect(); parts.disconnect(); };
    }, [row, keys]);
    return { passed, here };
}

const ApplyLink = ({ id }: { id: number }) => <Link href={`/apply/${id}`} className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark">Apply for this rental</Link>;

/** The small sign under the agent. The large one stands in the page. */
function OfferLink({ offers }: { offers: NonNullable<Props['offers']> }) {
    const left = useLeft(offers.endsAt, offers.now);
    const words = offers.startsAt ? `Offers open ${when(offers.startsAt, offers.zone)}` : offers.chosen ? (offers.mine === 'chosen' ? 'You are the winner' : 'Under offer') : !offers.takes && !offers.watchOnly ? 'Offers are closed' : offers.paused !== null ? 'The countdown is paused' : offers.waits ? `The countdown starts after ${waitWords(offers.waits)}` : offers.hasClock && !offers.endless ? `${offers.label ?? 'Offers close'} in ${leftWords(left)}` : 'Takes offers now';
    return <div className="grid gap-2 rounded-card border border-action bg-action-soft p-4 text-center"><p><strong className="block text-lg tabular-nums">{words}</strong>{offers.count !== null && <span>{offers.count === 0 ? 'No buyers yet' : offers.count === 1 ? '1 buyer' : `${offers.count} buyers`}{offers.best !== null && `, highest ${formatMoney(offers.best)}`}</span>}</p><OfferButton offers={offers} /></div>;
}

const OfferButton = ({ offers }: { offers: NonNullable<Props['offers']> }) => <Link href={`/offers/${offers.round}`} className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark">{offers.isMine ? 'See my offer' : offers.watchOnly || offers.startsAt ? (offers.registered ? 'See the campaign' : 'Register') : offers.takes ? 'Make an offer' : 'See the campaign'}</Link>;

/** The government's own page, in a new tab. */
const Official = ({ href, children }: { href: string; children: string }) => <a href={href} target="_blank" rel="noopener" className="flex min-h-11 items-center rounded-control bg-action px-4 font-medium text-white hover:bg-action-dark lg:min-h-9">{children}</a>;

function Part({ id, title, action, children }: { id?: string; title: string; action?: ReactNode; children: ReactNode }) {
    return <section id={id} className="scroll-mt-20"><div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-xl font-bold">{title}</h2>{action}</div>{children}</section>;
}

/** The two groups of the website before. */

/** A plain list for a Basic listing: some of them first, and the others with a press. */
function PlainFeatures({ all }: { all: string[] }) {
    const [more, setMore] = useState(false);
    return <><ul className="grid gap-x-6 gap-y-3 sm:grid-cols-2">{(more ? all : all.slice(0, 6)).map((one) => <li key={one} className="flex items-center gap-3"><FeatureSign name={one} size={19} className="text-ink-soft" />{one}</li>)}</ul>{all.length > 6 && <button type="button" aria-expanded={more} onClick={() => setMore(!more)} className="mt-2 min-h-11 font-semibold text-action-dark hover:underline">{more ? 'Show less' : `Show ${all.length - 6} more`}</button>}</>;
}

function Description({ title, text }: { title: string | null; text: string }) {
    const [all, setAll] = useState(false);
    const long = text.length > 700;
    return <>{title && <h3 className="mb-1.5 text-lg font-semibold">{title}</h3>}<p className={`text-lg whitespace-pre-line ${long && !all ? 'line-clamp-8' : ''}`}>{text}</p>{long && <button type="button" onClick={() => setAll(!all)} aria-expanded={all} className="min-h-11 font-semibold text-action-dark hover:underline">{all ? 'Show less' : 'Show more ..'}</button>}</>;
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
