import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { ArrowDown, ArrowUp, Plus } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Place = { value: string; label: string; size: string };
type Row = { id: number; business: string; title: string; link: string; places: string[]; starts: string | null; ends: string | null; on: boolean; state: string; picture: string | null; views: number; clicks: number };
type Props = { today: string; places: Place[]; banners: Row[] };

const states: Record<string, [Tone, string]> = { live: ['good', 'Showing'], planned: ['info', 'Starts later'], ended: ['plain', 'Ended'], off: ['warn', 'Off'] };
const rate = (one: { views: number; clicks: number }) => (one.views === 0 ? 'No data yet' : ((one.clicks * 100) / one.views).toFixed(1));
const days = (one: Row) => (one.starts && one.ends ? `${formatDay(one.starts)} to ${formatDay(one.ends)}` : one.starts ? `From ${formatDay(one.starts)}` : one.ends ? `Until ${formatDay(one.ends)}` : 'Always');

export default function Banners({ today, places, banners }: Props) {
    const [open, setOpen] = useState<Row | 'new' | null>(null);
    const [gone, setGone] = useState<Row | null>(null);
    const sum = { views: banners.reduce((all, one) => all + one.views, 0), clicks: banners.reduce((all, one) => all + one.clicks, 0) };
    const live = banners.filter((one) => one.state === 'live').length;
    const stay = { preserveScroll: true };
    return (
        <>
            <Head title="Banners of SRE" />
            <PageTitle title="Banners of SRE" actions={<><ButtonLink href="/admin/adverts" look="line">Adverts of businesses</ButtonLink><Button onClick={() => setOpen('new')}><Plus size={19} aria-hidden />Add a banner</Button></>}>Pictures with a link that you put on the site yourself. The first one in the list shows first.</PageTitle>
            <KpiGrid items={[
                { label: 'Showing now', value: formatNumber(live), note: `Of ${formatNumber(banners.length)}`, tone: live > 0 ? 'good' : 'plain' }, { label: 'Seen', value: formatNumber(sum.views), note: 'Last 30 days', tone: 'plain' },
                { label: 'Pressed', value: formatNumber(sum.clicks), note: 'Last 30 days', tone: 'plain' }, { label: 'Pressed of 100 seen', value: rate(sum), note: 'All banners', tone: 'plain' },
            ]} />
            <Card title="All banners">
                {banners.length === 0 ? <Empty title="No banners yet">Press Add a banner. Until then, adverts of local businesses show alone.</Empty> : <ul>{banners.map((one, at) => {
                    const [tone, word] = states[one.state] ?? ['plain', one.state];
                    return (
                        <li key={one.id} className="grid gap-4 border-t border-line py-4 first:border-0 first:pt-0 md:grid-cols-[13rem_1fr_auto] md:items-start">
                            {one.picture ? <img src={one.picture} alt={one.title} className="max-h-32 w-full rounded-control border border-line bg-canvas object-contain" /> : <span className="h-20 rounded-control bg-canvas" />}
                            <div className="min-w-0 wrap-anywhere">
                                <p className="flex flex-wrap items-center gap-2"><strong className="text-lg">{one.business}</strong><Badge tone={tone}>{word}</Badge></p>
                                <p>{one.title}</p>
                                <p className="text-ink-soft">{places.filter((place) => one.places.includes(place.value)).map((place) => place.label).join('. ')}</p>
                                <p className="text-ink-soft">{days(one)}</p>
                                <p className="mt-1">Seen <strong>{formatNumber(one.views)}</strong>, pressed <strong>{formatNumber(one.clicks)}</strong> <span className="text-ink-soft">in 30 days</span></p>
                                <a href={one.link} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">{one.link}</a>
                            </div>
                            <div className="flex flex-wrap items-center gap-2 md:w-52 md:justify-end">
                                <Toggle on={one.on} label={`Show ${one.business}`} onChange={(on) => router.put(`/admin/adverts/banners/${one.id}/on`, { on }, stay)} />
                                <Button look="line" className="px-3" aria-label={`Move ${one.business} up`} disabled={at === 0} onClick={() => router.put(`/admin/adverts/banners/${one.id}/move`, { up: true }, stay)}><ArrowUp size={18} aria-hidden /></Button>
                                <Button look="line" className="px-3" aria-label={`Move ${one.business} down`} disabled={at === banners.length - 1} onClick={() => router.put(`/admin/adverts/banners/${one.id}/move`, { up: false }, stay)}><ArrowDown size={18} aria-hidden /></Button>
                                <Button look="line" className="max-md:flex-1" aria-label={`Change ${one.business}`} onClick={() => setOpen(one)}>Change</Button>
                                <Button look="line" className="max-md:flex-1" aria-label={`Delete ${one.business}`} onClick={() => setGone(one)}>Delete</Button>
                            </div>
                        </li>
                    );
                })}</ul>}
            </Card>
            <p className="mt-4 text-ink-soft">An advert that a local business paid for always comes first in its own place. A banner fills the place when nobody bought it. In the search the first banner stands after 6 homes, and the next ones after 12 and 18.</p>
            <Dialog title={open === 'new' ? 'Add a banner' : 'Change the banner'} open={open !== null} onClose={() => setOpen(null)}>{open !== null && <Edit key={open === 'new' ? 0 : open.id} row={open === 'new' ? null : open} places={places} today={today} done={() => setOpen(null)} />}</Dialog>
            <Dialog title="Delete this banner?" open={gone !== null} onClose={() => setGone(null)}>{gone && <><p>{gone.business} leaves the site at once, with its picture and its numbers. This cannot be undone. To stop it for some time, switch it off.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGone(null)}>Keep it</Button><Button onClick={() => router.delete(`/admin/adverts/banners/${gone.id}`, { ...stay, onSuccess: () => setGone(null) })}>Delete</Button></div></>}</Dialog>
        </>
    );
}

