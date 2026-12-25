import { Check } from 'lucide-react';

/** Where you are, in one look. The first step that is not done is now. */
export function StepsLine({ steps, label }: { steps: { label: string; done: boolean }[]; label: string }) {
    const found = steps.findIndex((one) => !one.done);
    const at = found < 0 ? steps.length : found;
    return (
        <section aria-label={label} className="mb-4 rounded-card border border-line bg-surface px-3 py-4 sm:px-5 lg:mb-5">
            <ol className="grid" style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}>{steps.map((one, index) => (
                <li key={one.label} aria-current={index === at ? 'step' : undefined} className="relative flex flex-col items-center gap-2 text-center">
                    {index > 0 && <span aria-hidden className={`absolute top-4 right-1/2 h-0.5 w-full ${steps[index - 1]?.done && (one.done || index === at) ? 'bg-chart-3' : 'bg-line'}`} />}
                    <span className={`relative grid size-8.5 place-items-center rounded-pill font-semibold ${one.done ? 'bg-chart-3 text-white' : index === at ? 'bg-action text-white' : 'border-2 border-line-strong bg-surface text-ink-soft'}`}>{one.done ? <Check size={18} aria-label="Done" /> : index + 1}</span>
                    <span className={`text-sm leading-tight sm:text-base ${index === at ? 'font-semibold' : one.done ? '' : 'text-ink-soft'}`}>{one.label}</span>
                </li>
            ))}</ol>
        </section>
    );
}
