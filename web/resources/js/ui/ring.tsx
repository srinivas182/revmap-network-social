/** Progress as a ring with its number in the middle. */
export function Ring({ done, total }: { done: number; total: number }) {
    const round = 2 * Math.PI * 34;
    return (
        <svg width="84" height="84" viewBox="0 0 84 84" role="img" aria-label={`${done} of ${total} done`} className="shrink-0">
            <circle cx="42" cy="42" r="34" fill="none" stroke="var(--color-line)" strokeWidth="9" />
            <circle cx="42" cy="42" r="34" fill="none" stroke="var(--color-chart-3)" strokeWidth="9" strokeLinecap="round" strokeDasharray={`${total ? (done / total) * round : 0} ${round}`} transform="rotate(-90 42 42)" />
            <text x="42" y="48" textAnchor="middle" fontSize="18" fontWeight="700" fill="var(--color-ink)">{done}/{total}</text>
        </svg>
    );
}
