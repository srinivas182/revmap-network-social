import { useState } from 'react';
import { View } from 'react-native';
import { formatNumber } from '@/lib/format';
import type { Filters } from '@/lib/types';
import { Button, Chip, Field, Half, Row, Sheet } from './parts';
import { Text } from './text';

type Props = { open: boolean; onClose: () => void; filters: Filters; types: Record<string, string[]>; features: string[]; onDone: (filters: Filters) => void };
export const FilterSheet = ({ open, onClose, ...rest }: Props) => <Sheet title="Filters" open={open} onClose={onClose}>{open && <Inside {...rest} />}</Sheet>;

function Inside({ filters, types, features, onDone }: Omit<Props, 'open' | 'onClose'>) {
    const [now, setNow] = useState<Filters>(filters);
    const rent = now.market === 'rent';
    const set = (next: Partial<Filters>) => setNow({ ...now, ...next });
    const turn = (key: 'types' | 'features', value: string) => { const all = now[key] ?? []; set({ [key]: all.includes(value) ? all.filter((one) => one !== value) : [...all, value] }); };
    const money = (key: 'min' | 'max') => ({ value: now[key] ? formatNumber(now[key]) : '', onChangeText: (text: string) => set({ [key]: Number(text.replace(/\D/g, '').slice(0, 10)) || undefined }) });
    const group = (title: string, children: React.ReactNode) => <View style={{ gap: 9 }}><Text kind="strong">{title}</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{children}</View></View>;
    return (
        <>
            <Row><Half><Field label={rent ? 'From ($ a week)' : 'From ($)'} inputMode="numeric" {...money('min')} /></Half><Half><Field label={rent ? 'Up to ($ a week)' : 'Up to ($)'} inputMode="numeric" {...money('max')} /></Half></Row>
            {(['beds', 'baths', 'cars'] as const).map((key) => <View key={key}>{group({ beds: 'Bedrooms', baths: 'Bathrooms', cars: 'Car spaces' }[key], [undefined, 1, 2, 3, 4, 5].map((count) => <Chip equal key={count ?? 0} label={count ? `${count}+` : 'Any'} on={now[key] === count} onPress={() => set({ [key]: count })} />))}</View>)}
            {group('Type', (types.residential ?? []).map((one) => <Chip key={one} label={one} on={now.types?.includes(one) ?? false} onPress={() => turn('types', one)} />))}
            {group('It must have', features.map((one) => <Chip key={one} label={one} on={now.features?.includes(one) ?? false} onPress={() => turn('features', one)} />))}
            {group('Open homes', <Chip label="Open in the next 7 days" on={now.visits ?? false} onPress={() => set({ visits: !now.visits })} />)}
            {group('Order', ([['', 'Newest'], ['low', 'Lowest price'], ['high', 'Highest price'], ['visit', 'Next open time']] as const).map(([key, label]) => <Chip key={key} label={label} on={(now.sort ?? '') === key} onPress={() => set({ sort: key || undefined })} />))}
            <Row><Half><Button look="line" label="Clear" onPress={() => setNow({ market: now.market, places: now.places })} /></Half><Half><Button label="Show homes" onPress={() => onDone(now)} /></Half></Row>
        </>
    );
}
