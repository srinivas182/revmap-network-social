import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatBytes, formatDateTime, formatNumber } from '@/lib/format';
import { sendPieces } from '@/lib/pieces';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { FileField } from '@/ui/file-field';
import { ExternalLink, MapPinned } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Sent = { id: number; name: string; size: number; got: number; states: string; status: 'sending' | 'reading' | 'done' | 'failed'; note: string | null; at: string };
type Props = { total: number; suburbs: number; piece: number; states: Record<string, number>; all: string[]; millions: Record<string, number>; free: number; file: Sent | null };

/** One file with every address of Australia. It comes from the admin's own computer, in pieces. */
export default function Addresses({ total, suburbs, piece, states, all, millions, free, file }: Props) {
    const [chosen, setChosen] = useState<File | null>(null);
    const [wanted, setWanted] = useState<string[]>(file?.states.split(',') ?? ['VIC']);
    const [got, setGot] = useState<number | null>(null);
    const [left, setLeft] = useState<number | null>(null);
    const [waiting, setWaiting] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const stopped = useRef(false);
    const busy = got !== null;
    const count = wanted.reduce((sum, one) => sum + (millions[one] ?? 0), 0);
    const needs = Math.ceil((2 * (chosen?.size ?? 1.2 * 1024 ** 3)) / 1024 ** 3 + 3 + 0.5 * count);
    const reading = file?.status === 'reading';
    usePoll(reading ? 5000 : 60000);
    useEffect(() => {
        if (!busy) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [busy]);
    useEffect(() => () => { stopped.current = true; }, []);

    const send = async () => {
        if (!chosen) return;
        setProblem(null);
        const start = await sendForm<{ id: number; got: number }>('/admin/addresses', { name: chosen.name, size: chosen.size, states: wanted });
        if (!start.ok) { setProblem(Object.values(start.errors)[0] ?? null); return; }
        stopped.current = false;
        setGot(start.answer.got);
        const since = Date.now();
        const answer = await sendPieces({
            file: chosen, address: `/admin/addresses/${start.answer.id}/piece`, got: start.answer.got, piece, isStopped: () => stopped.current, onWaiting: setWaiting,
            onGot: (now) => { setGot(now); const done = now - start.answer.got; if (done > 0) setLeft((((Date.now() - since) / done) * (chosen.size - now)) / 60000); },
        });
        setGot(null);
        setLeft(null);
        setWaiting(false);
        setProblem(answer);
        if (answer === null && !stopped.current) setChosen(null);
        router.reload();
    };
    const pause = () => { stopped.current = true; };
    const share = chosen && got !== null ? Math.floor((got / chosen.size) * 100) : 0;
    const half = !busy && file?.status === 'sending' && file.got > 0 ? file : null;

    return (
        <>
            <Head title="Addresses" />
            <PageTitle title="Addresses">Every address from the official file, G-NAF Core by Geoscape. With it, people type a few letters and pick the right address.</PageTitle>
            <KpiGrid items={[
                { label: 'Addresses', value: formatNumber(total), note: total > 1000 ? 'Ready to pick from' : 'Send the file below', tone: total > 1000 ? 'good' : 'warn' }, { label: 'Suburbs', value: formatNumber(suburbs), note: 'With their place on the map', tone: suburbs > 0 ? 'good' : 'warn' },
                { label: 'States', value: String(Object.keys(states).length), note: Object.keys(states).join(', ') || 'None yet', tone: 'plain' }, { label: 'Last file', value: file === null ? 'None' : { sending: 'Not finished', reading: 'Reading', done: 'Ready', failed: 'Look' }[file.status], note: file ? formatDateTime(file.at) : 'Nothing was sent yet', tone: file?.status === 'failed' ? 'bad' : file?.status === 'done' ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 *:min-w-0 lg:grid-cols-[1.35fr_1fr] lg:items-start lg:gap-5">
                <Card title="Send the file">
                    {reading ? <Notice tone="info">The file is here. We are reading the addresses of {file.states}. All of Australia takes an hour or two. You may close this page.{file?.note && <strong className="mt-1 block">{file.note}</strong>}</Notice> : busy && chosen ? (
                        <div aria-live="polite">
                            <p className="flex justify-between gap-3"><strong className="font-semibold">{share}%</strong><span className="text-ink-soft">{formatBytes(got)} of {formatBytes(chosen.size)}</span></p>
                            <div role="progressbar" aria-label="Sending the file" aria-valuenow={share} aria-valuemin={0} aria-valuemax={100} className="mt-2 h-3 overflow-hidden rounded-pill bg-line"><div className="h-full rounded-pill bg-chart-3" style={{ width: `${share}%` }} /></div>
                            <p className="mt-2 text-ink-soft">{waiting ? 'The connection is broken. We try again by ourselves.' : left === null ? 'Starting' : left < 1 ? 'Less than a minute to go' : `About ${Math.ceil(left)} minutes to go`}. Keep this page open.</p>
                            <Button look="line" onClick={pause} className="mt-4 w-full">Stop for now</Button>
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {file?.note && <Notice tone={file.status === 'done' ? 'good' : 'bad'}>{file.note}</Notice>}
                            {half && <Notice tone="info">{Math.floor((half.got / half.size) * 100)}% of {half.name} is here already. Choose the same file again, and it goes on from there.</Notice>}
                            <FileField label="The ZIP file from Geoscape" help="G-NAF-CORE, about 1 GB. Leave it closed." accept=".zip,.psv" file={chosen} onChange={(one) => { setChosen(one); setProblem(null); }} error={problem ?? undefined} />
                            <fieldset><legend className="font-medium">Which states?</legend><p className="text-sm text-ink-soft">Fewer states are ready sooner. You can send the file again for more.</p><div className="mt-2 grid grid-cols-4 gap-2">{all.map((one) => <label key={one} className={`flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-control border font-medium ${wanted.includes(one) ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong'}`}><input type="checkbox" className="size-4 accent-action" checked={wanted.includes(one)} onChange={() => setWanted(wanted.includes(one) ? wanted.filter((old) => old !== one) : [...wanted, one])} />{one}</label>)}</div><p className={`mt-2 text-sm ${needs > free ? 'font-medium text-bad' : 'text-ink-soft'}`}>About {count.toFixed(1)} million addresses. Needs {needs} GB of room, and {free} GB are free.{needs > free && ' Choose fewer states.'}</p></fieldset>
                            <Button className="w-full" disabled={!chosen || wanted.length === 0} onClick={() => void send()}>Send the file</Button>
                            {half && <Button look="line" className="w-full" onClick={() => router.delete(`/admin/addresses/${half.id}`, { preserveScroll: true })}>Throw away the half file</Button>}
                        </div>
                    )}
                </Card>
                <div className="grid gap-4 lg:gap-5">
                    <Card title="Where to get it"><ol className="list-decimal space-y-2 pl-5"><li>Fill in the form at Geoscape. They email a link.</li><li>Download the ZIP with G-NAF-CORE in its name. It is free.</li><li>Choose it here. If the line breaks, it goes on where it stopped.</li></ol><a href="https://geoscape.com.au/request-g-naf-core/" target="_blank" rel="noreferrer" className="mt-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline">Open the form<ExternalLink size={16} aria-hidden /></a><p className="mt-2 text-ink-soft">The licence does not allow using the addresses to send mail. <Link href="/admin/integrations/gnaf" className="font-medium text-action-dark hover:underline">Load from a web address instead</Link></p></Card>
                    <Card title="Addresses in each state" note={total > 0 ? formatNumber(total) : undefined}>{Object.keys(states).length === 0 ? <Empty title="No addresses yet" icon={MapPinned}>Send the file, and they show here.</Empty> : Object.keys(states).length === 1 ? <p className="flex items-center justify-between"><strong>{Object.keys(states)[0]}</strong><Badge tone="good">{formatNumber(Object.values(states)[0] ?? 0)}</Badge></p> : <ColumnChart title="Addresses in each state" name="Addresses" labels={Object.keys(states)} values={Object.values(states)} />}</Card>
                </div>
            </div>
        </>
    );
}
