import type { Filters } from '@/lib/types';
import { MapPin } from 'lucide-react-native';
import { Empty } from './parts';

/** The web build is only for looking at screens. The real map is in home-map.tsx. */
export const HomeMap = (_: { map: { style: string | object }; filters: Filters }) => <Empty icon={MapPin} title="The map opens on a phone" text="This is the web build." />;
