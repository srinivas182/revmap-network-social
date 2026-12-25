import { useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { creditWords } from './thanks';

const tones: Record<string, string> = { critical: 'bg-bad text-white', high: 'bg-warn-soft text-warn', medium: 'bg-action-soft text-action-dark', low: 'bg-canvas text-ink-soft' };

/** The score as a number, with a colour that never stands alone. */
export function ScoreMark({ score, level }: { score: number | null; level: string | null }) {
    return <span className={`grid size-12 shrink-0 place-items-center rounded-control text-lg font-bold tabular-nums ${score === null ? 'border border-dashed border-line-strong text-ink-soft' : tones[level ?? 'low']}`} title={level ? `Level ${level}` : undefined}>{score ?? '?'}<span className="sr-only">{score === null ? 'no score yet' : `score, ${level}`}</span></span>;
}

type Scored = { id: number; isIdea: boolean; severity: string | null; helps: number | null; work: number | null; score: number | null; why: string | null; level: string | null; prize: number | null; kind: string };
const helps = [[1, 'A little'], [2, 'Clearly'], [3, 'A lot']] as const;
const works = [[1, 'Little'], [2, 'Some'], [3, 'A lot']] as const;

export function ScoreCard({ idea, guess, severities }: { idea: Scored; guess: { severity: string; why: string } | null; severities: Record<string, string> }) {
    const form = useForm<{ severity: string; helps: number; work: number }>({ severity: idea.severity ?? guess?.severity ?? 'medium', helps: idea.helps ?? 2, work: idea.work ?? 2 });
    const pick = (on: boolean) => `min-h-11 rounded-control border font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`;
    return (
        <Card title={idea.isIdea ? 'How much is it needed?' : 'How bad is it?'}>
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/ideas/${idea.id}/score`, { preserveScroll: true }); }}>
                {idea.score !== null && <div className="flex items-center gap-3"><ScoreMark score={idea.score} level={idea.level} /><p className="min-w-0 flex-1 text-ink-soft">{idea.why}.{idea.kind !== 'fault' && idea.prize !== null && ` The first person gets ${creditWords(idea.prize)} when it holds.`}</p></div>}
                {guess && <p className="rounded-control bg-canvas px-4 py-3">Our guess: <strong>{severities[guess.severity]}</strong>. {guess.why}</p>}
                {idea.isIdea ? (
                    <>
                        <div><p className="mb-2 font-medium">It helps people</p><div role="group" aria-label="It helps people" className="grid grid-cols-3 gap-2">{helps.map(([value, label]) => <button key={value} type="button" aria-pressed={form.data.helps === value} onClick={() => form.setData('helps', value)} className={pick(form.data.helps === value)}>{label}</button>)}</div></div>
                        <div><p className="mb-2 font-medium">Work to build it</p><div role="group" aria-label="Work to build it" className="grid grid-cols-3 gap-2">{works.map(([value, label]) => <button key={value} type="button" aria-pressed={form.data.work === value} onClick={() => form.setData('work', value)} className={pick(form.data.work === value)}>{label}</button>)}</div></div>
                    </>
                ) : <div role="group" aria-label="How bad is it?" className="grid grid-cols-2 gap-2">{Object.entries(severities).map(([key, label]) => <button key={key} type="button" aria-pressed={form.data.severity === key} onClick={() => form.setData('severity', key)} className={pick(form.data.severity === key)}>{label}</button>)}</div>}
                <Button type="submit" busy={form.processing} className="w-full">{idea.score === null ? 'Give this score' : 'Change the score'}</Button>
            </form>
        </Card>
    );
}
