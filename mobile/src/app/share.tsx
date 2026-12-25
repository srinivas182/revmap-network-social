import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { HeartHandshake, House, Share2 } from 'lucide-react-native';
import { Pressable, RefreshControl, ScrollView, Share, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import { cents } from '@/lib/format';
import type { Card as Home, Earn } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Empty, Failed, Half, Line, Loading, Row, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function ShareScreen() { return <Gate why="Then your links are yours, and you see who came."><Inside /></Gate>; }

const steps: [string, string][] = [['opened', 'Opened'], ['asked', 'Asked'], ['booked', 'Booked'], ['came', 'Came'], ['bought', 'Bought']];

function Inside() {
    const all = useQuery({ queryKey: ['earn'], queryFn: () => call<Earn>('/share') });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { today, homes, steps: far, money, groups, link, ad } = all.data;
    const most = Math.max(1, far.opened ?? 0);
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            <Row><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">People came</Text><Text kind="title">{String(far.opened ?? 0)}</Text></Card></Half><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">{money ? 'My wallet' : 'Asked an agent'}</Text><Text kind="title">{money ? cents(money.ready) : String(far.asked ?? 0)}</Text></Card></Half></Row>
            {today.length > 0 && <Text kind="heading">Good to share today</Text>}
            {today.map((one) => <ShareCard key={`${one.kind}${one.home.id}`} home={one.home} news={one} />)}
            <Text kind="heading">Good homes to share now</Text>
            {homes.length === 0 ? <Card><Empty icon={House} title="No homes with photos now" text="New homes come here as soon as they are listed." /></Card> : homes.map((one) => <ShareCard key={one.id} home={one} />)}
            <Card style={{ gap: 10 }}><Text kind="heading">How far people came</Text>{steps.map(([key, label]) => { const value = far[key] ?? 0; return <View key={key} accessible accessibilityLabel={`${label}: ${value}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}><Text style={{ width: 68 }}>{label}</Text><View style={{ flex: 1, height: 18, borderRadius: 9, backgroundColor: color.canvas }}><View style={{ height: 18, borderRadius: 9, backgroundColor: color.action, width: `${value === 0 ? 0 : Math.max(6, Math.min(100, (value / most) * 100))}%` }} /></View><Text weight={700} style={{ width: 34, textAlign: 'right' }}>{String(value)}</Text></View>; })}</Card>
            {groups.length > 0 && <Card style={{ paddingVertical: 4 }}>{groups.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<Line icon={HeartHandshake} title={one.name} detail={one.isFirst ? 'What you share counts for this group' : 'You can choose it when you share'} {...(one.isManager ? { href: '/group' as const } : { onPress: () => undefined })} right={one.isFirst ? <Badge tone="info">First choice</Badge> : undefined} /></View>)}</Card>}
            <Card style={{ gap: 10 }}><Text kind="heading">My link</Text>{ad && <Text weight={600}>{ad}</Text>}<Text tone="inkSoft">{link}</Text><Button look="line" icon={Share2} label="Share my link" onPress={() => void Share.share({ message: [ad, link].filter(Boolean).join('\n') })} /></Card>
        </ScrollView>
    );
}

function ShareCard({ home, news }: { home: Home; news?: Earn['today'][number] }) {
    const router = useRouter();
    return (
        <View style={{ backgroundColor: color.surface, borderRadius: radius.card, borderWidth: 1, borderColor: color.line, overflow: 'hidden' }}>
            <Pressable accessibilityRole="link" accessibilityLabel={`${home.address}, ${home.price}`} onPress={() => router.push(`/home/${home.id}`)}>{home.photos[0] && <Image source={{ uri: home.photos[0] }} style={{ width: '100%', aspectRatio: 1.8, backgroundColor: color.canvas }} contentFit="cover" />}<View style={{ padding: 14, paddingBottom: 4, gap: 3 }}>{news && <Badge tone="info">{news.tag}</Badge>}<Text kind="heading">{news?.words ?? home.price}</Text><Text tone="inkSoft">{home.address}</Text></View></Pressable>
            <View style={{ padding: 14, paddingTop: 8, gap: 10 }}>{home.bonus ? <Badge tone="good">{`SNB: $${home.bonus.toLocaleString('en-AU')}`}</Badge> : null}<Button icon={Share2} label="Share" says={`Share ${home.address}`} onPress={() => router.push(news ? `/post/${home.id}?why=${news.kind}` : `/post/${home.id}`)} /></View>
        </View>
    );
}
