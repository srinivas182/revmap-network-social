import { ChartNoAxesColumn } from '@/ui/icons';
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { niceMax, showLabel } from '@/lib/scale';
import { formatNumber, shortNumber } from '@/lib/format';

const colours = ['var(--color-chart-1)', 'var(--color-chart-2)', 'var(--color-chart-3)', 'var(--color-chart-4)'];

export type Series = { name: string; values: (number | null)[] };
type ChartProps = { title: string; labels: string[]; series: Series[]; unit?: string; height?: number };

/** Draws at the real width, so text stays readable on a phone. */
function useWidth(first = 640) {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(first);
    useEffect(() => {
        if (!ref.current) return;
        const observer = new ResizeObserver(([entry]) => entry && setWidth(Math.max(240, entry.contentRect.width)));
        observer.observe(ref.current);
        return () => observer.disconnect();
    }, []);
    return [ref, width] as const;
}

const show = (value: number | null | undefined, unit = '') => (value === null || value === undefined ? 'No data' : unit === '$' ? `$${formatNumber(value)}` : `${formatNumber(value)}${unit}`);

function Frame({ title, labels, series, unit = '', height = 210, columns = false, draw }: ChartProps & {
    columns?: boolean;
    draw: (space: { x: (index: number) => number; y: (value: number) => number; base: number; slot: number }) => ReactNode;
}) {
    const [ref, width] = useWidth();
    const [active, setActive] = useState<number | null>(null);
    const [table, setTable] = useState(false);
    const id = useId();

    const count = labels.length;
    const top = niceMax(Math.max(0, ...series.flatMap((line) => line.values.map((value) => value ?? 0))));
    const left = 48;
    const right = columns ? 22 : 14;
    const base = height - 28;
    const inner = width - left - right;
    const slot = columns ? inner / count : inner / Math.max(1, count - 1);
    const x = (index: number) => left + (columns ? slot * (index + 0.5) : slot * index);
    const y = (value: number) => 14 + (base - 14) * (1 - value / top);
    const move = (step: number) => setActive((now) => Math.min(count - 1, Math.max(0, (now ?? count - 1) + step)));
    const pick = (clientX: number, box: DOMRect) => {
        const place = (clientX - box.left - left) / slot;
        setActive(Math.min(count - 1, Math.max(0, columns ? Math.floor(place) : Math.round(place))));
    };

    // A flat line of zeros says nothing. The first number brings the chart.
    if (series.every((line) => line.values.every((value) => !value))) return <p className="flex min-h-24 items-center gap-3 text-ink-soft"><ChartNoAxesColumn size={26} aria-hidden className="shrink-0 text-line-strong" />Nothing to show yet. The first number brings the graph.</p>;

    if (table) {
        return (
            <div>
                <TableToggle table onClick={() => setTable(false)} />
                <div className="max-h-72 overflow-auto">
                    <table className="w-full text-left">
                        <caption className="sr-only">{title}</caption>
                        <thead><tr className="text-ink-soft"><th scope="col" className="py-2 font-medium">When</th>{series.map((line) => <th scope="col" key={line.name} className="py-2 text-right font-medium">{line.name}</th>)}</tr></thead>
                        <tbody>{labels.map((label, index) => (
                            <tr key={index} className="border-t border-line"><th scope="row" className="py-2 font-normal">{label}</th>{series.map((line) => <td key={line.name} className="py-2 text-right tabular-nums">{show(line.values[index], unit)}</td>)}</tr>
                        ))}</tbody>
                    </table>
                </div>
            </div>
        );
    }

    return (
        <div>
            <div className={`flex flex-wrap items-center justify-between gap-x-5 ${series.length > 1 ? '' : '-mt-12'}`}>
                {series.length > 1 ? (
                    <ul className="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                        {series.map((line, index) => <li key={line.name} className="flex items-center gap-2"><span className="size-3 rounded-sm" style={{ background: colours[index] }} />{line.name}</li>)}
                    </ul>
                ) : <span />}
                <TableToggle table={false} onClick={() => setTable(true)} />
            </div>
            <div ref={ref} className="relative">
                {/* Arrow keys read each point aloud, so the chart works without a mouse. */}
                { }
                <svg
                    role="img" aria-label={`${title}. Use the arrow keys to read each value.`} aria-describedby={`${id}-now`}
                     
                    tabIndex={0} width={width} height={height} className="block max-w-full touch-pan-y"
                    onKeyDown={(event) => { if (event.key === 'ArrowRight') move(1); if (event.key === 'ArrowLeft') move(-1); if (event.key === 'Escape') setActive(null); }}
                    onPointerMove={(event) => pick(event.clientX, event.currentTarget.getBoundingClientRect())}
                    onPointerDown={(event) => pick(event.clientX, event.currentTarget.getBoundingClientRect())}
                    onPointerLeave={() => setActive(null)} onBlur={() => setActive(null)}
                >
                    {[0, 0.5, 1].map((part) => (
                        <g key={part}>
                            <line x1={left} x2={width - right} y1={y(top * part)} y2={y(top * part)} stroke={part ? 'var(--color-line)' : 'var(--color-line-strong)'} />
                            <text x={left - 8} y={y(top * part) + 5} textAnchor="end" fontSize="14" fill="var(--color-ink-soft)">{shortNumber(top * part)}</text>
                        </g>
                    ))}
                    {labels.map((label, index) => showLabel(index, count, slot, columns ? undefined : 82) && (
                        <text key={index} x={x(index)} y={height - 6} textAnchor={!columns && index === count - 1 ? 'end' : !columns && index === 0 ? 'start' : 'middle'} fontSize="14" fill="var(--color-ink-soft)">{label}</text>
                    ))}
                    {active !== null && !columns && <line x1={x(active)} x2={x(active)} y1={14} y2={base} stroke="var(--color-line-strong)" />}
                    {draw({ x, y, base, slot })}
                    {active !== null && !columns && series.map((line, index) => line.values[active] != null && (
                        <circle key={line.name} cx={x(active)} cy={y(line.values[active] as number)} r="5" fill={colours[index]} stroke="white" strokeWidth="2" />
                    ))}
                </svg>
                {active !== null && (
                    <div className="pointer-events-none absolute top-0 z-10 rounded-control bg-ink px-3 py-2 text-sm whitespace-nowrap text-white shadow-lg" style={x(active) > width / 2 ? { right: width - x(active) + 12 } : { left: x(active) + 12 }}>
                        <strong className="block">{labels[active]}</strong>
                        {series.map((line) => <span key={line.name} className="block">{line.name}: {show(line.values[active], unit)}</span>)}
                    </div>
                )}
                <p id={`${id}-now`} aria-live="polite" className="sr-only">{active === null ? '' : `${labels[active]}: ${series.map((line) => `${line.name} ${show(line.values[active], unit)}`).join(', ')}`}</p>
            </div>
        </div>
    );
}

