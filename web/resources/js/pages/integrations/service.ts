import type { Tone } from '@/ui/tone';

export type Service = {
    key: string; name: string; group: string; purpose: string; planned: string | null;
    on: boolean; saved: boolean; testOk: boolean | null; testMessage: string | null; testedAt: string | null;
};

export const state = (service: Service): [Tone, string] =>
    service.planned ? ['plain', 'Later'] : service.on ? ['good', 'On'] : service.testOk === false ? ['bad', 'Test failed'] : service.testOk ? ['info', 'Ready to switch on'] : service.saved ? ['warn', 'Test it'] : ['plain', 'Set up'];
