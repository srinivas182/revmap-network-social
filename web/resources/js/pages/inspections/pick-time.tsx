import { useState } from 'react';
import { clockDate, clockShortDay, clockSpan, clockTime } from '@/lib/clock';

export type Choices = { times: { id: number; start: string; end: string }[]; slots: string[]; zone: string; minutes: number };
export type Pick = { visit: number } | { at: string } | null;

/** Open homes first. A private time is there when the agent allows it. */
export function PickTime({ choices, pick, onPick, note }: { choices: Choices; pick: Pick; onPick: (pick: Pick) => void; note?: string }) {
    const days = [...new Set(choices.slots.map((one) => clockDate(one, choices.zone)))];
    const [day, setDay] = useState(days[0] ?? '');
    const [alone, setAlone] = useState(choices.times.length === 0);
    const chip = (on: boolean) => `min-h-12 rounded-control border px-3 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <div className="space-y-4">
            {choices.times.length > 0 && days.length > 0 && <div role="group" aria-label="Kind of visit" className="grid grid-cols-2 gap-2.5">{([[false, 'Open home'], [true, 'Private visit']] as const).map(([key, label]) => <button key={label} type="button" aria-pressed={alone === key} onClick={() => { setAlone(key); onPick(null); }} className={chip(alone === key)}>{label}</button>)}</div>}
            {!alone && choices.times.length > 0 && <div role="group" aria-label="Open homes" className="grid gap-2.5">{choices.times.map((one) => { const on = pick !== null && 'visit' in pick && pick.visit === one.id; return <button key={one.id} type="button" aria-pressed={on} onClick={() => onPick({ visit: one.id })} className={`${chip(on)} flex items-center justify-between gap-3 text-left`}><strong>{clockShortDay(one.start, choices.zone)}</strong><span>{clockSpan(one.start, one.end, choices.zone)}</span></button>; })}</div>}
            {alone && days.length > 0 && <>
                <div role="group" aria-label="Day" className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">{days.map((one) => <button key={one} type="button" aria-pressed={day === one} onClick={() => { setDay(one); onPick(null); }} className={`${chip(day === one)} shrink-0`}>{clockShortDay(choices.slots.find((slot) => clockDate(slot, choices.zone) === one) ?? '', choices.zone)}</button>)}</div>
                <div role="group" aria-label="Time" className="grid max-h-56 grid-cols-3 gap-2 overflow-y-auto sm:grid-cols-4">{choices.slots.filter((one) => clockDate(one, choices.zone) === day).map((one) => { const on = pick !== null && 'at' in pick && pick.at === one; return <button key={one} type="button" aria-pressed={on} onClick={() => onPick({ at: one })} className={`${chip(on)} px-1`}>{clockTime(one, choices.zone)}</button>; })}</div>
                <p className="text-ink-soft">{note ?? `${choices.minutes} minutes, just for you. The agent says yes first.`}</p>
            </>}
        </div>
    );
}
