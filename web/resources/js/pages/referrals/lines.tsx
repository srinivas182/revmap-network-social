export type Line = { label: string; value: string };

/** The answers of the person, as short facts. */
export function Lines({ home, lines, proved }: { home?: string | null; lines?: Line[]; proved?: boolean }) {
    if (!home && (lines ?? []).length === 0) return null;
    return <dl className="mt-1.5 flex flex-wrap gap-x-5 gap-y-1 text-sm">{home && <div className="flex gap-1.5"><dt className="text-ink-soft">Home</dt><dd className="font-medium">{home}</dd></div>}{(lines ?? []).map((one) => <div key={one.label} className="flex gap-1.5"><dt className="text-ink-soft">{one.label}</dt><dd className="font-medium">{one.value}</dd></div>)}{proved && <div className="font-medium text-good">Mobile checked</div>}</dl>;
}
