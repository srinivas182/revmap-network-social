import { View } from 'react-native';
import { cents, day } from '@/lib/format';
import type { Movement } from '@/lib/types';
import { Split } from './parts';
import { Text } from './text';

export const Movements = ({ rows }: { rows: Movement[] }) => <>{rows.map((one, index) => <View key={`${one.number}${index}`}>{index > 0 && <Split />}<View accessible accessibilityLabel={`${one.title}, ${cents(one.cents)}, ${one.words}`} style={{ flexDirection: 'row', gap: 12, paddingVertical: 12 }}><View style={{ flex: 1 }}><Text weight={600}>{one.title}</Text><Text kind="small">{one.words}</Text><Text kind="small" tone="inkSoft">{day(one.at)}, {one.number}</Text></View><View style={{ alignItems: 'flex-end' }}><Text weight={700} tone={one.cents < 0 ? 'bad' : 'good'}>{one.cents > 0 ? '+' : ''}{cents(one.cents)}</Text><Text kind="small" tone="inkSoft">{cents(one.left)}</Text></View></View></View>)}</>;
