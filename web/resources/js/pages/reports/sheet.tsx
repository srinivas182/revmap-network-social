import { Fragment } from 'react';
import { RangeBar } from '@/pages/market/parts';
import { formatDate, formatNumber } from '@/lib/format';
import { ColumnChart, LineChart } from '@/ui/charts';

export type SheetData = {
    title: string; under: string; day: string; by: { name: string; photo: string | null; phone: string | null; agency: string | null; logo: string | null }; numbers: { label: string; value: string; note: string }[]; notes: string[];
    parts: ({ type: 'range'; title: string; low: number; middle: number; high: number; prices: number[] } | { type: 'words'; title: string; text: string } | { type: 'table'; title: string; head: string[]; rows: string[][] } | { type: 'bars' | 'line'; title: string; unit?: string; labels: string[]; values: number[] })[];
};

/** A report as everyone sees it: the person who made it, the one with the link, and the PDF. */
export function Sheet({ sheet }: { sheet: SheetData }) {
    const { by } = sheet;
    return (
        <article className="rounded-card border border-line bg-surface p-5 sm:p-8">
            <header className="flex flex-col-reverse gap-5 border-b border-line pb-6 sm:flex-row sm:items-start sm:justify-between"><div className="min-w-0"><h1 className="text-2xl font-bold sm:text-3xl">{sheet.title}</h1><p className="mt-1 text-ink-soft">{sheet.under}</p><p className="text-ink-soft">{formatDate(sheet.day)}</p></div>
                <div className="flex items-center gap-3 sm:text-right">{by.photo && <img src={by.photo} alt="" className="size-14 shrink-0 rounded-pill object-cover sm:order-last" />}<div><p className="font-semibold">{by.name}</p>{by.agency && <p className="text-ink-soft">{by.agency}</p>}{by.phone && <a href={`tel:${by.phone.replace(/\s/g, '')}`} className="font-medium text-action-dark hover:underline">{by.phone}</a>}</div></div></header>
            <dl className="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-3">{sheet.numbers.map((one) => <div key={one.label} className={`rounded-card bg-canvas p-4 ${one.value.length > 12 ? 'max-lg:col-span-2' : ''}`}><dt className="text-ink-soft">{one.label}</dt><dd className="mt-0.5 text-xl font-bold">{one.value}</dd><dd className="text-sm text-ink-soft">{one.note}</dd></div>)}</dl>
            {sheet.parts.map((part, index) => <section key={index} className="mt-8"><h2 className="mb-3 text-xl font-bold">{part.title}</h2>
                {part.type === 'range' && <RangeBar {...part} />}
                {part.type === 'words' && <p className="whitespace-pre-line">{part.text}</p>}
                {part.type === 'line' && <LineChart title={part.title} labels={part.labels} series={[{ name: part.title, values: part.values }]} />}
                {part.type === 'bars' && (part.values.length > 12 || part.title.includes('looked') ? <ColumnChart title={part.title} name="People" labels={part.labels} values={part.values} /> : <Bars labels={part.labels} values={part.values} />)}
                {part.type === 'table' && <Table head={part.head} rows={part.rows} title={part.title} />}
            </section>)}
            <footer className="mt-8 border-t border-line pt-4 text-sm text-ink-soft">{sheet.notes.map((one) => <p key={one} className="mt-1">{one}</p>)}</footer>
        </article>
    );
}

function Bars({ labels, values }: { labels: string[]; values: number[] }) {
    const top = Math.max(1, ...values);
    return <dl className="grid grid-cols-[minmax(6rem,auto)_1fr_auto] items-center gap-x-3 gap-y-2.5">{values.map((value, index) => <Fragment key={index}><dt>{labels[index]}</dt><dd aria-hidden><span className="block h-4.5 rounded-r bg-chart-1" style={{ width: `${(value / top) * 100}%` }} /></dd><dd className="text-right font-semibold">{formatNumber(value)}</dd></Fragment>)}</dl>;
}

/** On a phone each row is a small card. */
function Table({ head, rows, title }: { head: string[]; rows: string[][]; title: string }) {
    return (
        <table className="block w-full sm:table"><caption className="sr-only">{title}</caption><thead className="sr-only sm:not-sr-only sm:table-header-group"><tr className="border-b border-line">{head.map((one) => <th key={one} scope="col" className="py-2.5 pr-4 text-left font-medium text-ink-soft">{one}</th>)}</tr></thead>
            <tbody className="block sm:table-row-group">{rows.map((row, index) => <tr key={index} className="block border-b border-line py-3 last:border-0 sm:table-row">{row.map((cell, at) => <td key={at} className={`${cell === '' ? 'hidden' : 'flex'} justify-between gap-4 py-0.5 sm:table-cell sm:py-3 sm:pr-4 sm:align-top ${at === 0 ? 'font-semibold' : ''}`}>{at > 0 && <span className="shrink-0 text-ink-soft sm:hidden">{head[at]}</span>}<span className={at > 0 ? 'text-right sm:text-left' : ''}>{cell}</span></td>)}</tr>)}</tbody></table>
    );
}
