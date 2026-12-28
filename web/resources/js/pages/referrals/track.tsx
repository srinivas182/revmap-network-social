import { Check, X } from '@/ui/icons';

export type Steps = Record<string, string>;
const line = ['new', 'working', 'listed', 'won'];

/** Where somebody stands, as one line with dots. An offer to an agent still counts as "with SRE". */
export function Track({ step, steps }: { step: string; steps: Steps }) {
    if (step === 'lost') return <p className="flex items-center gap-2 font-medium text-ink-soft"><span aria-hidden className="grid size-6 place-items-center rounded-pill bg-line"><X size={13} /></span>{steps.lost}</p>;
    const at = line.indexOf(step === 'offered' ? 'new' : step);
    return (
        <ol className="grid grid-cols-4" aria-label={`Now: ${steps[step] ?? step}`}>{line.map((one, index) => (
            <li key={one} className="relative flex flex-col items-center px-1 text-center">
                {index > 0 && <span aria-hidden className={`absolute top-3 right-1/2 h-0.5 w-full -translate-y-1/2 ${index <= at ? 'bg-good' : 'bg-line'}`} />}
                <span aria-hidden className={`relative grid size-6 place-items-center rounded-pill border-2 ${index < at || step === 'won' ? 'border-good bg-good text-white' : index === at ? 'border-good bg-surface' : 'border-line bg-surface'}`}>{(index < at || step === 'won') && <Check size={13} />}{index === at && step !== 'won' && <span className="size-2 rounded-pill bg-good" />}</span>
                <span className={`mt-1.5 text-sm leading-tight ${index === at ? 'font-semibold' : 'text-ink-soft'}`}>{{ new: 'SRE', working: 'Agent', listed: 'Listed', won: 'Done' }[one]}</span>
            </li>
        ))}</ol>
    );
}
