import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { HandCoins, HeartHandshake } from 'lucide-react-native';
import { useDeferredValue, useState } from 'react';
import { KeyboardAvoidingView, Linking, Platform, RefreshControl, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call, site } from '@/lib/api';
import { cents, longDay } from '@/lib/format';
import { sharePage } from '@/lib/share';
import type { MyGroup, OrgPayout, PayoutSum, Tone } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Movements } from '@/ui/movements';
import { Badge, Button, Card, Chip, Empty, Failed, Field, Half, Loading, Notice, Row, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function GroupScreen() { return <Gate why="Then you see what your group raised."><Inside /></Gate>; }

const tones: Record<string, Tone> = { paid: 'good', failed: 'bad', cancelled: 'plain' };
const web = (path: string) => void Linking.openURL(`${site}${path}`);

function Inside() {
    const cache = useQueryClient();
    const toast = useToast();
    const [id, setId] = useState<number | null>(null);
    const all = useQuery({ queryKey: ['group', id], queryFn: () => call<MyGroup>(id === null ? '/group' : `/group?id=${id}`), placeholderData: (old) => old });
    const again = () => void cache.invalidateQueries({ queryKey: ['group'] });
    const decide = useMutation({ mutationFn: ({ ask, ok }: { ask: number; ok: boolean }) => call<{ message: string }>(`/group/${all.data?.group?.id ?? 0}/asks/${ask}`, { method: 'POST', body: { ok } }), onSuccess: (answer) => { toast(answer.message); again(); }, onError: (problem) => toast(errorsOf(problem).ask ?? problem.message) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { group, groups, raised, available, leaving, supporters, asks, payout, rows, steps } = all.data;
    if (group === null) return <Card style={{ margin: 16 }}><Empty icon={HeartHandshake} title="No group yet" text="Add your club, school or charity on the website. SRE checks it first." action={{ label: 'Open the website', onPress: () => web('/group') }} /></Card>;
    const waiting = asks.filter((one) => one.status === 'waiting');
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
                {groups.length > 1 && groups.map((one) => <Chip key={one.id} wide="100%" label={one.name} on={one.id === group.id} onPress={() => setId(one.id)} />)}
                <View style={{ backgroundColor: '#1a7f56', borderRadius: radius.card, padding: 20, gap: 4 }}><Text tone="white">{group.name} raised</Text><Text tone="white" weight={700} style={{ fontSize: 38, lineHeight: 46 }}>{cents(raised)}</Text>{group.status === 'live' && <Button look="line" label="Share the page" onPress={() => void sharePage(`/groups/${group.slug}`, `Help ${group.name}`, `${site}/groups/${group.slug}`)} style={{ marginTop: 10 }} />}</View>
                {group.status !== 'live' && <Notice tone="warn">{group.status === 'stopped' ? 'SRE stopped this group. Please ask SRE for help.' : 'Make the page of your group on the website first.'}</Notice>}
                {waiting.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">Needs a second manager</Text>{waiting.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ paddingVertical: 12, gap: 10 }}><View><Text weight={600}>{one.words}</Text><Text kind="small" tone="inkSoft">{one.isMine ? 'You asked' : `${one.by} asked`}, {longDay(one.at)}</Text></View>{one.isMine ? <><Text>Another manager must agree.</Text><Button look="line" label="Take it back" busy={decide.isPending} onPress={() => decide.mutate({ ask: one.id, ok: false })} /></> : <Row><Half><Button look="line" label="Say no" busy={decide.isPending} onPress={() => decide.mutate({ ask: one.id, ok: false })} /></Half><Half><Button label="Agree" busy={decide.isPending} onPress={() => decide.mutate({ ask: one.id, ok: true })} /></Half></Row>}</View></View>)}</Card>}
                <Row><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">Supporters</Text><Text kind="title">{String(supporters.length)}</Text></Card></Half><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">People came</Text><Text kind="title">{String(steps.opened ?? 0)}</Text></Card></Half></Row>
                {payout && <Money key={group.id} id={group.id} payout={payout} available={available} leaving={leaving} waits={waiting.some((one) => one.kind === 'pay' || one.kind === 'bank')} done={again} />}
                {supporters.some((one) => one.people > 0) && <Card style={{ gap: 4 }}><Text kind="heading">Who brings most people</Text>{supporters.filter((one) => one.people > 0).slice(0, 8).map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ flexDirection: 'row', paddingVertical: 11 }}><Text style={{ flex: 1 }}>{one.name}</Text><Text weight={700}>{String(one.people)}</Text></View></View>)}</Card>}
                <Card><Text kind="heading">What moved</Text>{rows.length === 0 ? <Empty icon={HandCoins} title="Nothing yet" text="Money comes when a shared home leads to a result." /> : <Movements rows={rows} />}</Card>
                <Button look="line" label="Page, managers and bank account" onPress={() => web(`/group?id=${group.id}`)} />
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function Money({ id, payout, available, leaving, waits, done }: { id: number; payout: OrgPayout; available: number; leaving: number; waits: boolean; done: () => void }) {
    const toast = useToast();
    const [text, setText] = useState('');
    const typed = Math.round(Number(text.replace(/[$,\s]/g, '')) * 100);
    const fine = Number.isFinite(typed) && typed >= payout.least && typed <= available;
    const wanted = useDeferredValue(typed);
    const sum = useQuery({ queryKey: ['group', id, 'sum', wanted], queryFn: () => call<PayoutSum>(`/group/${id}/sum?cents=${wanted}`), enabled: fine && wanted === typed });
    const ask = useMutation({ mutationFn: () => call<{ message: string }>(`/group/${id}/pay`, { method: 'POST', body: { amount: typed } }), onSuccess: (answer) => { toast(answer.message); setText(''); done(); } });
    const errors = errorsOf(ask.error);
    const { details } = payout;
    const known = fine && sum.data?.gross === typed ? sum.data : null;
    return (
        <Card style={{ gap: 12 }}>
            <View><Text kind="heading">Money to the group</Text><Text tone="inkSoft">{cents(available)} available{leaving > 0 ? `, ${cents(leaving)} on its way` : ''}</Text></View>
            {details === null ? <><Text>Add the bank account of the group on the website. Another manager agrees, and SRE checks it.</Text>{!waits && <Button look="line" label="Open the website" onPress={() => web(`/group/${id}/bank`)} />}</> : <Text>{details.name}, account ending in {details.bankEnd}</Text>}
            {details?.status === 'waiting' && <Notice>SRE checks this account now.</Notice>}
            {details?.status === 'refused' && <Notice tone="warn">{details.reason ?? 'Please add the account again on the website.'}</Notice>}
            {details?.status === 'ok' && !waits && (available < payout.least ? <Text>You can move money from {cents(payout.least)}.</Text> : <>
                <Field label="Amount in dollars" keyboardType="decimal-pad" value={text} onChangeText={setText} error={errors.amount ?? errors.ask ?? (text !== '' && !fine ? (typed > available ? `There is ${cents(available)}.` : `Type ${cents(payout.least)} or more.`) : undefined)} />
                {known && <Text>The bank gets <Text weight={700}>{cents(known.net)}</Text>. {known.why}</Text>}
                <Button label="Ask another manager" busy={ask.isPending} disabled={!known} onPress={() => ask.mutate()} />
            </>)}
            {payout.payments.slice(0, 6).map((one) => <View key={one.id}><Split /><View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingTop: 10 }}><View style={{ flex: 1 }}><Text weight={600}>{cents(one.net)}</Text><Text kind="small" tone="inkSoft">{longDay(one.at)}</Text></View><Badge tone={tones[one.status] ?? 'info'}>{one.status === 'paid' ? 'In the bank' : one.status === 'failed' ? 'Came back' : one.label}</Badge></View></View>)}
        </Card>
    );
}
