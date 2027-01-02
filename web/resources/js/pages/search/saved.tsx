import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FileText, FolderPlus, Heart, Lock, Search, StickyNote, Trash2, UserPlus, Users } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { CostTable } from '@/pages/tools/cost-table';
import { CompareTray } from './compare-tray';
import { HomeCard } from './home-card';
import type { Card as Home } from './types';

type Saved = { id: number; listing: number; note: string | null; by: string | null; card: Home | null };
type Folder = { id: number; name: string; about: string | null; mine: boolean; level: string; paused: boolean; until: string | null; over: boolean; owner: string; people: { id: number; name: string }[]; link: string | null; notes: number; files: number; homes: Saved[] };
type Search = { id: number; name: string; often: string; link: string; new: number; sentAt: string | null };
const views = [['folders', 'Folders'], ['homes', 'All homes'], ['searches', 'Searches']] as const;
type View = (typeof views)[number][0];
const kinds = [['all', 'All folders'], ['mine', 'My folders'], ['shared', 'Shared']] as const;

/** Folders first, each on one card. Homes, searches and costs have a place of their own, so the page stays short. */
export default function SavedPage({ folders, searches, often, invited }: { invited: { id: number; folder: string; by: string }[]; folders: Folder[]; searches: Search[]; often: Record<string, string> }) {
    const { sums } = (usePage().props as unknown as { tools: { checks: boolean; sums: boolean } }).tools;
    const [view, setView] = useState<View>('folders');
    const [kind, setKind] = useState<(typeof kinds)[number][0]>('all');
    const [find, setFind] = useState('');
    const [adding, setAdding] = useState(false);
    // The same home can lie in two folders.
    const cards = [...new Map(folders.flatMap((folder) => folder.homes).flatMap((one) => (one.card ? [[one.card.id, one.card] as const] : []))).values()];
    const isShared = (one: Folder) => !one.mine || one.people.length > 0;
    const words = find.trim().toLowerCase();
    const shown = folders.filter((one) => (kind === 'all' || (kind === 'mine' ? one.mine : isShared(one))) && (words === '' || `${one.name} ${one.about ?? ''} ${one.homes.map((home) => home.card?.address ?? '').join(' ')}`.toLowerCase().includes(words)));
    const count: Record<View, number> = { folders: folders.length, homes: cards.length, searches: searches.length };
    return (
        <>
            <Head title="Saved" />
            <PageTitle title="Saved" actions={<><Button look="line" onClick={() => setAdding(true)}><FolderPlus size={19} aria-hidden />New folder</Button><ButtonLink href="/search"><Search size={19} aria-hidden />Search</ButtonLink></>}>Homes you like, in folders that you can share.</PageTitle>
            {invited.map((one) => <section key={one.id} className="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-action-soft px-4 py-3 sm:px-5"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{one.by} shares a folder with you</strong>{one.folder}</p><Button onClick={() => router.post(`/saved/invited/${one.id}`)}>Open the folder</Button></section>)}
            <KpiGrid items={[
                { label: 'Homes', value: String(cards.length), note: `In ${folders.length} ${folders.length === 1 ? 'folder' : 'folders'}`, tone: 'plain' }, { label: 'Shared', value: String(folders.filter(isShared).length), note: 'Folders with others', tone: 'plain' },
                { label: 'Documents', value: String(folders.reduce((sum, one) => sum + one.files, 0)), note: 'Only for who may see them', tone: 'plain' }, { label: 'New homes', value: String(searches.reduce((sum, one) => sum + one.new, 0)), note: `From ${searches.length} ${searches.length === 1 ? 'search' : 'searches'}, in 7 days`, tone: 'good' },
            ]} />
            <div role="tablist" aria-label="Saved" className="mb-4 flex gap-1 overflow-x-auto border-b border-line [scrollbar-width:none]">{views.map(([key, label]) => <button key={key} type="button" role="tab" aria-selected={view === key} onClick={() => setView(key)} className="min-h-12 shrink-0 border-b-3 border-transparent px-3 font-semibold text-ink-soft sm:px-4 hover:text-ink aria-selected:border-action aria-selected:text-action-dark">{label} <span className="font-normal">{count[key]}</span></button>)}</div>
            {view === 'folders' && (folders.length === 0 ? <Card><Empty title="No homes yet">Press the heart on a home to keep it here.</Empty></Card> : <>
                <div className="mb-4 flex flex-wrap items-center gap-2.5"><div className="relative w-full sm:w-72"><Search size={18} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft" /><input type="search" aria-label="Find a folder or an address" placeholder="Find a folder or an address" value={find} onChange={(event) => setFind(event.target.value)} className="min-h-11 w-full rounded-control border border-line-strong bg-surface pr-3 pl-10" /></div>{kinds.map(([key, label]) => <button key={key} type="button" aria-pressed={kind === key} onClick={() => setKind(key)} className="min-h-11 rounded-pill border border-line-strong bg-surface px-4 font-medium hover:bg-canvas aria-pressed:border-action aria-pressed:bg-action aria-pressed:text-white">{label}</button>)}</div>
                {shown.length === 0 ? <Card><Empty title="No folder found">Try another word.</Empty></Card> : <ul className="grid gap-4 *:min-w-0 sm:grid-cols-2 xl:grid-cols-3">{shown.map((one) => <li key={one.id}><FolderCard folder={one} /></li>)}</ul>}
            </>)}
            {view === 'homes' && <div className="grid gap-5">{cards.length === 0 ? <Card><Empty title="No homes yet">Press the heart on a home to keep it here.</Empty></Card> : <ul className="grid gap-5 *:min-w-0 sm:grid-cols-2 xl:grid-cols-3">{cards.map((one) => <li key={one.id}><HomeCard home={one} saved onRemoved={() => router.reload()} /></li>)}</ul>}{sums && <CostTable homes={cards} />}<CompareTray /></div>}
            {view === 'searches' && <Card title="My searches">{searches.length === 0 ? <Empty title="No searches yet">Search for a home, then press Alert me.</Empty> : <ul>{searches.map((one) => <li key={one.id} className="grid gap-x-4 gap-y-2 border-t border-line py-3 first:border-0 first:pt-0 sm:grid-cols-[1fr_190px_auto] sm:items-end"><div><Link href={one.link} className="inline-flex min-h-11 items-center gap-2 text-lg font-semibold text-action-dark hover:underline">{one.name}{one.new > 0 && <Badge tone="good">{one.new} new</Badge>}</Link><p className="text-ink-soft">{one.sentAt ? `Last email ${formatDateTime(one.sentAt)}` : 'No email yet'}</p></div><SelectField label="Email me" aria-label={`Email me about ${one.name}`} options={Object.entries(often).map(([value, label]) => ({ value, label }))} value={one.often} onChange={(event) => router.put(`/saved/searches/${one.id}`, { often: event.target.value }, { preserveScroll: true })} /><Button look="line" aria-label={`Remove ${one.name}`} onClick={() => router.delete(`/saved/searches/${one.id}`, { preserveScroll: true })}><Trash2 size={18} aria-hidden />Remove</Button></li>)}</ul>}</Card>}
            <Dialog title="New folder" open={adding} onClose={() => setAdding(false)}><NewFolder done={() => setAdding(false)} /></Dialog>
        </>
    );
}

