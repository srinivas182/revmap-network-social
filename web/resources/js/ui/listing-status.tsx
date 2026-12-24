import { Badge } from './card';
import type { Tone } from './tone';

const tones: Record<string, Tone> = { draft: 'plain', early_access: 'info', coming_soon: 'info', active: 'good', under_offer: 'warn', sold: 'plain', let: 'plain', off_market: 'plain', withdrawn: 'bad' };

export const ListingStatus = ({ value, label }: { value: string; label: string }) => <Badge tone={tones[value]}>{label}</Badge>;
