import { useState } from 'react';
import { ChevronLeft, ChevronRight } from '@/ui/icons';
import { dayWords, firstTaken, months, nextMonth, nightsBetween, today, weeksOf } from './days';

type Props = { arrive: string | null; leave: string | null; taken: ReadonlySet<string>; most?: number; onPick: (arrive: string | null, leave: string | null) => void };

/** Choose the day you arrive, then the day you leave. Taken nights are crossed out, and nobody can choose across them. */
export function MonthPicker({ arrive, leave, taken, most = 90, onPick }: Props) {
    const now = today();
    const [month, setMonth] = useState((arrive ?? now).slice(0, 7));
    const stop = arrive && !leave ? firstTaken(arrive, taken) : null;
    const press = (day: string) => {
        if (!arrive || leave || day <= arrive) onPick(day, null);
        else onPick(arrive, day);
    };
    const may = (day: string) => {
        if (day < now) return false;
        // The day of leaving can be a day on which the next guest arrives.
        if (arrive && !leave && day > arrive) return (stop === null || day <= stop) && nightsBetween(arrive, day) <= most;
        return !taken.has(day);
    };
    const arrow = 'grid size-11 place-items-center rounded-pill hover:bg-canvas disabled:opacity-30';
    return (
        <div>
            <div className="mb-2 flex items-center justify-between"><button type="button" aria-label="Month before" disabled={month <= now.slice(0, 7)} onClick={() => setMonth(nextMonth(month, -1))} className={arrow}><ChevronLeft size={20} aria-hidden /></button><p role="status" className="font-semibold">{!arrive || leave ? 'Which day do you arrive?' : 'Which day do you leave?'}</p><button type="button" aria-label="Month after" onClick={() => setMonth(nextMonth(month))} className={arrow}><ChevronRight size={20} aria-hidden /></button></div>
            <div className="grid gap-6 sm:grid-cols-2">{[month, nextMonth(month)].map((one, index) => (
                <table key={one} className={`w-full table-fixed border-separate border-spacing-y-1 text-center ${index ? 'max-sm:hidden' : ''}`}>
                    <caption className="pb-1 text-lg font-bold">{months[Number(one.slice(5)) - 1]} {one.slice(0, 4)}</caption>
                    <thead><tr>{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((day) => <th key={day} className="py-1 text-sm font-medium text-ink-soft">{day[0]}<span className="sr-only">{day.slice(1)}</span></th>)}</tr></thead>
                    <tbody>{weeksOf(one).map((week, row) => <tr key={row}>{week.map((day, cell) => {
                        if (day === null) return <td key={cell} />;
                        const isEnd = day === arrive || day === leave;
                        const isIn = arrive && leave && day > arrive && day < leave;
                        const isOpen = may(day);
                        return <td key={cell} className={`p-0 ${isIn ? 'bg-stay-soft' : ''}`}><button type="button" disabled={!isOpen} aria-label={`${dayWords(day)}${taken.has(day) ? ', taken' : ''}`} aria-pressed={isEnd} onClick={() => press(day)} className={`mx-auto grid h-11 w-full max-w-11 place-items-center rounded-pill font-semibold ${isEnd ? 'bg-stay text-white' : isOpen ? 'hover:ring-2 hover:ring-stay' : `font-normal text-ink-soft/60 ${taken.has(day) ? 'line-through' : ''}`}`}>{Number(day.slice(8))}</button></td>;
                    })}</tr>)}</tbody>
                </table>
            ))}</div>
        </div>
    );
}
