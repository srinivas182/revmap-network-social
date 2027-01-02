import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { ArrowLeft, Check } from '@/ui/icons';

type Props = { home: { id: number; address: string; photo: string | null; price: string }; name: string; full: number; paid: number; pay: number; open: boolean; back: string };

/** What opens, in the words of Wes: a basic listing has no logo, no agent, and one small photo. */
const gains = ['A large card, among the other homes and not under them', 'The logo of the agency, and the agent with a photo', 'All photos', 'A higher bonus for the people who share it (SNB)', 'You can boost it, up to Featured on top of the search'];

/** From Basic to a normal package: one price, and nothing later. */
export default function Upgrade({ home, name, full, paid, pay, open, back }: Props) {
    const [busy, setBusy] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const line = (label: string, value: string, strong = false) => <div className={`flex justify-between gap-4 ${strong ? 'border-t border-line pt-3 text-lg font-bold' : ''}`}><dt>{label}</dt><dd className="tabular-nums">{value}</dd></div>;
    return (
        <>
            <Head title="Upgrade the listing" />
            <Link href={back} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back</Link>
            <PageTitle title="Upgrade the listing">From Basic to {name}. You pay only the difference.</PageTitle>
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                <Card title="What you get"><ul className="grid gap-3">{gains.map((one) => <li key={one} className="flex items-start gap-3"><span aria-hidden className="mt-0.5 grid size-6 shrink-0 place-items-center rounded-pill bg-good-soft text-good"><Check size={15} /></span>{one}</li>)}</ul></Card>
                <Card title="What it costs">
                    <div className="mb-4 flex items-center gap-3 rounded-control bg-canvas p-3">{home.photo && <img src={home.photo} alt="" className="h-14 w-20 rounded-control object-cover" />}<div className="min-w-0"><strong className="block">{home.address}</strong><span className="text-ink-soft">{home.price}</span></div></div>
                    <dl className="grid gap-3">{line(name, formatMoney(full))}{line('You paid for Basic', `– ${formatMoney(paid)}`)}{line('You pay now, with GST', formatMoney(pay), true)}</dl>
                    <p className="mt-3 text-ink-soft">Paid once. Nothing comes later, unless the price of the property goes up.</p>
                    <Button className="mt-5 min-h-12 w-full" busy={busy} disabled={!open} onClick={() => router.post(`/publish/${home.id}/upgrade`, { pay }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{pay === 0 ? 'Upgrade' : `Pay ${formatMoney(pay)}`}</Button>
                    {!open && <p className="mt-2 text-sm text-ink-soft">Paying online is not open yet.</p>}
                </Card>
            </div>
        </>
    );
}
