import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { MessageCircle } from 'lucide-react-native';
import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { ago } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { Talks } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Chip, Empty, Face, Failed, Loading, Screen, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function Messages() {
    return <Screen title="Messages"><Gate why="Your questions and the answers are all in one place."><Inside /></Gate></Screen>;
}

function Inside() {
    const router = useRouter();
    const { me } = useSession();
    const [show, setShow] = useState('open');
    const talks = useQuery({ queryKey: ['talks', show], queryFn: () => call<Talks>(`/talks?show=${show}`), refetchInterval: 20_000 });
    return (
        <View style={{ flex: 1 }}>
            <View style={{ flexDirection: 'row', gap: 8, paddingHorizontal: 16, paddingBottom: 12 }}>{([['open', 'Open'], ...(me?.mayLeads ? [['waiting', 'Wait for me']] : []), ['done', 'Done']] as [string, string][]).map(([key, label]) => <Chip key={key} label={label} on={show === key} onPress={() => setShow(key)} />)}</View>
            {talks.isPending ? <Loading /> : talks.isError ? <Failed words={talks.error.message} again={() => void talks.refetch()} /> : <FlatList data={talks.data.talks} keyExtractor={(one) => String(one.id)} style={{ backgroundColor: color.surface }} ItemSeparatorComponent={Split} refreshControl={<RefreshControl refreshing={talks.isRefetching} onRefresh={() => void talks.refetch()} tintColor={color.action} />} ListEmptyComponent={<Empty icon={MessageCircle} title="No messages here" text="Ask an agent about a home, and the answer comes here." />}
                renderItem={({ item }) => <Pressable accessibilityRole="button" accessibilityLabel={`${item.name}, ${item.about}${item.isNew ? ', new' : ''}`} onPress={() => router.push(`/talk/${item.id}`)} style={({ pressed }) => [{ flexDirection: 'row', gap: 13, padding: 15 }, pressed && { backgroundColor: color.canvas }]}><Face name={item.name} photo={null} size={46} /><View style={{ flex: 1, gap: 1 }}><View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}><Text weight={item.isNew ? 700 : 600} numberOfLines={1} style={{ flex: 1 }}>{item.name}</Text>{item.isNew && <View style={{ width: 11, height: 11, borderRadius: 6, backgroundColor: color.search }} />}<Text kind="small" tone="inkSoft">{ago(item.at)}</Text></View><Text kind="small" tone="inkSoft" numberOfLines={1}>{item.about}</Text><Text weight={item.isNew ? 600 : 400} numberOfLines={1}>{item.isOurs ? 'You: ' : ''}{item.words ?? 'A file'}</Text>{item.waits && <View style={{ marginTop: 5 }}><Badge tone="warn">{`Waits ${ago(item.waits)}`}</Badge></View>}</View></Pressable>} />}
        </View>
    );
}
