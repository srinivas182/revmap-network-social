import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { PartyPopper, Share2 } from 'lucide-react-native';
import { RefreshControl, ScrollView, Switch, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import { fullDate } from '@/lib/format';
import type { Moments } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { AddressChoice } from '@/ui/moment';
import { Button, Card, Empty, Failed, Loading, Split } from '@/ui/parts';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function MomentsScreen() { return <Gate why="Then you see your good news."><Inside /></Gate>; }

function Inside() {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const all = useQuery({ queryKey: ['moments'], queryFn: () => call<Moments>('/moments') });
    const choose = useMutation({ mutationFn: (off: string[]) => call('/moments/choices', { method: 'PUT', body: { off } }), onSettled: () => void cache.invalidateQueries({ queryKey: ['moments'] }), onError: (problem) => toast(problem.message) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { moments, kinds } = all.data;
    const off = choose.isPending ? choose.variables : kinds.filter((one) => !one.on).map((one) => one.key);
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            {moments.length === 0 && <Card><Empty icon={PartyPopper} title="Nothing yet" text="When something good happens, such as a sale or a first open home, it comes here." /></Card>}
            {moments.map((one) => (
                <Card key={one.id} style={{ gap: 12 }}>
                    <Image source={{ uri: one.photo }} style={{ width: '100%', aspectRatio: 1, borderRadius: radius.control, backgroundColor: color.canvas }} contentFit="cover" />
                    <View><Text kind="heading">{one.title}</Text><Text tone="inkSoft">{one.words}</Text><Text kind="small" tone="inkSoft">{fullDate(one.at.slice(0, 10))}</Text></View>
                    <AddressChoice one={one} />
                    <Button icon={Share2} label="Share it" says={`Share: ${one.title}`} onPress={() => router.push(`/moment/${one.id}`)} />
                </Card>
            ))}
            <Card><Text kind="strong" style={{ paddingBottom: 6 }}>Tell me about</Text>{kinds.map((one, at) => <View key={one.key}>{at > 0 && <Split />}<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 56 }}><Text style={{ flex: 1 }}>{one.label}</Text><Switch accessibilityLabel={one.label} value={!off.includes(one.key)} onValueChange={(on) => choose.mutate(on ? off.filter((key) => key !== one.key) : [...off, one.key])} thumbColor="#ffffff" ios_backgroundColor={color.lineStrong} trackColor={{ true: color.action, false: color.lineStrong }} /></View></View>)}</Card>
        </ScrollView>
    );
}
