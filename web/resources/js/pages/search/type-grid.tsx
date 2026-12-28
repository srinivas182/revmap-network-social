import { BarnSign, Building, Building2, BuildingFull, Ellipsis, GridFour, HomeSign, House, HouseHeart, KeyRound, Landmark, ShopSign, Split, Sprout, SquareDashed, Sun, Tractor, Tree, type LucideIcon } from '@/ui/icons';

const signs: Record<string, LucideIcon> = {
    'Acreage semi-rural': Tree, 'Apartment / Unit': Building, 'Block of Units': Building2, 'Duplex Semi-detached': Split, House, Land: SquareDashed, 'Residential Other': Ellipsis, 'Retirement Living': HouseHeart, 'Serviced Apartment': KeyRound, Townhouse: HomeSign, Villa: Sun, 'Warehouse Living': BarnSign,
    Offices: Building, Retail: ShopSign, 'Industrial / Warehouse': BuildingFull, 'Showrooms / Bulky goods': ShopSign, 'Land / Development': SquareDashed, 'Hotel / Leisure': Landmark, 'Medical / Consulting': HouseHeart, 'Commercial farming': Tractor,
    Lifestyle: House, Farmlet: BarnSign, 'Mixed farming': Tractor, Cropping: Sprout, Horticulture: Tree, Viticulture: Sprout, Other: Ellipsis,
};

/** The types as tiles with a sign, as on the website. */
export function TypeGrid({ options, chosen, onChange }: { options: [string, string[]][]; chosen: string[]; onChange: (types: string[]) => void }) {
    const tile = 'flex min-h-12 items-center gap-2.5 rounded-control border border-line px-3 text-left text-[0.85rem] leading-tight font-medium hover:border-action aria-pressed:border-action aria-pressed:bg-[#eaf1fe] aria-pressed:text-action-dark';
    return (
        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
            <button type="button" aria-pressed={chosen.length === 0} onClick={() => onChange([])} className={tile}><GridFour size={17} aria-hidden className="shrink-0" />All Types</button>
            {options.map(([label, types]) => {
                const Icon = signs[label] ?? House;
                const on = types.some((one) => chosen.includes(one));
                return <button key={label} type="button" aria-pressed={on} onClick={() => onChange(on ? chosen.filter((one) => !types.includes(one)) : [...chosen, ...types])} className={tile}><Icon size={17} aria-hidden className="shrink-0" />{label}</button>;
            })}
        </div>
    );
}
