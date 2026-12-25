import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Gavel } from 'lucide-react-native';
import { RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import type { OfferList } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { whole } from '@/ui/gift';
import { stages, when } from '@/ui/offer';
import { Badge, Button, Card, Empty, Failed, Loading } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function OffersScreen() { return <Gate why="Then you see your offers here."><Inside /></Gate>; }

function Inside() {
    const router = useRouter();
    const all = useQuery({ queryKey: ['offers'], queryFn: () => call<OfferList>('/offers') });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { rounds, mine } = all.data;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            {rounds.length + mine.length === 0 && <Empty icon={Gavel} title="No offers yet" text="When a home takes offers, you see Make an offer on its page." />}
            {rounds.map((one) => <Card key={`r${one.id}`} style={{ gap: 9 }}><View style={{ flexDirection: 'row' }}><Badge tone={stages[one.stage].tone}>{stages[one.stage].label}</Badge></View><Text weight={600}>{one.address}</Text><Text>{one.count === 1 ? '1 offer' : `${one.count} offers`}{one.best !== null ? `, highest ${whole(one.best)}` : ''}. {one.stage === 'takes' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</Text><Button look={one.stage === 'choosing' && one.count > 0 ? 'action' : 'line'} label={one.stage === 'choosing' && one.count > 0 ? 'Choose' : 'Open'} onPress={() => router.push(`/offer/${one.id}`)} /></Card>)}
            {mine.map((one) => <Card key={`m${one.round}`} style={{ gap: 9 }}><View style={{ flexDirection: 'row' }}><Badge tone={one.status === 'chosen' ? 'good' : one.status === 'in' ? 'info' : 'plain'}>{one.status === 'chosen' ? 'The seller says yes' : one.status === 'in' ? 'My offer' : one.status === 'back' ? 'Taken back' : 'Ended'}</Badge></View><Text weight={600}>{one.address}</Text><Text>{whole(one.price)}. {one.stage === 'takes' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</Text><Button look="line" label="Open" onPress={() => router.push(`/offer/${one.round}`)} /></Card>)}
        </ScrollView>
    );
}
