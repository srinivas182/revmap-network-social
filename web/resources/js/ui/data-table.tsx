import { useState, type ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import { Button } from './button';

export type Column<Row> = { key: string; label: string; cell: (row: Row) => ReactNode; right?: boolean };

const PHONE = 6;
const DESK = 20;

/** A table on wide screens. On a phone each row becomes a card, so nothing is cut off. An empty cell shows a dash, and is left out of the card. A long list opens with one press. */
export function DataTable<Row>({ caption, columns, rows, rowKey, empty }: { caption: string; columns: Column<Row>[]; rows: Row[]; rowKey: (row: Row) => string | number; empty: ReactNode }) {
    const [all, setAll] = useState(false);
    if (rows.length === 0) return <>{empty}</>;
    // One or two more are shown at once: a button for them is more work than the rows.
    const phone = all || rows.length <= PHONE + 2 ? rows.length : PHONE;
    const desk = all || rows.length <= DESK + 5 ? rows.length : DESK;
    return (
        <>
            <table className="block w-full md:table">
                <caption className="sr-only">{caption}</caption>
                <thead className="sr-only md:not-sr-only md:table-header-group">
                    <tr className="border-b border-line">{columns.map((column) => <th key={column.key} scope="col" className={`py-2.5 pr-4 text-left font-medium text-ink-soft last:pr-0 ${column.right ? 'md:text-right' : ''}`}>{column.label}</th>)}</tr>
                </thead>
                <tbody className="block md:table-row-group">
                    {rows.slice(0, desk).map((row, place) => (
                        <tr key={rowKey(row)} className={`${place < phone ? 'block' : 'hidden'} border-b border-line py-3 first:pt-0 last:border-0 md:table-row md:py-0 md:hover:bg-canvas`}>
                            {columns.map((column, index) => {
                                const value = column.cell(row);
                                const empty = value === null || value === '';
                                return <td key={column.key} className={`${empty ? 'hidden' : 'flex'} items-start justify-between gap-4 py-1 md:table-cell md:py-3 md:pr-4 md:align-middle md:last:pr-0 ${index === 0 ? 'font-semibold' : ''} ${column.right ? 'md:text-right md:tabular-nums' : ''}`}>
                                    {index > 0 && <span className="shrink-0 font-normal text-ink-soft md:hidden">{column.label}</span>}
                                    <span className={column.right && index > 0 ? 'text-right whitespace-nowrap' : index > 0 ? 'min-w-0 text-right wrap-anywhere md:text-left' : 'wrap-anywhere'}>{empty ? '–' : value}</span>
                                </td>;
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
            {!all && phone < rows.length && <div className={desk < rows.length ? 'mt-3' : 'mt-3 md:hidden'}><Button look="line" className="w-full" onClick={() => setAll(true)}>Show all {formatNumber(rows.length)}</Button></div>}
        </>
    );
}
