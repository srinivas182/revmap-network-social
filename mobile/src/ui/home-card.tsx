import { useMutation, useQueryClient } from '@tanstack/react-query';
import * as Haptics from 'expo-haptics';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { Bath, BedDouble, CarFront, Heart, House } from 'lucide-react-native';
import { memo } from 'react';
import { Platform, Pressable, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import { day, hour } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { Card, Home, Homes } from '@/lib/types';
import { Badge, IconButton } from './parts';
import { Text } from './text';

/** The heart answers at once. If the server says no, it goes back. */
export function useHeart(id: number) {
    const cache = useQueryClient();
    const { signedIn } = useSession();
    const router = useRouter();
    const change = (list: number[], on: boolean) => (on ? [...new Set([...list, id])] : list.filter((one) => one !== id));
    const paint = (on: boolean) => {
        cache.setQueriesData<{ pages: Homes[]; pageParams: unknown[] }>({ queryKey: ['homes'] }, (old) => old && { ...old, pages: old.pages.map((one) => ({ ...one, saved: change(one.saved, on) })) });
        cache.setQueriesData<Home | { gone: true }>({ queryKey: ['home'] }, (old) => (old && !old.gone ? { ...old, saved: change(old.saved, on) } : old));
    };
    const save = useMutation({
        mutationFn: (on: boolean) => call(`/homes/${id}/save`, { method: 'POST', body: { on } }),
        onMutate: paint, onError: (_, on) => paint(!on), onSettled: () => cache.invalidateQueries({ queryKey: ['saved'] }),
    });
    return (on: boolean) => {
        if (!signedIn) { router.push('/sign-in'); return; }
        if (Platform.OS !== 'web') void Haptics.selectionAsync();
        save.mutate(on);
    };
}

export const Rooms = ({ home, big = false }: { home: Pick<Card, 'beds' | 'baths' | 'cars'>; big?: boolean }) => (
    <View style={{ flexDirection: 'row', gap: big ? 20 : 15 }}>{([[BedDouble, home.beds, 'beds'], [Bath, home.baths, 'baths'], [CarFront, home.cars, 'cars']] as const).filter(([, count]) => count !== null).map(([Icon, count, name]) => <View key={name} accessible accessibilityLabel={`${count} ${name}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icon size={big ? 22 : 19} color={color.inkSoft} /><Text weight={500}>{String(count)}</Text></View>)}</View>
);

export const HomeCard = memo(function HomeCard({ home, saved }: { home: Card; saved: boolean }) {
    const router = useRouter();
    const heart = useHeart(home.id);
    return (
        <View style={{ backgroundColor: color.surface, borderRadius: 16, borderWidth: 1, borderColor: color.line, overflow: 'hidden' }}>
            <Pressable accessibilityRole="link" accessibilityLabel={`${home.mark ? `${home.mark}. ` : ''}${home.address}, ${home.price}`} onPress={() => router.push(`/home/${home.id}`)} style={({ pressed }) => pressed && { opacity: 0.92 }}>
                {home.photos[0] ? <Image source={{ uri: home.photos[0] }} recyclingKey={String(home.id)} style={{ width: '100%', aspectRatio: 1.6, backgroundColor: color.canvas }} contentFit="cover" transition={120} cachePolicy="memory-disk" /> : <View style={{ aspectRatio: 1.6, backgroundColor: color.canvas, alignItems: 'center', justifyContent: 'center' }}><House size={44} color={color.lineStrong} /></View>}
                <View style={{ padding: 15, gap: 5 }}>
                    <Text kind="heading">{home.price}</Text><Text numberOfLines={2}>{home.address}</Text>
                    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 4 }}><Rooms home={home} />{home.kind && <Text kind="small" tone="inkSoft">{home.kind}</Text>}</View>
                    {home.visit && <Text kind="small" weight={600} tone="actionDark" style={{ marginTop: 2 }}>Open {day(home.visit, home.zone)}, {hour(home.visit, home.zone)}</Text>}
                </View>
            </Pressable>
            <View style={{ position: 'absolute', top: 12, left: 12, flexDirection: 'row', gap: 6 }}>{home.mark && <View style={{ backgroundColor: color.ink, borderRadius: radius.pill, paddingHorizontal: 11, paddingVertical: 3 }}><Text kind="small" weight={600} style={{ color: '#ffffff' }}>{home.mark}</Text></View>}{home.status !== 'active' && <Badge tone="info">{home.statusLabel}</Badge>}</View>
            <IconButton icon={Heart} says={saved ? 'Take out of saved' : 'Save this home'} onPress={() => heart(!saved)} ink={saved ? color.search : color.ink} fill={saved ? color.search : 'none'} style={{ position: 'absolute', top: 10, right: 10, backgroundColor: '#ffffff' }} />
        </View>
    );
});

/** Small, for a list inside a talk, an answer or the map. */
export function MiniHome({ home, photo }: { home: { id: number; address: string; price: string; beds: number | null; baths: number | null; cars: number | null }; photo: string | null }) {
    const router = useRouter();
    return (
        <Pressable accessibilityRole="link" accessibilityLabel={`${home.address}, ${home.price}`} onPress={() => router.push(`/home/${home.id}`)} style={({ pressed }) => [{ flexDirection: 'row', gap: 12, padding: 8, borderRadius: radius.card, borderWidth: 1, borderColor: color.line, backgroundColor: color.surface }, pressed && { opacity: 0.8 }]}>
            {photo ? <Image source={{ uri: photo }} style={{ width: 96, height: 76, borderRadius: 8 }} contentFit="cover" /> : <View style={{ width: 96, height: 76, borderRadius: 8, backgroundColor: color.canvas, alignItems: 'center', justifyContent: 'center' }}><House size={26} color={color.lineStrong} /></View>}
            <View style={{ flex: 1, justifyContent: 'center' }}><Text weight={700}>{home.price}</Text><Text kind="small" numberOfLines={2}>{home.address}</Text><Text kind="small" tone="inkSoft">{[home.beds && `${home.beds} bed`, home.baths && `${home.baths} bath`, home.cars && `${home.cars} car`].filter(Boolean).join(', ')}</Text></View>
        </Pressable>
    );
}
