import type { ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import { useCount } from '@/lib/count';
import { Minus, Plus, type LucideIcon } from '@/ui/icons';

export const dollars = (value: number) => `$${formatNumber(Math.round(value))}`;
export const digits = (text: string) => Number(text.replace(/\D/g, '').slice(0, 9)) || 0;

export function Counting({ value }: { value: number }) {
    const shown = useCount(value);
    return <><span aria-hidden>{dollars(shown)}</span><span className="sr-only">{dollars(value)}</span></>;
}

type SlideProps = { label: string; value: number; onChange: (value: number) => void; min: number; max: number; step: number; show?: (value: number) => string; picks?: [number, string][]; help?: string };

/** Slide it, press a pick, or use the arrow keys. */
export function Slide({ label, value, onChange, min, max, step, show = dollars, picks, help, bare = false }: SlideProps & { bare?: boolean }) {
    const place = Math.max(0, Math.min(100, ((value - min) / (max - min)) * 100));
    return (
        <div>
            <div><span className={bare ? 'hidden' : 'flex items-baseline justify-between gap-3'}><span className="font-medium">{label}</span><strong className="text-lg tabular-nums">{show(value)}</strong></span>
                <input type="range" aria-label={label} min={min} max={max} step={step} value={Math.min(max, Math.max(min, value))} aria-valuetext={show(value)} onChange={(event) => onChange(Number(event.target.value))} style={{ background: `linear-gradient(to right, var(--color-action) ${place}%, #dfe4ea ${place}%) center / 100% 8px no-repeat` }} className="slide mt-1 h-11 w-full cursor-pointer appearance-none rounded-pill" /></div>
            {picks && <div role="group" aria-label={`${label}, quick choices`} className="grid gap-2" style={{ gridTemplateColumns: `repeat(${picks.length}, minmax(0, 1fr))` }}>{picks.map(([pick, words]) => <button key={pick} type="button" aria-pressed={value === pick} onClick={() => onChange(pick)} className={`min-h-11 rounded-control border px-1 text-sm font-semibold ${value === pick ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong hover:bg-canvas'}`}>{words}</button>)}</div>}
            {help && <p className="mt-1.5 text-sm text-ink-soft">{help}</p>}
        </div>
    );
}

/** A big sum that can be typed, with two buttons for a step. */
export function BigSum({ label, value, onChange, step }: { label: string; value: number; onChange: (value: number) => void; step: number }) {
    const press = 'grid size-12 shrink-0 place-items-center rounded-pill border border-line-strong bg-surface hover:border-action hover:text-action';
    return (
        <div className="text-center"><label htmlFor="big-sum" className="font-medium text-ink-soft">{label}</label>
            <div className="mt-1 flex items-center justify-center gap-2 sm:gap-4"><button type="button" aria-label={`${dollars(step)} less`} onClick={() => onChange(Math.max(step, value - step))} className={press}><Minus size={20} aria-hidden /></button>
                <span className="flex items-baseline border-b-2 border-line-strong focus-within:border-action"><span aria-hidden className="text-3xl font-bold sm:text-4xl">$</span><input id="big-sum" inputMode="numeric" value={value ? formatNumber(value) : ''} onChange={(event) => onChange(digits(event.target.value))} style={{ width: `${Math.max(5, formatNumber(value).length) * 0.66}em` }} className="bg-transparent py-1 text-center text-3xl font-bold tabular-nums outline-none sm:text-5xl" /></span>
                <button type="button" aria-label={`${dollars(step)} more`} onClick={() => onChange(value + step)} className={press}><Plus size={20} aria-hidden /></button></div>
        </div>
    );
}

/** Large tiles to choose one thing. */
export function Tiles<Key extends string>({ label, value, onPick, items }: { label: string; value: Key; onPick: (key: Key) => void; items: [Key, string, LucideIcon][] }) {
    return <div><p id={`tiles-${label}`} className="font-medium">{label}</p><div role="group" aria-labelledby={`tiles-${label}`} className="mt-2 grid gap-2" style={{ gridTemplateColumns: `repeat(${items.length}, minmax(0, 1fr))` }}>{items.map(([key, words, Icon]) => { const on = key === value; return <button key={key} type="button" aria-pressed={on} onClick={() => onPick(key)} className={`flex min-h-22 flex-col items-center justify-center gap-1.5 rounded-xl border-2 px-1.5 text-center leading-tight font-semibold transition-colors ${on ? 'border-action bg-action-soft text-action-dark' : 'border-line bg-surface hover:border-line-strong'}`}><Icon size={25} aria-hidden />{words}</button>; })}</div></div>;
}

export type Piece = { label: string; value: number; colour: string; note?: string };

/** The answer: one big number, a ring with its parts, and the parts in words. */
export function Answer({ label, value, before = '', pieces, middle, children }: { label: string; value: number; before?: string; pieces: Piece[]; middle: string; children?: ReactNode }) {
    const all = pieces.reduce((sum, one) => sum + Math.max(0, one.value), 0);
    const around = 2 * Math.PI * 44;
    const rings = pieces.map((one, index) => ({ ...one, long: all === 0 ? 0 : (Math.max(0, one.value) / all) * around, from: all === 0 ? 0 : (pieces.slice(0, index).reduce((sum, two) => sum + Math.max(0, two.value), 0) / all) * around }));
    return (
        <section aria-live="polite" className="relative overflow-hidden rounded-2xl bg-[#252b30] p-5 text-white shadow-lg sm:p-7">
            <span aria-hidden className="absolute -top-20 -right-16 size-56 rounded-pill bg-[#29a77f]/35" /><span aria-hidden className="absolute -bottom-24 -left-16 size-52 rounded-pill bg-[#f0a020]/25" />
            <div className="relative grid items-center gap-6 sm:grid-cols-[1fr_auto]">
                <div><p className="text-lg text-white/85">{label}</p><p className="mt-1 text-5xl font-bold tracking-tight tabular-nums sm:text-6xl">{before && <span className="block text-2xl font-semibold">{before}</span>}<Counting value={value} /></p>{children}</div>
                <svg viewBox="0 0 120 120" aria-hidden className="mx-auto size-44"><circle cx="60" cy="60" r="44" fill="none" stroke="rgb(255 255 255 / .14)" strokeWidth="15" />{rings.map((one) => one.long > 0 && <circle key={one.label} cx="60" cy="60" r="44" fill="none" stroke={one.colour} strokeWidth="15" strokeDasharray={`${Math.max(0, one.long - 1.5)} ${around}`} strokeDashoffset={-one.from} transform="rotate(-90 60 60)" className="transition-all duration-500 motion-reduce:transition-none" />)}<text x="60" y="57" textAnchor="middle" fill="white" fontSize="9.5">{middle}</text><text x="60" y="71" textAnchor="middle" fill="white" fontSize="12.5" fontWeight="700">{dollars(all)}</text></svg>
            </div>
            <dl className="relative mt-5 grid gap-2.5 border-t border-white/20 pt-5 sm:grid-cols-3">{pieces.map((one) => <div key={one.label} className="flex items-center gap-2.5 rounded-control bg-white/10 px-3.5 py-2.5"><span aria-hidden className="h-9 w-1.5 shrink-0 rounded-pill" style={{ background: one.colour }} /><div className="min-w-0"><dt className="text-sm text-white/85">{one.label}</dt><dd className="font-bold tabular-nums">{one.note}{dollars(one.value)}</dd></div></div>)}</dl>
        </section>
    );
}

export const Box = ({ title, note, children }: { title: string; note?: string; children: ReactNode }) => <section className="rounded-2xl border border-line bg-surface p-5 shadow-sm sm:p-6"><h2 className="text-xl font-bold">{title}</h2>{note && <p className="text-ink-soft">{note}</p>}<div className="mt-4">{children}</div></section>;
