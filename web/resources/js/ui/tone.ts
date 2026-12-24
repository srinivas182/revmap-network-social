export type Tone = 'plain' | 'good' | 'warn' | 'bad' | 'info';

export const toneText: Record<Tone, string> = {
    plain: 'text-ink-soft', good: 'text-good', warn: 'text-warn', bad: 'text-bad', info: 'text-action-dark',
};

export const toneSoft: Record<Tone, string> = {
    plain: 'bg-canvas text-ink-soft', good: 'bg-good-soft text-good', warn: 'bg-warn-soft text-warn',
    bad: 'bg-bad-soft text-bad', info: 'bg-action-soft text-action-dark',
};
