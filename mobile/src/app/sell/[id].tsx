import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Lightbulb, MessageCircle, Phone, Share2 } from 'lucide-react-native';
import { Linking, RefreshControl, ScrollView, Switch, View } from 'react-native';
import { color, radius } from '@/brand';
import { call, site } from '@/lib/api';
import { fullDate } from '@/lib/format';
import { sharePage } from '@/lib/share';
import type { SellFollow } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { GiftCard } from '@/ui/gift';
import { Button, Card, Failed, Half, Loading, Notice, Row, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function FollowScreen() { return <Gate why="Then you follow your sale here."><Inside /></Gate>; }

const Number = ({ label, value, note }: { label: string; value: number; note: string }) => <Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">{label}</Text><Text kind="title">{String(value)}</Text><Text kind="small" tone="inkSoft">{note}</Text></Card>;

function Inside() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const all = useQuery({ queryKey: ['sell', id], queryFn: () => call<SellFollow>(`/sell/homes/${id}`) });
    const email = useMutation({ mutationFn: (on: boolean) => call(`/sell/homes/${id}/report`, { method: 'POST', body: { on } }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['sell', id] }) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { home, numbers, days, agent, visits, zone, note, reads, reports, advice, wantsReport, offers } = all.data;
    const most = Math.max(1, ...days.map((one) => one.total));
    const last = reports[0];
    const { link } = home;
    const when = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            <View><Text kind="title">{home.address}</Text><Text tone="inkSoft">{home.price}. {home.isLive && home.days !== null ? `On the site for ${home.days} ${home.days === 1 ? 'day' : 'days'}.` : home.isDraft ? 'Not on the site yet.' : `${home.statusLabel}.`}</Text></View>
            {home.askedToPay && <Notice>Your agent has the home ready. Choose a package on the website, and it goes live.</Notice>}
            <Row><Half><Number label="People looked" value={numbers.people} note="In 7 days" /></Half><Half><Number label="Asked" value={numbers.questions} note={`${numbers.all} in all`} /></Half></Row>
            <Row><Half><Number label="Visits booked" value={numbers.booked} note={`${numbers.came} came`} /></Half><Half><Number label="Saved" value={numbers.saves} note="By buyers" /></Half></Row>
            {advice.length > 0 && <Card style={{ gap: 12 }}><Text kind="heading">What helps now</Text>{advice.map((words) => <View key={words} style={{ flexDirection: 'row', gap: 10 }}><Lightbulb size={20} color={color.actionDark} /><Text style={{ flex: 1 }}>{words}</Text></View>)}</Card>}
            <Card style={{ gap: 10 }}><Text kind="heading">People who looked, 28 days</Text><View accessible accessibilityLabel={`${numbers.people} people in the last 7 days`} style={{ height: 110, flexDirection: 'row', alignItems: 'flex-end', gap: 3 }}>{days.map((one) => <View key={one.at} style={{ flex: 1, height: Math.max(3, (one.total / most) * 110), borderRadius: 3, backgroundColor: color.action }} />)}</View></Card>
            {agent && <Card style={{ gap: 10 }}><View><Text kind="heading">{agent.name}</Text><Text tone="inkSoft">{agent.agency ?? 'Your agent'}</Text></View>{note && <View style={{ backgroundColor: color.canvas, borderRadius: radius.control, padding: 12 }}><Text>{note.words}</Text></View>}{agent.phone && <Button icon={Phone} label={`Call ${agent.name.split(' ')[0]}`} onPress={() => void Linking.openURL(`tel:${agent.phone}`)} />}{reads && <Button look="line" icon={MessageCircle} label="Read the chats" onPress={() => router.push('/messages')} />}</Card>}
            {offers && <Card style={{ gap: 10 }}><Text kind="heading">Offers</Text><Text>{offers.takes ? 'Buyers can offer now.' : 'Offers have closed.'}</Text><Button label="See the offers" onPress={() => router.push(`/offer/${offers.round}`)} /></Card>}
            <GiftCard id={id} />
            {visits.length > 0 && <Card><Text kind="heading">Next open times</Text>{visits.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<Text weight={500} style={{ paddingVertical: 10 }}>{when(one.start)}</Text></View>)}</Card>}
            <Card style={{ gap: 10 }}><View style={{ flexDirection: 'row', alignItems: 'center', minHeight: 44 }}><Text weight={600} style={{ flex: 1 }}>Email me a report each Monday</Text><Switch accessibilityLabel="Email me a report each Monday" value={wantsReport} onValueChange={(on) => email.mutate(on)} trackColor={{ true: color.action, false: color.lineStrong }} /></View>{last && <><Text kind="heading">Week of {fullDate(last.week)}</Text><Text>{`${last.numbers.people ?? 0} looked, ${last.numbers.questions ?? 0} asked, ${last.numbers.booked ?? 0} booked a visit, ${last.numbers.saves ?? 0} saved it.`}</Text>{last.note && <Text><Text weight={600}>From your agent: </Text>{last.note}</Text>}</>}</Card>
            {link && <Button look="line" icon={Share2} label="Share my home" onPress={() => void sharePage(link, home.address, `${site}${link}`)} />}
            <Button look="line" label="Everything on the website" onPress={() => void Linking.openURL(`${site}/sell/homes/${home.id}`)} />
        </ScrollView>
    );
}
