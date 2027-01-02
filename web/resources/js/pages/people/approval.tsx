import { useState } from 'react';
import { Dialog } from '@/ui/dialog';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Eye, FileText } from '@/ui/icons';
import { formatBytes, formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { Status } from '@/ui/status';
import type { Row } from './approvals';
import { AbnHelp, LinkList, type AgentLink } from './links';

type Check = Row & { worksIn: string[];
    tradingName: string | null; title: string | null; status: string; reason: string | null; abn: string; sameAbn: string[]; register: { found: boolean; active: boolean; name: string | null; type: string | null; state: string | null; gst: boolean } | null;
    licenceNumber: string | null; licenceState: string | null; licenceEnds: string | null; keeper: [string, string] | null; links: AgentLink[]; needsPortal: boolean; hasAi: boolean; needsLicence: boolean; documents: { id: string; kind: string; name: string; size: number }[];
};
const kinds: Record<string, string> = { licence: 'Licence', id: 'Photo ID', proof: 'Proof for the group' };

export default function Approval({ check }: { check: Check }) {
    const form = useForm<{ decision: string; reason: string; checked: boolean }>({ decision: '', reason: '', checked: false });
    const [looking, setLooking] = useState<Check['documents'][number] | null>(null);
    const decide = (decision: string) => { form.transform((data) => ({ ...data, decision })); form.post(`/admin/approvals/${check.id}`); };
    const wrong = (usePage().props.errors as Record<string, string>).abn;
    const open = ['waiting', 'more'].includes(check.status);
    const facts: [string, string | null, string | null][] = [
        ['Name', check.business ?? check.name, check.register?.name ?? null], ['ABN', check.abn, check.register ? (check.register.active ? 'Active' : check.register.found ? 'Not active' : 'Not found') : null],
        ...(check.tradingName ? [['Known as', check.tradingName, null] as [string, string | null, string | null]] : []), ...(check.title ? [['Their title', check.title, null] as [string, string | null, string | null]] : []),
        ...(check.agency ? [['Agency', check.agency, null] as [string, string | null, string | null]] : []),
        ...(check.worksIn.length ? [['Works with', check.worksIn.join(', '), null] as [string, string | null, string | null]] : []),
        ['Kind', check.role, check.register?.type ?? null], ['State', check.licenceState, check.register?.state ?? null],
    ];
    return (
        <>
            <Head title={`Approve ${check.name}`} />
            <Link href="/admin/approvals" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All checks</Link>
            <PageTitle title={check.business ?? check.name}>{check.role}, {check.name}, {check.email}. Sent {formatDateTime(check.sentAt)}.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid gap-4 lg:gap-5">
                    {check.asks && <Notice><strong className="block">{check.asks} was asked too</strong>When the agency says yes, this person is approved by it and leaves this list. You can still decide first.</Notice>}
                    <Card title="They wrote, and the register says">
                        {check.sameAbn.length > 0 && <div className="mb-3"><Notice tone="warn"><strong className="block">Others use this ABN too</strong>{check.sameAbn.join('. ')}. That is fine when they work for the same agency. If not, ask first.</Notice></div>}
                        {!check.register && <div className="mb-3"><Notice tone="warn"><strong className="block">The register did not answer</strong>ABN Lookup was off or not answering. Look this ABN up in one of these ways.{open && <button type="button" onClick={() => router.post(`/admin/approvals/${check.id}/register`, {}, { preserveScroll: true })} className="flex min-h-11 items-center font-semibold underline">Ask the register again</button>}{wrong && <span role="alert" className="block font-medium text-bad">{wrong}</span>}</Notice></div>}
                        <div className="mb-4"><AbnHelp abn={check.abn} ai={check.hasAi ? `/admin/approvals/${check.id}/abn-search` : null} /></div>
                        <table className="w-full"><thead><tr className="text-left text-ink-soft"><th scope="col" className="py-2 font-medium"><span className="sr-only">Fact</span></th><th scope="col" className="py-2 font-medium">They wrote</th><th scope="col" className="py-2 font-medium">Register</th></tr></thead>
                            <tbody>{facts.map(([label, theirs, register]) => <tr key={label} className="border-t border-line align-top"><th scope="row" className="py-2.5 pr-4 text-left font-normal text-ink-soft">{label}</th><td className="py-2.5 pr-4 font-semibold wrap-anywhere">{theirs ?? '–'}</td><td className="py-2.5 wrap-anywhere">{label === 'ABN' && register ? <Badge tone={check.register?.active ? 'good' : 'bad'}>{register}</Badge> : register ?? '–'}</td></tr>)}</tbody></table>
                    </Card>
                    {check.needsLicence && <Card title="Licence"><p><strong className="font-semibold">{check.licenceNumber}</strong>, {check.licenceState}, ends {check.licenceEnds}</p>{check.keeper && <p className="mt-1 text-ink-soft">Look it up with: {check.keeper[0]}</p>}</Card>}
                    {check.needsLicence && <Card title="Links to check"><p className="mb-3 text-ink-soft">Open each one. The name, the photo and the agency must fit.</p><LinkList links={check.links} keeper={check.keeper} needsPortal={check.needsPortal} /></Card>}
                    <Card title="Files">{check.documents.length === 0 ? <p className="text-ink-soft">No files were needed.</p> : <ul>{check.documents.map((file) => <li key={file.id} className="flex min-h-16 flex-wrap items-center gap-x-3 gap-y-1 border-t border-line py-2 first:border-0"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 basis-40"><span className="block truncate font-medium">{kinds[file.kind] ?? file.kind}: {file.name}</span><span className="text-sm text-ink-soft">{formatBytes(file.size)}</span></span><button type="button" onClick={() => setLooking(file)} className="inline-flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Eye size={17} aria-hidden />View</button><a href={`/documents/${file.id}`} aria-label={`Download ${file.name}`} className="grid size-11 place-items-center rounded-control border border-line-strong hover:bg-canvas"><Download size={18} aria-hidden /></a></li>)}</ul>}</Card>
                </div>
                <Card title="Your decision">
                    {!open ? <><Status value={check.status} />{check.reason && <p className="mt-3">{check.reason}</p>}</> : (
                        <div className="space-y-4">
                            {check.needsLicence && <div><label className="flex items-start gap-3"><input type="checkbox" checked={form.data.checked} onChange={(event) => form.setData('checked', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I found this licence in the state register, and the name and date match.</span></label>{form.errors.checked && <p role="alert" className="mt-1.5 font-medium text-bad">{form.errors.checked}</p>}</div>}
                            <Button className="min-h-13 w-full" busy={form.processing} onClick={() => decide('approved')}>Approve</Button>
                            <hr className="border-line" />
                            <TextField required label="Message to them" help="Needed when you ask for more or refuse. They get it by email." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                            <div className="grid grid-cols-2 gap-2.5"><Button look="line" className="px-3" disabled={form.processing} onClick={() => decide('more')}>Ask for more</Button><Button look="line" className="px-3 text-bad" disabled={form.processing} onClick={() => decide('refused')}>Refuse</Button></div>
                        </div>
                    )}
                </Card>
            </div>
            <Dialog title={looking?.name ?? ''} open={looking !== null} onClose={() => setLooking(null)} wide>{looking && (/\.pdf$/i.test(looking.name) ? <div className="py-6 text-center"><p className="mb-4">A PDF opens in its own tab, so you can read every page.</p><a href={`/documents/${looking.id}?look=1`} target="_blank" rel="noopener" className="inline-flex min-h-12 items-center gap-2 rounded-control bg-action px-5 font-semibold text-white"><Eye size={18} aria-hidden />Open the PDF</a></div> : <img src={`/documents/${looking.id}?look=1`} alt={looking.name} className="mx-auto max-h-[75dvh] w-auto max-w-full" />)}</Dialog>
        </>
    );
}
