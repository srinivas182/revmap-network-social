import type { Message } from './types';

/** Messages by number, so an answer that comes twice is shown once. */
export const merge = (old: Message[], fresh: Message[]): Message[] => [...new Map([...old, ...fresh].map((one) => [one.id, one])).values()].sort((a, b) => a.id - b.id);
