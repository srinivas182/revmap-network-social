import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { ChevronRight, Download, Megaphone, Phone, Plus, Search, Upload, UsersRound } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { ContactForm } from './form';
import { ImportContacts } from './import';
import type { Choices, Row, Whole } from './parts';
import { ContactWhole } from './whole';

type Props = Choices & {
    search: string; tag: string | null; agent: number | null; hasAgency: boolean; people: Row[]; found: number; older: string | null; newer: string | null; tags: { label: string; value: number }[]; byAgent: { label: string; value: number }[]; missing: { total: number; some: { name: string; from: string }[] };
    counts: { total: number; may: number; birthdays: number; dates: number; fresh: number; ask: number; nobody: number }; opened: Whole | null; hasCampaigns: boolean; hasTasks: boolean; mayExport: boolean; isWork: boolean;
};

/** Everyone the agency knows: from its CRM, from its leads, and by hand. */
export default function Contacts(props: Props) {
    const { search, tag, agent, team, people, found, older, newer, counts, tags, byAgent, missing, opened, hasCampaigns, hasTasks, mayExport, isWork } = props;
    const isNew = usePage().url.includes('new=1');
    const [words, setWords] = useState(search);
    const [one, setOne] = useState<Whole | null>(opened);
    const [form, setForm] = useState<'new' | 'change' | 'import' | null>(isNew ? 'new' : null);
    const go = (next: Record<string, string | number | null>) => { const all = { search: words.trim() || null, tag, agent, ...next }; router.get('/contacts', Object.fromEntries(Object.entries(all).filter(([, value]) => value !== null)) as Record<string, string | number>, { preserveScroll: true, preserveState: true }); };
    const show = (id: number) => void fetch(`/contacts/${id}`, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<Whole>) : null)).then((answer) => answer && setOne(answer)).catch(() => undefined);
    const close = () => { setOne(null); setForm(null); if (/open=|new=/.test(window.location.search)) window.history.replaceState(window.history.state, '', '/contacts'); };
    const saved = () => { setForm(null); if (one) show(one.id); };
    const agents = Object.entries(team);
    const isEmpty = counts.total === 0;
    return (
        <>
            <Head title="Contacts" />
            <PageTitle title="Contacts" actions={<>{hasCampaigns && <ButtonLink look="line" href="/campaigns"><Megaphone size={18} aria-hidden />Campaigns</ButtonLink>}<Button look="line" onClick={() => setForm('import')}><Upload size={18} aria-hidden />{isWork ? 'From your CRM' : 'From a file'}</Button><Button onClick={() => setForm('new')}><Plus size={18} aria-hidden />New contact</Button></>}>{props.hasAgency && agents.length === 0 ? 'The people you look after.' : 'Everyone you know, in one place.'}</PageTitle>
            {isEmpty ? <Card><Empty title="Bring your contacts" icon={UsersRound}>{isWork ? 'Export them from your CRM and choose the file here. Names, tags, birthdays and dates come with them.' : 'Add the people you know, one by one or from a file of your phone or email. You see the same people in every role you have, and nobody else sees them.'}</Empty><div className="mb-4 flex flex-wrap justify-center gap-2.5">{!isWork && <Button onClick={() => setForm('new')}><Plus size={18} aria-hidden />New contact</Button>}<Button look={isWork ? 'action' : 'line'} onClick={() => setForm('import')}><Upload size={18} aria-hidden />Choose the file</Button></div></Card> : <>
                <KpiGrid items={[
                    { label: 'Contacts', value: formatNumber(counts.total), note: `${formatNumber(counts.fresh)} new in 28 days`, tone: 'plain' },
                    { label: 'May get campaigns', value: formatNumber(counts.may), note: counts.ask > 0 ? `${formatNumber(counts.ask)} not known yet` : 'Everyone is clear', tone: counts.may > 0 ? 'good' : 'warn' },
                    { label: 'With a birthday', value: formatNumber(counts.birthdays), note: `${Math.round((counts.birthdays / counts.total) * 100)}% of all`, tone: 'plain' },
                    { label: 'Bought or sold', value: formatNumber(counts.dates), note: 'With the date', tone: 'plain' },
                ]} />
                <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.9fr_1fr] xl:items-start xl:gap-5">
                    <Card>
                        <form role="search" onSubmit={(event) => { event.preventDefault(); go({}); }} className="flex flex-wrap gap-2.5">
                            <div className="flex min-w-0 flex-1 basis-60 items-center gap-2 rounded-control bg-canvas px-3"><Search size={18} aria-hidden className="shrink-0 text-ink-soft" /><input type="search" aria-label="Find a contact" placeholder="Name, email, number or suburb" value={words} onChange={(event) => setWords(event.target.value)} className="min-h-11 min-w-0 flex-1 bg-transparent outline-none" /></div>
                            {agents.length > 1 && <select aria-label="Agent" value={agent ?? ''} onChange={(event) => go({ agent: event.target.value || null })} className="min-h-11 rounded-control border border-line bg-surface px-3 max-sm:flex-1"><option value="">Every agent</option>{agents.map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select>}
                            <Button type="submit">Search</Button>
                        </form>
                        <div role="group" aria-label="Tag" className="-mx-1 my-3 flex gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:none] sm:flex-wrap">{[{ label: 'All', value: counts.total }, ...tags].map((item) => { const on = item.label === 'All' ? tag === null : tag === item.label; return <button key={item.label} type="button" aria-pressed={on} onClick={() => go({ tag: item.label === 'All' ? null : item.label })} className={`flex min-h-11 shrink-0 items-center gap-2 rounded-pill border px-3.5 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{item.label}<span className={`text-sm ${on ? '' : 'text-ink-soft'}`}>{formatNumber(item.value)}</span></button>; })}</div>
                        <p className="sr-only" aria-live="polite">{found} contacts</p>
                        {people.length === 0 ? <p className="border-t border-line py-10 text-center text-ink-soft">Nobody found. Try fewer words.</p> : <ul>{people.map((item) => (
                            <li key={item.id} className="flex items-center gap-1 border-t border-line">
                                <button type="button" onClick={() => show(item.id)} className="group flex min-h-16 min-w-0 flex-1 items-center gap-3 py-2 text-left">
                                    <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-pill bg-action-soft font-semibold text-action-dark">{item.name.slice(0, 1).toUpperCase()}</span>
                                    <span className="min-w-0 flex-1"><strong className="block truncate font-semibold group-hover:text-action-dark">{item.name}</strong><span className="block truncate text-sm text-ink-soft">{[item.suburb, item.email ?? item.phone].filter(Boolean).join(', ')}</span></span>
                                    <span className="hidden w-44 flex-wrap justify-end gap-1.5 md:flex">{item.tags.slice(0, 2).map((word) => <Badge key={word} tone="info">{word}</Badge>)}</span>
                                    {agents.length > 1 && <span className="hidden w-28 truncate text-right text-sm text-ink-soft lg:block">{item.agent ?? 'Nobody'}</span>}
                                </button>
                                {item.phone ? <a href={`tel:${item.phone}`} aria-label={`Call ${item.name}`} className="grid size-11 shrink-0 place-items-center rounded-pill text-action-dark hover:bg-action-soft"><Phone size={18} aria-hidden /></a> : <span className="size-11 shrink-0" />}
                            </li>))}</ul>}
                        {(older || newer) && <nav aria-label="More contacts" className="flex justify-between gap-3 border-t border-line pt-3">{newer ? <Link href={newer} preserveState className="flex min-h-11 items-center font-semibold text-action-dark">Back</Link> : <span />}{older && <Link href={older} preserveState className="flex min-h-11 items-center gap-1 font-semibold text-action-dark">Next 50<ChevronRight size={17} aria-hidden /></Link>}</nav>}
                    </Card>
                    <div className="grid gap-4 *:min-w-0 xl:gap-5">
                        {missing.total > 0 && <Card title="From your leads"><p className="text-ink-soft">{missing.total === 1 ? '1 person wrote to you and is not in your contacts yet.' : `${formatNumber(missing.total)} people wrote to you and are not in your contacts yet.`}</p><ul className="my-3">{missing.some.map((item, at) => <li key={at} className="flex justify-between gap-3 border-t border-line py-2 text-sm"><strong className="truncate font-semibold">{item.name}</strong><span className="truncate text-ink-soft">{item.from}</span></li>)}</ul><Button look="line" className="w-full" onClick={() => router.post('/contacts/known', {}, { preserveScroll: true })}><Plus size={18} aria-hidden />Add {missing.total === 1 ? 'this person' : `all ${formatNumber(missing.total)}`}</Button></Card>}
                        {tags.length > 0 && <Card title="By tag"><RankBars items={tags.slice(0, 7)} /></Card>}
                        {byAgent.length > 1 && <Card title="By agent"><RankBars items={byAgent} /></Card>}
                        {mayExport && <a href="/contacts/file" className="flex min-h-11 items-center justify-center gap-2 font-medium text-action-dark hover:underline"><Download size={18} aria-hidden />Download my contacts</a>}
                    </div>
                </div>
            </>}
            <Dialog title={form === 'change' ? 'Change contact' : 'New contact'} open={form === 'new' || form === 'change'} onClose={() => (form === 'change' ? setForm(null) : close())}>{(form === 'new' || form === 'change') && <ContactForm one={form === 'change' ? (one ?? undefined) : undefined} choices={props} done={form === 'change' ? saved : close} />}</Dialog>
            <Dialog title="Contacts from your CRM" open={form === 'import'} onClose={() => setForm(null)}>{form === 'import' && <ImportContacts done={() => setForm(null)} />}</Dialog>
            <Dialog title={one?.name ?? ''} open={one !== null && form === null} onClose={() => { if (form === null) close(); }}>{one && form === null && <ContactWhole key={one.id} one={one} choices={props} put={setOne} change={() => setForm('change')} close={close} tasks={hasTasks} />}</Dialog>
        </>
    );
}