const TableToggle = ({ table, onClick }: { table: boolean; onClick: () => void }) => (
    <button type="button" onClick={onClick} data-toggle className="relative ml-auto block min-h-11 bg-surface pl-2 text-sm font-medium text-action-dark hover:underline">{table ? 'Show chart' : 'Show table'}</button>
);

export function LineChart(props: ChartProps) {
    return (
        <Frame {...props} draw={({ x, y, base }) => props.series.map((line, index) => {
            // A gap in the data is a gap in the line, never a guess.
            const parts: string[][] = [[]];
            line.values.forEach((value, at) => (value === null ? parts.push([]) : parts.at(-1)?.push(`${x(at)},${y(value)}`)));
            return (
                <g key={line.name}>
                    {parts.filter((part) => part.length > 0).map((part, at) => (
                        <g key={at}>
                            {props.series.length === 1 && part.length > 1 && <polygon points={`${part[0]?.split(',')[0]},${base} ${part.join(' ')} ${part.at(-1)?.split(',')[0]},${base}`} fill={colours[index]} opacity="0.1" />}
                            {part.length > 1
                                ? <polyline points={part.join(' ')} fill="none" stroke={colours[index]} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
                                : <circle cx={part[0]?.split(',')[0]} cy={part[0]?.split(',')[1]} r="4" fill={colours[index]} />}
                        </g>
                    ))}
                </g>
            );
        })} />
    );
}

