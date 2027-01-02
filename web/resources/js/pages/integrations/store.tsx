import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatBytes, formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';

type One = { key: string; name: string; files: number; copied: number; freed: number; bytes: number; wants: string | null; wrong: string | null; doneAt: string | null };
type State = { isOn: boolean; stores: One[] };
type What = 'copy' | 'free' | 'back';
const words: Record<What, { title: string; text: string; button: string }> = {
    copy: { title: 'Copy all files?', text: 'Every photo and paper is copied to the store and compared. Nothing is taken away here. People notice nothing. With many files it goes on for some time, and you can leave this page.', button: 'Copy all files' },
    free: { title: 'Make room on the server?', text: 'Files that are older than 7 days are compared once more, byte by byte, and then they leave this server. They stay in the store and open as before. From then on the site needs the store: never delete it, and do not change its name.', button: 'Make room' },
    back: { title: 'Bring all files back?', text: 'What is only in the store comes back to this server. Do this before you leave the store or change to another one. Nothing is deleted in the store.', button: 'Bring them back' },
};

/** How many files are in the store, and the three things HQ can do with them. */
export function StoreCard({ isOn }: { isOn: boolean }) {
    const [now, setNow] = useState<State | null>(null);
    const [asking, setAsking] = useState<What | null>(null);
    const [busy, setBusy] = useState(false);
    const [round, setRound] = useState(0);
    const wrong = (usePage().props.errors as Record<string, string>).store;
    useEffect(() => {
        const look = () => void fetch('/admin/files/store', { headers: { Accept: 'application/json' } }).then(async (answer) => { if (answer.ok) setNow((await answer.json()) as State); }).catch(() => undefined);
        look();
        const timer = setInterval(look, 15000);
        return () => clearInterval(timer);
    }, [isOn, round]);
    if (now === null) return null;
    const isWorking = now.stores.some((one) => one.wants !== null);
    const isDone = now.stores.every((one) => one.doneAt !== null);
    const freed = now.stores.reduce((sum, one) => sum + one.freed, 0);
    const press = (what: What) => router.post('/admin/files/store', { what }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRound(round + 1); }, onSuccess: () => setAsking(null) });
    return (
        <Card title="Your files">
            {!isOn && <p className="mb-3 text-ink-soft">Switched off. New files stay on this server.{freed > 0 && ' What is in the store still opens.'}</p>}
            <ul>{now.stores.map((one) => (
                <li key={one.key} className="border-t border-line py-3 first:border-0 first:pt-0">
                    <div className="flex flex-wrap items-center justify-between gap-2"><strong className="font-semibold">{one.name}</strong><Badge tone={one.wrong ? 'bad' : one.wants ? 'info' : one.doneAt ? 'good' : 'plain'}>{one.wrong ? 'Look here' : one.wants ? 'Working' : one.doneAt ? 'Copied and compared' : 'Not started'}</Badge></div>
                    <p className="text-ink-soft">{formatNumber(one.copied)} of {formatNumber(one.files)} files in the store{one.bytes > 0 && `, ${formatBytes(one.bytes)}`}{one.freed > 0 && `. ${formatNumber(one.freed)} only there`}</p>
                    {one.files > 0 && <div aria-hidden className="mt-1.5 h-2.5 overflow-hidden rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: `${(one.copied / one.files) * 100}%` }} /></div>}
                    {one.doneAt && <p className="mt-1 text-sm text-ink-soft">All compared {formatDateTime(one.doneAt)}</p>}
                    {one.wrong && <div className="mt-2"><Notice tone="bad">{one.wrong}</Notice></div>}
                </li>
            ))}</ul>
            <div className="mt-3 grid gap-2.5">
                <Button disabled={!isOn || isWorking} onClick={() => setAsking('copy')}>Copy all files</Button>
                <Button look="line" disabled={!isOn || isWorking || !isDone} onClick={() => setAsking('free')}>Make room on the server</Button>
                {freed > 0 && <Button look="line" disabled={isWorking} onClick={() => setAsking('back')}>Bring all files back</Button>}
            </div>
            <Dialog title={asking ? words[asking].title : ''} open={asking !== null} onClose={() => setAsking(null)}>{asking && <><p>{words[asking].text}</p>{wrong && <div className="mt-3"><Notice tone="bad">{wrong}</Notice></div>}<div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setAsking(null)}>Not now</Button><Button busy={busy} onClick={() => press(asking)}>{words[asking].button}</Button></div></>}</Dialog>
        </Card>
    );
}
