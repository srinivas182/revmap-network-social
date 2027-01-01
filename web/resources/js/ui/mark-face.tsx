/** The five marks of a home: a face, a colour and a word, so nobody needs to learn a scale or to see colours. */
export const markWords = ['', 'Poor', 'Weak', 'Okay', 'Good', 'Great'] as const;
export const markColours = ['var(--color-ink-soft)', '#d63a2f', '#d9700f', '#b38600', '#2c935a', '#0c7a4b'] as const;
/** Darker, for white words on them. */
export const markGrounds = ['#4b5563', '#b92f26', '#a8520a', '#806000', '#1f774a', '#0a6a41'] as const;
const mouths = ['', 'M7.5 17Q12 11.8 16.5 17', 'M7.5 16Q12 14 16.5 16', 'M7.5 15.5L16.5 15.5', 'M7.5 14.5Q12 18 16.5 14.5', 'M7.2 13.8Q12 21 16.8 13.8Z'];

export const nearest = (score: number) => Math.min(5, Math.max(1, Math.round(score)));

export function MarkFace({ mark, size = 24 }: { mark: number; size?: number }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden className="shrink-0">
            <circle cx="12" cy="12" r="11.5" fill={markColours[mark]} />
            <circle cx="8.6" cy="10" r="1.35" fill="#fff" /><circle cx="15.4" cy="10" r="1.35" fill="#fff" />
            <path d={mouths[mark]} fill={mark === 5 ? '#fff' : 'none'} stroke="#fff" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

/** A score from 1 to 5 in a ring. */
export function ScoreRing({ score, size = 72, onPhoto = false }: { score: number | null; size?: number; onPhoto?: boolean }) {
    const radius = size / 2 - size * 0.055;
    const round = 2 * Math.PI * radius;
    return (
        <span role="img" aria-label={score === null ? 'No score yet' : `${score.toFixed(1)} of 5`} className={`relative grid shrink-0 place-items-center rounded-pill ${onPhoto ? 'bg-[#0b1220]/75 text-white' : ''}`} style={{ width: size, height: size }}>
            <svg width={size} height={size} className="absolute inset-0 -rotate-90" aria-hidden>
                <circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke={onPhoto ? '#ffffff40' : 'var(--color-line)'} strokeWidth={size * 0.1} />
                {score !== null && <circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke={onPhoto ? '#fff' : markColours[nearest(score)]} strokeWidth={size * 0.1} strokeLinecap="round" strokeDasharray={`${(score / 5) * round} ${round}`} className="transition-[stroke-dasharray] duration-500" />}
            </svg>
            <strong className="font-bold tabular-nums" style={{ fontSize: size * 0.32 }}>{score === null ? '–' : score.toFixed(1)}</strong>
        </span>
    );
}
