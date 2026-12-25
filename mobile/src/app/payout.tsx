import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Landmark } from 'lucide-react-native';
import { useDeferredValue, useState } from 'react';
import { KeyboardAvoidingView, Platform, RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { cents, longDay } from '@/lib/format';
import type { Payout, PayoutSum, Tone } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Empty, Failed, Field, Half, Loading, Notice, Row, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function PayoutScreen() { return <Gate why="Then you can move your money to your bank."><Inside /></Gate>; }

const tones: Record<string, Tone> = { paid: 'good', failed: 'bad', cancelled: 'plain' };

function Inside() {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const all = useQuery({ queryKey: ['payout'], queryFn: () => call<Payout>('/payout') });
    const again = () => { void cache.invalidateQueries({ queryKey: ['payout'] }); void cache.invalidateQueries({ queryKey: ['wallet'] }); };
    const cancel = useMutation({ mutationFn: (id: number) => call<{ message: string }>(`/payout/${id}/cancel`, { method: 'POST' }), onSuccess: (answer) => { toast(answer.message); again(); }, onError: (problem) => toast(problem.message) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { details, payments, year } = all.data;
    const change = () => router.push('/payout-details');
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
                {details?.status === 'ok' ? <Ask all={all.data} done={again} /> : <Card style={{ gap: 12 }}><Text kind="heading">{details === null ? 'First, a few details' : details.status === 'waiting' ? 'We check your details' : 'Please look at your details'}</Text><Text>{details === null ? 'We need to know who earns the money and which bank account is yours. You do it once.' : details.status === 'waiting' ? 'A person at SRE looks at them now. You get an email when it is done.' : details.reason}</Text><Button look={details?.status === 'waiting' ? 'line' : 'action'} label={details === null ? 'Start' : 'Change my details'} onPress={change} /></Card>}
                <Row>{([['Paid this tax year', year.net], ['Held back for tax', year.held]] as const).map(([label, sum]) => <Half key={label}><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">{label}</Text><Text kind="heading">{cents(sum)}</Text></Card></Half>)}</Row>
                <Card style={{ gap: 4 }}><Text kind="heading">My payments</Text>{payments.length === 0 ? <Empty icon={Landmark} title="No payments yet" text="Each one shows here." /> : payments.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ paddingVertical: 12, gap: 6 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}><Text kind="heading" style={{ flex: 1 }}>{cents(one.net)}</Text><Badge tone={tones[one.status] ?? 'info'}>{one.label}</Badge></View>
                    <Text kind="small" tone="inkSoft">{longDay(one.paidAt ?? one.at)}, account ending in {one.bankEnd}{one.held > 0 ? `, ${cents(one.held)} held back for tax` : ''}{one.gst > 0 ? `, ${cents(one.gst)} GST on top` : ''}</Text>
                    {one.from && <Text kind="small">Goes from {longDay(one.from)}, because your bank account is new.</Text>}{one.reason && <Text>{one.reason}</Text>}
                    {one.status === 'asked' && <Button look="line" label="Cancel" busy={cancel.isPending} onPress={() => cancel.mutate(one.id)} />}
                </View></View>)}{payments.some((one) => one.papers.length > 0) && <Text kind="small" tone="inkSoft">Your papers for the tax office are on the website, as PDF.</Text>}</Card>
                {details && <Card style={{ gap: 10 }}><Text kind="heading">My details</Text><View><Text weight={600}>Account ending in {details.bankEnd}</Text><Text>{details.name}</Text><Text tone="inkSoft">{details.abn ? `ABN ${details.abn}${details.gst ? ', registered for GST' : ''}` : 'No ABN'}</Text></View>{details.status === 'ok' && <Button look="line" label="Change" onPress={change} />}</Card>}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function Ask({ all, done }: { all: Payout; done: () => void }) {
    const toast = useToast();
    const top = Math.max(0, Math.min(all.available, all.most));
    const [text, setText] = useState(top >= all.least ? (top / 100).toFixed(2) : '');
    const typed = Math.round(Number(text.replace(/[$,\s]/g, '')) * 100);
    const fine = Number.isFinite(typed) && typed >= all.least && typed <= all.available;
    const wanted = useDeferredValue(typed);
    const sum = useQuery({ queryKey: ['payout', 'sum', wanted], queryFn: () => call<PayoutSum>(`/payout/sum?cents=${wanted}`), enabled: fine && wanted === typed });
    const send = useMutation({ mutationFn: () => call<{ message: string }>('/payout', { method: 'POST', body: { amount: typed } }), onSuccess: (answer) => { toast(answer.message); setText(''); done(); } });
    const error = errorsOf(send.error).amount;
    if (all.available < all.least) return <Card style={{ gap: 6 }}><Text kind="heading">How much?</Text><Text>You can move money from {cents(all.least)}. You have {cents(all.available)} now.</Text></Card>;
    const found = fine && sum.data?.gross === typed ? sum.data : null;
    return (
        <Card style={{ gap: 14 }}>
            <View><Text kind="heading">How much?</Text><Text tone="inkSoft">You have {cents(all.available)}.</Text></View>
            <Field label="Amount in dollars" keyboardType="decimal-pad" value={text} onChangeText={setText} error={error ?? (text !== '' && !fine ? (typed > all.available ? `You have ${cents(all.available)}.` : `Type ${cents(all.least)} or more.`) : undefined)} />
            <Row>{([['25%', 0.25], ['50%', 0.5], ['All', 1]] as const).map(([label, part]) => { const value = Math.floor(top * part); return <Half key={label}><Button look="line" label={label} disabled={value < all.least} onPress={() => setText((value / 100).toFixed(2))} /></Half>; })}</Row>
            {found && <View style={{ backgroundColor: color.canvas, borderRadius: 10, padding: 14, gap: 6 }}><Pair name="From your wallet" value={cents(found.gross)} />{found.gst > 0 && <Pair name="GST on top" value={`+${cents(found.gst)}`} />}{found.held > 0 && <Pair name="Held back for tax" value={`-${cents(found.held)}`} />}<Split /><View style={{ flexDirection: 'row', alignItems: 'center' }}><Text weight={600} style={{ flex: 1 }}>Your bank gets</Text><Text kind="title">{cents(found.net)}</Text></View><Text kind="small" tone="inkSoft">{found.why}</Text></View>}
            {all.details?.from && <Notice tone="warn">{`Your bank account is new, so the first payment can go from ${longDay(all.details.from)}. This keeps thieves away.`}</Notice>}
            {send.isError && !error && <Notice tone="bad">{send.error.message}</Notice>}
            <Button label={found ? `Send ${cents(found.net)} to my bank` : 'Send to my bank'} busy={send.isPending} disabled={!found} onPress={() => send.mutate()} />
        </Card>
    );
}

const Pair = ({ name, value }: { name: string; value: string }) => <View style={{ flexDirection: 'row' }}><Text tone="inkSoft" style={{ flex: 1 }}>{name}</Text><Text weight={600}>{value}</Text></View>;
