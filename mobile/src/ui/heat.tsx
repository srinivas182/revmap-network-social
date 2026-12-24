import type { Lead } from '@/lib/types';
import { Badge } from './parts';

export const Heat = ({ lead }: { lead: Pick<Lead, 'heat'> }) => (lead.heat === 'new' ? null : <Badge tone={lead.heat === 'hot' ? 'bad' : 'warn'}>{lead.heat === 'hot' ? 'Hot' : 'Warm'}</Badge>);
