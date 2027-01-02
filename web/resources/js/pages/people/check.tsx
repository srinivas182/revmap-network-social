import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CircleCheck, FileText } from '@/ui/icons';
import { useEffect, useState, type FormEvent } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { PlaceBox } from '@/ui/place-box';
import { Status } from '@/ui/status';
import { WorksIn } from '@/ui/works-in';

type Links = { register_link: string | null; portal_link: string | null; website_link: string | null };
type Props = {
    membership: { id: number; role: string; status: string; agency: string | null; needsName: boolean; needsLicence: boolean; needsProof: boolean };
    before: { abn: string; licence_number: string | null; licence_state: string | null; licence_expires_on: string | null } & Links | null;
    last: { status: string; reason: string | null; sentAt: string; businessName: string | null; tradingName: string | null; title: string | null; abn: string; licenceNumber: string | null; licenceState: string | null; licenceEnds: string | null; links: Links; documents: { id: string; kind: string; name: string }[] } | null;
    fields: { value: string; label: string }[]; worksIn: string[]; states: string[]; titles: string[]; needsPortal: boolean; registers: Record<string, string>; asked: { open: boolean; must: boolean; now: { name: string; status: string } | null } | null; others: { id: number; role: string; sentAt: string | null }[];
};
type Register = { valid: boolean; result: { found: boolean; active: boolean; name: string | null } | null };

const words: Record<string, [string, string]> = {
    todo: ['Get approved', 'About two minutes. Have your ABN and licence ready.'], waiting: ['We are checking your details', 'We email you the answer. Then your dashboard opens.'],
    more: ['We need one more thing', 'Add it below and send again.'], refused: ['We could not approve this', 'Correct the details and send again.'], paused: ['Send your new licence', 'Your role starts again after we check it.'], active: ['You are approved', 'Send a new licence before the old one ends, and nothing stops.'],
};

export default function CheckPage({ membership, last, before, fields, worksIn, states, titles, needsPortal, registers, asked, others }: Props) {
    // The agency opens the role of its agents. For everyone else a person at SRE does.
    const by = asked?.must ? (asked.now?.status === 'waiting' ? asked.now.name : 'your agency') : null;
    const [title, text] = by !== null && membership.status === 'waiting' ? (asked?.now?.status === 'waiting' ? [`Waiting for ${by}`, 'We have your details. We email you when the owner says yes.'] : ['Choose your agency', 'We have your details. The yes of your agency opens your role.']) : (words[membership.status] ?? ['Your checks', '']);
    const [edit, setEdit] = useState(!['waiting', 'active'].includes(membership.status));
    return (
        <>
            <Head title="My checks" />
            <PageTitle title={membership.status === 'todo' ? `Get approved: ${membership.role}` : title}>{text}</PageTitle>
            {others.length > 0 && membership.status !== 'waiting' && <div className="mb-4"><Notice><strong className="block">Each role has its own check</strong>{others.map((one) => <span key={one.id} className="block">{one.role}: we have your details{one.sentAt && `, sent ${formatDateTime(one.sentAt)}`}, and check them now. <Link href={`/checks/${one.id}`} className="font-semibold underline">See what I sent</Link></span>)}This page is for your {membership.role} role.</Notice></div>}
            {last?.reason && ['more', 'refused'].includes(last.status) && <div className="mb-4"><Notice tone="warn"><strong className="block">From the SRE team</strong>{last.reason}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">{asked?.must && <MyAgency key={asked.now?.status} id={membership.id} now={asked.now} must />}{edit ? <Details {...{ membership, last, before, fields, worksIn, states, titles, needsPortal, registers }} /> : (
                    <Card title={membership.role}>
                        <Sent last={last} />
                        <Button look="line" onClick={() => setEdit(true)} className="mt-4">{membership.status === 'active' ? 'Send a new licence' : 'Change my details'}</Button>
                    </Card>
                )}
                {asked && !asked.must && <MyAgency key={asked.now?.status} id={membership.id} now={asked.now} />}</div>
                <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="What happens next">
                    <ol className="space-y-3">{['We look up your ABN in the government register.', ...(by !== null ? [`The owner of ${by} says yes or no.`] : membership.needsLicence ? ['A person at SRE looks up your licence with your state.'] : []), 'We email you the answer.', 'You can publish, invite people and withdraw money.'].map((step, index) => <li key={step} className="flex gap-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action-soft text-sm font-semibold text-action-dark">{index + 1}</span><span className="pt-0.5">{step}</span></li>)}</ol>
                    <p className="mt-4 text-ink-soft">Your files are encrypted. Only you and the person who approves you can open them.</p>
                </Card>
                {membership.status !== 'active' && <Card title="While we check"><p className="font-medium">You can already</p><ul className="mt-1 list-disc space-y-1 pl-5 text-ink-soft"><li>Get your profile ready</li><li>Search, save and share homes</li><li>Use your other roles, at the top of the page</li></ul><p className="mt-3 font-medium">Opens after {by === null ? 'SRE' : by} says yes</p><ul className="mt-1 list-disc space-y-1 pl-5 text-ink-soft"><li>Your dashboard, enquiries and leads</li><li>Add and publish homes</li><li>Your page in Compare Agents</li><li>Invite people, and withdraw money</li></ul></Card>}</div>
            </div>
        </>
    );
}

