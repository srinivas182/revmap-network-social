import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber, formatShortDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Face } from '@/ui/face';
import { TextField } from '@/ui/field';
import { Search } from '@/ui/icons';
import { Under, type Branch, type Node } from './tree';

type Person = Node & { email: string };
type Props = { search: string; found: Person[]; most: Person[]; person: Person | null; above: Person[]; levels: number[]; first: Branch | null };

/** The network as SRE sees it: who stands above a person, and who stands under them. */
export default function AdminNetwork({ search, found, most, person, above, levels, first }: Props) {
    const [typed, setTyped] = useState(search);
    const all = levels.reduce((sum, one) => sum + one, 0);
    const list = search === '' ? most : found;
    return (
        <>
            <Head title="Network tree" />
            <PageTitle title="Network tree" actions={person ? <ButtonLink href="/admin/network" look="line">All members</ButtonLink> : undefined}>Who brought whom. Bonuses go up along these lines.</PageTitle>
            <form role="search" onSubmit={(event) => { event.preventDefault(); router.get('/admin/network', typed.trim() === '' ? {} : { search: typed.trim() }); }} className="mb-4 flex max-w-2xl items-end gap-2.5"><div className="min-w-0 flex-1"><TextField label="Name, email or member code" type="search" value={typed} onChange={(event) => setTyped(event.target.value)} /></div><Button type="submit" className="min-h-12"><Search size={18} aria-hidden />Search</Button></form>
            {person === null ? <Card title={search === '' ? 'Brought the most people' : `Found for “${search}”`}>{list.length === 0 ? <Empty title="Nobody here">{search === '' ? 'Nobody joined through an invitation yet.' : 'Try a part of the name, or the email.'}</Empty> : <ul>{list.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Row person={one} /></li>)}</ul>}</Card> : (
                <div className="grid gap-4 xl:grid-cols-[1fr_20rem] xl:items-start xl:gap-5">
                    <div className="grid min-w-0 gap-4">
                        <Card title="Above them" note={above.length === 0 ? undefined : 'level 1 brought them'}>{above.length === 0 ? <p>Nobody brought {person.name}. They joined by themselves.</p> : <ol>{above.map((one, at) => <li key={one.id} className="flex items-center gap-3 border-t border-line first:border-0"><span className="w-16 shrink-0 text-sm font-semibold text-ink-soft">Level {at + 1}</span><div className="min-w-0 flex-1"><Row person={one} /></div></li>)}</ol>}</Card>
                        <Card title="Under them">
                            <div className="flex items-center gap-4 rounded-2xl bg-[linear-gradient(115deg,#141a26,#0d6efd)] p-4 text-white"><Face person={person} size={54} /><span className="min-w-0"><strong className="block text-lg">{person.name}</strong><span className="block text-white/85">{all === 0 ? 'Brought nobody yet' : `${formatNumber(person.brought)} through their link, ${formatNumber(all)} in all`}</span></span></div>
                            {first && first.people.length > 0 && <div className="net pl-2 [--net-in:1rem] sm:pl-5 sm:[--net-in:2.1rem]"><Under key={person.id} branch={first} parent={person.id} mayWrite={false} base="/admin/network" /></div>}
                        </Card>
                    </div>
                    <div className="grid gap-4">
                        <Card title="The person"><p className="font-semibold">{person.label}</p><p className="wrap-anywhere text-ink-soft">{person.email}</p><p className="text-ink-soft">Joined {formatShortDay(person.at)}</p><ButtonLink href={`/admin/people/${person.id}`} look="line" className="mt-3 w-full">Open the account</ButtonLink></Card>
                        {all > 0 && <Card title="Each level"><RankBars items={levels.map((value, at) => ({ label: `Level ${at + 1}`, value })).filter((one) => one.value > 0)} /></Card>}
                    </div>
                </div>
            )}
        </>
    );
}

function Row({ person }: { person: Person }) {
    return <Link href={`/admin/network?person=${person.id}`} className="flex min-h-16 items-center gap-3 rounded-control py-2 hover:bg-canvas"><Face person={person} size={42} /><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{person.name}</strong><span className="block truncate text-sm text-ink-soft">{person.label}, {person.email}</span></span><span className="text-sm whitespace-nowrap text-ink-soft">{person.brought === 0 ? 'Brought nobody' : `Brought ${formatNumber(person.brought)}`}</span></Link>;
}
