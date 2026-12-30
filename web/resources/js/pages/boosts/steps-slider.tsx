import { clockShortDay } from '@/lib/clock';

/** Days of step 1 and step 2. The rest of the campaign is step 3. */
export type Steps = { agents: number; members: number };
const parts = [['Agents first', 'Agents and buyers agents', 'bg-[#0d6efd]'], ['Paid members too', 'And the people they invite', 'bg-[#f0a020]'], ['Everyone', 'Until it is sold or taken off', 'bg-[#29a77f]']] as const;
const thumb = 'pointer-events-none absolute inset-0 h-11 w-full appearance-none bg-transparent focus-visible:outline-none [&::-webkit-slider-thumb]:pointer-events-auto [&::-webkit-slider-thumb]:size-7 [&::-webkit-slider-thumb]:cursor-grab [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-pill [&::-webkit-slider-thumb]:border-4 [&::-webkit-slider-thumb]:border-ink [&::-webkit-slider-thumb]:bg-white [&::-webkit-slider-thumb]:shadow [&::-moz-range-thumb]:pointer-events-auto [&::-moz-range-thumb]:size-5 [&::-moz-range-thumb]:cursor-grab [&::-moz-range-thumb]:rounded-pill [&::-moz-range-thumb]:border-4 [&::-moz-range-thumb]:border-ink [&::-moz-range-thumb]:bg-white focus-visible:[&::-webkit-slider-thumb]:outline-3 focus-visible:[&::-webkit-slider-thumb]:outline-action disabled:[&::-webkit-slider-thumb]:hidden disabled:[&::-moz-range-thumb]:hidden';
const days = (count: number) => `${count} ${count === 1 ? 'day' : 'days'}`;

/** One bar with three steps and two handles. While it is locked there are no handles. */
export function StepsSlider({ value, onChange, all, start, zone, locked = false, fixed = false }: { value: Steps; onChange: (value: Steps) => void; all: number; start?: string; zone: string; locked?: boolean; fixed?: boolean }) {
    const one = value.agents;
    const two = value.agents + value.members;
    const day = (after: number) => clockShortDay(new Date(new Date(start ?? 0).getTime() + after * 86_400_000).toISOString(), zone);
    const span = (from: number, to: number) => (from === to ? `Day ${from}` : `Day ${from} to ${to}`);
    const lasts = [value.agents, value.members, Math.max(0, all - two)];
    const when = [start ? `Until ${day(one)}` : span(1, one), start ? `Until ${day(two)}` : span(one + 1, two), start ? `From ${day(two)}` : `From day ${two + 1}`];
    return (
        <div className="@container">
            <div className="relative h-11">
                <div aria-hidden className="absolute inset-x-0 top-2.5 flex h-6 gap-0.5 overflow-hidden rounded-pill">{parts.map(([name, , colour], index) => <span key={name} style={{ flexGrow: lasts[index] }} className={`grid basis-0 place-items-center overflow-hidden text-sm font-bold text-white ${colour}`}>{(lasts[index] ?? 0) > 0 ? lasts[index] : ''}</span>)}</div>
                {!locked && <>
                    {!fixed && <input type="range" aria-label="Step 1 ends after this many days" aria-valuetext={days(one)} min={0} max={all} value={one} onChange={(event) => { const to = Math.min(Math.max(1, Number(event.target.value)), all - 2); onChange({ agents: to, members: Math.max(1, two - to) }); }} className={thumb} />}
                    <input type="range" aria-label="Step 2 ends after this many days" aria-valuetext={days(two)} min={0} max={all} value={two} onChange={(event) => onChange({ agents: one, members: Math.min(Math.max(one + 1, Number(event.target.value)), all - 1) - one })} className={thumb} />
                </>}
            </div>
            <ol className="mt-2 grid gap-2.5 @lg:grid-cols-3">{parts.map(([name, who, colour], index) => <li key={name} className="flex gap-2.5"><span aria-hidden className={`mt-1 grid size-6 shrink-0 place-items-center rounded-pill text-sm font-bold text-white ${colour}`}>{index + 1}</span><span><strong className="block font-semibold">{name}{index < 2 ? `, ${days(lasts[index] ?? 0)}` : ''}</strong><span className="block text-sm text-ink-soft">{who}</span><span className="block text-sm font-medium">{when[index]}</span></span></li>)}</ol>
        </div>
    );
}