function Edit({ row, places, today, done }: { row: Row | null; places: Place[]; today: string; done: () => void }) {
    const form = useForm<{ business: string; title: string; link: string; places: string[]; starts_on: string; ends_on: string; is_on: boolean; picture: File | null }>({ business: row?.business ?? '', title: row?.title ?? '', link: row?.link ?? 'https://', places: row?.places ?? [], starts_on: row?.starts ?? '', ends_on: row?.ends ?? '', is_on: row?.on ?? true, picture: null });
    const { data, errors } = form;
    const text = (key: 'business' | 'title' | 'link' | 'starts_on' | 'ends_on') => ({ value: data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const flip = (place: string) => form.setData('places', data.places.includes(place) ? data.places.filter((one) => one !== place) : [...data.places, place]);
    const send = (event: FormEvent) => {
        event.preventDefault();
        form.transform((now) => ({ ...now, starts_on: now.starts_on || null, ends_on: now.ends_on || null, is_on: now.is_on ? 1 : 0 }) as unknown as typeof now);
        form.post(row ? `/admin/adverts/banners/${row.id}` : '/admin/adverts/banners', { forceFormData: true, preserveScroll: true, onSuccess: done });
    };
    return (
        <form className="space-y-4" onSubmit={send} noValidate>
            <TextField label="Business name" required maxLength={80} help="Only HQ sees it" {...text('business')} />
            <TextField label="What the picture says" required maxLength={120} help="For people who cannot see it. Such as: Need an electrician? Call today" {...text('title')} />
            <TextField label="Link" type="url" required maxLength={300} help="Opens in a new window" {...text('link')} />
            <fieldset><legend className="mb-1.5 font-medium">Where does it show?</legend><div className="grid gap-2">{places.map((place) => <label key={place.value} className="flex min-h-14 cursor-pointer items-center gap-3 rounded-control border border-line-strong px-3.5 py-2 hover:bg-canvas"><input type="checkbox" aria-label={place.label} checked={data.places.includes(place.value)} onChange={() => flip(place.value)} className="size-6 shrink-0 accent-action" /><span><span className="block font-medium">{place.label}</span><span className="block text-sm text-ink-soft">{place.size}</span></span></label>)}</div>{errors.places && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.places}</p>}</fieldset>
            <FileField label={row ? 'A new picture, if you like' : 'Picture'} required={!row} help="JPG, PNG or WebP, up to 10 MB" accept="image/jpeg,image/png,image/webp" file={data.picture} onChange={(file) => form.setData('picture', file)} error={errors.picture} />
            <div className="grid gap-3 sm:grid-cols-2"><TextField future label="First day" type="date" help="Empty: from now on" {...text('starts_on')} /><TextField future label="Last day" type="date" min={data.starts_on || today} help="Empty: without an end" {...text('ends_on')} /></div>
            <div className="flex min-h-12 items-center justify-between gap-3"><span className="font-medium">Show it on these days</span><Toggle on={data.is_on} label="Show it on these days" onChange={(on) => form.setData('is_on', on)} /></div>
            <Button type="submit" busy={form.processing} busyText={sending(form.progress)} className="w-full">{row ? 'Save' : 'Add the banner'}</Button>
        </form>
    );
}
