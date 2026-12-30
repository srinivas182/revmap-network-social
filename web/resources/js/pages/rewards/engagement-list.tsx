import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { ChevronRight, Search } from '@/ui/icons';

type Props = { homes: { id: number; address: string; people: number; at: string }[]; words: string };

/** Homes that people came to through shared links, the newest first. */
export default function EngagementList({ homes, words }: Props) {
    const [text, setText] = useState(words);
    return (
        <>
            <Head title="Engagement" />
            <PageTitle title="Engagement">Who brought people to each home, and what every step counts.</PageTitle>
            <Card>
                <form className="mb-4 flex flex-wrap items-end gap-3" onSubmit={(event) => { event.preventDefault(); router.get('/engagement', text.trim() === '' ? {} : { q: text }, { preserveState: true }); }}><div className="min-w-0 flex-1 basis-64"><TextField label="Address or number of the home" value={text} onChange={(event) => setText(event.target.value)} /></div><Button type="submit" className="max-sm:w-full"><Search size={18} aria-hidden />Search</Button></form>
                {homes.length === 0 ? <Empty title="Nothing found">A home comes here when somebody opens it through a shared link and does something.</Empty> : <ul>{homes.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/engagement/${one.id}`} className="flex min-h-16 items-center gap-3 py-2.5 hover:bg-canvas"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.address}</strong><span className="block text-sm text-ink-soft">{formatNumber(one.people)} {one.people === 1 ? 'person' : 'people'} came, the last on {formatDateTime(one.at)}</span></span><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul>}
            </Card>
        </>
    );
}
