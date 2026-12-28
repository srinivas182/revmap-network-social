import { Badge } from './card';
import type { Tone } from './tone';

const looks: Record<string, [Tone, string]> = {
    active: ['good', 'Approved'], waiting: ['info', 'Being checked'], todo: ['warn', 'Needs details'], more: ['warn', 'One more thing'],
    refused: ['bad', 'Not approved'], paused: ['bad', 'Paused'], stopped: ['bad', 'Paused by SRE'], ended: ['plain', 'Ended'], approved: ['good', 'Approved'], replaced: ['plain', 'Replaced'],
};

export function Status({ value }: { value: string }) {
    const [tone, word] = looks[value] ?? ['plain', value];
    return <Badge tone={tone}>{word}</Badge>;
}
