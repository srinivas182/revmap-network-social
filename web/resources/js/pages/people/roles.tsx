import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { formatDay } from '@/lib/format';
import { RoleTiles, type RoleChoice } from '@/ui/role-tiles';

type Held = { id: number; agency: string; role: string; leavesOn: string | null };

export default function Roles({ open, agencies }: { open: RoleChoice[]; agencies: Held[] }) {
    const [leaving, setLeaving] = useState<Held | null>(null);
    const [role, setRole] = useState<string | null>(null);
    return (
        <>
            <Head title="Add a role" />
            <PageTitle title="Add a role">Same account, same sign-in. Change between roles with Login As at the top right.</PageTitle>
            {open.length === 0 ? <Card><Empty title="You have every role">Use Login As to change between them.</Empty></Card> : <><RoleTiles roles={open} chosen={role} onChoose={setRole} /><Button disabled={!role} onClick={() => router.post('/roles', { role })} className="mt-5 min-h-13 px-9 max-sm:w-full">Add this role</Button></>}
            {agencies.length > 0 && <div className="mt-6"><Card title="Your agencies"><ul>{agencies.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-2.5 first:border-0 first:pt-0 last:pb-0"><span><strong>{one.agency}</strong><span className="block text-ink-soft">{one.leavesOn ? `Your last day is ${formatDay(one.leavesOn)}` : one.role}</span></span><Button look="line" className="w-24 px-3" aria-label={`Leave ${one.agency}`} onClick={() => setLeaving(one)}>Leave</Button></li>)}</ul></Card></div>}
            <Dialog title={leaving ? `Leave ${leaving.agency}` : ''} open={leaving !== null} onClose={() => setLeaving(null)}>{leaving && <Leave key={leaving.id} held={leaving} />}</Dialog>
        </>
    );
}

function Leave({ held }: { held: Held }) {
    const form = useForm({ id: held.id, last_day: held.leavesOn ?? '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/roles/leave'); }}>
            <TextField label="Your last day" type="date" help="Leave it empty to leave now." value={form.data.last_day} onChange={(event) => form.setData('last_day', event.target.value)} error={form.errors.last_day} />
            <p className="text-ink-soft">We tell the owner. Your homes and open leads there go to them, or to the person they choose. Your own account stays.</p>
            <Button type="submit" look="danger" busy={form.processing} className="w-full">{form.data.last_day ? 'Tell the owner' : 'Leave now'}</Button>
        </form>
    );
}
