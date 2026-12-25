import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter, type Href } from 'expo-router';
import { Bell, BellRing } from 'lucide-react-native';
import { useEffect, useState } from 'react';
import { Linking, Pressable, RefreshControl, ScrollView, Switch, View } from 'react-native';
import { color } from '@/brand';
import { call, site } from '@/lib/api';
import { ago } from '@/lib/format';
import { fromOutside } from '@/lib/links';
import { pushState, turnOnPush, type PushState } from '@/lib/push';
import { useSession } from '@/lib/session';
import type { Alerts } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Button, Card, Empty, Failed, Loading, Split } from '@/ui/parts';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function AlertsScreen() { return <Gate why="Then you see what came for you."><Inside /></Gate>; }

function Inside() {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const { start } = useSession();
    const alerts = useQuery({ queryKey: ['alerts'], queryFn: () => call<Alerts>('/alerts') });
    const [push, setPush] = useState<PushState>('none');
    useEffect(() => { void pushState().then(setPush); }, []);
    const fresh = () => { void cache.invalidateQueries({ queryKey: ['alerts'] }); void cache.invalidateQueries({ queryKey: ['count'] }); };
    const open = useMutation({ mutationFn: (id: number) => call<{ to: string | null }>(`/alerts/${id}`, { method: 'POST' }), onSuccess: ({ to }) => { fresh(); const here = to ? fromOutside(to) : null; if (here) router.push(here as Href); else if (to) void Linking.openURL(site + to); }, onError: (problem) => toast(problem.message) });
    const read = useMutation({ mutationFn: () => call('/alerts/read', { method: 'POST' }), onSuccess: fresh });
    const choose = useMutation({ mutationFn: (choice: Record<string, boolean>) => call('/push/choices', { method: 'PUT', body: { push: choice } }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['alerts'] }), onError: (problem) => toast(problem.message) });
    if (alerts.isPending) return <Loading />;
    if (alerts.isError) return <Failed words={alerts.error.message} again={() => void alerts.refetch()} />;
    const { alerts: all, kinds, quiet } = alerts.data;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={alerts.isRefetching} onRefresh={() => void alerts.refetch()} tintColor={color.action} />}>
            {start?.on.push && (push === 'ask' || push === 'refused') && <Card style={{ gap: 11, backgroundColor: color.actionSoft, borderColor: color.actionSoft }}><View style={{ flexDirection: 'row', gap: 12 }}><BellRing size={26} color={color.actionDark} /><View style={{ flex: 1 }}><Text kind="strong">Hear it at once</Text><Text>Your phone tells you about messages, visits and leads. We never show what someone wrote, and we are quiet from {quiet.from} to {quiet.to}.</Text></View></View><Button label={push === 'ask' ? 'Turn on alerts' : 'Open settings'} onPress={() => { if (push === 'refused') { void Linking.openSettings(); return; } void turnOnPush(true).then(setPush).catch((problem: Error) => toast(problem.message)); }} /></Card>}
            <Card style={{ paddingVertical: 4 }}>{all.length === 0 ? <Empty icon={Bell} title="Nothing yet" text="What comes for you is listed here." /> : <>{all.some((one) => one.isNew) && <Button look="line" label="Mark all as read" onPress={() => read.mutate()} style={{ marginVertical: 10 }} />}{all.map((one, index) => <View key={one.id}>{index > 0 && <Split />}<Pressable accessibilityRole="button" accessibilityLabel={`${one.isNew ? 'New. ' : ''}${one.title}`} onPress={() => open.mutate(one.id)} style={({ pressed }) => [{ flexDirection: 'row', gap: 11, paddingVertical: 13, minHeight: 58 }, pressed && { opacity: 0.6 }]}><View style={{ width: 11, height: 11, borderRadius: 6, marginTop: 6, backgroundColor: one.isNew ? color.search : 'transparent' }} /><View style={{ flex: 1 }}><Text weight={one.isNew ? 700 : 500}>{one.title}</Text>{one.words && <Text kind="small" tone="inkSoft" numberOfLines={2}>{one.words}</Text>}<Text kind="small" tone="inkSoft">{ago(one.at)} ago</Text></View></Pressable></View>)}</>}</Card>
            {start?.on.push && <Card><Text kind="strong" style={{ paddingBottom: 6 }}>My phone may ring for</Text>{kinds.map((one, index) => <View key={one.key}>{index > 0 && <Split />}<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 10 }}><View style={{ flex: 1 }}><Text weight={600}>{one.label}</Text><Text kind="small" tone="inkSoft">{one.about}</Text></View><Switch accessibilityLabel={one.label} value={choose.isPending && choose.variables[one.key] !== undefined ? choose.variables[one.key] : one.push} onValueChange={(on) => choose.mutate({ [one.key]: on })} thumbColor="#ffffff" ios_backgroundColor={color.lineStrong} trackColor={{ true: color.action, false: color.lineStrong }} /></View></View>)}<Text kind="small" tone="inkSoft" style={{ paddingTop: 6 }}>Emails and quiet hours are on the website.</Text></Card>}
        </ScrollView>
    );
}
