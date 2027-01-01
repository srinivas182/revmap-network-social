import { Head, router, useForm } from '@inertiajs/react';
import { MapPin, Pause, Play, Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import type { Tone } from '@/ui/tone';

type Option = { value: string; label: string };
type Row = { campaign: string | null; offer: string | null; offerUntil: string | null; change: { title: string; words: string | null; website: string | null; phone: string | null; licence: string | null; picture: string | null; offer?: string | null } | null; words: string | null; website: string | null; phone: string | null; licence: string | null; bought: boolean; reason: string | null; id: number; business: string; title: string; category: string; spot: string; postcode: string; state: string; starts: string; ends: string; picture: string | null; views: number; clicks: number; visits: number };
type Props = { postcode: string; categories: string[]; licensed: string[]; spots: Option[]; adverts: Row[]; pauses: { id: number; spot: string | null; postcode: string | null; reason: string; at: string }[]; live: number; postcodes: number; days: { at: string; views: number; clicks: number }[] };
const states: Record<string, [Tone, string]> = { resting: ['warn', 'Stopped by owner'], live: ['good', 'Showing'], paused: ['warn', 'Paused'], planned: ['info', 'Starts later'], ended: ['plain', 'Ended'], waiting: ['info', 'Waiting'], refused: ['bad', 'Refused'] };

export default function Adverts(props: Props) {
    const { postcode, adverts, pauses, live, postcodes, days } = props;
    const [open, setOpen] = useState<'add' | 'pause' | null>(null);
    const [typed, setTyped] = useState(postcode);
    const once = (some: Row[]) => some.filter((one, at) => one.campaign === null || some.findIndex((other) => other.campaign === one.campaign) === at);
    const codes = (one: Row, some: Row[]) => (one.campaign === null ? one.postcode : [...new Set(some.filter((other) => other.campaign === one.campaign).map((other) => other.postcode))].join(', '));
    const allWaiting = adverts.filter((one) => one.state === 'waiting');
    const waiting = once(allWaiting);
    const [no, setNo] = useState<Row | null>(null);
    const allChanged = adverts.filter((one) => one.change);
    const changed = once(allChanged);
    const [keep, setKeep] = useState<Row | null>(null);
    const views = adverts.reduce((sum, one) => sum + one.views, 0);
    const clicks = adverts.reduce((sum, one) => sum + one.clicks, 0);
    return (
        <>
            <Head title="Adverts" />
            <PageTitle title="Adverts" actions={<><ButtonLink href="/admin/adverts/places" look="line"><MapPin size={18} aria-hidden />Places and income</ButtonLink><Button look="line" onClick={() => setOpen('pause')}><Pause size={18} aria-hidden />Pause many</Button><Button onClick={() => setOpen('add')}><Plus size={19} aria-hidden />Add advert</Button></>}>Local businesses on property pages, by postcode. Up to three share a spot in turn.</PageTitle>
            <KpiGrid items={[
                { label: 'Showing now', value: formatNumber(live), note: `In ${postcodes} ${postcodes === 1 ? 'postcode' : 'postcodes'}`, tone: live > 0 ? 'good' : 'plain' }, { label: 'Seen', value: formatNumber(views), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.views) },
                { label: 'Opened', value: formatNumber(clicks), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.clicks) }, { label: 'Opened of 100 seen', value: views === 0 ? 'No data yet' : (clicks * 100 / views).toFixed(1), note: 'All adverts', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                {waiting.length > 0 && <Card title="To approve" note="paid, and waiting for you"><ul className="grid gap-4 lg:grid-cols-2">{waiting.map((one) => (
                    <li key={one.id} className="flex flex-col rounded-card border border-line p-4">
                        <div className="flex gap-4">{one.picture && <img src={one.picture} alt="" className="size-24 shrink-0 rounded-control object-cover" />}<div className="min-w-0 wrap-anywhere"><strong className="text-lg">{one.title}</strong>{one.words && <p>{one.words}</p>}<p className="mt-1 text-ink-soft">{one.business}, {one.category}{one.licence && `, licence ${one.licence}`}</p><p className="text-ink-soft">{[one.phone, one.website].filter(Boolean).join(', ')}</p>{one.offer && <p className="mt-1 font-medium text-good">Offer: {one.offer}, until {formatDay(one.offerUntil ?? '')}</p>}<p className="mt-1 font-medium">{codes(one, allWaiting)}, {one.spot}, {formatDay(one.starts)} to {formatDay(one.ends)}</p></div></div>
                        <div className="mt-auto flex flex-wrap gap-2 pt-4"><Button aria-label={`Approve ${one.business}`} onClick={() => router.post(`/admin/adverts/${one.id}/approve`, {}, { preserveScroll: true })}>Approve</Button><Button look="line" aria-label={`Refuse ${one.business}`} onClick={() => setNo(one)}>Refuse</Button>{one.website && <a href={one.website} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center px-2 font-medium text-action-dark hover:underline">Look at the website</a>}</div>
                    </li>
                ))}</ul></Card>}
                {changed.length > 0 && <Card title="Changes to approve" note="the old one shows until then"><ul className="grid gap-4 lg:grid-cols-2">{changed.map((one) => one.change && (
                    <li key={one.id} className="flex flex-col rounded-card border border-line p-4">
                        <p className="mb-2 font-medium">{one.business}, {codes(one, allChanged)}, {one.spot}</p>
                        <div className="grid grid-cols-2 gap-4">{([['Now', one], ['New', one.change]] as const).map(([label, side]) => <div key={label} className="min-w-0 wrap-anywhere"><Badge tone={label === 'New' ? 'info' : 'plain'}>{label}</Badge>{side.picture && <img src={side.picture} alt="" className="mt-2 h-24 w-full rounded-control object-cover" />}<strong className="mt-2 block">{side.title}</strong><p>{side.words}</p>{side.offer && <p className="font-medium text-good">Offer: {side.offer}</p>}<p className="text-ink-soft">{[side.phone, side.website, side.licence].filter(Boolean).join(', ')}</p></div>)}</div>
                        <div className="mt-auto flex gap-2 pt-4"><Button className="flex-1" aria-label={`Approve the change of ${one.business}`} onClick={() => router.post(`/admin/adverts/${one.id}/change`, { ok: true }, { preserveScroll: true })}>Approve</Button><Button look="line" className="flex-1" aria-label={`Keep the old one of ${one.business}`} onClick={() => setKeep(one)}>Keep the old one</Button></div>
                    </li>
                ))}</ul></Card>}
                {pauses.length > 0 && <Card title="Paused now" note="days are given back">{pauses.map((one) => <div key={one.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><p><strong>{one.spot ?? 'Every spot'}, {one.postcode ?? 'every postcode'}</strong><span className="block text-ink-soft">{one.reason}. Since {formatDateTime(one.at)}</span></p><Button look="line" onClick={() => router.delete(`/admin/adverts/pauses/${one.id}`, { preserveScroll: true })}><Play size={18} aria-hidden />Start again</Button></div>)}</Card>}
                <Card title="Opened each day" note="last 14 days"><ColumnChart title="Opened each day" name="Opened" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.clicks)} /></Card>
                <Card title="All adverts">
                    <form className="mb-3 flex max-w-sm items-end gap-2.5" onSubmit={(event) => { event.preventDefault(); router.get('/admin/adverts', typed ? { postcode: typed } : {}, { preserveState: true }); }}><div className="flex-1"><TextField label="Postcode" inputMode="numeric" maxLength={4} value={typed} onChange={(event) => setTyped(event.target.value)} /></div><Button type="submit" look="line" className="min-h-12">Show</Button></form>
                    <DataTable caption="Adverts" rows={adverts} rowKey={(one) => one.id} empty={<Empty title="No adverts yet">Local businesses buy them, or press Add advert.</Empty>} columns={[
                        { key: 'business', label: 'Business', cell: (one) => <span className="flex items-center gap-3">{one.picture && <img src={one.picture} alt="" className="size-12 rounded-control object-cover" />}<span>{one.business}<span className="block font-normal text-ink-soft">{one.category}</span></span></span> }, { key: 'spot', label: 'Spot', cell: (one) => <>{one.postcode}<span className="block text-ink-soft">{one.spot}</span></> },
                        { key: 'days', label: 'Days', cell: (one) => `${formatDay(one.starts)} to ${formatDay(one.ends)}` }, { key: 'seen', label: 'Seen', right: true, cell: (one) => formatNumber(one.views) }, { key: 'opened', label: 'Opened', right: true, cell: (one) => formatNumber(one.clicks) }, { key: 'visits', label: 'To website', right: true, cell: (one) => formatNumber(one.visits) },
                        { key: 'state', label: 'State', cell: (one) => { const [tone, word] = states[one.state] ?? ['plain', one.state]; return <Badge tone={tone}>{word}</Badge>; } },
                        { key: 'do', label: 'Change', cell: (one) => (one.state === 'live' || one.state === 'paused' || one.state === 'planned' ? <Button look="line" className="px-3.5" aria-label={`${one.state === 'paused' ? 'Start' : 'Pause'} ${one.business}`} onClick={() => router.put(`/admin/adverts/${one.id}/pause`, { on: one.state !== 'paused' }, { preserveScroll: true })}>{one.state === 'paused' ? 'Start' : 'Pause'}</Button> : null) },
                    ]} />
                </Card>
            </div>
            <ReasonDialog title={no ? `Refuse ${no.business}` : null} text="They read this reason, and all their money goes back." action={`/admin/adverts/${no?.id}/refuse`} danger onClose={() => setNo(null)} />
            <ReasonDialog title={keep ? `Keep the old advert of ${keep.business}` : null} text="They read this reason, and can change it again." action={`/admin/adverts/${keep?.id}/change`} data={{ ok: '0' }} onClose={() => setKeep(null)} />
            <Dialog title="Add an advert" open={open === 'add'} onClose={() => setOpen(null)}><Add {...props} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Pause many" open={open === 'pause'} onClose={() => setOpen(null)}><PauseMany spots={props.spots} done={() => setOpen(null)} /></Dialog>
        </>
    );
}

function Add({ categories, licensed, spots, done }: Props & { done: () => void }) {
    const [[first, last]] = useState(() => [1, 31].map((days) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)));
    const form = useForm<{ business: string; category: string; spot: string; postcode: string; title: string; words: string; website: string; phone: string; licence: string; starts_on: string; ends_on: string; picture: File | null }>({ business: '', category: categories[0] ?? '', spot: '1', postcode: '', title: '', words: '', website: '', phone: '', licence: '', starts_on: first ?? '', ends_on: last ?? '', picture: null });
    const text = (key: 'business' | 'postcode' | 'title' | 'words' | 'website' | 'phone' | 'licence' | 'starts_on' | 'ends_on') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/adverts', { forceFormData: true, preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Business name" required maxLength={80} {...text('business')} />
            <SelectField label="Kind of business" options={categories.map((one) => ({ value: one, label: one }))} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} error={form.errors.category} />
            {licensed.includes(form.data.category) && <TextField label="Licence number" required maxLength={40} {...text('licence')} />}
            <div className="grid grid-cols-2 gap-3"><TextField label="Postcode" required inputMode="numeric" maxLength={4} {...text('postcode')} /><SelectField label="Spot" options={spots} value={form.data.spot} onChange={(event) => form.setData('spot', event.target.value)} error={form.errors.spot} /></div>
            <TextField label="Headline" required maxLength={80} placeholder="Such as: Know the house before you buy" {...text('title')} />
            <TextField label="One more line" maxLength={160} {...text('words')} />
            <TextField label="Website" type="url" placeholder="https://" {...text('website')} />
            <TextField label="Phone" type="tel" required {...text('phone')} />
            <div className="grid grid-cols-2 gap-3"><TextField future label="First day" type="date" required {...text('starts_on')} /><TextField future label="Last day" type="date" required {...text('ends_on')} /></div>
            <FileField label="Picture" help="For the right side and the photos. JPG, PNG or WebP, up to 10 MB" accept="image/jpeg,image/png,image/webp" file={form.data.picture} onChange={(file) => form.setData('picture', file)} error={form.errors.picture} />
            <Button type="submit" busy={form.processing} className="w-full">Add advert</Button>
        </form>
    );
}

function PauseMany({ spots, done }: { spots: Option[]; done: () => void }) {
    const form = useForm({ spot: '', postcode: '', reason: '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, spot: now.spot || null, postcode: now.postcode || null })); form.post('/admin/adverts/pauses', { preserveScroll: true, onSuccess: done }); }}>
            {!form.data.spot && !form.data.postcode && <Notice tone="warn">This pauses every advert on the site.</Notice>}
            <SelectField label="Spot" options={[{ value: '', label: 'Every spot' }, ...spots]} value={form.data.spot} onChange={(event) => form.setData('spot', event.target.value)} error={form.errors.spot} />
            <TextField required label="Postcode" help="Leave empty for every postcode" inputMode="numeric" maxLength={4} value={form.data.postcode} onChange={(event) => form.setData('postcode', event.target.value)} error={form.errors.postcode} />
            <TextField label="Why?" help="Kept in the history" required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} className="w-full">Pause</Button>
        </form>
    );
}
