import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, TriangleAlert } from '@/ui/icons';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Signature } from '@/ui/sign-box';
import { Card, PageTitle } from '@/ui/card';
import { TextField, Toggle } from '@/ui/field';
import { Pair } from './parts';

type Props = { person: { id: number; member: string; email: string; kind: string; name: string; address: string; abn: string | null; abnName: string | null; gst: boolean; statement: string | null; words: string; signedBy: string; drawn: string | null; signedAt: string; bank: { name: string; bsb: string; number: string }; status: string; doubts: string[]; reason: string | null; askGst: boolean } };

export default function TaxPerson({ person }: Props) {
    const form = useForm<{ reason: string; gst: boolean }>({ reason: '', gst: person.gst });
    const send = (ok: boolean) => { form.transform((now) => ({ reason: now.reason || null, ...(person.askGst ? { gst: now.gst } : {}), ok })); form.post(`/admin/payouts/people/${person.id}`); };
    return (
        <>
            <Head title="Tax details" />
            <Link href="/admin/payouts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Payments</Link>
            <PageTitle title={person.member}>{person.email}</PageTitle>
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                {person.status === 'waiting' && <Card title="Check these">
                    <ul className="mb-4 grid gap-2.5">{person.doubts.map((one) => <li key={one} className="flex gap-3 rounded-control bg-warn-soft p-3.5"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0 text-warn" /><span>{one}</span></li>)}</ul>
                    {person.abn && <a href={`https://abr.business.gov.au/ABN/View?abn=${person.abn}`} target="_blank" rel="noreferrer" className="mb-3 inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">Open this ABN in the register</a>}
                    {person.askGst && <div className="mb-4 flex items-center justify-between gap-3"><span className="font-medium">Registered for GST</span><Toggle label="Registered for GST" on={form.data.gst} onChange={(on) => form.setData('gst', on)} /></div>}
                    <TextField required label="What must they change?" help="Only when you say no. They read it." maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                    <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" busy={form.processing} onClick={() => send(false)}>Say no</Button><Button busy={form.processing} onClick={() => send(true)}>It is right</Button></div>
                </Card>}
                <Card title="What they told us"><dl className="grid gap-2.5"><Pair name="Who">{person.kind}</Pair><Pair name="Legal name">{person.name}</Pair><Pair name="Address">{person.address}</Pair><Pair name="ABN">{person.abn ?? 'None'}</Pair>{person.abnName && <Pair name="In the register">{person.abnName}</Pair>}<Pair name="GST">{person.gst ? 'Registered' : 'Not registered'}</Pair><Pair name="Bank account">{person.bank.name}</Pair><Pair name="BSB and number">{person.bank.bsb} {person.bank.number}</Pair></dl></Card>
                <Card title="What they signed"><blockquote className="rounded-control bg-canvas p-4">{person.words}</blockquote><p className="mt-3 text-ink-soft">{person.signedBy}, {formatDateTime(person.signedAt)}</p>{person.drawn && <Signature path={person.drawn} />}</Card>
            </div>
        </>
    );
}
