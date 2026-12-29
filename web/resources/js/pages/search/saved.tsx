import { copyText } from '@/lib/copy';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeftRight, Copy, FolderPlus, Search, Trash2, Users } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { CostTable } from '@/pages/tools/cost-table';
import { HomeCard } from './home-card';
import type { Card as Home } from './types';

type Saved = { id: number; listing: number; note: string | null; by: string | null; card: Home | null };
type Folder = { id: number; name: string; mine: boolean; owner: string; people: { id: number; name: string }[]; link: string | null; homes: Saved[] };
type Search = { id: number; name: string; often: string; link: string; new: number; sentAt: string | null };

export default function SavedPage({ folders, searches, often }: { folders: Folder[]; searches: Search[]; often: Record<string, string> }) {
    const { checks, sums } = (usePage().props as unknown as { tools: { checks: boolean; sums: boolean } }).tools;
    const [adding, setAdding] = useState(false);
    const [sharing, setSharing] = useState<Folder | null>(null);
    const [noting, setNoting] = useState<Saved | null>(null);
    const homes = folders.flatMap((folder) => folder.homes);
    // The same home can lie in two folders.
    const cards = [...new Map(homes.flatMap((one) => (one.card ? [[one.card.id, one.card] as const] : []))).values()];
    const shared = sharing ? folders.find((one) => one.id === sharing.id) ?? null : null;
    return (
        <>
            <Head title="Saved" />
            <PageTitle title="Saved" actions={<><Button look="line" onClick={() => setAdding(true)}><FolderPlus size={19} aria-hidden />New folder</Button><ButtonLink href="/search"><Search size={19} aria-hidden />Search</ButtonLink></>}>Homes you like, and searches that watch for new ones.</PageTitle>
            <KpiGrid items={[
                { label: 'Homes', value: String(homes.length), note: 'In your folders', tone: 'plain' }, { label: 'Searches', value: String(searches.length), note: `${searches.filter((one) => one.often !== 'never').length} send emails`, tone: 'plain' },
                { label: 'New homes', value: String(searches.reduce((sum, one) => sum + one.new, 0)), note: 'In 7 days', tone: 'good' }, { label: 'Shared', value: String(folders.filter((one) => !one.mine || one.people.length > 0).length), note: 'Folders with others', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                <Card title="My searches">{searches.length === 0 ? <Empty title="No searches yet">Search for a home, then press Alert me.</Empty> : <ul>{searches.map((one) => <li key={one.id} className="grid gap-x-4 gap-y-2 border-t border-line py-3 first:border-0 first:pt-0 sm:grid-cols-[1fr_190px_auto] sm:items-end"><div><Link href={one.link} className="inline-flex min-h-11 items-center gap-2 text-lg font-semibold text-action-dark hover:underline">{one.name}{one.new > 0 && <Badge tone="good">{one.new} new</Badge>}</Link><p className="text-ink-soft">{one.sentAt ? `Last email ${formatDateTime(one.sentAt)}` : 'No email yet'}</p></div><SelectField label="Email me" aria-label={`Email me about ${one.name}`} options={Object.entries(often).map(([value, label]) => ({ value, label }))} value={one.often} onChange={(event) => router.put(`/saved/searches/${one.id}`, { often: event.target.value }, { preserveScroll: true })} /><Button look="line" aria-label={`Remove ${one.name}`} onClick={() => router.delete(`/saved/searches/${one.id}`, { preserveScroll: true })}><Trash2 size={18} aria-hidden />Remove</Button></li>)}</ul>}</Card>
                {sums && <CostTable homes={cards} />}
                {folders.length === 0 && <Card title="My homes"><Empty title="No homes yet">Press the heart on a home to keep it here.</Empty></Card>}
                {folders.map((folder) => (
                    <Card key={folder.id} title={folder.name} note={folder.mine ? (folder.people.length > 0 ? `with ${folder.people.map((one) => one.name.split(' ')[0]).join(', ')}` : undefined) : `from ${folder.owner}`}>
                        <div className="mb-4 flex flex-wrap gap-2.5">{checks && folder.homes.filter((one) => one.card).length > 1 && <ButtonLink look="line" href={`/compare?homes=${folder.homes.filter((one) => one.card).slice(0, 4).map((one) => one.listing).join(',')}`}><ArrowLeftRight size={18} aria-hidden />Compare</ButtonLink>}{folder.mine && <Button look="line" onClick={() => setSharing(folder)}><Users size={18} aria-hidden />Share</Button>}<Button look="line" onClick={() => { if (window.confirm(folder.mine ? `Remove ${folder.name} and the homes in it?` : `Leave ${folder.name}?`)) router.delete(`/saved/folders/${folder.id}`, { preserveScroll: true }); }}>{folder.mine ? 'Remove folder' : 'Leave'}</Button></div>
                        {folder.homes.length === 0 ? <Empty title="Nothing here yet">Press the heart on a home, or move one here.</Empty> : <ul className="grid gap-5 *:min-w-0 sm:grid-cols-2 xl:grid-cols-3">{folder.homes.map((one) => <li key={one.id} className="flex flex-col">
                            {one.card ? <HomeCard home={one.card} saved onRemoved={() => router.reload()} /> : <div className="grid min-h-48 place-items-center rounded-2xl border border-line bg-canvas p-5 text-center"><p><strong className="block text-lg">This home is no longer listed</strong><span className="text-ink-soft">It was sold privately or taken down.</span></p></div>}
                            <div className="mt-2.5 flex-1">{one.note && <p className="rounded-control bg-canvas px-3.5 py-2.5">“{one.note}”</p>}{folder.people.length > 0 && one.by && <p className="mt-1 text-sm text-ink-soft">Added by {one.by}</p>}</div>
                            <div className="mt-2 flex flex-wrap gap-2">{checks && one.card && <ButtonLink look="line" className="px-3.5" href={`/home-check/${one.listing}`}>My check</ButtonLink>}<Button look="line" className="px-3.5" onClick={() => setNoting(one)}>{one.note ? 'Change note' : 'Add a note'}</Button>{folders.length > 1 && <select aria-label="Move to a folder" value="" onChange={(event) => router.put(`/saved/homes/${one.id}`, { folder: Number(event.target.value) }, { preserveScroll: true })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 font-semibold"><option value="">Move to</option>{folders.filter((other) => other.id !== folder.id).map((other) => <option key={other.id} value={other.id}>{other.name}</option>)}</select>}{!one.card && <Button look="line" className="px-3.5" onClick={() => router.delete(`/saved/homes/${one.id}`, { preserveScroll: true })}>Remove</Button>}</div>
                        </li>)}</ul>}
                    </Card>
                ))}
            </div>
            <Dialog title="New folder" open={adding} onClose={() => setAdding(false)}><NewFolder done={() => setAdding(false)} /></Dialog>
            <Dialog title={shared ? `Share ${shared.name}` : ''} open={shared !== null} onClose={() => setSharing(null)}>{shared?.link && <Share folder={shared} link={shared.link} />}</Dialog>
            <Dialog title="Note" open={noting !== null} onClose={() => setNoting(null)}>{noting && <Note key={noting.id} home={noting} done={() => setNoting(null)} />}</Dialog>
        </>
    );
}

function NewFolder({ done }: { done: () => void }) {
    const form = useForm({ name: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/saved/folders', { preserveScroll: true, onSuccess: done }); }}><TextField label="Name" placeholder="Such as Near Mum" required maxLength={60} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><Button type="submit" busy={form.processing} className="w-full">Add folder</Button></form>;
}

function Note({ home, done }: { home: Saved; done: () => void }) {
    const form = useForm({ note: home.note ?? '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/saved/homes/${home.id}`, { preserveScroll: true, onSuccess: done }); }}><TextField label="Your note" help="Everyone in this folder can read it." maxLength={300} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

function Share({ folder, link }: { folder: Folder; link: string }) {
    const [copied, setCopied] = useState(false);
    return <div className="space-y-4"><p>Send this link to people you trust. They can see the homes, add their own and write notes.</p><code className="block rounded-control bg-canvas p-3.5 text-sm wrap-anywhere">{link}</code><Button className="w-full" onClick={() => copyText(link).then(() => setCopied(true))}><Copy size={18} aria-hidden /><span aria-live="polite">{copied ? 'Copied' : 'Copy the link'}</span></Button>{folder.people.length > 0 && <ul>{folder.people.map((one) => <li key={one.id} className="flex items-center justify-between border-t border-line py-2"><span>{one.name}</span><Button look="line" className="px-3.5" aria-label={`Remove ${one.name}`} onClick={() => router.delete(`/saved/folders/${folder.id}/people/${one.id}`, { preserveScroll: true })}>Remove</Button></li>)}</ul>}</div>;
}
