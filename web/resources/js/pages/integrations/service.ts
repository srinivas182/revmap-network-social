import type { Tone } from '@/ui/tone';

export type Service = {
    key: string; name: string; group: string; purpose: string; planned: string | null;
    on: boolean; saved: boolean; testOk: boolean | null; testMessage: string | null; testedAt: string | null;
    note: string | null; onlyOne: boolean; first: number; keyless: boolean; page: string | null;
};

export const state = (service: Service): [Tone, string] =>
    service.planned ? ['plain', 'Later'] : service.on && service.note?.startsWith('It did not load') ? ['bad', 'Look'] : service.on && service.note?.startsWith('Loading') ? ['info', 'Loading'] : service.on ? ['good', 'On'] : service.testOk === false ? ['bad', 'Test failed'] : service.testOk ? ['info', 'Ready to switch on'] : service.saved ? ['warn', 'Test it'] : ['plain', 'Set up'];
