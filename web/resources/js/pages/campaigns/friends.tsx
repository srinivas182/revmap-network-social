import { router, useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { TextField } from '@/ui/field';
import { Plus, Trash2 } from '@/ui/icons';

export type Friend = { id: number; name: string; email: string; said: 'asked' | 'yes' | 'no' };

/** The few people whom a seller or a buyer wants to tell. We ask each of them first. */
export function Friends({ people }: { people: Friend[] }) {
    const form = useForm({ name: '', email: '' });
    return (
        <Card title="My people" note={`${people.filter((one) => one.said === 'yes').length} said yes`}>
            <p className="text-ink-soft">Family and friends who want to hear from you. We ask each of them once.</p>
            {people.length > 0 && <ul className="mt-3">{people.map((one) => <li key={one.id} className="flex items-center gap-2 border-t border-line py-1.5"><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{one.name}</strong><span className="block truncate text-sm text-ink-soft">{one.email}</span></span><Badge tone={one.said === 'yes' ? 'good' : one.said === 'no' ? 'plain' : 'warn'}>{{ yes: 'Said yes', no: 'Said no', asked: 'Asked' }[one.said]}</Badge><button type="button" aria-label={`Remove ${one.name}`} onClick={() => router.delete(`/campaigns/friends/${one.id}`, { preserveScroll: true })} className="grid size-11 shrink-0 place-items-center rounded-pill text-ink-soft hover:bg-canvas"><Trash2 size={17} aria-hidden /></button></li>)}</ul>}
            <form onSubmit={(event) => { event.preventDefault(); form.post('/campaigns/friends', { preserveScroll: true, onSuccess: () => form.reset() }); }} className="mt-3 grid gap-3 border-t border-line pt-4">
                <TextField label="Name" required maxLength={60} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <TextField label="Email" type="email" required maxLength={190} value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
                <Button type="submit" look="line" className="w-full" busy={form.processing} busyText="Asking"><Plus size={18} aria-hidden />Ask this person</Button>
            </form>
        </Card>
    );
}

/** The day and the new address, for the emails about a move. */
export function Move({ move }: { move: { day: string; address: string } | null }) {
    const form = useForm({ day: move?.day ?? '', address: move?.address ?? '' });
    return (
        <Card title="My moving day">
            <form onSubmit={(event) => { event.preventDefault(); form.put('/campaigns/move', { preserveScroll: true }); }} className="grid gap-3">
                <TextField future label="Day" type="date" required value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />
                <TextField label="New address" required maxLength={160} autoComplete="off" help="Only the people who said yes see it." value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} />
                <Button type="submit" className="w-full" disabled={!form.isDirty} busy={form.processing} busyText="Saving">Save</Button>
            </form>
        </Card>
    );
}