const tomorrow = () => { const day = new Date(Date.now() + 86400000); return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`; };

/** An agent says where they work. The owner of the agency says yes, so nobody can use its name. */
function MyAgency({ id, now, must = false }: { must?: boolean; id: number; now: { name: string; status: string } | null }) {
    const [find, setFind] = useState('');
    const [busy, setBusy] = useState(false);
    const waits = now?.status === 'waiting';
    const wrong = (usePage().props.errors as Record<string, string>).agency;
    return (
        <Card title={must ? '1. Your agency' : 'Your agency'}>
            {waits ? <><p><strong className="font-semibold">We asked {now.name}.</strong> {must ? 'Send your details below too. The owner says yes or no, and you get an email.' : 'The owner says yes or no, and you get an email.'}</p><Button look="line" className="mt-4" onClick={() => router.delete(`/checks/${id}/agency`, { preserveScroll: true })}>Take it back</Button></> : <>
                {now?.status === 'yes' && <div className="mb-3"><Notice tone="good">{now.name} said yes. Choose it under Login As.</Notice></div>}
                {now?.status === 'no' && <div className="mb-3"><Notice tone="warn">{now.name} did not say yes. Please ask the owner.</Notice></div>}
                {now?.status !== 'yes' && <><p className="mb-3 text-ink-soft">{must ? 'Every agent works here through an agency. Choose yours. Its owner says yes, and then your role opens.' : 'Do you work for an agency? Choose it, and the owner says yes. On your own? Leave this empty.'}</p>
                <PlaceBox<{ id: number; name: string; place: string }> must={must} label="Find your agency" placeholder="Type the first letters, such as Sam for Sample Coast Realty" none="No approved agency has this name. Check the spelling." value={find} onChange={setFind} address="/checks/agencies" words={(one) => `${one.name}, ${one.place}`} onPick={(one) => { setFind(one.name); router.post(`/checks/${id}/agency`, { agency: one.id }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) }); }} />
                {wrong && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{wrong}</p>}<p role="status" className="mt-2 text-sm text-ink-soft">{busy ? 'One moment' : 'Not in the list? Ask the owner to join SRE first, or to invite you from Team.'}</p></>}
            </>}
        </Card>
    );
}

function Sent({ last }: { last: Props['last'] }) {
    if (!last) return null;
    const rows: [string, string | null][] = [['Name', last.businessName], ['ABN', last.abn], ['Licence', last.licenceNumber && `${last.licenceNumber}, ${last.licenceState}`], ['Licence ends', last.licenceEnds], ['Sent', formatDateTime(last.sentAt)]];
    return (
        <>
            <div className="mb-3"><Status value={last.status} /></div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">{rows.filter(([, value]) => value).map(([label, value]) => <div key={label} className="contents"><dt className="text-ink-soft">{label}</dt><dd className="font-medium">{value}</dd></div>)}</dl>
            {[last.links.register_link, last.links.portal_link, last.links.website_link].some(Boolean) && <ul className="mt-3">{[last.links.register_link, last.links.portal_link, last.links.website_link].filter((one) => one !== null).map((one) => <li key={one} className="wrap-anywhere text-ink-soft">{one}</li>)}</ul>}
            <ul className="mt-3">{last.documents.map((file) => <li key={file.id}><a href={`/documents/${file.id}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={18} aria-hidden />{file.name}</a></li>)}</ul>
        </>
    );
}

