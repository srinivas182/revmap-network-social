import { Head, router } from '@inertiajs/react';
import { formatDateTime, formatNumber, formatShortDay } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ExternalLink, FacebookSign, LinkedInSign, Share2, ShieldCheck, Trash2 } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PlaceSign, signs, type Account, type Sent } from './parts';

type Props = { doors: { meta: boolean; linkedin: boolean }; accounts: Account[]; posts: Sent[]; numbers: { week: number; all: number; failed: number } };
const states = { waiting: ['info', 'Goes out'], sending: ['info', 'Goes out'], done: ['good', 'Posted'], failed: ['bad', 'Not posted'] } as const;
const button = 'flex min-h-13 items-center justify-center gap-2.5 rounded-control px-4 font-semibold text-white hover:brightness-110';

/** Connect once, then every post under Share and earn can go out from here. */
export default function SocialAccounts({ doors, accounts, posts, numbers }: Props) {
    return (
        <>
            <Head title="Social accounts" />
            <PageTitle title="Social accounts" actions={<ButtonLink href="/share/homes"><Share2 size={18} aria-hidden />Share a home</ButtonLink>}>Connect once. Then post from here with one press, without opening them.</PageTitle>
            <KpiGrid items={[{ label: 'Connected', value: formatNumber(accounts.filter((one) => !one.isBroken).length), note: accounts.some((one) => one.isBroken) ? 'One must be connected again' : 'Ready to post', tone: accounts.some((one) => one.isBroken) ? 'warn' : accounts.length > 0 ? 'good' : 'plain' }, { label: 'This week', value: formatNumber(numbers.week), note: 'Posts from here', tone: 'plain' }, { label: 'In all', value: formatNumber(numbers.all), note: 'Last six months', tone: 'plain' }, { label: 'Not posted', value: formatNumber(numbers.failed), note: numbers.failed > 0 ? 'See why in the list' : 'Everything worked', tone: numbers.failed > 0 ? 'warn' : 'good' }]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1fr_1.5fr] xl:items-start xl:gap-5">
                <div className="grid gap-4 *:min-w-0 xl:gap-5">
                    <Card title="My accounts">
                        {accounts.length === 0 && <p className={doors.meta || doors.linkedin ? 'mb-4' : ''}>{doors.meta || doors.linkedin ? 'Nothing is connected yet. Choose one to start.' : <><strong className="block font-semibold">Connecting opens soon</strong><span className="text-ink-soft">SRE is waiting for Facebook and LinkedIn to say yes. Until then, press Facebook or LinkedIn under a post: it opens with your post in it.</span></>}</p>}
                        {accounts.length > 0 && <ul className="mb-4">{accounts.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><PlaceSign place={one.place} /><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{one.name}</strong><span className="text-sm text-ink-soft">{signs[one.place].label}{one.endsAt && !one.isBroken && `, until ${formatShortDay(one.endsAt)}`}</span></span>{one.isBroken && <Badge tone="warn">Connect again</Badge>}<button type="button" aria-label={`Disconnect ${one.name}`} onClick={() => router.delete(`/social/${one.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-pill text-ink-soft hover:bg-canvas"><Trash2 size={18} aria-hidden /></button></li>)}</ul>}
                        <div className="grid gap-2.5">
                            {doors.meta && <a href="/social/connect/meta" className={button} style={{ background: signs.facebook.colour }}><FacebookSign size={20} aria-hidden />Facebook Page and Instagram</a>}
                            {doors.linkedin && <a href="/social/connect/linkedin" className={button} style={{ background: signs.linkedin.colour }}><LinkedInSign size={20} aria-hidden />LinkedIn</a>}
                        </div>
                    </Card>
                    <Card title="Good to know"><ul className="grid gap-2.5">{['Nothing goes out by itself. You press the button each time.', 'We can only post. We cannot read your messages, comments or friends.', 'Facebook allows Pages only. For your own wall, press Facebook under a post.', 'Instagram must be a business or creator account that is linked to your Page.'].map((words) => <li key={words} className="flex items-start gap-2.5"><ShieldCheck size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{words}</li>)}</ul></Card>
                </div>
                <Card title="My posts">{posts.length === 0 ? <Empty title="Nothing posted yet" icon={Share2}>Choose a home under Share and earn. Your accounts stand under the post.</Empty> : <ul>{posts.map((one) => <li key={one.id} className="flex items-start gap-3 border-t border-line py-3 first:border-0 first:pt-0"><PlaceSign place={one.place} size={36} /><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-sm text-ink-soft">{one.name}, {formatDateTime(one.at)}</span>{one.why && <span className="block text-sm font-medium text-bad">{one.why}</span>}{one.address && <a href={one.address} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-action-dark hover:underline">See the post<ExternalLink size={14} aria-hidden /></a>}</span><Badge tone={states[one.state][0]}>{states[one.state][1]}</Badge></li>)}</ul>}</Card>
            </div>
        </>
    );
}
