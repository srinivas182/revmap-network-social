import { useId, useState } from 'react';
import { Check } from '@/ui/icons';
import { lookOf } from './parts';

/** One choice from pictures or words, or in their own words. Pressing the chosen one again takes it back. */
export function Pick({ label, options, value, onChange, isSurface = false }: { label: string; options: string[]; value: string | null; onChange: (value: string | null) => void; isSurface?: boolean }) {
    const own = value !== null && !options.includes(value);
    const [typing, setTyping] = useState(own);
    const id = useId();
    const press = (one: string) => { setTyping(false); onChange(one === value ? null : one); };
    return (
        <fieldset className="min-w-0">
            <legend className="font-semibold">{label}</legend>
            {isSurface ? (
                <div className="mt-2 grid grid-cols-3 gap-2.5 sm:grid-cols-4">{options.map((one) => <button key={one} type="button" aria-pressed={one === value} onClick={() => press(one)} className="group min-w-0 rounded-2xl text-center outline-offset-3">
                    <span aria-hidden className={`grid h-16 place-items-center rounded-2xl ring-inset ${one === value ? 'ring-4 ring-action' : 'ring-1 ring-black/15 group-hover:ring-2 group-hover:ring-action'}`} style={{ background: lookOf(one) }}>{one === value && <span className="grid size-8 place-items-center rounded-pill bg-action text-white"><Check size={20} /></span>}</span>
                    <span className={`mt-1 block text-sm leading-tight ${one === value ? 'font-bold' : ''}`}>{one}</span>
                </button>)}</div>
            ) : <div className="mt-2 flex flex-wrap gap-2">{options.map((one) => <button key={one} type="button" aria-pressed={one === value} onClick={() => press(one)} className={`min-h-11 rounded-pill px-4 font-medium ${one === value ? 'bg-action text-white' : 'bg-surface ring-1 ring-line-strong hover:bg-canvas'}`}>{one}</button>)}</div>}
            {typing ? <div className="mt-2.5"><label htmlFor={id} className="sr-only">{label}, in your own words</label><input id={id} maxLength={60} defaultValue={own ? value : ''} placeholder="In your own words" onBlur={(event) => onChange(event.target.value.trim() || null)} className="min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5" /></div>
                : <button type="button" onClick={() => setTyping(true)} className="mt-1 min-h-11 font-medium text-action-dark underline">Something else</button>}
        </fieldset>
    );
}

/** How much of something is filled in, as a ring. */
export function DoneRing({ done, size = 72 }: { done: number; size?: number }) {
    const radius = size * 0.43;
    const round = 2 * Math.PI * radius;
    return (
        <span role="img" aria-label={`${done}% done`} className="relative grid shrink-0 place-items-center rounded-pill bg-[#0b1220]/75 text-white" style={{ width: size, height: size }}>
            <svg width={size} height={size} className="absolute inset-0 -rotate-90" aria-hidden><circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke="#ffffff40" strokeWidth={size * 0.09} /><circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke={done === 100 ? '#4ade80' : '#fff'} strokeWidth={size * 0.09} strokeLinecap="round" strokeDasharray={`${(done / 100) * round} ${round}`} className="transition-[stroke-dasharray] duration-500" /></svg>
            {done === 100 ? <Check size={size * 0.5} aria-hidden /> : <strong className="font-bold tabular-nums" style={{ fontSize: size * 0.27 }}>{done}%</strong>}
        </span>
    );
}
