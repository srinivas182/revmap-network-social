import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import type { Moment } from '@/lib/types';
import { Button, Chip, Half, Notice, Row, Sheet } from './parts';
import { Text } from './text';

/** Comes once for each piece of good news. Nothing goes out by itself. */
export function MomentSheet({ on }: { on: boolean }) {
    const cache = useQueryClient();
    const router = useRouter();
    const fresh = useQuery({ queryKey: ['moment'], queryFn: () => call<{ moment: Moment | null }>('/moments/fresh'), enabled: on, staleTime: 5 * 60_000 });
    const [closed, setClosed] = useState<number | null>(null);
    const one = fresh.data?.moment ?? null;
    const seen = useMutation({ mutationFn: (id: number) => call(`/moments/${id}/seen`, { method: 'POST' }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['moment'] }) });
    if (!on || !one || closed === one.id) return null;
    const close = () => { setClosed(one.id); seen.mutate(one.id); };
    return (
        <Sheet title={one.title} open onClose={close}>
            <Image source={{ uri: one.photo }} style={{ width: '78%', aspectRatio: 1, alignSelf: 'center', borderRadius: radius.control, backgroundColor: color.canvas }} contentFit="cover" />
            <Text style={{ textAlign: 'center' }}>{one.words}</Text>
            <AddressChoice one={one} />
            <Row><Half><Button look="line" label="Close" onPress={close} /></Half><Half><Button label="Share it" onPress={() => { close(); router.push(`/moment/${one.id}`); }} /></Half></Row>
        </Sheet>
    );
}

/** Until the seller says yes, every card of this home says only the suburb. */
export function AddressChoice({ one }: { one: Moment }) {
    const cache = useQueryClient();
    const say = useMutation({ mutationFn: (may: boolean) => call(`/moments/${one.id}/address`, { method: 'POST', body: { may } }), onSuccess: () => { void cache.invalidateQueries({ queryKey: ['moment'] }); void cache.invalidateQueries({ queryKey: ['moments'] }); void cache.invalidateQueries({ queryKey: ['kit'] }); } });
    if (!one.address?.asks) return null;
    const may = say.data && !say.isPending ? say.variables : (one.address.may ?? false);
    return (
        <View style={{ backgroundColor: color.canvas, borderRadius: 14, padding: 14, gap: 11 }}>
            <View><Text weight={600}>{one.address.asks === 'seller' ? 'May the cards show your full address?' : 'Did the seller agree to show the full address?'}</Text><Text kind="small" tone="inkSoft">Without a yes they show only the suburb. This is for every card of this home.</Text></View>
            <Row><Half><Chip wide="100%" label="Only the suburb" on={!may} onPress={() => say.mutate(false)} /></Half><Half><Chip wide="100%" label="Full address" on={may} onPress={() => say.mutate(true)} /></Half></Row>
            {say.isError && <Notice tone="bad">{say.error.message}</Notice>}
        </View>
    );
}
