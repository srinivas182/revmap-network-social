import { Head } from '@inertiajs/react';
import { Clock3, Navigation } from 'lucide-react';
import { clockShortDay, clockSpan, clockTime, plainDay } from '@/lib/clock';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { CalendarCard, type CalendarLink } from './calendar-card';

type Visit = { id: number; link: string; address: string; host: string; start: string; end: string; zone: string; status: string; private: boolean; came: boolean; feedback: object | null };
type Props = { days: { day: string; stops: (Visit & { gap: number | null })[]; google: string | null; apple: string | null }[]; past: Visit[]; calendar: CalendarLink };

export default function Mine({ days, past, calendar }: Props) {
    return (
        <>
            <Head title="My visits" />
            <PageTitle title="My visits" actions={<ButtonLink look="line" href="/search?visits=1">Find open homes</ButtonLink>}>Your plan for each day. Change or cancel with one press.</PageTitle>
            <div className="grid gap-4 xl:grid-cols-[1.9fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    {days.length === 0 && <Card><Empty title="No visits yet">Press Book on the page of a home.</Empty></Card>}
                    {days.map((one) => <Card key={one.day} title={plainDay(one.day)}>
                        {one.google && <div className="mb-3 grid grid-cols-2 gap-2.5 sm:flex"><a href={one.google} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Google route</a>{one.apple && <a href={one.apple} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Apple route</a>}</div>}
                        <ul>{one.stops.map((stop) => <li key={stop.id} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0">{stop.gap !== null && stop.gap < 15 && <p className="mb-2 flex items-center gap-2 font-medium text-warn"><Clock3 size={17} aria-hidden />{stop.gap < 0 ? 'At the same time as the one before' : `Only ${stop.gap} minutes to get here`}</p>}<div className="flex flex-wrap items-center gap-x-4 gap-y-2"><p className="w-24 shrink-0 text-lg font-bold">{clockTime(stop.start, stop.zone)}</p><div className="min-w-0 flex-1 basis-48"><p className="font-semibold">{stop.address}</p><p className="text-ink-soft">{clockSpan(stop.start, stop.end, stop.zone)}, with {stop.host}</p></div>{stop.status === 'asked' && <Badge tone="warn">Waiting for a yes</Badge>}<ButtonLink look="line" href={stop.link} className="px-3 max-sm:w-full sm:w-28">Change</ButtonLink></div></li>)}</ul>
                    </Card>)}
                    {past.length > 0 && <Card title="You visited"><ul>{past.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1"><p className="font-semibold">{one.address}</p><p className="text-ink-soft">{clockShortDay(one.start, one.zone)}</p></div><ButtonLink look="line" href={one.link} className="w-36 shrink-0 px-3">{one.feedback ? 'Your answer' : 'Tell the agent'}</ButtonLink></li>)}</ul></Card>}
                </div>
                <CalendarCard calendar={calendar} renew={false} />
            </div>
        </>
    );
}
