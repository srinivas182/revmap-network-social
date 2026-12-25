import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Inbox, Phone } from 'lucide-react-native';
import { useMemo, useState } from 'react';
import { FlatList, Linking, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { ago } from '@/lib/format';
import type { Leads } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Card, Chip, Empty, Failed, IconButton, Loading, Screen } from '@/ui/parts';
import { Heat } from '@/ui/heat';
import { Text } from '@/ui/text';

export default function LeadsScreen() {
    return <Screen title="Leads"><Gate why="Then you see everyone who asked."><Inside /></Gate></Screen>;
}

function Inside() {
    const router = useRouter();
    const leads = useQuery({ queryKey: ['leads'], queryFn: () => call<Leads>('/leads'), refetchInterval: 60_000 });
    const [show, setShow] = useState<'waiting' | number>('waiting');
    const all = leads.data?.leads;
    const shown = useMemo(() => (all ?? []).filter((one) => (show === 'waiting' ? one.waiting : one.stage === show)).sort((a, b) => Number(b.late) - Number(a.late) || b.score - a.score), [all, show]);
    if (leads.isPending) return <Loading />;
    if (leads.isError) return <Failed words={leads.error.message} again={() => void leads.refetch()} />;
    return (
        <View style={{ flex: 1 }}>
            <View><ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingHorizontal: 16, paddingBottom: 12 }}><Chip label={`Wait for you ${leads.data.numbers.waiting}`} on={show === 'waiting'} onPress={() => setShow('waiting')} />{leads.data.stages.map((one) => <Chip key={one.id} label={`${one.name} ${leads.data.leads.filter((lead) => lead.stage === one.id).length}`} on={show === one.id} onPress={() => setShow(one.id)} />)}</ScrollView></View>
            <FlatList data={shown} keyExtractor={(one) => String(one.id)} contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 104, gap: 11 }} refreshControl={<RefreshControl refreshing={leads.isRefetching} onRefresh={() => void leads.refetch()} tintColor={color.action} />} ListEmptyComponent={<Empty icon={Inbox} title={show === 'waiting' ? 'Nobody waits for you' : 'Nobody here'} text="New people appear here at once, and your phone tells you." />}
                renderItem={({ item }) => <Pressable accessibilityRole="button" accessibilityLabel={`${item.name}, ${item.about}`} onPress={() => router.push(`/lead/${item.id}`)} style={({ pressed }) => pressed && { opacity: 0.85 }}><Card style={[{ flexDirection: 'row', alignItems: 'center', gap: 10 }, item.late && { borderColor: color.bad }]}><View style={{ flex: 1, gap: 3 }}><View style={{ flexDirection: 'row', alignItems: 'center', gap: 9 }}><Text kind="strong" style={{ flexShrink: 1 }}>{item.name}</Text><Heat lead={item} /></View><Text tone="inkSoft">{item.about}</Text>{item.why && <Text kind="small">{item.why}</Text>}<Text kind="small" weight={500} tone={item.late ? 'bad' : 'inkSoft'}>{item.waiting ? `Waits ${ago(item.at)}` : `Came ${ago(item.at)} ago`}</Text></View>{item.phone && <IconButton icon={Phone} says={`Call ${item.name}`} ink="#ffffff" style={{ backgroundColor: color.action }} onPress={() => { void Linking.openURL(`tel:${(item.phone ?? '').replace(/[^\d+]/g, '')}`); router.push(`/lead/${item.id}?called=1`); }} />}</Card></Pressable>} />
        </View>
    );
}
