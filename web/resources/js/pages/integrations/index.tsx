import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge, Card, PageTitle } from '@/ui/card';
import { KpiGrid } from '@/ui/kpi';
import { state, type Service } from './service';

export default function Integrations({ services }: { services: Service[] }) {
    const ready = services.filter((service) => !service.planned);
    const on = ready.filter((service) => service.on).length;
    const failed = ready.filter((service) => service.testOk === false).length;
    const groups = [...new Set(services.map((service) => service.group))];
    return (
        <>
            <Head title="Integrations" />
            <PageTitle title="Integrations">Connect outside services here. No developer needed. Keys are encrypted and never shown again.</PageTitle>
            <KpiGrid items={[
                { label: 'Connected', value: `${on} of ${ready.length}`, note: 'On and tested', tone: on > 0 ? 'good' : 'plain' },
                { label: 'To set up', value: String(ready.filter((service) => !service.saved).length), note: 'Ready for your keys', tone: 'plain' },
                { label: 'Test failed', value: String(failed), note: failed ? 'Check the details' : 'None', tone: failed ? 'bad' : 'good' },
                { label: 'Coming later', value: String(services.length - ready.length), note: 'With their sprint', tone: 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-2">
                {groups.map((group) => (
                    <Card key={group} title={group}>
                        <ul>{services.filter((service) => service.group === group).map((service) => {
                            const [tone, word] = state(service);
                            const row = <><div className="min-w-0 flex-1"><p className="font-semibold">{service.name}</p><p className="text-ink-soft">{service.planned ?? service.purpose}</p></div><Badge tone={tone}>{word}</Badge></>;
                            return <li key={service.key} className="border-t border-line first:border-0">{service.planned ? <div className="flex min-h-16 items-center gap-3 py-2">{row}<span className="w-5" /></div> : <Link href={`/admin/integrations/${service.key}`} prefetch className="flex min-h-16 items-center gap-3 py-2 hover:text-action-dark">{row}<ChevronRight size={20} aria-hidden className="text-ink-soft" /></Link>}</li>;
                        })}</ul>
                    </Card>
                ))}
            </div>
        </>
    );
}
