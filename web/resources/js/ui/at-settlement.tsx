import { formatMoney } from '@/lib/format';
import { Button } from './button';

/** A lender pays now, and the person pays the lender when the home settles. */
export function AtSettlement({ name, total, busy, disabled, onPress }: { name: string; total: number; busy: boolean; disabled?: boolean; onPress: () => void }) {
    return (
        <div className="mt-3 rounded-control border border-line bg-canvas p-3.5">
            <Button look="line" className="min-h-13 w-full" busy={busy} disabled={disabled} onClick={onPress}>Pay at settlement</Button>
            <p className="mt-2 text-sm text-ink-soft">{name} pays {total > 0 ? formatMoney(total) : 'SRE'} now, when they say yes. You pay them when your home settles. They charge interest and fees, so read their terms first.</p>
        </div>
    );
}
