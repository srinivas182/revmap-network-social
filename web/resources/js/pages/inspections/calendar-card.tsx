import { copyText } from '@/lib/copy';
import { router } from '@inertiajs/react';
import { CalendarSync, Copy } from '@/ui/icons';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';

export type CalendarLink = { link: string; google: string; app: string };
const line = 'flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';

export function CalendarCard({ calendar, renew }: { calendar: CalendarLink; renew: boolean }) {
    const [copied, setCopied] = useState(false);
    return (
        <Card title="Your calendar">
            <p>Add it once. New visits and new times then show in your own calendar by themselves.</p>
            <div className="mt-3 grid gap-2.5"><a href={calendar.google} target="_blank" rel="noopener" className={line}><CalendarSync size={18} aria-hidden />Google</a><a href={calendar.app} className={line}><CalendarSync size={18} aria-hidden />Apple or Outlook</a><Button look="line" onClick={() => copyText(calendar.link).then(() => setCopied(true), () => setCopied(false))}><Copy size={18} aria-hidden />{copied ? 'Copied' : 'Copy the address'}</Button></div>
            <p className="mt-3 text-sm text-ink-soft">Google can take some hours to look again. The emails we send change your calendar at once. Keep this address to yourself: whoever has it sees your visits.</p>
            {renew && <Button look="line" className="mt-2.5 w-full" onClick={() => router.post('/inspections/calendar', {}, { preserveScroll: true, onSuccess: () => setCopied(false) })}>Make a new address</Button>}
        </Card>
    );
}
