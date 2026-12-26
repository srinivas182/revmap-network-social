import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Fold } from '@/ui/fold';
import { BadgeCheck, CalendarDays, Eye, Inbox, KeyRound, House, Mail, Megaphone, PencilLine, Plus, Search, Send, StickyNote, UsersRound, Wallet, Lightbulb, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Chips } from '../sharing/tabs';

type Letter = { key: string; group: string; name: string; when: string; subject: string; changed: string | null };
type Own = { key: string; name: string; subject: string; at: string; sent: { at: string; total: number } | null };
type Props = { letters: Letter[]; own: Own[]; counts: { sent: number; failed: number; changed: number }; days: { at: string; total: number }[]; starts: { key: string; name: string; about: string }[]; canEmail: boolean; email: string };
const signs: Record<string, [LucideIcon, string]> = {
    'Signing in': [KeyRound, 'bg-[#e6f0ff] text-[#0b5fe0]'], 'Leads and messages': [Inbox, 'bg-[#fdeaec] text-[#c4283a]'], 'Visits, offers and rentals': [CalendarDays, 'bg-[#e2f4fd] text-[#0277a8]'],
    'Homes and sellers': [House, 'bg-[#e3f5ec] text-[#12805c]'], 'People, groups and tasks': [UsersRound, 'bg-[#fff3dc] text-[#a86400]'], 'Money and adverts': [Wallet, 'bg-[#e3f5ec] text-[#12805c]'],
};
const startSigns: Record<string, LucideIcon> = { news: Megaphone, tips: Lightbulb, event: CalendarDays, empty: StickyNote };

