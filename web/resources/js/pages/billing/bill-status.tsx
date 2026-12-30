import { Badge } from '@/ui/card';
import type { Tone } from '@/ui/tone';

export type Bill = { id: number; number: string; words: string; status: string; total: number; refunded: number; on: string; due: string; paidWith: string | null };
const looks: Record<string, [Tone, string]> = { paid: ['good', 'Paid'], open: ['info', 'To pay'], moving: ['info', 'On its way'], late: ['bad', 'Overdue'], cart: ['plain', 'Not paid'], lender: ['info', 'Waits for the lender'], cancelled: ['plain', 'Cancelled'] };

export function BillStatus({ bill }: { bill: Pick<Bill, 'status' | 'refunded' | 'total'> }) {
    const [tone, word] = bill.refunded > 0 ? ['warn' as Tone, bill.refunded >= bill.total ? 'Refunded' : 'Part refunded'] : (looks[bill.status] ?? ['plain', bill.status]);
    return <Badge tone={tone}>{word}</Badge>;
}
