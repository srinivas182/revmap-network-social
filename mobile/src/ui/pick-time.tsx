import { useState } from 'react';
import { View } from 'react-native';
import { day, hour } from '@/lib/format';
import type { Choices } from '@/lib/types';
import { Chip } from './parts';
import { Text } from './text';

export type Pick = { visit: number } | { at: string } | null;

/** Open homes first. A private time is only asked for, and the agent says yes. */
export function PickTime({ choices, pick, onPick, error, title = 'Just you and the agent', note = 'The agent says yes, or offers another time.' }: { title?: string; note?: string; choices: Choices; pick: Pick; onPick: (pick: Pick) => void; error?: string }) {
    const days = [...new Set(choices.slots.map((one) => day(one, choices.zone)))];
    const [on, setOn] = useState(days[0] ?? '');
    return (
        <View style={{ gap: 14 }}>
            {choices.times.length > 0 && <View style={{ gap: 9 }}><Text kind="strong">Open homes</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{choices.times.map((one) => <Chip wide="100%" key={one.id} label={`${day(one.start, choices.zone)}, ${hour(one.start, choices.zone)}`} on={pick !== null && 'visit' in pick && pick.visit === one.id} onPress={() => onPick({ visit: one.id })} />)}</View></View>}
            {days.length > 0 && <View style={{ gap: 9 }}><Text kind="strong">{title}</Text><Text kind="small" tone="inkSoft">{note}</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{days.slice(0, 8).map((one) => <Chip wide="31.5%" key={one} label={one} on={on === one} onPress={() => setOn(one)} />)}</View><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{choices.slots.filter((one) => day(one, choices.zone) === on).map((one) => <Chip wide="31.5%" key={one} label={hour(one, choices.zone)} on={pick !== null && 'at' in pick && pick.at === one} onPress={() => onPick({ at: one })} />)}</View></View>}
            {choices.times.length === 0 && days.length === 0 && <Text tone="inkSoft">There is no time to choose now. Ask the agent.</Text>}
            {error && <Text kind="small" tone="bad">{error}</Text>}
        </View>
    );
}
