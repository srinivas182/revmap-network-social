import { useState } from 'react';

export type Person = { id: number; name: string; role: string; label: string; photo: string | null; link: string | null; isOpen: boolean };

/** One colour for each kind of member, the same on every page. */
export const roleColour: Record<string, string> = { agent: '#0b6cf0', agency: '#0a4fb0', 'property-manager': '#0277a8', 'buyers-agent': '#c4283a', staff: '#64748b', buyer: '#c4283a', seller: '#0277a8', socialiser: '#a86400', community: '#12805c', advertiser: '#7a4bc2' };

/** A photo, or the first letters on the colour of the role. */
export function Face({ person, size = 44 }: { person: Pick<Person, 'name' | 'photo' | 'role'>; size?: number }) {
    const [broken, setBroken] = useState(false);
    const colour = roleColour[person.role] ?? '#64748b';
    return (
        <span aria-hidden className="grid shrink-0 place-items-center overflow-hidden rounded-pill font-semibold text-white" style={{ width: size, height: size, background: colour, fontSize: size * 0.36, boxShadow: `0 0 0 2px #fff, 0 0 0 4px ${colour}` }}>
            {person.photo && !broken ? <img src={person.photo} alt="" onError={() => setBroken(true)} className="size-full object-cover" /> : person.name.split(' ').slice(0, 2).map((part) => part[0]).join('').toUpperCase()}
        </span>
    );
}