export function ColumnChart(props: Omit<ChartProps, 'series'> & { name: string; values: number[] }) {
    const { name, values, ...rest } = props;
    return (
        <Frame {...rest} columns series={[{ name, values }]} draw={({ x, y, base, slot }) => values.map((value, index) => {
            const width = Math.min(24, slot * 0.62);
            const top = Math.min(y(value), base - 3);
            return value > 0 && <path key={index} d={`M${x(index) - width / 2} ${base}V${top + 3}q0-3 3-3h${width - 6}q3 0 3 3V${base}z`} className="transition-[fill]" fill={index === values.length - 1 ? 'var(--color-chart-1)' : 'var(--color-chart-quiet)'} />;
        })} />
    );
}

export function RankBars({ items, unit = '' }: { items: { label: string; value: number }[]; unit?: string }) {
    const top = Math.max(1, ...items.map((item) => item.value));
    return (
        <dl className="grid grid-cols-[minmax(auto,55%)_minmax(3rem,1fr)_auto] items-center gap-x-3 gap-y-2.5">
            {items.map((item) => (
                <div key={item.label} className="contents">
                    <dt>{item.label}</dt>
                    <dd aria-hidden className="overflow-hidden rounded-pill bg-canvas"><span className="block h-3 rounded-pill bg-linear-to-r from-[#0d6efd] to-[#38a5f8]" style={{ width: `${Math.max(item.value > 0 ? 1.5 : 0, (item.value / top) * 100)}%` }} /></dd>
                    <dd className="text-right font-semibold tabular-nums">{show(item.value, unit)}</dd>
                </div>
            ))}
        </dl>
    );
}

// Darker than the line colours, so white numbers on them stay readable.
const blocks = ['#0b6cf0', '#a86400', '#12805c', '#64748b'];

export function SegmentBar({ items }: { items: { label: string; value: number }[] }) {
    return (
        <div>
            <div className="flex h-7 gap-0.5" aria-hidden>
                {items.map((item, index) => item.value > 0 && <span key={item.label} className="min-w-7 overflow-hidden rounded px-2 py-0.5 text-sm font-semibold text-white" style={{ flex: item.value, background: blocks[index] }}>{item.value}</span>)}
            </div>
            <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1.5">
                {items.map((item, index) => <li key={item.label} className="flex items-center gap-2"><span className="size-3 rounded-sm" style={{ background: blocks[index] }} />{item.label}<span className="text-ink-soft">{item.value}</span></li>)}
            </ul>
        </div>
    );
}

/** A soft wave with the last value marked. */
export function Sparkline({ points }: { points: number[] }) {
    const top = Math.max(1, ...points);
    const place = (point: number, index: number) => `${(index / Math.max(1, points.length - 1)) * 76 + 4},${28 - (point / top) * 22}`;
    const last = place(points.at(-1) ?? 0, points.length - 1).split(',');
    return (
        <svg width="84" height="34" aria-hidden className="absolute right-4 bottom-4 hidden xl:block">
            <polygon points={`4,34 ${points.map(place).join(' ')} 80,34`} fill="var(--color-chart-1)" opacity="0.12" />
            <polyline points={points.map(place).join(' ')} fill="none" stroke="var(--color-chart-1)" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
            <circle cx={last[0]} cy={last[1]} r="4" fill="var(--color-chart-1)" />
        </svg>
    );
}

