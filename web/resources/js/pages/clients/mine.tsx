import { Head, Link } from '@inertiajs/react';
import { formatDateTime } from '@/lib/format';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { states } from './parts';

export default function Mine({ searches }: { searches: { id: number; agent: string; status: keyof typeof states; at: string }[] }) {
    return (
        <>
            <Head title="My search" />
            <PageTitle title="My search">With your buyers agent.</PageTitle>
            <Card>{searches.length === 0 ? <Empty title="No search yet">A buyers agent invites you here by email.</Empty> : <ul>{searches.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/my-search/${one.id}`} className="flex min-h-14 items-center justify-between gap-3 py-2.5 hover:underline"><span><strong className="block">{one.agent}</strong><span className="text-ink-soft">Since {formatDateTime(one.at)}</span></span><Badge tone={states[one.status].tone}>{states[one.status].label}</Badge></Link></li>)}</ul>}</Card>
        </>
    );
}
