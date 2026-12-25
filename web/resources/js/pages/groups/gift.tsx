import { HeartHandshake, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatMoney } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

type Found = { id: number; name: string; suburb: string | null; aim: string | null; raised: number };
type Gift = { group: number; name: string; slug: string; shows: 'total' | 'name' | 'private'; status: string; given: number; raised: number };
type Answer = { open: boolean; cents: number; gift: Gift | null; groups: Found[] };

const ways = [['total', 'Name and live total'], ['name', 'Only the name'], ['private', 'Nobody sees it']] as const;
/** What stands on the page of the home, in the same words as there. */
export const helps = (name: string, raised: number | null) => `This home helps ${name}.${raised !== null && raised > 0 ? ` ${formatMoney(raised)} raised so far.` : ''}`;

/** On the page of a sale: the seller picks a group, and SRE gives it a sum when the home is sold. */
export function GiftCard({ home }: { home: number }) {
    const [all, setAll] = useState<Answer | null>(null);
    const [open, setOpen] = useState(false);
    const [find, setFind] = useState('');
    const [picked, setPicked] = useState<Found | null>(null);
    const [shows, setShows] = useState<Gift['shows']>('total');
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => { void fetch(`/sell/homes/${home}/gift?find=${encodeURIComponent(find)}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((one) => (one.ok ? one.json() : null)).then((one: Answer | null) => one && setAll(one)).catch(() => undefined); }, find === '' ? 0 : 300);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [home, find]);
    if (all === null || (all.gift === null && !all.open)) return null;
    const { gift, cents } = all;
    const start = () => { setPicked(gift ? { id: gift.group, name: gift.name, suburb: null, aim: null, raised: gift.raised } : null); setShows(gift?.shows ?? 'total'); setWrong(null); setFind(''); setOpen(true); };
    const save = async (group: number | null) => { setBusy(true); const sent = await sendForm<Answer>(`/sell/homes/${home}/gift`, { group, shows }); setBusy(false); if (sent.ok) { setAll(sent.answer); setOpen(false); } else setWrong(Object.values(sent.errors)[0] ?? null); };
    return (
        <Card title="Your home can help">
            {gift === null ? <><p className="flex gap-3"><HeartHandshake size={24} aria-hidden className="shrink-0 text-good" />Pick a charity or your own club. When your home is sold, SRE gives it {formatMoney(cents)}. You pay nothing.</p><Button className="mt-4 w-full" onClick={start}>Pick who it helps</Button></>
                : <><p className="text-lg font-semibold"><a href={`/groups/${gift.slug}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center hover:underline">{gift.name}</a></p><p>{gift.status === 'given' ? `Your home gave ${formatMoney(gift.given)}. Thank you.` : gift.status === 'pending' ? `Your home is sold. ${formatMoney(cents)} is on its way.` : gift.status === 'none' ? 'No money came in for this home, so nothing was given.' : `Gets ${formatMoney(cents)} from SRE when your home is sold.`}</p><p className="mt-1 text-ink-soft">{ways.find(([key]) => key === gift.shows)?.[1]}</p>{gift.status === 'chosen' && all.open && <Button look="line" className="mt-4 w-full" onClick={start}>Change</Button>}</>}
            <Dialog title="Who does your home help?" open={open} onClose={() => setOpen(false)}>
                <div className="grid gap-4">
                    {picked === null ? <>
                        <TextField label="Find a charity, club or school" value={find} onChange={(event) => setFind(event.target.value)} />
                        {all.groups.length === 0 ? <p className="flex items-center gap-3 rounded-control bg-canvas px-4 py-3"><Search size={20} aria-hidden className="shrink-0" />Nothing with that name yet.</p> : <ul className="grid gap-2">{all.groups.map((one) => <li key={one.id}><button type="button" onClick={() => setPicked(one)} className="min-h-14 w-full rounded-control border border-line-strong px-4 py-2.5 text-left hover:bg-canvas"><strong className="block font-semibold">{one.name}</strong><span className="text-ink-soft">{[one.suburb, one.aim].filter(Boolean).join(', ')}</span></button></li>)}</ul>}
                    </> : <>
                        <div className="flex items-center justify-between gap-3 rounded-control bg-good-soft px-4 py-2"><strong className="font-semibold">{picked.name}</strong><button type="button" onClick={() => setPicked(null)} className="min-h-11 font-medium text-action-dark underline">Another one</button></div>
                        <fieldset className="grid gap-2"><legend className="mb-2 font-semibold">What people see</legend>{ways.map(([key, label]) => <label key={key} className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-control border px-4 ${shows === key ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="radio" name="shows" checked={shows === key} onChange={() => setShows(key)} className="size-5 accent-action" />{label}</label>)}</fieldset>
                        <p className="rounded-control bg-canvas px-4 py-3">{shows === 'private' ? 'Your page says nothing about it. The group still gets the money.' : helps(picked.name, shows === 'total' ? picked.raised : null)}</p>
                        {wrong && <Notice tone="bad">{wrong}</Notice>}
                        <div className="grid grid-cols-2 gap-2.5">{gift ? <Button look="line" busy={busy} onClick={() => void save(null)}>Help nobody</Button> : <Button look="line" onClick={() => setOpen(false)}>Not now</Button>}<Button busy={busy} onClick={() => void save(picked.id)}>Save</Button></div>
                        <p className="text-sm text-ink-soft">SRE gives this from its own part, after the sale is sure and your package is paid. It is never more than a part of what SRE keeps from your home.</p>
                    </>}
                </div>
            </Dialog>
        </Card>
    );
}
