import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ReasonDialog } from '@/ui/reason-dialog';

type Home = { id: number; address: string; price: string; agent: string | null; fromCrm: boolean; isShown: boolean; heldAt: string | null; why: string | null };
type Reported = Home & { reports: { id: number; why: string; words: string | null; who: string | null; at: string }[] };

export default function ListingReports({ homes, held }: { homes: Reported[]; held: Home[] }) {
    const [taking, setTaking] = useState<Home | null>(null);
    const decide = (id: number, what: string) => router.post(`/admin/listings/${id}/decide`, { do: what }, { preserveScroll: true });
    const name = (one: Home) => <><a href={`/property/${one.id}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center text-lg font-semibold text-action-dark hover:underline">{one.address}</a><p className="text-ink-soft">{one.price}{one.agent && `, ${one.agent}`}{one.fromCrm && ', from a CRM'}</p></>;
    return (
        <>
            <Head title="Reported homes" />
            <Link href="/admin/listings" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All listings</Link>
            <PageTitle title={homes.length === 0 ? 'No reported homes' : `${homes.length} reported ${homes.length === 1 ? 'home' : 'homes'}`}>Take a home off the site at once when people could lose money. The agent reads your reason.</PageTitle>
            <div className="grid gap-4">
                {homes.length === 0 && <Card><Empty title="All looked at">New reports come here by themselves.</Empty></Card>}
                {homes.map((one) => (
                    <Card key={one.id}>
                        {name(one)}
                        <ul className="mt-3 space-y-2">{one.reports.map((report) => <li key={report.id} className="rounded-control bg-canvas px-4 py-2.5"><strong className="font-semibold">{report.why}</strong>{report.words && <p className="wrap-anywhere">{report.words}</p>}<p className="text-sm text-ink-soft">{report.who ?? 'A visitor'}, {formatDateTime(report.at)}</p></li>)}</ul>
                        <div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" onClick={() => decide(one.id, 'fine')}>Nothing wrong</Button>{one.isShown ? <Button look="danger" onClick={() => setTaking(one)}>Take it off the site</Button> : <Button look="line" disabled>It is off the site</Button>}</div>
                    </Card>
                ))}
                {held.length > 0 && <Card title="Taken off by SRE" note={String(held.length)}><ul>{held.map((one) => <li key={one.id} className="grid gap-3 border-t border-line py-3.5 first:border-0 first:pt-0 sm:grid-cols-[1fr_11rem] sm:items-center"><div><p className="font-semibold">{one.address}</p><p className="text-ink-soft">{one.why}</p>{one.heldAt && <Badge tone="bad">Since {formatDateTime(one.heldAt)}</Badge>}</div><Button look="line" onClick={() => decide(one.id, 'show')}>Put it back</Button></li>)}</ul></Card>}
            </div>
            <ReasonDialog title={taking ? 'Take it off the site' : null} text={taking?.address ?? ''} action={`/admin/listings/${taking?.id}/decide`} data={{ do: 'hold' }} danger onClose={() => setTaking(null)} />
        </>
    );
}
