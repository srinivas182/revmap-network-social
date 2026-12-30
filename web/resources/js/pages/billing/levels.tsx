import { TextField } from '@/ui/field';

export const levelNames = ['Socialiser bonus', 'Level 1 bonus', 'Level 2 bonus', 'Level 3 bonus', 'Level 4 bonus', 'Level 5 bonus'];
export const number = (text: string) => Number(text.replace(/[,$%\s]/g, '')) || 0;
export const plain = (value: number) => String(Math.round(value * 10_000) / 10_000);

/** Six levels, with a line that shows how much of 100% is given. */
export function LevelFields({ levels, onChange, errors, prefix = 'levels' }: { levels: string[]; onChange: (levels: string[]) => void; errors: Record<string, string | undefined>; prefix?: string }) {
    const sum = levels.reduce((all, one) => all + number(one), 0);
    const wrong = errors[prefix] ?? (sum > 100 ? 'More than 100% cannot be divided.' : undefined);
    return <><Bar sum={sum} /><div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">{levelNames.map((name, at) => <TextField key={name} label={`${name} (%)`} inputMode="decimal" value={levels[at] ?? ''} onChange={(event) => onChange(levels.map((one, index) => (index === at ? event.target.value : one)))} error={errors[`${prefix}.${at}`]} />)}</div>{wrong && <p role="alert" className="mt-2 font-medium text-bad">{wrong}</p>}</>;
}

export function Bar({ sum }: { sum: number }) {
    const isOver = sum > 100;
    return <div className="mt-4"><div className="mb-1.5 flex justify-between gap-3 font-semibold"><span>Total bonus distribution</span><span className={`tabular-nums ${isOver ? 'text-bad' : ''}`}>{plain(sum)}%</span></div><div aria-hidden className="h-3 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill ${isOver ? 'bg-bad' : 'bg-action'}`} style={{ width: `${Math.min(100, sum)}%` }} /></div><p className="mt-1 text-sm text-ink-soft">{isOver ? `${plain(sum - 100)}% too much` : `${plain(100 - sum)}% remaining${sum < 100 ? ', it stays with SRE' : ''}`}</p></div>;
}

export function Line({ name, value, strong = false }: { name: string; value: string; strong?: boolean }) {
    return <div className="flex justify-between gap-4"><dt className={strong ? 'font-semibold' : 'text-ink-soft'}>{name}</dt><dd className={`tabular-nums ${strong ? 'font-bold' : 'font-medium'}`}>{value}</dd></div>;
}
