import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import type { Rate } from '@/ui/day-rate';
import { Dialog } from '@/ui/dialog';

/** The owner stops for good. The package ends, and the people who shared the home get their part. */
export function StopSelling({ path, rate }: { path: string; rate: Rate | null }) {
    const errors = usePage().props.errors as Record<string, string>;
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const back = rate !== null && rate.ends ? rate.back : 0;
    return (
        <>
            <button type="button" className="mt-2 inline-flex min-h-11 items-center font-medium text-bad hover:underline" onClick={() => setSure(true)}>I do not sell any more</button>
            {errors.package && <Notice tone="bad">{errors.package}</Notice>}
            <Dialog title="Stop for good?" open={sure} onClose={() => setSure(false)}>
                <p>Your home comes off the site, and this package ends. Do you only want a break? Then pause it, which is free.</p>
                <p className="mt-2">{back > 0 ? `${formatMoney(back)} for unused days goes back to you.` : 'No money goes back.'} The people who shared your home get their part now.</p>
                <div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Keep it</Button><Button look="danger" busy={busy} onClick={() => router.post(path, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } })}>Stop for good</Button></div>
            </Dialog>
        </>
    );
}
