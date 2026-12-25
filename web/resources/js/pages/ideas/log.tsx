import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Badge, Card } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';

export type Seen = { title: string; place: string; page: string | null; trace: string[]; version: string; times: number; people: number; first: string; last: string; days: { at: string; total: number }[] };

/** What the monitor noted. Personal details were taken out before it was saved. */
export function Log({ title, all }: { title: string; all: Seen[] }) {
    return (
        <Card title={title}>
            <ul>{all.map((one) => (
                <li key={one.title + one.first} className="border-t border-line py-4 first:border-0 first:pt-0">
                    <p className="font-semibold wrap-anywhere">{one.title}</p>
                    <p className="my-1.5 flex flex-wrap items-center gap-2 text-ink-soft"><Badge tone="info">{one.place}</Badge>{one.page && <span className="wrap-anywhere">{one.page}</span>}</p>
                    <dl className="my-3 grid grid-cols-2 gap-3 sm:grid-cols-4">{[['Times', formatNumber(one.times)], ['First', formatDateTime(one.first)], ['Last', formatDateTime(one.last)], ['Version', one.version]].map(([label, value]) => <div key={label}><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-semibold wrap-anywhere">{value}</dd></div>)}</dl>
                    <ColumnChart title="Times each day" name="Times" height={150} labels={one.days.map((day) => formatDay(day.at))} values={one.days.map((day) => day.total)} />
                    {one.trace.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-medium text-action-dark">Where in the code</summary><pre className="overflow-x-auto rounded-control bg-canvas p-3 text-sm">{one.trace.join('\n')}</pre></details>}
                </li>
            ))}</ul>
        </Card>
    );
}
