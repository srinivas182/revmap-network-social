import { useState } from 'react';
import { Button } from '@/ui/button';
import { TextField } from '@/ui/field';
import type { Kinds } from './parts';

/** What kind of room it is, from a long list in groups, or in words of their own. */
export function KindPicker({ kinds, onPick }: { kinds: Kinds; onPick: (kind: string, name: string | null) => void }) {
    const [name, setName] = useState('');
    const own = name.trim();
    const find = own.toLowerCase();
    const near = kinds.flatMap((group) => group.items).filter((one) => find.length > 1 && one.toLowerCase().includes(find));
    const pill = (one: string, words: string | null) => <button key={one} type="button" onClick={() => onPick(one, words)} className="min-h-11 rounded-pill px-4 font-medium ring-1 ring-line-strong hover:bg-action-soft">{one}</button>;
    return (
        <div className="space-y-4">
            <TextField label="Search, or type a name of your own" maxLength={40} placeholder="Such as Pool, or Tom's room" value={name} onChange={(event) => setName(event.target.value)} />
            {near.length > 0 && <div className="flex flex-wrap gap-2">{near.map((one) => pill(one, null))}</div>}
            {own !== '' && <Button className="min-h-12 w-full" onClick={() => onPick(own.slice(0, 30), own.length > 30 ? own : null)}>Add “{own}”</Button>}
            {own !== '' && <p className="text-ink-soft">Or say what kind of room “{own}” is:</p>}
            {kinds.map((group) => <div key={group.label}><p className="mb-2 font-semibold">{group.label}</p><div className="flex flex-wrap gap-2">{group.items.map((one) => pill(one, own === '' || near.includes(one) ? null : own))}</div></div>)}
        </div>
    );
}
