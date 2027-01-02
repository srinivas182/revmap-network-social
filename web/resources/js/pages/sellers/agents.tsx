import { useForm } from '@inertiajs/react';
import { Search } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';

type Agent = { id: number; name: string; slug: string; photo: string | null; headline: string | null; agency: string | null; now: number; sold: number; agreement: string };

export const Face = ({ name, photo }: { name: string; photo: string | null }) => photo ? <img src={photo} alt="" className="size-14 shrink-0 rounded-pill object-cover" /> : <span aria-hidden className="grid size-14 shrink-0 place-items-center rounded-pill bg-action-soft font-bold text-action-dark">{name.split(' ').map((part) => part[0]).slice(0, 2).join('')}</span>;

/** Finds agents near the home, and sends one of them the request. */
export function Agents({ card, me, asked, done, rental = false }: { rental?: boolean; card: number; me: { name: string; email: string; phone: string | null }; asked: string[]; done: () => void }) {
    const [find, setFind] = useState('');
    const [found, setFound] = useState<{ near: boolean; agents: Agent[] } | null>(null);
    const [agent, setAgent] = useState<Agent | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(`/sell/cards/${card}/agents?find=${encodeURIComponent(find.trim())}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setFound((await answer.json()) as { near: boolean; agents: Agent[] }); }).catch(() => undefined); }, find === '' ? 0 : 250);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [find, card]);
    if (agent) return <Request card={card} agent={agent} me={me} back={() => setAgent(null)} done={done} rental={rental} />;
    return (
        <div>
            <label className="relative block"><span className="sr-only">Name of an agent or agency</span><Search size={20} aria-hidden className="absolute top-3.5 left-3.5 text-ink-soft" /><input value={find} onChange={(event) => setFind(event.target.value)} placeholder="Name of an agent or agency" className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3 pl-11" /></label>
            {found?.near && <p className="mt-3 text-ink-soft">Agents with the most homes near you</p>}
            {found?.agents.length === 0 && <p className="py-6 text-center text-ink-soft">We found nobody with this name. An agent shows here after SRE has checked their licence and their page is on.</p>}
            <ul className="mt-2">{found?.agents.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-3 first:border-0"><Face name={one.name} photo={one.photo} /><div className="min-w-0 flex-1"><p className="font-semibold">{one.name}</p><p className="truncate text-ink-soft">{one.agency}</p><p className="text-sm">{one.now} {rental ? 'for rent' : 'for sale'}, {one.sold} {rental ? 'let' : 'sold'} in 12 months</p></div><Button className="w-24 px-2" look={asked.includes(one.name) ? 'line' : 'action'} disabled={asked.includes(one.name)} aria-label={`Ask ${one.name}`} onClick={() => setAgent(one)}>{asked.includes(one.name) ? 'Asked' : 'Ask'}</Button></li>)}</ul>
        </div>
    );
}

function Request({ card, agent, me, back, done, rental }: { rental: boolean; card: number; agent: Agent; me: { name: string; email: string; phone: string | null }; back: () => void; done: () => void }) {
    const form = useForm({ agent: agent.id, phone: me.phone ?? '', message: '', agree: false, agreement: agent.agreement });
    const errors = form.errors as Record<string, string>;
    return (
        <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/sell/cards/${card}/ask`, { preserveScroll: true, onSuccess: done }); }}>
            <div className="flex items-center gap-3"><Face name={agent.name} photo={agent.photo} /><div className="flex-1"><p className="text-lg font-semibold">{agent.name}</p><p className="text-ink-soft">{agent.agency}</p></div><TextButton onClick={back}>Another</TextButton></div>
            <p>{rental ? 'They tell you what they charge to find a tenant, and to look after the home.' : 'They tell you what they charge, for marketing too, and how long you stay with them.'}</p>
            <TextField label="Your phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={errors.phone} />
            <TextArea label="Something to add?" rows={3} maxLength={1000} value={form.data.message} onChange={(event) => form.setData('message', event.target.value)} error={errors.message} />
            <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agent.agreement}</span></label>
            {(errors.agree ?? errors.ask ?? errors.agreement) && <Notice tone="bad">{errors.agree ?? errors.ask ?? errors.agreement}</Notice>}
            <Button type="submit" busy={form.processing}>Ask {agent.name.split(' ')[0]}</Button>
        </form>
    );
}
