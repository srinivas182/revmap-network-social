import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, UserSearch } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { answers as words, states, wishData, wishSend, WishFields, type Brief, type WishData } from './parts';

type Client = Brief & { email: string; homes: number; liked: number; waiting: number; fresh: number };
type Props = { clients: Client[]; answers: { id: number; brief: number; name: string; answer: 'yes' | 'maybe' | 'no'; reply: string | null; at: string }[] };

export default function Clients({ clients, answers }: Props) {
    const [adding, setAdding] = useState(false);
    const open = clients.filter((one) => ['new', 'open'].includes(one.status));
    const sum = (key: 'fresh' | 'liked' | 'waiting') => open.reduce((all, one) => all + one[key], 0);
    return (
        <>
            <Head title="My clients" />
            <PageTitle title="My clients" actions={<Button onClick={() => setAdding(true)}><Plus size={19} aria-hidden />Add a client</Button>}>What each client looks for, and the homes you chose for them.</PageTitle>
            {clients.length === 0 ? <Card><div className="flex flex-col items-center py-6 text-center"><span aria-hidden className="grid size-16 place-items-center rounded-pill bg-action-soft text-action-dark"><UserSearch size={30} /></span><h2 className="mt-4 text-xl font-bold">Start with one client</h2><p className="mt-1 max-w-md text-ink-soft">Say what they look for. You see every home that fits, and choose which ones they see.</p><Button className="mt-5" onClick={() => setAdding(true)}>Add my first client</Button></div></Card> : <>
                <KpiGrid items={[
                    { label: 'Clients looking', value: formatNumber(open.length), note: `${formatNumber(clients.filter((one) => one.status === 'bought').length)} bought`, tone: 'plain' }, { label: 'New homes that fit', value: formatNumber(sum('fresh')), note: 'Since you looked last', tone: sum('fresh') ? 'info' : 'plain' },
                    { label: 'Liked', value: formatNumber(sum('liked')), note: 'By your clients', tone: sum('liked') ? 'good' : 'plain' }, { label: 'No answer yet', value: formatNumber(sum('waiting')), note: 'Homes you shared', tone: sum('waiting') ? 'warn' : 'plain' },
                ]} />
                <div className="grid gap-4 xl:grid-cols-[1.6fr_1fr] xl:items-start xl:gap-5">
                    <ul className="grid gap-3.5">{clients.map((one) => <li key={one.id}><Link href={`/clients/${one.id}`} className="block rounded-card border border-line bg-surface p-4 hover:border-action sm:p-5">
                        <span className="flex flex-wrap items-center justify-between gap-2"><strong className="text-lg">{one.name}</strong><span className="flex flex-wrap gap-2">{one.fresh > 0 && <Badge tone="info">{one.fresh} new {one.fresh === 1 ? 'home' : 'homes'}</Badge>}<Badge tone={states[one.status].tone}>{states[one.status].label}</Badge></span></span>
                        <span className="mt-1 block text-ink-soft">{one.wishWords}</span>
                        <span className="mt-3 grid grid-cols-3 gap-2 border-t border-line pt-3">{([['Shared', one.homes], ['Liked', one.liked], ['No answer', one.waiting]] as const).map(([label, value]) => <span key={label}><span className="block text-ink-soft">{label}</span><span className="block text-xl font-bold">{value}</span></span>)}</span>
                    </Link></li>)}</ul>
                    <Card title="Latest answers">{answers.length === 0 ? <p className="text-ink-soft">What your clients say shows here.</p> : <ul>{answers.map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><Link href={`/clients/${one.brief}`} className="block hover:underline"><span className="flex items-center justify-between gap-3"><strong>{one.name}</strong><Badge tone={words[one.answer].tone}>{words[one.answer].label}</Badge></span>{one.reply && <span className="mt-1 block">“{one.reply}”</span>}<span className="text-sm text-ink-soft">{formatDateTime(one.at)}</span></Link></li>)}</ul>}</Card>
                </div></>}
            <Dialog title="Add a client" open={adding} onClose={() => setAdding(false)}><Add /></Dialog>
        </>
    );
}

function Add() {
    const form = useForm<WishData & { name: string; email: string; phone: string }>({ name: '', email: '', phone: '', ...wishData() });
    const text = (key: 'name' | 'email' | 'phone') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...wishSend(now), name: now.name, email: now.email, phone: now.phone || null }) as unknown as typeof now); form.post('/clients', { preserveScroll: true }); }}>
            <TextField label="Name" required maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Email" type="email" required {...text('email')} /><TextField label="Phone" type="tel" required {...text('phone')} /></div>
            <WishFields data={form.data} places={[]} errors={form.errors} set={(change) => form.setData((now) => ({ ...now, ...change }))} />
            <Button type="submit" busy={form.processing} busyText="Sending">Save and invite</Button>
        </form>
    );
}
