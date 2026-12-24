import { useMutation, useQuery } from '@tanstack/react-query';
import { HandCoins } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { cents, longDay } from '@/lib/format';
import type { Rewards, Tone } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Field, Notice, Empty, Failed, Loading, Sheet, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';

const tones: Record<string, Tone> = { ready: 'good', waiting: 'info', check: 'warn', cancelled: 'bad' };

export default function RewardsScreen() { return <Gate why="Then you see what you earned."><Inside /></Gate>; }

function Inside() {
    const all = useQuery({ queryKey: ['rewards'], queryFn: () => call<Rewards>('/rewards') });
    const [open, setOpen] = useState<Rewards['rewards'][number] | null>(null);
    const [words, setWords] = useState('');
    const again = useMutation({ mutationFn: (id: number) => call(`/rewards/${id}/again`, { method: 'POST', body: { words } }), onSuccess: () => { setOpen(null); setWords(''); void all.refetch(); } });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { sums, rewards, how } = all.data;
    const [ready, ...rest] = sums;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            {ready && <Card style={{ gap: 3 }}><Text tone="inkSoft">Ready</Text><Text kind="title">{cents(ready.money)}</Text><Text kind="small" tone="inkSoft">Earned and checked</Text></Card>}
            <View style={{ flexDirection: 'row', gap: 10 }}>{rest.map((one) => <Card key={one.key} style={{ flex: 1, gap: 2 }}><Text kind="small" tone="inkSoft">{one.label}</Text><Text kind="heading">{cents(one.money)}</Text></Card>)}</View>
            <Card style={{ paddingVertical: 4 }}>{rewards.length === 0 ? <Empty icon={HandCoins} title="No rewards yet" text="Share a home with someone who may like it, or bring an agent or a local business." /> : rewards.map((one, index) => (
                <View key={one.id}>{index > 0 && <Split />}<Pressable accessibilityRole="button" accessibilityLabel={`${one.title}, ${cents(one.left)}, ${one.label}`} onPress={() => setOpen(one)} style={({ pressed }) => [{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 68, paddingVertical: 12 }, pressed && { opacity: 0.6 }]}><View style={{ flex: 1 }}><Text weight={600}>{one.title}</Text><Text kind="small" tone="inkSoft">{one.about}</Text></View><View style={{ alignItems: 'flex-end', gap: 4 }}><Text weight={700}>{cents(one.left)}</Text><Badge tone={tones[one.status] ?? 'plain'}>{one.label}</Badge></View></Pressable></View>
            ))}</Card>
            <Card style={{ gap: 14 }}><Text kind="heading">How it works</Text>{how.length === 0 && <Text>There is no reward now. We tell you here when that changes.</Text>}{how.map((one) => <View key={one.name} style={{ gap: 5 }}><Text weight={600}>{one.name}</Text>{one.words.map((words) => <Text key={words} kind="small">{words}</Text>)}</View>)}<Text kind="small" tone="inkSoft">A link counts for 90 days after someone opens it. Most shared homes bring no reward, so do not count on it.</Text></Card>
            <Sheet title={open?.title ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && <><View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}><Text kind="title">{cents(open.left)}</Text><Badge tone={tones[open.status] ?? 'plain'}>{open.label}</Badge></View><Text>{open.about}</Text>{open.why.map((words) => <View key={words} style={{ backgroundColor: color.canvas, borderRadius: 8, padding: 13 }}><Text>{words}</Text></View>)}{open.back > 0 && <Text>The customer got money back, so {cents(open.back)} went back too.</Text>}{open.reason && <Text>{open.reason}</Text>}<Text tone="inkSoft">The customer paid on {longDay(open.paidAt)}.{open.status === 'waiting' ? (open.readyOn ? ` Ready on ${longDay(open.readyOn)}.` : ' It waits for the sale.') : ''}</Text>{open.asked && <Notice>You asked us to look again. You hear from us.</Notice>}{open.mayAsk && <><Field label="Do you think this is not right?" help="Tell us why. You can ask once." multiline maxLength={500} value={words} onChangeText={setWords} error={again.isError ? (errorsOf(again.error).words ?? again.error.message) : undefined} /><Button label="Ask us to look again" busy={again.isPending} onPress={() => again.mutate(open.id)} /></>}</>}</Sheet>
        </ScrollView>
    );
}
