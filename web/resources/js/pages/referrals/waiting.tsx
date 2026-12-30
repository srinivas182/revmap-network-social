import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { Lines, type Line } from './lines';

type One = { id: number; kind: string; name: string; place: string; home: string | null; lines: Line[]; proved: boolean; toSre: boolean; at: string };

/** On the page Leads of an agent: who waits for a yes. No number and no address before that. */
export function WaitingLeads() {
    const [now, setNow] = useState<{ least: number | null; leastFee: number | null; all: One[] } | null>(null);
    useEffect(() => { const stop = new AbortController(); fetch('/refer/waiting', { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setNow(await answer.json()); }).catch(() => undefined); return () => stop.abort(); }, []);
    if (now === null || now.all.length === 0) return null;
    const answer = (one: One, yes: boolean) => router.put(`/refer/${one.id}/answer`, { yes }, { preserveScroll: true, onSuccess: () => setNow({ ...now, all: now.all.filter(({ id }) => id !== one.id) }) });
    return (
        <div className="mb-4 lg:mb-5"><Card title="New leads for you" note={`${now.all.length} to answer`}><ul>{now.all.map((one) => (
            <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0">
                <div className="min-w-0 flex-1 basis-64"><p className="font-semibold">{one.name} <Badge tone="info">{one.kind}</Badge></p><p className="text-ink-soft">{[one.place, formatDateTime(one.at)].filter(Boolean).join(', ')}</p><Lines home={one.home} lines={one.lines} proved={one.proved} /><p className="mt-1.5 text-sm text-ink-soft">The whole name{one.toSre ? ', the number and the address come' : ' and the number come'} after you accept.</p></div>
                <div className="flex gap-2.5">{(now.least !== null && one.toSre) || (now.leastFee !== null && one.kind === 'Tenant') ? <ButtonLink href="/refer">Look and accept</ButtonLink> : <Button onClick={() => answer(one, true)}>Accept</Button>}<Button look="line" onClick={() => answer(one, false)}>Reject</Button></div>
            </li>))}</ul></Card></div>
    );
}
