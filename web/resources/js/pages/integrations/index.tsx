import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from '@/ui/icons';
import { useState } from 'react';
import { Badge, Card, PageTitle } from '@/ui/card';
import { Fold } from '@/ui/fold';
import { state, type Service } from './service';

/** Seven parts that a person thinks in. The groups of the catalogue stay as they are, because maps switch each other off by group. */
const parts: [string, string[]][] = [
    ['Money', ['Payments']],
    ['Emails, texts and alerts', ['Messages']],
    ['Sign in with another account', ['Sign-in']],
    ['Maps and addresses', ['Maps', 'Australian data']],
    ['Social places and visitors', ['Social', 'Visitors']],
    ['Homes from CRMs', ['Listings', 'CRM']],
    ['AI, photos and checks', ['AI', 'Files', 'Checks']],
];

function Row({ service, number }: { service: Service; number?: number }) {
    const [tone, word] = state(service);
    return (
        <li className="border-t border-line first:border-0">
            <Link href={service.page ?? `/admin/integrations/${service.key}`} prefetch className="flex min-h-16 items-center gap-3 py-2 hover:text-action-dark">
                {number && <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action-soft text-sm font-semibold text-action-dark">{number}</span>}
                <span className="min-w-0 flex-1"><strong className="block font-semibold">{service.name}</strong><span className="block text-ink-soft">{service.purpose}</span></span>
                <Badge tone={tone}>{word}</Badge><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" />
            </Link>
        </li>
    );
}

export default function Integrations({ services }: { services: Service[] }) {
    const ready = services.filter((service) => !service.planned);
    const later = services.filter((service) => service.planned);
    const on = ready.filter((service) => service.on).length;
    const failed = ready.filter((service) => service.testOk === false);
    const next = ready.filter((service) => service.first > 0 && !service.on).sort((one, two) => one.first - two.first);
    const known = parts.flatMap(([, groups]) => groups);
    const groups = [...parts.map(([title, names]) => ({ title, list: ready.filter((service) => names.includes(service.group)) })), { title: 'More', list: ready.filter((service) => !known.includes(service.group)) }].filter((part) => part.list.length > 0);
    const [open, setOpen] = useState<string | null>(null);
    return (
        <>
            <Head title="Integrations" />
            <PageTitle title="Integrations">Connect outside services here. Each page shows every step, what to copy and what it costs. Keys are encrypted and never shown again.</PageTitle>
            <div className="mb-4 rounded-card border border-line bg-surface px-4 py-3.5 sm:px-5">
                <p className="flex flex-wrap items-baseline justify-between gap-x-4"><strong className="text-lg font-semibold">{on} of {ready.length} connected</strong><span className={failed.length > 0 ? 'font-semibold text-bad' : 'text-ink-soft'}>{failed.length > 0 ? `${failed.length} failed the test` : 'No test failed'}</span></p>
                <div aria-hidden className="mt-2 h-2 overflow-hidden rounded-pill bg-line"><div className="h-full rounded-pill bg-chart-3" style={{ width: `${(on / Math.max(1, ready.length)) * 100}%` }} /></div>
            </div>
            {failed.length > 0 && <Card title="Look at these" className="mb-4"><ul>{failed.map((service) => <Row key={service.key} service={service} />)}</ul></Card>}
            {next.length > 0 && <Card title="Connect these first" note={`${next.length} left. The rest can wait.`} className="mb-4"><ol>{next.map((service, index) => <Row key={service.key} service={service} number={index + 1} />)}</ol></Card>}
            <h2 className="mt-6 mb-3 text-lg font-semibold">All services</h2>
            <div className="grid gap-3">
                {groups.map(({ title, list }) => {
                    const working = list.filter((service) => service.on).length;
                    return <Fold key={title} title={title} side={<Badge tone={working > 0 ? 'good' : 'plain'}>{working} of {list.length} on</Badge>} open={open === title} onToggle={() => setOpen(open === title ? null : title)}><ul>{list.map((service) => <Row key={service.key} service={service} />)}</ul></Fold>;
                })}
            </div>
            {later.length > 0 && <p className="mt-4 text-ink-soft"><strong className="font-semibold">Coming later:</strong> {later.map((service) => service.name).join('; ')}.</p>}
        </>
    );
}