function Details({ membership, last, before, fields, worksIn, states, titles, needsPortal, registers }: Pick<Props, 'membership' | 'last' | 'before' | 'fields' | 'worksIn' | 'states' | 'titles' | 'needsPortal' | 'registers'>) {
    const links = last?.links ?? before;
    const form = useForm<{ works_in: string[]; business_name: string; abn: string; licence_number: string; licence_state: string; trading_name: string; title: string; licence_expires_on: string; register_link: string; portal_link: string; website_link: string; licence: File | null; proof: File | null; id: File | null }>({
        works_in: worksIn, business_name: last?.businessName ?? '', abn: last?.abn ?? before?.abn ?? '', licence_number: last?.licenceNumber ?? before?.licence_number ?? '', licence_state: last?.licenceState ?? before?.licence_state ?? 'VIC', licence_expires_on: [last?.licenceEnds, before?.licence_expires_on].find((day) => day && day >= tomorrow()) ?? '', trading_name: last?.tradingName ?? '', title: last?.title ?? '', register_link: links?.register_link ?? '', portal_link: links?.portal_link ?? '', website_link: links?.website_link ?? '', licence: null, proof: null, id: null,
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
    /** A file that we have already. A new licence date needs the new licence. */
    const kept = (kind: 'licence' | 'proof') => (kind === 'licence' && (last?.licenceEnds ?? '') < tomorrow() ? null : (last?.documents.find((one) => one.kind === kind)?.name ?? null));
    const submit = (event: FormEvent) => { event.preventDefault(); form.post(`/checks/${membership.id}`, { forceFormData: true, preserveScroll: true }); };
    return (
        <Card title={membership.agency ? `${membership.role}, ${membership.agency}` : membership.role}>
            <form onSubmit={submit} className="space-y-5">
                {membership.needsName && <TextField label={membership.needsProof ? 'Legal name of the group' : 'Business name'} required value={form.data.business_name} onChange={(event) => form.setData('business_name', event.target.value)} error={form.errors.business_name} />}
                {membership.needsProof && <div className="grid gap-5 sm:grid-cols-2"><TextField label="Name people know" help="Only when it is another name" maxLength={120} value={form.data.trading_name} onChange={(event) => form.setData('trading_name', event.target.value)} error={form.errors.trading_name} /><SelectField label="Your title in the group" required options={[{ value: '', label: 'Choose one' }, ...[...new Set([...titles, ...(form.data.title ? [form.data.title] : [])])].map((one) => ({ value: one, label: one }))]} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} /></div>}
                <div>
                    <TextField label="ABN" inputMode="numeric" placeholder="11 numbers" help={membership.needsProof ? 'Money can only go to a group with an ABN. A club can get one for free at abr.gov.au' : undefined} required value={form.data.abn} onChange={(event) => form.setData('abn', event.target.value)} error={form.errors.abn ?? (seen && !seen.valid ? 'This is not a real ABN. Its numbers do not fit together, so one of them is wrong.' : undefined)} />
                    {seen?.valid && seen.result && <p role="status" className={`mt-2 flex items-center gap-2 font-medium ${seen.result.active ? 'text-good' : 'text-warn'}`}>{seen.result.active ? <><CircleCheck size={19} aria-hidden />{seen.result.name}</> : 'The register says this ABN is not active.'}</p>}
                </div>
                {membership.needsLicence && (
                    <>
                        <WorksIn options={fields} value={form.data.works_in} onChange={(next) => form.setData('works_in', next)} error={form.errors.works_in} />
                        <div className="grid gap-5 sm:grid-cols-[1fr_1.6fr]">
                            <SelectField label="State" options={states.map((state) => ({ value: state, label: state }))} value={form.data.licence_state} onChange={(event) => form.setData('licence_state', event.target.value)} error={form.errors.licence_state} />
                            <TextField label="Licence number" required value={form.data.licence_number} onChange={(event) => form.setData('licence_number', event.target.value)} error={form.errors.licence_number} />
                        </div>
                        <TextField label="Licence ends on" type="date" min={tomorrow()} required value={form.data.licence_expires_on} onChange={(event) => form.setData('licence_expires_on', event.target.value)} error={form.errors.licence_expires_on} />
                        <FileField label={kept('licence') ? 'Another photo or PDF of your licence' : 'Photo or PDF of your licence'} required={!kept('licence')} help={kept('licence') ? `We have ${kept('licence')}. Add a file only when it changed.` : 'Take a photo or choose a file, up to 10 MB'} file={form.data.licence} onChange={(file) => form.setData('licence', file)} error={form.errors.licence} />
                        <fieldset className="space-y-5 rounded-card border border-line p-4"><legend className="px-1 font-semibold">Links that show who you are</legend>
                            <div><TextField label="Your entry in the state register" inputMode="url" autoCapitalize="none" spellCheck={false} required placeholder="https://" help="Find your licence there, and copy the address of the page. Has it no page of its own? Use the address of the register." value={form.data.register_link} onChange={(event) => form.setData('register_link', event.target.value)} error={form.errors.register_link} />
                                {registers[form.data.licence_state] && <div className="flex flex-wrap gap-x-5"><a href={registers[form.data.licence_state]} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">Open the {form.data.licence_state} register</a><button type="button" onClick={() => form.setData('register_link', registers[form.data.licence_state] ?? '')} className="min-h-11 font-medium text-action-dark underline">Use its address</button></div>}</div>
                            <TextField label="Your profile on realestate.com.au or Domain" inputMode="url" autoCapitalize="none" spellCheck={false} required={needsPortal} placeholder="https://www.realestate.com.au/agent/" help={needsPortal ? 'Open your own profile there, and copy its address' : 'Only when you have one'} value={form.data.portal_link} onChange={(event) => form.setData('portal_link', event.target.value)} error={form.errors.portal_link} />
                            <TextField label="Your page on the agency website" inputMode="url" autoCapitalize="none" spellCheck={false} required placeholder="https://" help="The page that shows your name and details" value={form.data.website_link} onChange={(event) => form.setData('website_link', event.target.value)} error={form.errors.website_link} />
                        </fieldset>
                    </>
                )}
                {membership.needsProof && <FileField label="Something that shows you act for the group" required={!kept('proof')} help={kept('proof') ? `We have ${kept('proof')}. Add a file only when it changed.` : 'Such as a letter or the minutes, up to 10 MB'} file={form.data.proof} onChange={(file) => form.setData('proof', file)} error={form.errors.proof} />}
                <FileField label="Photo ID (if we asked for it)" help="Deleted 30 days after we decide" file={form.data.id} onChange={(file) => form.setData('id', file)} error={form.errors.id} />
                <Button type="submit" busy={form.processing} busyText={sending(form.progress)} className="min-h-13 w-full text-lg">Send for approval</Button>
            </form>
        </Card>
    );
}
