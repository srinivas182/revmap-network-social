import { useEffect, useState } from 'react';
import { ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { FeatureSign } from '@/ui/feature-sign';
import type { FeatureGroup } from './types';

/** Everything a home has, without leaving the list. It is read when someone opens the window. */
export function FeatureWindow({ id, address, path, open, onClose, early = false }: { early?: boolean; id: number; address: string; path: string; open: boolean; onClose: () => void }) {
    const [groups, setGroups] = useState<FeatureGroup[] | null>(null);
    useEffect(() => {
        if (!open || groups !== null) return;
        fetch(`/search/features/${id}${early ? '?early=1' : ''}`, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<FeatureGroup[]>) : [])).then(setGroups).catch(() => setGroups([]));
    }, [open, id, groups, early]);
    return (
        <Dialog title="Features & Amenities" open={open} onClose={onClose}>
            <p className="font-semibold text-ink-soft">{address}</p>
            {groups === null ? <p className="py-8 text-center text-ink-soft">One moment…</p> : groups.length === 0 ? <p className="py-6">The agent has not listed the features yet. Ask on the page of the home.</p> : groups.map((group) => <section key={group.label} className="mt-4"><h3 className="mb-2 flex items-center gap-2 font-semibold"><FeatureSign name={group.label} size={19} className="text-[#2f8cf0]" />{group.label}</h3><ul className="grid gap-2 sm:grid-cols-2">{group.items.map((one) => <li key={one} className="flex min-h-11 items-center gap-3 rounded-control border border-line bg-surface px-3.5 font-medium text-ink"><FeatureSign name={one} size={19} className="text-[#2f8cf0]" />{one}</li>)}</ul></section>)}
            <ButtonLink href={path} className="mt-5 w-full">See the home</ButtonLink>
        </Dialog>
    );
}
