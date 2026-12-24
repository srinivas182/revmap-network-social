import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileDown, Sheet } from 'lucide-react';
import { formatMoney } from '@/lib/format';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Movements, type Movement } from './wallet';

type Props = { label: string; isOver: boolean; open: number; close: number; sums: Record<string, number>; rows: Movement[]; statementKey: string };

const button = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas';

export default function StatementPage({ label, isOver, open, close, sums, rows, statementKey }: Props) {
    return (
        <>
            <Head title={`Statement ${label}`} />
            <Link href="/wallet" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My wallet</Link>
            <PageTitle title={label} actions={<><a href={`/wallet/${statementKey}/pdf`} className={button}><FileDown size={18} aria-hidden />PDF</a><a href={`/wallet/${statementKey}/table`} className={button}><Sheet size={18} aria-hidden />Excel</a></>}>Everything that came into your wallet, and everything that left it.</PageTitle>
            {!isOver && <div className="mb-4"><Notice>This time is not over, so the statement can still change.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1fr_1.6fr] lg:items-start lg:gap-5">
                <Card title="In short"><dl><Line name="Available at the start" value={open} />{Object.entries(sums).map(([name, cents]) => <Line key={name} name={name} value={cents} signed />)}<Line name="Available at the end" value={close} strong /></dl></Card>
                <Card title="Each movement">{rows.length === 0 ? <Empty title="Nothing happened in this time">Choose another month in your wallet.</Empty> : <Movements rows={rows} />}</Card>
            </div>
        </>
    );
}

const Line = ({ name, value, signed = false, strong = false }: { name: string; value: number; signed?: boolean; strong?: boolean }) => <div className={`flex min-h-12 items-center justify-between gap-3 border-t border-line first:border-0 ${strong ? 'border-t-2 border-t-ink text-lg font-bold' : ''}`}><dt>{name}</dt><dd className={strong ? '' : 'font-semibold'}>{signed && value > 0 ? '+' : ''}{formatMoney(value)}</dd></div>;
