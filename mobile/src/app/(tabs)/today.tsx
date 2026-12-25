import { useQuery } from '@tanstack/react-query';
import { useRouter, type Href } from 'expo-router';
import { Bell, CalendarDays, CircleCheck } from 'lucide-react-native';
import { Linking, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call, site } from '@/lib/api';
import { toApp } from '@/lib/links';
import type { Today } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Button, Card, Empty, Failed, IconButton, Loading, Screen, soft, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function TodayScreen() {
    const router = useRouter();
    const count = useQuery<{ alerts: number }>({ queryKey: ['count'], enabled: false });
    return <Screen title="Today" right={<IconButton icon={Bell} says="Alerts" dot={count.data?.alerts ?? 0} onPress={() => router.push('/alerts')} />}><Gate why="Then you see who waits for you."><Inside /></Gate></Screen>;
}

function Inside() {
    const router = useRouter();
    const today = useQuery({ queryKey: ['today'], queryFn: () => call<Today>('/today') });
    // Some jobs are done on the website, such as buying a package.
    const go = (href: string) => { const to = toApp(href); if (to) router.push(to as Href); else void Linking.openURL(site + href); };
    if (today.isPending) return <Loading />;
    if (today.isError) return <Failed words={today.error.message} again={() => void today.refetch()} />;
    const [first, ...rest] = today.data.tasks;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 104 }} refreshControl={<RefreshControl refreshing={today.isRefetching} onRefresh={() => void today.refetch()} tintColor={color.action} />}>
            {!first ? <Card><Empty icon={CircleCheck} title="Nothing waits for you" text="New jobs appear here by themselves." /></Card> : <Card style={{ gap: 6 }}>
                <View style={{ backgroundColor: soft[first.tone][0], borderRadius: 12, padding: 16, gap: 8 }}><Text kind="heading">{first.title}</Text><Text>{first.detail}</Text><Button label={first.action} onPress={() => go(first.href)} style={{ marginTop: 4 }} /></View>
                {rest.map((one, index) => <View key={`${index}${one.title}`}>{index > 0 && <Split />}<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 11 }}><View style={{ flex: 1 }}><Text weight={600}>{one.title}</Text><Text kind="small" tone="inkSoft">{one.detail}</Text></View><Button look="line" label={one.action} onPress={() => go(one.href)} style={{ width: 104 }} /></View></View>)}
            </Card>}
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>{today.data.kpis.slice(0, 6).map((one) => <Card key={one.label} style={{ flexBasis: '47%', flexGrow: 1, gap: 2 }}><Text kind="small" tone="inkSoft">{one.label}</Text><Text kind="title">{one.value}</Text><Text kind="small" weight={500} style={{ color: soft[one.tone][1] }}>{one.note}</Text>{one.trend.length > 1 && <Trend values={one.trend} />}</Card>)}</View>
            <Button look="line" icon={CalendarDays} label="Open homes on the website" onPress={() => void Linking.openURL(`${site}/inspections`)} />
        </ScrollView>
    );
}

/** Small columns, the newest at the right. */
const Trend = ({ values }: { values: number[] }) => { const most = Math.max(1, ...values); return <View accessible={false} style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 2, height: 26, marginTop: 6 }}>{values.map((one, index) => <View key={index} style={{ flex: 1, height: Math.max(2, (one / most) * 26), borderRadius: 2, backgroundColor: index === values.length - 1 ? color.action : color.chartQuiet }} />)}</View>; };