export default function Letters({ letters, own, counts, days, starts, canEmail, email }: Props) {
    const [words, setWords] = useState('');
    const [group, setGroup] = useState('all');
    const [open, setOpen] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const find = words.trim().toLowerCase();
    const groups = [...new Set(letters.map((one) => one.group))];
    const fits = (one: { name: string; subject: string }) => find === '' || `${one.name} ${one.subject}`.toLowerCase().includes(find);
    const seen = letters.filter((one) => fits(one) && (group === 'all' || (group === 'changed' ? one.changed !== null : one.group === group)));
    const mine = own.filter(fits);
    return (
        <>
            <Head title="Emails" />
            <PageTitle title="Emails" actions={<Button onClick={() => setAdding(true)}><Plus size={19} aria-hidden />New email</Button>}>Change the words of any email, or write your own. The top and the bottom stay the same.</PageTitle>
            {!canEmail && <div className="mb-4"><Notice tone="warn">Email is not on yet, so tests cannot be sent. Set up Brevo in Integrations.</Notice></div>}
            <KpiGrid items={[
                { label: 'Emails in 30 days', value: formatNumber(counts.sent), note: 'Sent by the platform', tone: 'plain', trend: days.map((one) => one.total) },
                { label: 'Arrived', value: counts.sent === 0 ? '–' : `${Math.round(((counts.sent - counts.failed) / counts.sent) * 1000) / 10}%`, note: counts.failed === 0 ? 'None failed' : `${formatNumber(counts.failed)} failed`, tone: counts.failed === 0 ? 'good' : 'bad' },
                { label: 'In your own words', value: `${counts.changed} of ${letters.length}`, note: 'The others have the usual words', tone: 'plain' },
                { label: 'Written by you', value: formatNumber(own.length), note: own.length === 0 ? 'Press New email' : 'Below', tone: 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[1.9fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Written by you">
                        {mine.length === 0 ? <Empty title={own.length === 0 ? 'No emails of your own yet' : 'Nothing found'} icon={Mail}>{own.length === 0 ? 'Write news, tips or an invitation, and send it to everyone with one role.' : 'Try another word.'}</Empty>
                            : <ul>{mine.map((one) => <Row key={one.key} at={one.key} name={one.name} subject={one.subject} about={one.sent ? `Sent to ${formatNumber(one.sent.total)} on ${formatDay(one.sent.at)}` : 'Not sent yet'} sign={[Megaphone, 'bg-action-soft text-action-dark']} badge={one.sent ? null : <Badge tone="warn">Draft</Badge>} canEmail={canEmail} isOwn />)}</ul>}
                    </Card>
                    <Card title="Sent by the platform" note={`${letters.length} emails`}>
                        <label className="relative mb-3 block"><span className="sr-only">Find an email</span><Search size={19} aria-hidden className="absolute top-3.5 left-3.5 text-ink-soft" /><input type="search" value={words} onChange={(event) => setWords(event.target.value)} placeholder="Find an email, such as lead or bill" className="block min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3.5 pl-11 placeholder:text-ink-soft" /></label>
                        <div className="mb-2"><Chips label="Which emails" items={[{ key: 'all', label: 'All' }, ...(counts.changed > 0 ? [{ key: 'changed', label: 'Changed', total: counts.changed }] : []), ...groups.map((one) => ({ key: one, label: one }))]} value={group} onChange={setGroup} /></div>
                        {seen.length === 0 && <Empty title="Nothing found" icon={Mail}>Try another word, or press All.</Empty>}
                        <div className="mt-4 grid gap-2.5">{groups.map((title) => {
                            const some = seen.filter((one) => one.group === title);
                            if (some.length === 0) return null;
                            const [Icon, colour] = signs[title] ?? [Mail, 'bg-canvas'];
                            // Whoever searched or chose a group sees the emails at once.
                            const isOpen = open === title || find !== '' || group !== 'all';
                            return <Fold key={title} title={<span className="flex items-center gap-3"><span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={18} /></span>{title}</span>} side={<Badge>{some.length}</Badge>} open={isOpen} onToggle={() => setOpen(open === title ? null : title)}><ul>{some.map((one) => <Row key={one.key} at={one.key} name={one.name} subject={one.subject} about={one.when} sign={[Icon, colour]} badge={one.changed && <Badge tone="good"><BadgeCheck size={15} aria-hidden />Your words</Badge>} canEmail={canEmail} />)}</ul></Fold>;
                        })}</div>
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Sent each day" note="last 14 days">{days.some((one) => one.total > 0) ? <ColumnChart title="Emails each day" name="Emails" height={190} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /> : <Empty title="No emails yet">They show here from the first one.</Empty>}</Card>
                    <Card title="Good to know"><ul className="grid gap-3 text-ink-soft"><li><strong className="font-semibold text-ink">What happened stays in.</strong> The code, the lead or the bill is a part you can move, but not remove.</li><li><strong className="font-semibold text-ink">News needs a yes.</strong> Your own emails go to members who said yes to news. The others see it under the bell.</li><li><strong className="font-semibold text-ink">Tests</strong> go to {email}.</li></ul></Card>
                </div>
            </div>
            <Dialog title="New email" open={adding} onClose={() => setAdding(false)}><Add starts={starts} /></Dialog>
        </>
    );
}

function Row({ at, name, subject, about, sign: [Icon, colour], badge, canEmail, isOwn = false }: { at: string; name: string; subject: string; about: string; sign: [LucideIcon, string]; badge: ReactNode; canEmail: boolean; isOwn?: boolean }) {
    const base = 'flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-2 font-semibold hover:bg-canvas disabled:cursor-not-allowed disabled:opacity-50';
    return (
        <li className="flex flex-col gap-3 border-t border-line py-3.5 first:border-0 lg:flex-row lg:items-center">
            <div className="flex min-w-0 flex-1 items-center gap-3.5"><span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={21} /></span><div className="min-w-0 flex-1"><p className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><Link href={`/admin/emails/${at}/edit`} className="font-semibold hover:text-action-dark">{name}</Link>{badge}</p><p className="truncate text-sm text-ink-soft">{subject.replace('{first}', 'Sam')}</p><p className="text-sm text-ink-soft">{about}</p></div></div>
            <div className="grid shrink-0 grid-cols-3 gap-2 lg:w-81">
                <Link href={`/admin/emails/${at}/edit`} aria-label={`Edit ${name}`} className={base}><PencilLine size={18} aria-hidden />Edit</Link>
                <a href={`/admin/emails/${at}`} target="_blank" rel="noreferrer" aria-label={`View ${name}`} className={base}><Eye size={18} aria-hidden />View</a>
                {isOwn ? <Link href={`/admin/emails/${at}/edit?send=1`} aria-label={`Send ${name}`} className={base}><Send size={18} aria-hidden />Send</Link> : <button type="button" disabled={!canEmail} aria-label={`Send me a test of ${name}`} title="Send me a test" onClick={() => router.post('/admin/emails/test', { key: at }, { preserveScroll: true })} className={base}><Send size={18} aria-hidden />Test</button>}
            </div>
        </li>
    );
}

function Add({ starts }: { starts: Props['starts'] }) {
    const form = useForm({ name: '', start: starts[0]?.key ?? 'empty' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/emails'); }}>
            <TextField label="Name" help="Only your team sees it" required maxLength={80} placeholder="Spring news" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
            <fieldset><legend className="mb-1.5 font-medium">Start with</legend><div className="grid grid-cols-2 gap-2.5">{starts.map((one) => { const Icon = startSigns[one.key] ?? Mail; return <label key={one.key} className={`flex cursor-pointer flex-col gap-1 rounded-2xl border-2 p-3.5 focus-within:outline-2 focus-within:outline-action ${form.data.start === one.key ? 'border-action bg-action-soft' : 'border-line'}`}><input type="radio" name="start" className="sr-only" checked={form.data.start === one.key} onChange={() => form.setData('start', one.key)} /><Icon size={24} aria-hidden className="mb-1 text-action" /><strong className="font-semibold">{one.name}</strong><span className="text-sm text-ink-soft">{one.about}</span></label>; })}</div></fieldset>
            <Button type="submit" busy={form.processing} className="w-full">Start writing</Button>
        </form>
    );
}
