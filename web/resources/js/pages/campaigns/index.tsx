import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { Toggle } from '@/ui/field';
import { CalendarDays, CircleCheck, Gift, HeartHandshake, House, Kanban, KeyRound, Mail as MailIcon, PartyPopper, Pencil, Star, TrendingUp, Trophy, UsersRound, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Friends, Move, type Friend } from './friends';
import { Names, One, type From, type Group, type Mail } from './parts';

type Props = { groups: Group[]; from: From; numbers: { sent: number; opened: number; clicked: number; stopped: number; may: number }; days: { at: string; total: number }[]; next: { day: string; name: string; people: number }[]; problem: string | null; isAgency: boolean; hasContacts: boolean; hasWorkflows: boolean; friends: Friend[] | null; move: { day: string; address: string } | null };

const icons: Record<string, LucideIcon> = { gift: Gift, home: House, key: KeyRound, star: Star, trophy: Trophy, up: TrendingUp, mail: MailIcon, party: PartyPopper, day: CalendarDays, hand: HeartHandshake, people: UsersRound };
const share = (part: number, all: number) => (all === 0 ? 0 : Math.round((part / all) * 100));

/** Ready emails that go by themselves. One switch for each, and nothing else that must be done. */
export default function Campaigns({ groups, from, numbers, days, next, problem, isAgency, hasContacts, hasWorkflows, friends, move }: Props) {
    const [seen, setSeen] = useState<string | null>(null);
    const [naming, setNaming] = useState(false);
    const mails = groups.flatMap((one) => one.mails);
    const isOn = (mail: Mail) => mail.on || mail.byAgency;
    const on = mails.filter(isOn).length;
    const shown = mails.find((one) => one.key === seen) ?? null;
    const put = (campaigns: string[], value: boolean) => router.put('/campaigns/switch', { campaigns, on: value }, { preserveScroll: true, preserveState: true });
    return (
        <>
            <Head title="Campaigns" />
            <PageTitle title="Campaigns" actions={<>{hasContacts && <ButtonLink look="line" href="/contacts"><UsersRound size={18} aria-hidden />Contacts</ButtonLink>}{hasWorkflows && <ButtonLink look="line" href="/workflows"><Kanban size={18} aria-hidden />Workflows</ButtonLink>}</>}>{isAgency ? 'Switch one on, and it goes by itself for everyone in the agency, signed by their own agent.' : `Switch one on. After that every email goes by itself on the right day, with your ${hasContacts ? 'logo and name' : 'name'}.`}</PageTitle>
            {problem && <div className="mb-4 lg:mb-5"><Notice tone="warn">{problem}</Notice></div>}
            <KpiGrid items={[
                { label: 'Switched on', value: `${on} of ${mails.length}`, note: on > 0 ? 'They work by themselves' : 'Switch the first one on', tone: on > 0 ? 'good' : 'plain' }, { label: 'May get emails', value: formatNumber(numbers.may), note: numbers.stopped > 0 ? `${formatNumber(numbers.stopped)} said stop` : hasContacts ? 'They agreed or are clients' : friends ? 'They said yes' : 'They said yes to news', tone: 'plain', href: hasContacts ? '/contacts' : null },
                { label: 'Emails sent', value: formatNumber(numbers.sent), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.total) }, { label: 'Opened', value: numbers.sent === 0 ? 'None yet' : `${share(numbers.opened, numbers.sent)}%`, note: numbers.clicked > 0 ? `${formatNumber(numbers.clicked)} pressed a button` : 'Of what you sent', tone: numbers.opened > 0 ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.7fr_1fr] xl:items-start xl:gap-5">
                <div className="grid gap-4 *:min-w-0 xl:gap-5">{groups.map((group) => { const own = group.mails.filter((one) => !one.byAgency); const every = own.every((one) => one.on); return (
                    <Card key={group.key}>
                        <div className="mb-2 flex items-start justify-between gap-3"><div className="min-w-0"><h2 className="text-lg font-bold">{group.title}<span className="ml-2 text-sm font-normal text-ink-soft">{group.mails.filter(isOn).length} of {group.mails.length} on</span></h2><p className="text-ink-soft">{group.words}</p></div>{own.length > 0 && (every || problem === null) && <button type="button" onClick={() => put(own.map((one) => one.key), !every)} className="min-h-11 shrink-0 font-semibold text-action-dark hover:underline">{every ? 'All off' : 'All on'}</button>}</div>
                        <ul>{group.mails.map((mail) => { const Icon = icons[mail.icon] ?? MailIcon; return (
                            <li key={mail.key} className="flex items-center gap-3 border-t border-line py-2.5 last:pb-0">
                                <span aria-hidden className={`grid size-10 shrink-0 place-items-center rounded-xl ${isOn(mail) ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}><Icon size={20} /></span>
                                <button type="button" onClick={() => setSeen(mail.key)} className="group min-w-0 flex-1 text-left"><strong className="block font-semibold group-hover:text-action-dark">{mail.name}</strong><span className="block text-sm text-ink-soft">{mail.when}<span className="sm:hidden">, {formatNumber(mail.people)} people</span></span></button>
                                <span className="hidden w-20 shrink-0 text-right text-sm text-ink-soft sm:block"><strong className="block text-base text-ink">{formatNumber(mail.people)}</strong>people</span>
                                <span className="hidden w-20 shrink-0 text-right text-sm text-ink-soft md:block"><strong className="block text-base text-ink">{mail.sent === 0 ? 'None' : `${share(mail.opened, mail.sent)}%`}</strong>{mail.sent === 0 ? 'sent yet' : 'opened'}</span>
                                {mail.byAgency ? <span className="w-13 shrink-0 text-center text-sm font-semibold text-good">On</span> : <Toggle on={mail.on} label={mail.name} disabled={problem !== null && !mail.on} onChange={(value) => put([mail.key], value)} />}
                            </li>); })}</ul>
                    </Card>); })}</div>
                <div className="grid gap-4 *:min-w-0 xl:gap-5">
                    {friends && <Friends people={friends} />}
                    {friends && groups.some((one) => one.key === 'move') && <Move key={move?.day} move={move} />}
                    <Card title="In every email">
                        <div className="flex items-center gap-3.5">{from.logo && <img src={from.logo} alt="" className="h-13 w-auto max-w-28 object-contain" />}<dl className="min-w-0 text-sm">{([['From', from.name], ['Answers go to', from.reply ?? 'Your agent']] as const).map(([label, value]) => <div key={label}><dt className="text-ink-soft">{label}</dt><dd className="truncate font-semibold">{value}</dd></div>)}</dl></div>
                        <p className={`mt-3 flex items-center gap-1.5 text-sm ${from.signature ? 'text-good' : 'text-ink-soft'}`}><CircleCheck size={16} aria-hidden />{from.signature ? isAgency ? 'With the signature of the agent' : 'With your signature' : hasContacts || friends ? 'Your signature is off' : 'Signed with your name'}</p>
                        <Button look="line" className="mt-4 w-full" onClick={() => setNaming(true)}><Pencil size={18} aria-hidden />Change name, logo or signature</Button>
                    </Card>
                    <Card title="Goes out next" note="7 days">{next.length === 0 ? <p className="text-ink-soft">{on === 0 ? 'Switch a campaign on to see it here.' : 'Nobody has a day this week. It starts by itself when one comes.'}</p> : <ul>{next.map((one) => <li key={one.day + one.name} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><span className="w-22 shrink-0 text-sm font-semibold text-ink-soft">{one.day}</span><span className="min-w-0 flex-1">{one.name}</span><Badge tone="info">{formatNumber(one.people)}</Badge></li>)}</ul>}</Card>
                    {days.some((one) => one.total > 0) && <Card title="Emails sent" note="last 14 days"><ColumnChart title="Emails sent each day" name="Emails" height={170} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>}
                    <p className="px-1 text-sm text-ink-soft">Nobody gets more than one campaign a day and three a week. Birthdays and thank you notes always go.</p>
                </div>
            </div>
            <Dialog title={shown?.name ?? ''} wide open={shown !== null} onClose={() => setSeen(null)}>{shown && <One key={shown.key} mail={shown} from={from} problem={problem} put={(value) => put([shown.key], value)} />}</Dialog>
            <Dialog title="In every email" open={naming} onClose={() => setNaming(false)}>{naming && <Names from={from} done={() => setNaming(false)} />}</Dialog>
        </>
    );
}
