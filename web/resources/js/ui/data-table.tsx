import type { ReactNode } from 'react';

export type Column<Row> = { key: string; label: string; cell: (row: Row) => ReactNode; right?: boolean };

/** A table on wide screens. On a phone each row becomes a card, so nothing is cut off. An empty cell shows a dash, and is left out of the card. */
export function DataTable<Row>({ caption, columns, rows, rowKey, empty }: { caption: string; columns: Column<Row>[]; rows: Row[]; rowKey: (row: Row) => string | number; empty: ReactNode }) {
    if (rows.length === 0) return <>{empty}</>;
    return (
        <table className="block w-full md:table">
            <caption className="sr-only">{caption}</caption>
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="border-b border-line">{columns.map((column) => <th key={column.key} scope="col" className={`py-2.5 pr-4 text-left font-medium text-ink-soft ${column.right ? 'md:text-right' : ''}`}>{column.label}</th>)}</tr>
            </thead>
            <tbody className="block md:table-row-group">
                {rows.map((row) => (
                    <tr key={rowKey(row)} className="block border-b border-line py-3 last:border-0 md:table-row md:py-0">
                        {columns.map((column, index) => {
                            const value = column.cell(row);
                            const empty = value === null || value === '';
                            return <td key={column.key} className={`${empty ? 'hidden' : 'flex'} items-start justify-between gap-4 py-1 md:table-cell md:py-3 md:pr-4 md:align-top ${index === 0 ? 'font-semibold' : ''} ${column.right ? 'md:text-right md:tabular-nums' : ''}`}>
                                {index > 0 && <span className="shrink-0 font-normal text-ink-soft md:hidden">{column.label}</span>}
                                <span className={index > 0 ? 'min-w-0 text-right wrap-anywhere md:text-left' : 'wrap-anywhere'}>{empty ? '–' : value}</span>
                            </td>;
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
