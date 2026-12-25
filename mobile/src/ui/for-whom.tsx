import { View } from 'react-native';
import type { Made } from '@/lib/types';
import { Chip, Row } from './parts';
import { Text } from './text';

/** Who gets what it may bring. Only for people who support a group. */
export function ForWhom({ made, choose }: { made: Pick<Made, 'for' | 'groups'>; choose: (id: number) => void }) {
    if (made.groups.length === 0) return null;
    const all = [{ id: 0, name: 'Me' }, ...made.groups];
    const chips = all.map((one) => <Chip key={one.id} label={one.name} on={(made.for ?? 0) === one.id} onPress={() => choose(one.id)} {...(all.length === 2 ? { equal: true } : { wide: '100%' as const })} />);
    return <View style={{ gap: 8 }}><Text weight={500}>Who do you share for?</Text>{all.length === 2 ? <Row>{chips}</Row> : chips}</View>;
}
