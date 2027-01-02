import { BarnSign, HomeSign, ShopSign, type LucideIcon } from '@/ui/icons';

const signs: Record<string, [LucideIcon, string]> = { residential: [HomeSign, 'bg-residential'], commercial: [ShopSign, 'bg-commercial'], rural: [BarnSign, 'bg-rural'] };

/** What kind of property somebody works with: one or more. The public finds them by it. */
export function WorksIn({ options, value, onChange, error }: { options: { value: string; label: string }[]; value: string[]; onChange: (next: string[]) => void; error?: string }) {
    return (
        <fieldset aria-describedby="works-in-help">
            <legend className="font-medium">What do you work with?<span className="text-bad"> *</span></legend>
            <p id="works-in-help" className="mb-2 text-sm text-ink-soft">Choose one or more. People who look for an agent find you there.</p>
            <div className="grid grid-cols-3 gap-2">{options.map((one) => {
                const [Icon, colour] = signs[one.value] ?? [HomeSign, 'bg-action'];
                return <label key={one.value} className="relative flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-control border border-line-strong px-1 py-2.5 text-center text-sm font-medium has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><span aria-hidden className={`grid size-10 place-items-center rounded-pill text-white ${colour}`}><Icon size={22} /></span><input type="checkbox" checked={value.includes(one.value)} onChange={(event) => onChange(event.target.checked ? [...value, one.value] : value.filter((old) => old !== one.value))} className="absolute top-2 left-2 size-4.5 accent-action" />{one.label}</label>;
            })}</div>
            {error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}
        </fieldset>
    );
}
