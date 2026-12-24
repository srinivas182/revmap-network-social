export type Counts = { buy: number; rent: number; sold: number; let: number };

export function Numbers({ items }: { items: [string, string, string?][] }) {
    return <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">{items.map(([label, value, note]) => <div key={label} className="rounded-card border border-line bg-surface p-4"><dt className="text-ink-soft">{label}</dt><dd className="text-2xl font-bold">{value}</dd>{note && <dd className="text-sm text-ink-soft">{note}</dd>}</div>)}</dl>;
}

export const countItems = (counts: Counts): [string, string, string?][] => [['For sale', String(counts.buy), 'Now'], ['For rent', String(counts.rent), 'Now'], ['Sold', String(counts.sold), 'Last 12 months'], ['Let', String(counts.let), 'Last 12 months']];
