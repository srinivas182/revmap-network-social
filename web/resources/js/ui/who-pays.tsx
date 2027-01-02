import { Check } from '@/ui/icons';

export type Payer = 'agent' | 'seller';

/** "Agent Paid" or "Seller Paid", the same two words everywhere (Wes, 30 December 2026). */
export function WhoPays({ value, onChange, agent, seller, name = 'payer' }: { value: Payer | null; onChange: (value: Payer) => void; agent: string; seller: string; name?: string }) {
    return (
        <fieldset className="@container min-w-0"><legend className="mb-2.5 text-lg font-semibold">Who pays for the package?</legend>
            <div className="grid gap-3 @lg:grid-cols-2">{([['agent', 'Agent Paid', agent], ['seller', 'Seller Paid', seller]] as const).map(([key, title, text]) => { const on = value === key; return (
                <label key={key} className={`flex cursor-pointer items-start gap-3 rounded-card border-2 p-4 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-action ${on ? 'border-action bg-action-soft' : 'border-line bg-surface hover:border-line-strong'}`}>
                    <input type="radio" name={name} aria-label={title} className="sr-only" checked={on} onChange={() => onChange(key)} />
                    <span aria-hidden className={`mt-0.5 grid size-7 shrink-0 place-items-center rounded-control border-2 ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface'}`}>{on && <Check size={18} />}</span>
                    <span><strong className="block text-lg font-semibold">{title}{key === 'seller' && <span className="ml-2 inline-block rounded-pill bg-good-soft px-2.5 py-0.5 align-middle text-sm font-semibold text-good">Recommended</span>}</strong><span className="text-ink-soft">{text}</span></span>
                </label>
            ); })}</div>
        </fieldset>
    );
}