/** What lies in a folder, who sees it, and one press to each part of it. */
function FolderCard({ folder }: { folder: Folder }) {
    const photos = folder.homes.flatMap((one) => one.card?.photos[0] ?? []).slice(0, 3);
    const at = `/saved/folders/${folder.id}`;
    const runs = folder.level === 'owner' || folder.level === 'manage';
    const state = !folder.mine ? { Icon: Users, words: `From ${folder.owner}` } : folder.people.length === 0 ? { Icon: Lock, words: 'Private, only you' } : folder.paused || folder.over ? { Icon: Lock, words: 'Closed for the others' } : { Icon: Users, words: `Shared with ${folder.people.length}` };
    const parts = [['notes', StickyNote, 'Notes', folder.notes], ['files', FileText, 'Documents', folder.files], ...(runs ? [['people', UserPlus, 'People', folder.people.length]] : [])] as [string, typeof Users, string, number][];
    return (
        <article className="relative flex h-full flex-col overflow-hidden rounded-card border border-line bg-surface transition hover:shadow-[0_10px_24px_#0f1b2d1f]">
            <div aria-hidden className={`grid h-36 gap-0.5 bg-canvas ${photos.length > 1 ? 'grid-cols-[2fr_1fr]' : ''}`}>{photos.length === 0 ? <span className="grid place-items-center text-ink-soft"><Heart size={30} /></span> : <><img src={photos[0]} alt="" loading="lazy" className="size-full min-h-0 object-cover" />{photos.length > 1 && <span className="grid min-h-0 gap-0.5">{photos.slice(1).map((one) => <img key={one} src={one} alt="" loading="lazy" className="size-full min-h-0 object-cover" />)}</span>}</>}</div>
            <div className="flex flex-1 flex-col p-4">
                <h2 className="text-lg font-bold wrap-anywhere"><Link href={at} className="after:absolute after:inset-0">{folder.name}</Link></h2>
                {folder.about && <p className="line-clamp-2 text-ink-soft">{folder.about}</p>}
                <p className="mt-1 mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-ink-soft"><span className="flex items-center gap-1.5"><state.Icon size={16} aria-hidden />{state.words}</span><span>{folder.homes.length} {folder.homes.length === 1 ? 'home' : 'homes'}</span></p>
                <ul className="relative z-10 mt-auto flex gap-1.5 border-t border-line pt-3">{parts.map(([key, Icon, label, many]) => <li key={key} className="flex-auto"><Link href={`${at}?tab=${key}`} className="flex min-h-11 items-center justify-center gap-1 rounded-control bg-canvas px-1.5 text-sm font-medium hover:bg-action-soft hover:text-action-dark"><Icon size={16} aria-hidden className="shrink-0" />{label}{many > 0 && <strong>{many}</strong>}</Link></li>)}</ul>
            </div>
        </article>
    );
}

function NewFolder({ done }: { done: () => void }) {
    const form = useForm({ name: '', about: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/saved/folders', { preserveScroll: true, onSuccess: done }); }}><TextField label="Name" placeholder="Such as Near Mum" required maxLength={60} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><TextField label="What is it for?" placeholder="Such as Homes to see in January" maxLength={200} value={form.data.about} onChange={(event) => form.setData('about', event.target.value)} error={form.errors.about} /><Button type="submit" busy={form.processing} className="w-full">Add folder</Button></form>;
}
