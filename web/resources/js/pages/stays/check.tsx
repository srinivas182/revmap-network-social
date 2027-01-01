import { Head, Link, useForm } from '@inertiajs/react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { ArrowLeft, ExternalLink, FileDown } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { dollars, statusWords, type Shot, type Status } from './parts';

type Links = { site_link: string | null; pay_link: string | null };
type Stay = Links & { id: number; name: string; slug: string; status: Status; address: string; nextLinks: Links | null; reason: string | null; rightWords: string | null; paysWords: string | null; cancelWords: string | null; needsNumber: boolean; about: string | null; kind: string | null; guests: number | null; bedrooms: number | null; beds: number | null; baths: number | null; features: string[]; prices: Record<string, number>; cleaning: number | null; bond: number | null; part: number | null; registration: string | null; house_rules: string | null };
type Props = { stay: Stay; photos: Shot[]; papers: string[]; host: { name: string; email: string; since: string; others: number }; agreed: { name: string; version: number; at: string } | null; doubts: string[]; isMine: boolean };

const Line = ({ label, children }: { label: string; children: React.ReactNode }) => <div className="grid gap-x-4 border-t border-line py-2.5 first:border-0 sm:grid-cols-[11rem_1fr]"><dt className="text-ink-soft">{label}</dt><dd className="font-medium wrap-anywhere">{children}</dd></div>;
const Out = ({ to }: { to: string | null }) => to === null ? <>–</> : <a href={to} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center gap-1.5 text-action-dark underline">{to}<ExternalLink size={16} aria-hidden /></a>;

/** One person at SRE looks at a home before guests see it. */
export default function CheckStay({ stay, photos, papers, host, agreed, doubts, isMine }: Props) {
    const isLinks = stay.status !== 'waiting' && stay.nextLinks !== null;
    const form = useForm<{ ok: boolean; links: boolean; reason: string }>({ ok: false, links: isLinks, reason: '' });
    const send = (ok: boolean) => { form.transform((data) => ({ ...data, ok, reason: ok ? null : data.reason }) as unknown as typeof data); form.post(`/admin/stays/${stay.id}`); };
    return (
        <>
            <Head title={stay.name} />
            <Link href="/admin/stays" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Stays</Link>
            <div className="mb-4 flex flex-wrap items-center gap-3"><h1 className="text-2xl font-bold sm:text-3xl">{stay.name}</h1><Badge tone={statusWords[stay.status][1]}>{statusWords[stay.status][0]}</Badge><a href={`/stays/${stay.slug}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-2 font-semibold text-action-dark hover:underline">See the page<ExternalLink size={17} aria-hidden /></a></div>
            {doubts.length > 0 && <div className="mb-4"><Notice tone="warn"><strong>Look closer</strong><ul className="mt-1 list-disc pl-5">{doubts.map((one) => <li key={one}>{one}</li>)}</ul></Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="The home"><dl><Line label="Address">{stay.address}</Line><Line label="Kind">{stay.kind}, {stay.guests} guests, {stay.bedrooms ?? 0} bedrooms, {stay.beds} beds, {stay.baths ?? 0} bathrooms</Line><Line label="Price">{Object.entries(stay.prices).map(([nights, price]) => `${nights} ${nights === '1' ? 'night' : 'nights'} ${dollars(price)}`).join(', ')}{stay.cleaning ? `, cleaning ${dollars(stay.cleaning)}` : ''}{stay.bond ? `, bond ${dollars(stay.bond)}` : ''}</Line><Line label="Guests pay">{stay.paysWords}{stay.part ? `, ${stay.part}%` : ''}</Line><Line label="Cancelled">{stay.cancelWords}</Line><Line label="House rules">{stay.house_rules ?? '–'}</Line><Line label="It has">{stay.features.join(', ')}</Line></dl><p className="mt-3 border-t border-line pt-3 whitespace-pre-line">{stay.about}</p></Card>
                    <Card title="Photos" note={`${photos.length}`}><ul className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">{photos.map((one) => <li key={one.id}><a href={one.l} target="_blank" rel="noopener noreferrer"><img src={one.s} alt={one.room} loading="lazy" className="aspect-3/2 w-full rounded-xl object-cover" /></a><span className="text-sm">{one.room}</span></li>)}</ul></Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="May they let it?"><dl><Line label="Name">{host.name}</Line><Line label="Email">{host.email}</Line><Line label="With us since">{formatDateTime(host.since)}</Line><Line label="Other stays live">{host.others}</Line><Line label="They say">{stay.rightWords}</Line><Line label="Registration">{stay.registration ?? (stay.needsNumber ? 'Missing' : 'Not needed')}</Line>{agreed && <Line label="Agreed">{agreed.name}, {formatDateTime(agreed.at)}, version {agreed.version}</Line>}</dl><ul className="mt-3 space-y-2">{papers.map((name, at) => <li key={`${name}-${at}`}><a href={`/admin/stays/${stay.id}/papers/${at}`} className="flex min-h-12 items-center gap-2.5 rounded-control border border-line-strong px-3.5 font-medium hover:bg-canvas"><FileDown size={19} aria-hidden className="shrink-0" /><span className="wrap-anywhere">{name}</span></a></li>)}</ul></Card>
                    {(isLinks || stay.site_link || stay.pay_link) && <Card title={isLinks ? 'The new links' : 'Where guests book'}><p className="mb-2 text-ink-soft">Open each one. Does it belong to this owner and this home?</p><dl><Line label="Booking page"><Out to={(stay.nextLinks ?? stay).site_link} /></Line><Line label="Payment page"><Out to={(stay.nextLinks ?? stay).pay_link} /></Line>{isLinks && <Line label="Until now"><Out to={stay.site_link ?? stay.pay_link} /></Line>}</dl></Card>}
                    {(stay.status === 'waiting' || isLinks) && <Card title="Your answer">{isMine ? <p>This is your own home. Another person must look.</p> : <div className="space-y-4"><Button className="min-h-13 w-full" busy={form.processing} onClick={() => send(true)}>{isLinks ? 'Use the new link' : 'Put it on the site'}</Button><TextArea label="Or say what we need" rows={3} maxLength={300} placeholder="Such as: the paper shows another address" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><Button look="line" className="w-full" disabled={form.processing || form.data.reason.trim().length < 5} onClick={() => send(false)}>{isLinks ? 'Keep the old link' : 'Send it back'}</Button></div>}</Card>}
                </div>
            </div>
        </>
    );
}
