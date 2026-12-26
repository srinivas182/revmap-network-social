import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { Toggle } from '@/ui/field';
import { CalendarDays, CircleCheck, Gift, HeartHandshake, House, KeyRound, Mail, PartyPopper, Pencil, Star, TrendingUp, Trophy, UsersRound, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';

export type Mail = { key: string; name: string; when: string; people: number; sent: number; opened: number; on: boolean; icon: string; subject: string; lines: string[] };
export type Group = { key: string; title: string; words: string; mails: Mail[] };
type From = { name: string; reply: string; company: string; logo: string | null; person: string; role: string; phone: string; photo: string | null };
type Props = { groups: Group[]; from: From; numbers: { sent: number; opened: number; replies: number; people: number; may: number }; days: { at: string; total: number }[]; next: { day: string; name: string; people: number }[]; open?: string };

const icons: Record<string, LucideIcon> = { gift: Gift, home: House, key: KeyRound, star: Star, trophy: Trophy, up: TrendingUp, mail: Mail, party: PartyPopper, day: CalendarDays, hand: HeartHandshake, people: UsersRound };

export default function Campaigns({ groups, from, numbers, days, next, open }: Props) {
    const [all, setAll] = useState(groups);
    const [seen, setSeen] = useState<string | null>(open ?? null);
    const mails = all.flatMap((one) => one.mails);
    const on = mails.filter((one) => one.on).length;
    const put = (test: (mail: Mail) => boolean, value: boolean) => setAll((now) => now.map((group) => ({ ...group, mails: group.mails.map((mail) => (test(mail) ? { ...mail, on: value } : mail)) })));
    const shown = mails.find((one) => one.key === seen) ?? null;
    return (
        <>
            <Head title="Campaigns" />
            <PageTitle title="Campaigns">Switch one on. After that, every email goes by itself on the right day, with your logo and name.</PageTitle>
            <div className="mb-5 flex flex-wrap gap-2"><span className="flex min-h-11 items-center rounded-pill border border-action bg-action px-4 font-medium text-white">Campaigns to people</span><Link href="/workflows" className="flex min-h-11 items-center rounded-pill border border-line-strong bg-surface px-4 font-medium hover:bg-canvas">My own workflows</Link></div>
            <KpiGrid items={[
                { label: 'Switched on', value: `${on} of ${mails.length}`, note: 'They work by themselves', tone: 'good' }, { label: 'People who may get emails', value: formatNumber(numbers.may), note: `Of ${formatNumber(numbers.people)} contacts`, tone: 'plain' },
                { label: 'Emails opened', value: `${Math.round((numbers.opened / numbers.sent) * 100)}%`, note: `Of ${formatNumber(numbers.sent)} in 30 days`, tone: 'good', trend: days.map((one) => one.total) }, { label: 'Answers to you', value: formatNumber(numbers.replies), note: 'Last 30 days', tone: 'good' },
            ]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.7fr_1fr] xl:items-start xl:gap-5">
                <div className="grid gap-4 *:min-w-0 xl:gap-5">{all.map((group) => { const some = group.mails.filter((one) => one.on).length; const every = some === group.mails.length; return (
                    <Card key={group.key}>
                        <div className="mb-2 flex items-start justify-between gap-3"><div className="min-w-0"><h2 className="text-lg font-bold">{group.title}<span className="ml-2 text-sm font-normal text-ink-soft">{some} of {group.mails.length} on</span></h2><p className="text-ink-soft">{group.words}</p></div><button type="button" onClick={() => put((mail) => group.mails.some((one) => one.key === mail.key), !every)} className="min-h-11 shrink-0 font-semibold text-action-dark hover:underline">{every ? 'All off' : 'All on'}</button></div>
                        <ul>{group.mails.map((mail) => { const Icon = icons[mail.icon] ?? Mail; return (
                            <li key={mail.key} className="flex items-center gap-3 border-t border-line py-2.5 last:pb-0">
                                <span aria-hidden className={`grid size-10 shrink-0 place-items-center rounded-xl ${mail.on ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}><Icon size={20} /></span>
                                <button type="button" onClick={() => setSeen(mail.key)} className="group min-w-0 flex-1 text-left"><strong className="block font-semibold group-hover:text-action-dark">{mail.name}</strong><span className="block text-sm text-ink-soft">{mail.when}<span className="sm:hidden">, {formatNumber(mail.people)} people</span></span></button>
                                <span className="hidden w-24 shrink-0 text-right text-sm text-ink-soft sm:block"><strong className="block text-base text-ink">{formatNumber(mail.people)}</strong>people</span>
                                <span className="hidden w-24 shrink-0 text-right text-sm text-ink-soft md:block"><strong className="block text-base text-ink">{mail.sent === 0 ? 'None' : `${Math.round((mail.opened / mail.sent) * 100)}%`}</strong>{mail.sent === 0 ? 'sent yet' : 'opened'}</span>
                                <Toggle on={mail.on} label={mail.name} onChange={(value) => put((one) => one.key === mail.key, value)} />
                            </li>); })}</ul>
                    </Card>); })}</div>
                <div className="grid gap-4 *:min-w-0 xl:gap-5">
                    <Card title="In every email"><Sender from={from} /><Button look="line" className="mt-4 w-full"><Pencil size={18} aria-hidden />Change logo, name or signature</Button></Card>
                    <Card title="Goes out next"><ul>{next.map((one) => <li key={one.day + one.name} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><span className="w-20 shrink-0 text-sm font-semibold text-ink-soft">{one.day}</span><span className="min-w-0 flex-1">{one.name}</span><Badge tone="info">{formatNumber(one.people)}</Badge></li>)}</ul></Card>
                    <Card title="Emails sent" note="last 14 days"><ColumnChart title="Emails sent each day" name="Emails" height={170} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                </div>
            </div>
            <Dialog title={shown?.name ?? ''} wide open={shown !== null} onClose={() => setSeen(null)}>{shown && <One mail={shown} from={from} put={(value) => put((one) => one.key === shown.key, value)} />}</Dialog>
        </>
    );
}

function Sender({ from }: { from: From }) {
    return <div className="flex items-center gap-3.5">{from.logo && <img src={from.logo} alt="" className="h-13 w-auto max-w-28 object-contain" />}<dl className="min-w-0 text-sm">{([['From', from.name], ['Answers go to', from.reply]] as const).map(([label, value]) => <div key={label} className="flex gap-1.5"><dt className="shrink-0 text-ink-soft">{label}</dt><dd className="truncate font-semibold">{value}</dd></div>)}<div className="mt-1 flex items-center gap-1.5 text-good"><CircleCheck size={16} aria-hidden />Signature with photo</div></dl></div>;
}

/** One email: how it looks on the right, and the few things to choose on the left. The words themselves stay as they are. */
function One({ mail, from, put }: { mail: Mail; from: From; put: (value: boolean) => void }) {
    const [own, setOwn] = useState('Our new coffee machine is ready. Come by for a cup.');
    return (
        <div className="grid gap-6 lg:grid-cols-[1fr_1.35fr] lg:items-start">
            <div className="grid gap-5">
                <div className={`flex items-center justify-between gap-3 rounded-2xl px-4 py-3 ${mail.on ? 'bg-good-soft' : 'bg-canvas'}`}><span><strong className="block">{mail.on ? 'On' : 'Off'}</strong><span className="text-sm text-ink-soft">{mail.on ? 'Goes by itself' : 'Nothing is sent'}</span></span><Toggle on={mail.on} label={mail.name} onChange={put} /></div>
                <dl className="grid gap-3">{([['When', `${mail.when}, 9:00 am`], ['Who', `Past buyers and Past sellers with a birthday, ${formatNumber(mail.people)} people`], ['Not to', 'People who said no, or did not agree']] as const).map(([label, value]) => <div key={label}><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-medium">{value}</dd></div>)}</dl>
                <TextArea label="A line of your own" rows={3} maxLength={200} help="Only if you like. The other words are ready." value={own} onChange={(event) => setOwn(event.target.value)} />
                <div className="grid grid-cols-2 gap-2.5"><Button>Save</Button><Button look="line">Send me a test</Button></div>
            </div>
            <div className="rounded-2xl bg-canvas p-3 sm:p-5">
                <p className="mb-3 text-sm text-ink-soft">Subject<strong className="ml-2 text-base text-ink">{mail.subject}</strong></p>
                <article className="overflow-hidden rounded-xl bg-white shadow-sm">
                    <div className="flex items-center justify-between border-b border-line px-5 py-4">{from.logo ? <img src={from.logo} alt={from.company} className="h-11 w-auto max-w-44 object-contain object-left" /> : <strong>{from.company}</strong>}</div>
                    <div className="grid h-28 place-items-center bg-[linear-gradient(115deg,#0b4fc4,#0d6efd)] text-white"><span className="flex items-center gap-3 text-2xl font-bold"><PartyPopper size={30} aria-hidden />{mail.subject.replace(', Ava', '')}</span></div>
                    <div className="space-y-3 px-5 py-5 leading-relaxed"><p>Hi Ava,</p>{mail.lines.map((line) => <p key={line}>{line}</p>)}{own.trim() !== '' && <p className="rounded-lg bg-action-soft px-3 py-2">{own}</p>}</div>
                    <div className="mx-5 flex items-center gap-3.5 border-t border-line py-4">{from.photo && <img src={from.photo} alt="" className="size-14 rounded-pill object-cover" />}<p className="text-sm leading-snug"><strong className="block text-base">{from.person}</strong>{from.role}, {from.company}<br />{from.phone}</p></div>
                    <p className="bg-canvas px-5 py-3 text-xs text-ink-soft">Sent by {from.company}, ABN 51 824 753 556. <span className="underline">Stop these emails</span></p>
                </article>
            </div>
        </div>
    );
}
