import { Frown, Meh, Smile } from 'lucide-react';

export const moods = [{ value: 3, label: 'Good', Icon: Smile, look: 'text-good', soft: 'bg-good-soft text-good' }, { value: 2, label: 'Fine', Icon: Meh, look: 'text-warn', soft: 'bg-warn-soft text-warn' }, { value: 1, label: 'Bad', Icon: Frown, look: 'text-bad', soft: 'bg-bad-soft text-bad' }] as const;

export function Mood({ value, size = 24 }: { value: number; size?: number }) {
    const one = moods.find((mood) => mood.value === value) ?? moods[1];
    return <span className={`inline-flex items-center gap-1.5 font-semibold ${one.look}`}><one.Icon size={size} aria-hidden />{one.label}</span>;
}
