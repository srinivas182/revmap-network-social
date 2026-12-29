import { Head, router, useForm } from '@inertiajs/react';
import { Check, CircleDashed, Clock3, UserRound } from '@/ui/icons';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { formatDay } from '@/lib/format';
import { RoleTiles, roleIcons, type RoleChoice } from '@/ui/role-tiles';
import { Status } from '@/ui/status';

type Held = { id: number; agency: string; role: string; leavesOn: string | null };
type Need = { title: string; state: 'done' | 'waiting' | 'todo' };
export type MyRole = { id: string; key: string; label: string; agency: string | null; purpose: string; can: string[]; status: string; isOpen: boolean; isNow: boolean; waiting: number; first: string | null; needs: Need[]; href: string | null; mayDrop: boolean };

export default function Roles({ mine, open, agencies }: { mine: MyRole[]; open: RoleChoice[]; agencies: Held[] }) {
    const [leaving, setLeaving] = useState<Held | null>(null);
    const [dropping, setDropping] = useState<MyRole | null>(null);
    const [role, setRole] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const add = () => router.post('/roles', { role }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <>
            <Head title="My roles" />
            <PageTitle title="My roles">One account and one sign-in for everything you do here.</PageTitle>
            <ul className="grid gap-4 lg:grid-cols-2 lg:gap-5">{mine.map((one) => <li key={one.id} className="grid"><Mine role={one} onDrop={() => setDropping(one)} /></li>)}</ul>
            {open.length > 0 && <section className="mt-7" id="add"><h2 className="text-xl font-bold">Add a role</h2><p className="mt-1 mb-4 text-ink-soft">What you have now stays as it is.</p><RoleTiles roles={open} chosen={role} onChoose={setRole} /><Button disabled={!role} busy={busy} onClick={add} className="mt-5 min-h-13 w-full sm:w-64">Add this role</Button></section>}
            {mine.length === 0 && open.length === 0 && <Card><Empty title="No roles yet">Ask us for help.</Empty></Card>}
            {agencies.length > 0 && <div className="mt-7"><Card title="Agencies you work with"><ul>{agencies.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-2.5 first:border-0 first:pt-0 last:pb-0"><span><strong>{one.agency}</strong><span className="block text-ink-soft">{one.leavesOn ? `Your last day is ${formatDay(one.leavesOn)}` : one.role}</span></span><Button look="line" className="w-24 px-3" aria-label={`Leave ${one.agency}`} onClick={() => setLeaving(one)}>Leave</Button></li>)}</ul></Card></div>}
            <Dialog title={leaving ? `Leave ${leaving.agency}` : ''} open={leaving !== null} onClose={() => setLeaving(null)}>{leaving && <Leave key={leaving.id} held={leaving} />}</Dialog>
            <Dialog title={dropping ? `Remove ${dropping.label}` : ''} open={dropping !== null} onClose={() => setDropping(null)}>
                <p>It never opened, so nothing is lost. You can add it again later.</p>
                <div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setDropping(null)}>Keep it</Button><Button look="danger" onClick={() => router.delete(`/roles/${dropping?.id}`, { onSuccess: () => setDropping(null) })}>Remove</Button></div>
            </Dialog>
        </>
    );
}

const needIcon = { done: Check, waiting: Clock3, todo: CircleDashed };
const needWord = { done: 'Done', waiting: 'We are checking', todo: 'Needed' };

function Mine({ role, onDrop }: { role: MyRole; onDrop: () => void }) {
    const Icon = roleIcons[role.key] ?? UserRound;
    const needs = role.needs.some((one) => one.state !== 'done') ? role.needs : [];
    const use = () => router.post('/roles/switch', { id: role.id });
    const checks = role.href && !role.isOpen ? { todo: 'Send my details', waiting: 'See what I sent', more: 'Add what is missing', refused: 'See why', paused: 'Send the new licence' }[role.status] : null;
    return (
        <section className={`flex min-w-0 flex-col rounded-card border bg-surface p-4 sm:p-5 ${role.isNow ? 'border-action ring-1 ring-action' : 'border-line'}`}>
            <div className="flex items-start gap-3.5">
                <span className="grid size-12 shrink-0 place-items-center rounded-pill bg-action text-white"><Icon size={23} aria-hidden /></span>
                <div className="min-w-0 flex-1"><h2 className="text-lg leading-tight font-semibold">{role.label}</h2><p className="text-ink-soft wrap-anywhere">{role.agency ?? role.purpose}</p></div>
                {role.isNow ? <Badge tone="info">In use</Badge> : role.isOpen ? <Badge tone="good">Ready</Badge> : <Status value={role.status} />}
            </div>
            {role.waiting > 0 && <p className="mt-3.5 rounded-control bg-warn-soft px-3.5 py-2.5 text-warn"><strong>{role.waiting} {role.waiting === 1 ? 'thing' : 'things'} to do.</strong> {role.first}</p>}
            {role.status === 'stopped' && <p className="mt-3.5 rounded-control bg-bad-soft px-3.5 py-2.5 text-bad">SRE paused this role. Nothing is deleted.</p>}
            <div className="mt-3.5 grid flex-1 content-start gap-x-5 gap-y-3.5 sm:grid-cols-2">
                <div className={needs.length === 0 ? 'sm:col-span-2' : ''}><h3 className="font-semibold">{role.isOpen ? 'You can' : 'You will be able to'}</h3><ul className="mt-1 space-y-1">{role.can.map((one) => <li key={one} className="text-ink-soft">{one}</li>)}</ul></div>
                {needs.length > 0 && <div><h3 className="font-semibold">What it needs</h3><ul className="mt-1 space-y-1.5">{needs.map((one) => { const Sign = needIcon[one.state]; return <li key={one.title} className="flex items-start gap-2"><Sign size={19} aria-hidden className={`mt-0.5 shrink-0 ${one.state === 'done' ? 'text-good' : one.state === 'waiting' ? 'text-action-dark' : 'text-warn'}`} /><span>{one.title}<span className="block text-sm text-ink-soft">{needWord[one.state]}</span></span></li>; })}</ul>{role.mayDrop && <button type="button" onClick={onDrop} className="min-h-11 font-medium text-action-dark hover:underline">Remove this role</button>}</div>}
            </div>
            <div className="mt-4 grid grid-cols-2 gap-2.5">
                {role.isNow ? <ButtonLink href={role.key === 'admin' ? '/admin' : '/dashboard'} look="line" className={checks ? '' : 'col-span-2'}>Open my dashboard</ButtonLink> : role.status === 'stopped' ? <ButtonLink href="/help" look="line" className="col-span-2">Write to SRE Support</ButtonLink> : <Button onClick={use} look={checks ? 'line' : 'action'} className={checks ? '' : 'col-span-2'}>{checks ? 'Look around' : 'Use this role'}</Button>}
                {checks && role.href && <ButtonLink href={role.href}>{checks}</ButtonLink>}
            </div>
        </section>
    );
}

function Leave({ held }: { held: Held }) {
    const form = useForm({ id: held.id, last_day: held.leavesOn ?? '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/roles/leave'); }}>
            <TextField future label="Your last day" type="date" help="Leave it empty to leave now." value={form.data.last_day} onChange={(event) => form.setData('last_day', event.target.value)} error={form.errors.last_day} />
            <p className="text-ink-soft">We tell the owner. Your homes and open leads there go to them, or to the person they choose. Your own account stays.</p>
            <Button type="submit" look="danger" busy={form.processing} className="w-full">{form.data.last_day ? 'Tell the owner' : 'Leave now'}</Button>
        </form>
    );
}
