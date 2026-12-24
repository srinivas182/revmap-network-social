import { Head, router } from '@inertiajs/react';
import { CalendarDays, CheckCheck, Inbox, LifeBuoy, Megaphone, MessageCircle, SlidersHorizontal, UsersRound, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';

type Alert = { id: number; kind: string; title: string; words: string | null; at: string; isNew: boolean };
type Kind = { key: string; label: string; about: string; email: boolean; text: boolean };
type Props = { alerts: Alert[]; older: string | null; newer: string | null; kinds: Kind[]; quiet: { from: string; to: string; emails: boolean; zone: string }; zones: Record<string, string>; texts: boolean; hasPhone: boolean };
const icons: Record<string, LucideIcon> = { chat: MessageCircle, lead: Inbox, visit: CalendarDays, team: UsersRound, advert: Megaphone, support: LifeBuoy };

export default function Alerts({ alerts, older, newer, kinds, quiet, zones, texts, hasPhone }: Props) {
    const [choosing, setChoosing] = useState(false);
    useNews('alerts', () => router.reload({ only: ['alerts', 'news'] }), 30);
    return (
        <>
            <Head title="Alerts" />
            <PageTitle title="Alerts" actions={<><Button look="line" onClick={() => router.post('/alerts/read', {}, { preserveScroll: true })} disabled={!alerts.some((one) => one.isNew)}><CheckCheck size={19} aria-hidden />Mark all read</Button><Button look="line" className="lg:hidden" aria-expanded={choosing} onClick={() => setChoosing(!choosing)}><SlidersHorizontal size={19} aria-hidden />Choose</Button></>} />
            <div className="grid gap-4 lg:grid-cols-[1.3fr_1fr] lg:items-start lg:gap-5">
                <div className={`lg:order-2 ${choosing ? '' : 'max-lg:hidden'}`}><Choose kinds={kinds} quiet={quiet} zones={zones} texts={texts} hasPhone={hasPhone} /></div>
                <div className="min-w-0">
                    <Card>{alerts.length === 0 ? <Empty title="Nothing new">News about your messages and homes comes here.</Empty> : <ul>{alerts.map((one) => { const Icon = icons[one.kind] ?? MessageCircle; return <li key={one.id} className="border-t border-line first:border-0"><a href={`/alerts/${one.id}`} className="flex items-center gap-3.5 py-3 hover:text-action-dark"><span className={`grid size-11 shrink-0 place-items-center rounded-pill ${one.isNew ? 'bg-action text-white' : 'bg-canvas text-ink-soft'}`}><Icon size={20} aria-hidden /></span><span className="min-w-0 flex-1"><span className={`block wrap-anywhere ${one.isNew ? 'font-bold' : 'font-medium'}`}>{one.title}{one.isNew && <span className="sr-only">, new</span>}</span>{one.words && <span className="block truncate text-ink-soft">{one.words}</span>}<span className="block text-sm text-ink-soft">{formatDateTime(one.at)}</span></span></a></li>; })}</ul>}</Card>
                    {(older || newer) && <div className="mt-3 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Newer</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Older</ButtonLink>}</div>}
                </div>
            </div>
        </>
    );
}

function Choose({ kinds, quiet, zones, texts, hasPhone }: Pick<Props, 'kinds' | 'quiet' | 'zones' | 'texts' | 'hasPhone'>) {
    const [form, setForm] = useState({ email: Object.fromEntries(kinds.map((one) => [one.key, one.email])), text: Object.fromEntries(kinds.map((one) => [one.key, one.text])), quiet_from: quiet.from, quiet_to: quiet.to, quiet_emails: quiet.emails, zone: quiet.zone });
    const [busy, setBusy] = useState(false);
    const canText = texts && hasPhone;
    const columns = texts ? 'grid-cols-[1fr_3.5rem_3.5rem]' : 'grid-cols-[1fr_3.5rem]';
    return (
        <Card title="How we tell you">
            <div className={`grid ${columns} items-center gap-x-2`}>
                <span className="text-sm text-ink-soft">On this site you always see it</span><span aria-hidden className="text-center text-sm font-semibold">Email</span>{texts && <span aria-hidden className="text-center text-sm font-semibold">Text</span>}
                {kinds.map((one) => <div key={one.key} className="contents"><div className="border-t border-line py-2.5"><p className="font-semibold">{one.label}</p><p className="text-sm text-ink-soft">{one.about}</p></div><Toggle label={`${one.label} by email`} on={form.email[one.key] ?? false} onChange={(on) => setForm({ ...form, email: { ...form.email, [one.key]: on } })} />{texts && <Toggle label={`${one.label} by text`} disabled={!canText} on={canText && (form.text[one.key] ?? false)} onChange={(on) => setForm({ ...form, text: { ...form.text, [one.key]: on } })} />}</div>)}
            </div>
            {texts && !hasPhone && <div className="mt-3"><Notice>To get texts, <a href="/account/security" className="font-semibold underline">add your phone number</a> first.</Notice></div>}
            <h3 className="mt-5 mb-2 font-semibold">Quiet hours</h3>
            <div className="grid grid-cols-2 gap-3"><TextField label="From" type="time" value={form.quiet_from} onChange={(event) => setForm({ ...form, quiet_from: event.target.value })} /><TextField label="To" type="time" value={form.quiet_to} onChange={(event) => setForm({ ...form, quiet_to: event.target.value })} /></div>
            <div className="mt-3"><SelectField label="Your time" value={form.zone} onChange={(event) => setForm({ ...form, zone: event.target.value })} options={Object.entries(zones).map(([value, label]) => ({ value, label }))} /></div>
            <label className="mt-2 flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={form.quiet_emails} onChange={(event) => setForm({ ...form, quiet_emails: event.target.checked })} className="size-6 shrink-0 accent-action" />Hold emails too, not only texts</label>
            <p className="mt-1 text-sm text-ink-soft">What came at night arrives together in the morning. Codes and bills always come at once.</p>
            <Button className="mt-4 w-full" busy={busy} onClick={() => router.put('/alerts/choices', form, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Save</Button>
        </Card>
    );
}
