import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { BriefcaseBusiness, Building2, Check, CircleDashed, Clock3, Heart, House, KeyRound, Megaphone, Search, Share2, ShieldCheck, UserRound, UsersRound, type LucideIcon } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call, site } from '@/lib/api';
import type { MyRoles, RoleChoice } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Failed, Half, Line, Loading, Notice, Row, Sheet, Split } from '@/ui/parts';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

const icons: Record<string, LucideIcon> = { admin: ShieldCheck, staff: UsersRound, buyer: Search, seller: House, socialiser: Share2, community: Heart, agent: UserRound, agency: Building2, 'buyers-agent': BriefcaseBusiness, 'property-manager': KeyRound, advertiser: Megaphone };
const sign = { done: Check, waiting: Clock3, todo: CircleDashed };
const ink = { done: color.good, waiting: color.actionDark, todo: color.warn };
const words: Record<string, string> = { waiting: 'Being checked', more: 'One more thing', refused: 'Not approved', paused: 'Paused' };

export default function RolesScreen() { return <Gate why="Then you see what you can do here."><Inside /></Gate>; }

function Inside() {
    const cache = useQueryClient();
    const router = useRouter();
    const toast = useToast();
    const [adding, setAdding] = useState<RoleChoice | null>(null);
    const page = useQuery({ queryKey: ['roles'], queryFn: () => call<MyRoles>('/roles') });
    const change = useMutation({
        mutationFn: (what: { id: string } | { role: string }) => call<{ message: string }>('id' in what ? '/role' : '/roles', { method: 'POST', body: what }),
        onSuccess: (answer) => { setAdding(null); toast(answer.message); void cache.invalidateQueries(); }, onError: (problem) => { setAdding(null); toast(problem.message); },
    });
    if (page.isPending) return <Loading />;
    if (page.isError) return <Failed words={page.error.message} again={() => void page.refetch()} />;
    const { mine, open } = page.data;
    return (
        <>
            <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={page.isRefetching} onRefresh={() => void page.refetch()} tintColor={color.action} />}>
                <Text tone="inkSoft">One account for everything you do here.</Text>
                {mine.filter((one) => one.key !== 'admin').map((one) => {
                    const Icon = icons[one.key] ?? UserRound;
                    const needsMore = !one.isOpen && one.href !== null;
                    return (
                        <Card key={one.id} style={{ gap: 12, ...(one.isNow ? { borderColor: color.action } : {}) }}>
                            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 13 }}>
                                <View style={{ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: color.action }}><Icon size={22} color="#ffffff" /></View>
                                <View style={{ flex: 1 }}><Text kind="strong">{one.label}</Text><Text kind="small" tone="inkSoft">{one.agency ?? one.purpose}</Text></View>
                                <Badge tone={one.isNow ? 'info' : one.isOpen ? 'good' : 'warn'}>{one.isNow ? 'In use' : one.isOpen ? 'Ready' : words[one.status] ?? 'Needs details'}</Badge>
                            </View>
                            {one.waiting > 0 && <Notice tone="warn">{`${one.waiting} ${one.waiting === 1 ? 'thing' : 'things'} to do. ${one.first ?? ''}`}</Notice>}
                            <View style={{ gap: 3 }}>{one.can.map((can) => <Text key={can} tone="inkSoft">{can}</Text>)}</View>
                            {one.needs.some((need) => need.state !== 'done') && <View style={{ gap: 7 }}><Text weight={600}>What it needs</Text>{one.needs.map((need) => { const Sign = sign[need.state]; return <View key={need.title} accessible accessibilityLabel={`${need.title}. ${{ done: 'Done', waiting: 'We are checking', todo: 'Needed' }[need.state]}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 9 }}><Sign size={19} color={ink[need.state]} /><Text style={{ flex: 1 }}>{need.title}</Text></View>; })}</View>}
                            {needsMore ? <Row><Half><Button look="line" label={one.isNow ? 'Dashboard' : 'Look around'} onPress={() => one.isNow ? router.push('/today') : change.mutate({ id: one.id })} /></Half><Half><Button label={one.status === 'waiting' ? 'See details' : 'Send details'} onPress={() => void Linking.openURL(site + one.href)} /></Half></Row>
                                : one.isNow ? <Button look="line" label="Open my dashboard" onPress={() => router.push('/today')} /> : <Button label="Use this role" busy={change.isPending && 'id' in change.variables && change.variables.id === one.id} onPress={() => change.mutate({ id: one.id })} />}
                        </Card>
                    );
                })}
                {open.length > 0 && <Card style={{ paddingVertical: 6 }}><Text kind="heading" style={{ paddingVertical: 8 }}>Add a role</Text>{open.map((one, index) => <View key={one.key}>{index > 0 && <Split />}<Line icon={icons[one.key]} title={one.label} detail={one.purpose} onPress={() => setAdding(one)} /></View>)}</Card>}
            </ScrollView>
            <Sheet title={adding ? `Add ${adding.label}` : ''} open={adding !== null} onClose={() => setAdding(null)}>
                {adding && <><Text>{adding.purpose}</Text><Text tone="inkSoft">{adding.checked ? 'We check your details before it opens. You send them on the website, in about two minutes.' : 'It is ready at once. What you have now stays as it is.'}</Text><Button label="Add this role" busy={change.isPending} onPress={() => change.mutate({ role: adding.key })} /></>}
            </Sheet>
        </>
    );
}
