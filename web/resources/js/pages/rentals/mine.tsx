import { copyText } from '@/lib/copy';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Circle, Copy, ShieldCheck } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { Papers, RenterForm, stepWords, tones, type Mine } from './parts';

type Application = { id: number; home: Home | null; status: string; label: string; isOpen: boolean; reason: string | null; moveOn: string; code: string | null; together: number; wiped: boolean; at: string; references: { asked: number; answered: number }; steps: { step: string; words: string | null; at: string }[] };
type Props = Mine & { open: boolean; deleteDays: number; formMonths: number; applications: Application[] };

export default function Renting(props: Props) {
    const { applications, form, missing, papers, open, deleteDays, formMonths } = props;
    const [editing, setEditing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const live = applications.filter((one) => one.isOpen);
    return (
        <>
            <Head title="Renting" />
            <PageTitle title="Renting" actions={<ButtonLink href="/search?market=rent">Find a rental</ButtonLink>}>One form for every home. It is free, and you see where you stand.</PageTitle>
            {!open && <div className="mb-4"><Notice>Applying here opens soon. You can fill in your form now.</Notice></div>}
            <KpiGrid items={[{ label: 'Open applications', value: String(live.length), note: applications.length ? `${applications.length} in all` : 'None yet', tone: live.length ? 'info' : 'plain' }, { label: 'Short list', value: String(live.filter((one) => ['short', 'offered'].includes(one.status)).length), note: 'Or better', tone: 'good' }, { label: 'My form', value: form === null ? 'Not filled in' : missing.length === 0 ? 'Ready' : `${missing.length} to add`, note: form === null ? 'About 5 minutes' : 'Used for every home', tone: form !== null && missing.length === 0 ? 'good' : 'warn' }]} />
            <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                <section aria-label="Applications" className="grid min-w-0 gap-3.5">{applications.length === 0 ? <Card><Empty title="No applications yet">Open a home for rent and press Apply.</Empty></Card> : applications.map((one) => <One key={one.id} one={one} />)}</section>
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    <Card title="My form">
                        {form === null ? <p className="text-ink-soft">Fill it in once. Then apply for a home in one minute.</p> : missing.length === 0 ? <p className="flex items-center gap-2 font-medium text-good"><Check size={20} aria-hidden />Everything is there.</p> : <><p className="text-ink-soft">This still helps:</p><ul className="mt-1 list-disc pl-5">{missing.map((one) => <li key={one}>{one}</li>)}</ul></>}
                        <Button className="mt-4 w-full" look={form === null ? 'action' : 'line'} onClick={() => setEditing(true)}>{form === null ? 'Fill in my form' : 'Change my form'}</Button>
                    </Card>
                    <Papers {...props} />
                    <Card title="Who sees this"><ul className="grid gap-2">{['Only the agent of a home you apply for.', 'Never for sale, and never used for adverts.', `After a no, their copy is deleted in ${deleteDays} days.`, `Not used for ${formMonths} months? We delete your form.`].map((one) => <li key={one} className="flex gap-2.5"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />{one}</li>)}</ul>{(form !== null || papers.length > 0) && <Button look="line" className="mt-4 w-full" onClick={() => setDeleting(true)}>Delete my form and papers</Button>}</Card>
                </div>
            </div>
            <Dialog title="My form" open={editing} onClose={() => setEditing(false)}><RenterForm mine={props} done={() => setEditing(false)} /></Dialog>
            <Dialog title="Delete my form and papers?" open={deleting} onClose={() => setDeleting(false)}><p>This cannot be undone. Applications you sent stay with the agent until they end.</p><Button look="danger" className="mt-4 w-full" onClick={() => router.delete('/renting/form', { preserveScroll: true, onSuccess: () => setDeleting(false) })}>Delete all of it</Button></Dialog>
        </>
    );
}

function One({ one }: { one: Application }) {
    const [copied, setCopied] = useState(false);
    const [asking, setAsking] = useState(false);
    const answer = (to: string) => router.post(`/renting/${one.id}/answer`, { to }, { preserveScroll: true, onSuccess: () => setAsking(false) });
    return (
        <Card>
            <div className="flex gap-4">{one.home?.photos[0] ? <img src={one.home.photos[0]} alt="" loading="lazy" className="size-20 shrink-0 rounded-control object-cover sm:size-24" /> : <span className="size-20 shrink-0 rounded-control bg-canvas sm:size-24" />}
                <div className="min-w-0 flex-1 wrap-anywhere"><Badge tone={tones[one.status]}>{one.label}</Badge><h2 className="mt-1.5 text-lg font-semibold">{one.home ? <Link href={`/property/${one.home.slug}`} className="hover:underline">{one.home.address}</Link> : 'A home that is not on the site any more'}</h2><p className="text-ink-soft">{one.home?.price} {one.home && '· '}Move in {formatDay(one.moveOn)}{one.together > 1 && ` · ${one.together} people together`}</p></div></div>
            {one.reason && <div className="mt-3"><Notice>{one.reason}</Notice></div>}
            {one.status === 'offered' && <div className="mt-4 grid grid-cols-2 gap-2"><Button onClick={() => answer('accepted')}>Yes, I take it</Button><Button look="line" onClick={() => setAsking(true)}>No, thank you</Button></div>}
            <ol className="mt-4 border-t border-line pt-3">{one.steps.map((step, at) => <li key={at} className="flex gap-3 pb-2"><Circle size={12} aria-hidden className={`mt-1.5 shrink-0 ${at === one.steps.length - 1 ? 'fill-action text-action' : 'fill-line-strong text-line-strong'}`} /><span><span className="font-medium">{stepWords[step.step] ?? step.step}</span> <span className="text-ink-soft">{formatDateTime(step.at)}</span></span></li>)}</ol>
            {one.references.asked > 0 && <p className="text-ink-soft">{one.references.answered} of {one.references.asked} people who know you answered.</p>}
            {one.code && <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-control bg-canvas px-4 py-2.5"><span>Moving in with someone? They apply with code <strong className="tracking-wider">{one.code}</strong>.</span><Button look="line" className="w-28 px-3" onClick={() => void copyText(one.code ?? '').then(() => setCopied(true))}><Copy size={17} aria-hidden />{copied ? 'Copied' : 'Copy'}</Button></div>}
            {one.isOpen && one.status !== 'offered' && <Button look="line" className="mt-3 w-full sm:w-auto" onClick={() => setAsking(true)}>Take it back</Button>}
            {one.wiped && <p className="mt-2 text-ink-soft">The agent does not have your form and papers any more.</p>}
            <Dialog title="Take your application back?" open={asking} onClose={() => setAsking(false)}><p>The agent knows at once. You can apply again while the home is for rent.</p><Button look="danger" className="mt-4 w-full" onClick={() => answer('withdrawn')}>Take it back</Button></Dialog>
        </Card>
    );
}
