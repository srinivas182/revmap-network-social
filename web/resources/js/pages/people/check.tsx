import { Head, useForm } from '@inertiajs/react';
import { CircleCheck, FileText } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { Status } from '@/ui/status';

type Props = {
    membership: { id: number; role: string; status: string; agency: string | null; needsName: boolean; needsLicence: boolean; needsProof: boolean };
    last: { status: string; reason: string | null; sentAt: string; businessName: string | null; abn: string; licenceNumber: string | null; licenceState: string | null; licenceEnds: string | null; documents: { id: string; kind: string; name: string }[] } | null;
    states: string[];
};
type Register = { valid: boolean; result: { found: boolean; active: boolean; name: string | null } | null };

const words: Record<string, [string, string]> = {
    todo: ['Get approved', 'About two minutes. Have your ABN and licence ready.'], waiting: ['We are checking your details', 'We will email you. You can look around while you wait.'],
    more: ['We need one more thing', 'Add it below and send again.'], refused: ['We could not approve this', 'Correct the details and send again.'], paused: ['Send your new licence', 'Your role starts again after we check it.'], active: ['You are approved', 'Send a new licence before the old one ends, and nothing stops.'],
};

export default function CheckPage({ membership, last, states }: Props) {
    const [title, text] = words[membership.status] ?? ['Your checks', ''];
    const [edit, setEdit] = useState(!['waiting', 'active'].includes(membership.status));
    return (
        <>
            <Head title="My checks" />
            <PageTitle title={title}>{text}</PageTitle>
            {last?.reason && ['more', 'refused'].includes(last.status) && <div className="mb-4"><Notice tone="warn"><strong className="block">From the SRE team</strong>{last.reason}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                {edit ? <Details {...{ membership, last, states }} /> : (
                    <Card title={membership.role}>
                        <Sent last={last} />
                        <Button look="line" onClick={() => setEdit(true)} className="mt-4">{membership.status === 'active' ? 'Send a new licence' : 'Change my details'}</Button>
                    </Card>
                )}
                <Card title="What happens next">
                    <ol className="space-y-3">{['We look up your ABN in the government register.', ...(membership.needsLicence ? ['A person at SRE looks up your licence with your state.'] : []), 'We email you the answer.', 'You can publish, invite people and withdraw money.'].map((step, index) => <li key={step} className="flex gap-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action-soft text-sm font-semibold text-action-dark">{index + 1}</span><span className="pt-0.5">{step}</span></li>)}</ol>
                    <p className="mt-4 text-ink-soft">Your files are encrypted. Only you and the person who approves you can open them.</p>
                </Card>
            </div>
        </>
    );
}

function Sent({ last }: { last: Props['last'] }) {
    if (!last) return null;
    const rows: [string, string | null][] = [['Name', last.businessName], ['ABN', last.abn], ['Licence', last.licenceNumber && `${last.licenceNumber}, ${last.licenceState}`], ['Licence ends', last.licenceEnds], ['Sent', formatDateTime(last.sentAt)]];
    return (
        <>
            <div className="mb-3"><Status value={last.status} /></div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">{rows.filter(([, value]) => value).map(([label, value]) => <div key={label} className="contents"><dt className="text-ink-soft">{label}</dt><dd className="font-medium">{value}</dd></div>)}</dl>
            <ul className="mt-3">{last.documents.map((file) => <li key={file.id}><a href={`/documents/${file.id}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={18} aria-hidden />{file.name}</a></li>)}</ul>
        </>
    );
}

function Details({ membership, last, states }: Props) {
    const form = useForm<{ business_name: string; abn: string; licence_number: string; licence_state: string; licence_expires_on: string; licence: File | null; proof: File | null; id: File | null }>({
        business_name: last?.businessName ?? '', abn: last?.abn ?? '', licence_number: last?.licenceNumber ?? '', licence_state: last?.licenceState ?? 'VIC', licence_expires_on: '', licence: null, proof: null, id: null,
    });
    const [register, setRegister] = useState<Register | null>(null);
    const digits = form.data.abn.replace(/\D/g, '');
    useEffect(() => {
        if (digits.length !== 11) return;
        const stop = new AbortController();
        fetch(`/checks/abn?abn=${digits}`, { signal: stop.signal, headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? answer.json() : null)).then((found: Register | null) => setRegister(found)).catch(() => undefined);
        return () => stop.abort();
    }, [digits]);
    const seen = digits.length === 11 ? register : null;
    const submit = (event: FormEvent) => { event.preventDefault(); form.post(`/checks/${membership.id}`, { forceFormData: true, preserveScroll: true }); };
    return (
        <Card title={membership.agency ? `${membership.role}, ${membership.agency}` : membership.role}>
            <form onSubmit={submit} className="space-y-5">
                {membership.needsName && <TextField label={membership.role === 'Community group' ? 'Group name' : 'Business name'} required value={form.data.business_name} onChange={(event) => form.setData('business_name', event.target.value)} error={form.errors.business_name} />}
                <div>
                    <TextField label="ABN" inputMode="numeric" placeholder="11 numbers" required value={form.data.abn} onChange={(event) => form.setData('abn', event.target.value)} error={form.errors.abn ?? (seen && !seen.valid ? 'Check the 11 numbers. This is not a valid ABN.' : undefined)} />
                    {seen?.valid && seen.result && <p role="status" className={`mt-2 flex items-center gap-2 font-medium ${seen.result.active ? 'text-good' : 'text-warn'}`}>{seen.result.active ? <><CircleCheck size={19} aria-hidden />{seen.result.name}</> : 'The register says this ABN is not active.'}</p>}
                </div>
                {membership.needsLicence && (
                    <>
                        <div className="grid gap-5 sm:grid-cols-[1fr_1.6fr]">
                            <SelectField label="State" options={states.map((state) => ({ value: state, label: state }))} value={form.data.licence_state} onChange={(event) => form.setData('licence_state', event.target.value)} error={form.errors.licence_state} />
                            <TextField label="Licence number" required value={form.data.licence_number} onChange={(event) => form.setData('licence_number', event.target.value)} error={form.errors.licence_number} />
                        </div>
                        <TextField label="Licence ends on" type="date" required value={form.data.licence_expires_on} onChange={(event) => form.setData('licence_expires_on', event.target.value)} error={form.errors.licence_expires_on} />
                        <FileField label="Photo or PDF of your licence" help="Take a photo or choose a file, up to 10 MB" file={form.data.licence} onChange={(file) => form.setData('licence', file)} error={form.errors.licence} />
                    </>
                )}
                {membership.needsProof && <FileField label="Something that shows you act for the group" help="Such as a letter or the minutes, up to 10 MB" file={form.data.proof} onChange={(file) => form.setData('proof', file)} error={form.errors.proof} />}
                <FileField label="Photo ID (if we asked for it)" help="Deleted 30 days after we decide" file={form.data.id} onChange={(file) => form.setData('id', file)} error={form.errors.id} />
                <Button type="submit" busy={form.processing} busyText="Sending" className="min-h-13 w-full text-lg">Send for approval</Button>
            </form>
        </Card>
    );
}
