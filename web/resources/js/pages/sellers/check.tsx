import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText } from '@/ui/icons';
import { formatBytes, formatDateTime } from '@/lib/format';
import { Pair } from '@/pages/payouts/parts';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';

type Props = { proof: { id: number; status: string; relation: string; words: string; signedBy: string; reason: string | null; at: string; files: { name: string; size: number }[]; gone: boolean }; card: { address: string; category: string; beds: number | null; land: number | null }; person: { name: string; email: string; since: string; phone: boolean }; doubts: string[]; isMine: boolean; mayReopen: boolean };

export default function CheckProof({ proof, card, person, doubts, isMine, mayReopen }: Props) {
    const form = useForm({ reason: '' });
    const send = (ok: boolean) => { form.transform((now) => ({ ...now, ok })); form.post(`/admin/sellers/proofs/${proof.id}`); };
    return (
        <>
            <Head title={card.address} />
            <Link href="/admin/sellers" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Sellers</Link>
            <PageTitle title={card.address}>{[card.category, card.beds && `${card.beds} bed`, card.land && `${card.land} m²`].filter(Boolean).join(', ')}</PageTitle>
            {doubts.length > 0 && <div className="mb-4"><Notice tone="warn"><strong className="block">Look twice</strong><ul className="list-disc pl-5">{doubts.map((one) => <li key={one}>{one}</li>)}</ul></Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <Card title="Is the home theirs?">
                    {proof.gone ? <p>The files are gone, 30 days after the decision.</p> : <ul className="mb-4">{proof.files.map((one, at) => <li key={one.name + at}><a href={`/admin/sellers/proofs/${proof.id}/files/${at}`} className="flex min-h-13 items-center gap-3 border-t border-line font-medium text-action-dark hover:underline"><FileText size={21} aria-hidden /><span className="min-w-0 flex-1 truncate">{one.name}</span><span className="font-normal text-ink-soft">{formatBytes(one.size)}</span></a></li>)}</ul>}
                    <p className="text-ink-soft">Look for: the same name, the same address, and a paper from the last 12 months. Each time you open a file is kept.</p>
                    {proof.status !== 'waiting' ? <><p className="mt-4 font-semibold">{proof.status === 'ok' ? 'Checked. The owner can go on.' : `Asked again: ${proof.reason}`}</p>{mayReopen && <form className="mt-4 grid gap-3 border-t border-line pt-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/sellers/proofs/${proof.id}/again`); }}><TextField required label="Was the yes too early? Write why" maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><Button type="submit" look="line" busy={form.processing}>Look at it again</Button></form>}</> : isMine ? <div className="mt-4"><Notice>This is your own home. Another person must look.</Notice></div> : <div className="mt-4 grid gap-3"><TextField required label="What do we need?" help="Only when you say no. They read it." maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><div className="grid grid-cols-2 gap-2.5"><Button look="line" busy={form.processing} onClick={() => send(false)}>Ask again</Button><Button busy={form.processing} onClick={() => send(true)}>It is theirs</Button></div></div>}
                </Card>
                <Card title="The owner"><dl><Pair name="Account">{person.name}</Pair><Pair name="Signed as">{proof.signedBy}</Pair><Pair name="Who they are">{proof.relation}</Pair><Pair name="Email">{person.email}</Pair><Pair name="Mobile">{person.phone ? 'Checked' : 'Not checked'}</Pair><Pair name="Sent">{formatDateTime(proof.at)}</Pair></dl><blockquote className="mt-4 rounded-control bg-canvas p-4">{proof.words}</blockquote></Card>
            </div>
        </>
    );
}