// The colours of the brand, dark enough to tell apart.
const parts = ['#0d6efd', '#29a77f', '#f0a020', '#dc3545', '#38a5f8', '#7a8699', '#5b46c9', '#8a4b1f', '#121a26'];

/** Parts of one whole, with the whole in the middle. The words beside it say the same, so nobody needs the colours. */
export function Donut({ items, what }: { items: { label: string; value: number }[]; what: string }) {
    const all = items.reduce((sum, item) => sum + item.value, 0);
    const around = 2 * Math.PI * 42;
    const pieces = items.map((item, index) => ({ ...item, colour: parts[index % parts.length], long: all === 0 ? 0 : (item.value / all) * around, from: all === 0 ? 0 : (items.slice(0, index).reduce((sum, one) => sum + one.value, 0) / all) * around }));
    return (
        <div className="flex flex-wrap items-center gap-x-7 gap-y-4">
            <svg viewBox="0 0 110 110" aria-hidden className="size-38 shrink-0"><circle cx="55" cy="55" r="42" fill="none" stroke="var(--color-canvas)" strokeWidth="15" />{pieces.map((one) => one.value > 0 && <circle key={one.label} cx="55" cy="55" r="42" fill="none" stroke={one.colour} strokeWidth="15" strokeDasharray={`${Math.max(1, one.long - 1.5)} ${around}`} strokeDashoffset={-one.from} transform="rotate(-90 55 55)" />)}<text x="55" y="57" textAnchor="middle" fontSize="20" fontWeight="700" fill="var(--color-ink)">{shortNumber(all)}</text><text x="55" y="69" textAnchor="middle" fontSize="8.5" fill="var(--color-ink-soft)">{what}</text></svg>
            <dl className="grid min-w-40 flex-1 gap-1.5">{pieces.map((one) => <div key={one.label} className="flex items-center gap-2.5"><span aria-hidden className="size-3 shrink-0 rounded-sm" style={{ background: one.colour }} /><dt className="min-w-0 flex-1">{one.label}</dt><dd className="font-semibold tabular-nums">{formatNumber(one.value)}</dd></div>)}</dl>
        </div>
    );
}

export type DayState = { at: string; status: 'ok' | 'warn' | 'down' | null };
const dayLook = { ok: 'bg-chart-3', warn: 'bg-chart-2', down: 'bg-bad', none: 'bg-line' };
const dayWord = { ok: 'All working', warn: 'Small problem', down: 'Something was down', none: 'No checks' };

/** One bar for each day, like a public status page. */
export function DayStrip({ days, label }: { days: DayState[]; label: (date: string) => string }) {
    const seen = (['ok', 'warn', 'down', 'none'] as const).map((state) => [state, days.filter((day) => (day.status ?? 'none') === state).length] as const);
    return (
        <div>
            <ol className="flex h-11 gap-0.5 sm:gap-1">
                {days.map((day) => <li key={day.at} title={`${label(day.at)}: ${dayWord[day.status ?? 'none']}`} className={`flex-1 rounded-sm ${dayLook[day.status ?? 'none']}`}><span className="sr-only">{label(day.at)}: {dayWord[day.status ?? 'none']}</span></li>)}
            </ol>
            <div className="mt-1.5 flex justify-between text-sm text-ink-soft"><span>{days[0] && label(days[0].at)}</span><span>Today</span></div>
            <ul className="mt-2 flex flex-wrap gap-x-5 gap-y-1">
                {seen.filter(([, total]) => total > 0).map(([state, total]) => <li key={state} className="flex items-center gap-2"><span className={`size-3 rounded-sm ${dayLook[state]}`} />{dayWord[state]}<span className="text-ink-soft">{total} {total === 1 ? 'day' : 'days'}</span></li>)}
            </ul>
        </div>
    );
}
