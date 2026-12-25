import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { CalendarDays, QrCode, Route } from 'lucide-react-native';
import { Linking, Platform, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { day, hour, plainDay } from '@/lib/format';
import type { Visit, Visits } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Empty, Failed, Loading, Screen } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function VisitsScreen() {
    const router = useRouter();
    return <Screen title="My visits" right={<Button icon={QrCode} label="Check in" onPress={() => router.push('/scan')} />}><Gate why="Then every visit you book is here, with the way there."><Inside /></Gate></Screen>;
}

function Inside() {
    const router = useRouter();
    const visits = useQuery({ queryKey: ['visits'], queryFn: () => call<Visits>('/visits') });
    if (visits.isPending) return <Loading />;
    if (visits.isError) return <Failed words={visits.error.message} again={() => void visits.refetch()} />;
    const { days, past } = visits.data;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 18, paddingBottom: 104 }} refreshControl={<RefreshControl refreshing={visits.isRefetching} onRefresh={() => void visits.refetch()} tintColor={color.action} />}>
            {days.length === 0 && <Card><Empty icon={CalendarDays} title="No visits yet" text="Open a home and press Book a visit." action={{ label: 'Search homes', onPress: () => router.navigate('/') }} /></Card>}
            {days.map((one) => (
                <View key={one.day} style={{ gap: 10 }}>
                    <Text kind="heading">{plainDay(one.day)}</Text>
                    {one.stops.map((stop) => <View key={stop.token} style={{ gap: 10 }}>{typeof stop.gap === 'number' && <Text kind="small" tone={stop.gap < 15 ? 'bad' : 'inkSoft'} style={{ paddingLeft: 16 }}>{stop.gap < 0 ? 'These two are at the same time' : `${stop.gap} minutes to get there`}</Text>}<Stop visit={stop} /></View>)}
                    {(one.google || one.apple) && <Button look="line" icon={Route} label="The way past all of them" onPress={() => void Linking.openURL((Platform.OS === 'ios' ? one.apple : one.google) ?? one.google ?? '')} />}
                </View>
            ))}
            {past.length > 0 && <View style={{ gap: 10 }}><Text kind="heading">Before</Text>{past.map((stop) => <Stop key={stop.token} visit={stop} />)}</View>}
        </ScrollView>
    );
}

function Stop({ visit }: { visit: Visit }) {
    const router = useRouter();
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={`${visit.address}, ${hour(visit.start, visit.zone)}`} onPress={() => router.push(`/visit/${visit.token}`)} style={({ pressed }) => pressed && { opacity: 0.8 }}>
            <Card style={{ gap: 5 }}><View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 10 }}><Text kind="strong">{visit.over ? day(visit.start, visit.zone) : `${hour(visit.start, visit.zone)} to ${hour(visit.end, visit.zone)}`}</Text>{visit.status === 'asked' ? <Badge tone="warn">Waits for a yes</Badge> : visit.over && !visit.feedback ? <Badge tone="info">How was it?</Badge> : visit.came ? <Badge tone="good">You were there</Badge> : null}</View><Text>{visit.address}</Text><Text kind="small" tone="inkSoft">With {visit.host}</Text></Card>
        </Pressable>
    );
}
