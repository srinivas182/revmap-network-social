import { useMutation, useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Phone, Share2 } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, RefreshControl, ScrollView, Share, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { day, hour } from '@/lib/format';
import type { Made, Mine } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Button, Card, Failed, Field, Half, Loading, Row, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function MyAssistantScreen() { return <Gate why="Then you see who Ask SRE brings you."><Inside /></Gate>; }

function Inside() {
    const router = useRouter();
    const toast = useToast();
    const all = useQuery({ queryKey: ['mine'], queryFn: () => call<Mine>('/my-assistant') });
    const [open, setOpen] = useState<number | null>(null);
    const [words, setWords] = useState('');
    const save = useMutation({ mutationFn: (gap: number) => call<{ message: string }>('/my-assistant/answers', { method: 'POST', body: { gap, answer: words } }), onSuccess: (answer) => { toast(answer.message); setOpen(null); setWords(''); void all.refetch(); } });
    const share = useMutation({ mutationFn: (mine: Mine) => call<Made>('/shares', { method: 'POST', body: { path: mine.path, title: mine.title } }), onSuccess: (answer, mine) => void Share.share({ message: [answer.ad, mine.title, `${answer.link}?ask=1`].filter(Boolean).join('\n') }) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { numbers, coming, others, places, gaps } = all.data;
    const box = (label: string, value: number, note: string) => <Card key={label} style={{ flex: 1, gap: 1 }}><Text kind="small" tone="inkSoft">{label}</Text><Text kind="title">{value}</Text><Text kind="small" tone="inkSoft">{note}</Text></Card>;
    return (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            <Row>{box('Chats', numbers.chats, 'Last 30 days')}{box('Calls', numbers.calls, 'Last 30 days')}{box('Won', numbers.won, 'Last 12 months')}</Row>
            <Button icon={Share2} label="Share your assistant" busy={share.isPending} onPress={() => share.mutate(all.data)} />
            <Text kind="small" tone="inkSoft">{all.data.path === '/' ? 'Calls through your link count for you for 90 days.' : 'Whoever comes through your link stays yours for 90 days.'}</Text>
            {coming.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">Calls to make</Text>{coming.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ gap: 9, paddingVertical: 11 }}><View><Text weight={700}>{day(one.start, one.zone)}, {hour(one.start, one.zone)}</Text><Text>{one.name}, {one.about}</Text>{one.with && <Text kind="small" tone="inkSoft">For {one.with}</Text>}</View><Row><Half><Button icon={Phone} label="Call" onPress={() => void Linking.openURL(`tel:${(one.phone ?? '').replace(/[^\d+]/g, '')}`)} /></Half><Half><Button look="line" label="Open lead" disabled={one.lead === null} onPress={() => router.push(`/lead/${one.lead}`)} /></Half></Row></View></View>)}</Card>}
            {gaps.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">Only you can answer</Text><Text kind="small" tone="inkSoft">Answer once. The next person gets it at once.</Text>{gaps.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ gap: 9, paddingVertical: 11 }}><View><Text weight={600}>{one.question}</Text><Text kind="small" tone="inkSoft">{one.where}{one.times > 1 ? `, asked ${one.times} times` : ''}</Text></View>{open === one.id ? <><Field label="Your answer" help="Everyone who asks can read this." multiline maxLength={600} value={words} onChangeText={setWords} error={errorsOf(save.error).answer} /><Row><Half><Button look="line" label="Not now" onPress={() => { setOpen(null); setWords(''); }} /></Half><Half><Button label="Save" busy={save.isPending} onPress={() => save.mutate(one.id)} /></Half></Row></> : <Button look="line" label="Answer" onPress={() => { setOpen(one.id); setWords(''); }} />}</View></View>)}</Card>}
            <Card style={{ gap: 4 }}><Text kind="heading">Where they came from</Text>{places.length === 0 ? <Text tone="inkSoft">No chat yet. Share your assistant, or one of your homes.</Text> : places.slice(0, 12).map((one, at) => <View key={one.kind + one.title}>{at > 0 && <Split />}<View style={{ paddingVertical: 10 }}><Text weight={600}>{one.title}</Text><Text kind="small" tone="inkSoft">{one.chats} {one.chats === 1 ? 'chat' : 'chats'}, {one.calls} {one.calls === 1 ? 'call' : 'calls'}, {one.won} won</Text></View></View>)}</Card>
            {others.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">Calls through your link</Text>{others.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ paddingVertical: 10 }}><Text weight={600}>{one.with}</Text><Text kind="small" tone="inkSoft">{one.about}</Text></View></View>)}</Card>}
        </ScrollView>
    );
}
