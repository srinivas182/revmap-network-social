import { useState } from 'react';
import { formatDay, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { DataTable } from '@/ui/data-table';

export type Coming = { id: number; home: string | null; why: string; amount: number; on: string; payer: string };

/** Homes on a monthly bill have no invoice of their own. People looked for one, so this says where it is. */
export function ComingBill({ rows, isHq = false }: { rows: Coming[]; isHq?: boolean }) {
    const [all, setAll] = useState(false);
    if (rows.length === 0) return null;
    return (
        <Card title="Waits for the monthly bill" note={formatMoney(rows.reduce((sum, one) => sum + one.amount, 0))}>
            <p className="mb-3 text-ink-soft">{isHq ? 'These agencies pay once a month.' : 'Your agency pays once a month.'} These come on one invoice together, on the day in the list. Every other invoice stands in “Every invoice”.</p>
            <DataTable caption="Waits for the monthly bill" rows={all ? rows : rows.slice(0, 3)} rowKey={(one) => one.id} empty={null} columns={[
                { key: 'home', label: 'Home', cell: (one) => <span className="wrap-anywhere"><strong className="block font-semibold">{one.home ?? 'A home that was removed'}</strong><span className="text-sm text-ink-soft">{one.why.charAt(0).toUpperCase() + one.why.slice(1)}</span></span> },
                { key: 'payer', label: 'Pays', cell: (one) => one.payer }, { key: 'on', label: 'On the bill of', cell: (one) => <span className="whitespace-nowrap">{formatDay(one.on)}</span> }, { key: 'amount', label: 'Amount', right: true, cell: (one) => formatMoney(one.amount) },
            ]} />
            {rows.length > 3 && <Button look="line" className="mt-3" aria-expanded={all} onClick={() => setAll(!all)}>{all ? 'Show fewer' : `Show all ${rows.length}`}</Button>}
        </Card>
    );
}
