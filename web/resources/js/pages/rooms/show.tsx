import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Bell, BellOff, LogOut, MessagesSquare, Settings2, ShieldCheck, UsersRound } from '@/ui/icons';
import { Chips } from '../sharing/tabs';
import { Talk, type Page } from './talk';

type Person = { id: number; name: string; state: 'waits' | 'out' | null };
type Props = {
    groups: { id: number; name: string }[]; group: { id: number; name: string; isManager: boolean }; room: { id: number; isOpen: boolean; isShut: boolean; onlyManagers: boolean } | null;
    me: { isIn: boolean; isOut: boolean; isSilent: boolean; quietUntil: string | null } | null; first: Page | null; people: Person[]; total: number; why: Record<string, string>;
};
const rules = ['Be kind. Everyone here helps the same group.', 'Never send money or bank details because of a message here.', 'Show no children, and give no private details of others.', 'The managers look after the room. SRE sees only what someone reports.'];

/** The room of one community group: first the rules, then the talk. */
export default function RoomPage({ groups, group, room, me, first, people, total, why }: Props) {
    const [open, setOpen] = useState<'people' | 'set' | null>(null);
    const [agree, setAgree] = useState(false);
    const at = `/rooms/${group.id}`;
    const isLive = room !== null && room.isOpen && !room.isShut;
    const put = (data: Record<string, boolean>) => router.put(at, data, { preserveScroll: true, onSuccess: () => setOpen(null) });
    return (
        <>
            <Head title={`${group.name}: group chat`} />
            {!me?.isIn && <PageTitle title="Group chat">{group.name}</PageTitle>}
            {groups.length > 1 && <div className="mb-4"><Chips label="Your groups" items={groups.map((one) => ({ key: String(one.id), label: one.name }))} value={String(group.id)} onChange={(key) => router.get(`/rooms/${key}`)} /></div>}
            {!isLive ? (
                <Card><div className="mx-auto max-w-lg py-6 text-center"><span aria-hidden className="mx-auto mb-4 grid size-16 place-items-center rounded-2xl bg-action-soft text-action-dark"><MessagesSquare size={30} /></span>
                    <h2 className="text-xl font-bold">{room?.isShut ? 'SRE closed this room' : group.isManager ? 'A room for your group' : 'The room is not open'}</h2>
                    <p className="mt-2 text-ink-soft">{room?.isShut ? 'Write to SRE Support if you have a question about it.' : group.isManager ? 'Your supporters can talk with each other and with you. You are the moderator: you can remove a message, ask someone to wait, or close the room.' : 'The managers of your group can open it.'}</p>
                    {group.isManager && !room?.isShut && <Button className="mt-5 w-full sm:w-auto" onClick={() => put({ open: true })}>Open the room</Button>}
                </div></Card>
            ) : !me?.isIn ? (
                <Card><div className="mx-auto max-w-lg py-4"><h2 className="text-xl font-bold">Join the room of {group.name}</h2><p className="mt-1 text-ink-soft">{total === 1 ? '1 person is in it.' : `${formatNumber(total)} people are in it.`} They see your name.</p>
                    {me?.isOut ? <div className="mt-4"><Notice tone="warn">A manager took you out of this room. Ask them, or SRE Support.</Notice></div> : <>
                        <ul className="my-5 grid gap-2.5">{rules.map((one) => <li key={one} className="flex items-start gap-2.5"><ShieldCheck size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{one}</li>)}</ul>
                        <label className="mb-4 flex min-h-11 cursor-pointer items-center gap-3 font-medium"><input type="checkbox" checked={agree} onChange={(event) => setAgree(event.target.checked)} className="size-5 accent-action" />I keep to these rules</label>
                        <Button className="w-full" disabled={!agree} onClick={() => router.post(`${at}/join`, { agree })}>Join the room</Button>
                    </>}
                </div></Card>
            ) : first && (
                <section aria-label={`Room of ${group.name}`} className="flex h-[calc(100dvh-13rem)] min-h-105 flex-col overflow-hidden rounded-card border border-line bg-surface lg:h-[calc(100dvh-11rem)]">
                    <header className="flex items-center gap-2 border-b border-line px-3 py-2.5 sm:px-5">
                        <span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-xl bg-action-soft text-action-dark"><MessagesSquare size={22} /></span>
                        <h1 className="min-w-0 flex-1 truncate text-lg leading-tight font-bold">{group.name}<button type="button" onClick={() => setOpen('people')} className="flex min-h-6 items-center gap-1.5 text-sm font-normal text-ink-soft hover:underline"><UsersRound size={15} aria-hidden />{formatNumber(total)} {total === 1 ? 'person' : 'people'}</button></h1>
                        <button type="button" aria-pressed={me.isSilent} aria-label={me.isSilent ? 'Tell me again about new messages' : 'No signs from this room'} title={me.isSilent ? 'Silent' : 'You get a sign'} onClick={() => router.put(`${at}/silent`, { on: !me.isSilent }, { preserveScroll: true, preserveState: true })} className={`grid size-11 place-items-center rounded-pill hover:bg-canvas ${me.isSilent ? 'text-ink-soft' : 'text-action-dark'}`}>{me.isSilent ? <BellOff size={20} aria-hidden /> : <Bell size={20} aria-hidden />}</button>
                        {group.isManager ? <button type="button" aria-label="Settings of the room" onClick={() => setOpen('set')} className="grid size-11 place-items-center rounded-pill hover:bg-canvas"><Settings2 size={20} aria-hidden /></button> : <button type="button" aria-label="Leave the room" onClick={() => setOpen('set')} className="grid size-11 place-items-center rounded-pill hover:bg-canvas"><LogOut size={20} aria-hidden /></button>}
                    </header>
                    <Talk key={room.id} at={at} what={`room.${room.id}`} first={first} isManager={group.isManager} why={why} closed={me.quietUntil ? 'A manager asked you to wait. You can read along.' : room.onlyManagers && !group.isManager ? 'Only the managers write here now.' : null} />
                </section>
            )}
            <Dialog title={`People in ${group.name}`} open={open === 'people'} onClose={() => setOpen(null)}>
                <ul>{people.map((one) => <li key={one.id} className="border-t border-line py-2 first:border-0"><div className="flex min-h-11 items-center gap-2"><strong className="min-w-0 flex-1 truncate font-semibold">{one.name}</strong>{one.state && <Badge tone={one.state === 'out' ? 'bad' : 'warn'}>{one.state === 'out' ? 'Out' : 'Waits'}</Badge>}</div>
                    {group.isManager && <div className="flex flex-wrap gap-2 pb-1">{(one.state ? [['back', 'Let back in']] : [['day', 'Wait a day'], ['week', 'Wait a week'], ['out', 'Take out']]).map(([key, label]) => <button key={key} type="button" onClick={() => router.put(`${at}/people/${one.id}`, { do: key }, { preserveScroll: true, preserveState: true })} className="min-h-11 rounded-control border border-line-strong px-3 text-sm font-medium hover:bg-canvas">{label}</button>)}</div>}</li>)}</ul>
            </Dialog>
            <Dialog title={group.isManager ? 'Settings of the room' : 'Leave the room?'} open={open === 'set'} onClose={() => setOpen(null)}>
                {group.isManager && room && <div className="grid gap-2.5"><Button look="line" className="w-full" onClick={() => put({ only_managers: !room.onlyManagers })}>{room.onlyManagers ? 'Let everyone write' : 'Only managers write'}</Button><Button look="danger" className="w-full" onClick={() => put({ open: false })}>Close the room</Button><p className="text-sm text-ink-soft">A closed room keeps its messages. You can open it again.</p></div>}
                {!group.isManager && <div className="grid gap-2.5"><p>You stay a supporter of {group.name}, and you can come back.</p><Button className="w-full" onClick={() => router.post(`${at}/leave`)}>Leave the room</Button></div>}
            </Dialog>
            {!me?.isIn && group.isManager && isLive && <p className="mt-3 text-sm text-ink-soft"><Link href="/group" className="font-medium text-action-dark hover:underline">Back to my group</Link></p>}
        </>
    );
}
