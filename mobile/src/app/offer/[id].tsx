import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as ImagePicker from 'expo-image-picker';
import { useLocalSearchParams } from 'expo-router';
import { Camera, Check, Phone } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Linking, Platform, RefreshControl, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call, Problem, site } from '@/lib/api';
import { formatNumber } from '@/lib/format';
import type { OfferRound, OfferRow, OfferVersion } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { whole } from '@/ui/gift';
import { Countdown, stages, terms, when } from '@/ui/offer';
import { Badge, Button, Card, Chip, Failed, Field, Half, Loading, Notice, Row, Sheet, Split, Tick } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function OfferScreen() { return <Gate why="Then the seller knows who the offer is from."><Inside /></Gate>; }

function Inside() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const all = useQuery({ queryKey: ['offer', id], queryFn: () => call<OfferRound>(`/offers/${id}`), refetchInterval: 15_000 });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { home, round, now } = all.data;
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }} refreshControl={<RefreshControl refreshing={all.isRefetching && !all.isFetchedAfterMount} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
                <View><Text kind="title">{home.address}</Text><Text tone="inkSoft">{home.price}</Text></View>
                {round.stage === 'takes' ? <Countdown end={round.endsAt} now={now} zone={home.zone} /> : <View style={{ flexDirection: 'row' }}><Badge tone={stages[round.stage].tone}>{stages[round.stage].label}</Badge></View>}
                {all.data.offers === null ? <Buyer all={all.data} /> : <Host all={all.data} offers={all.data.offers} />}
                <Card style={{ gap: 9 }}><Text kind="heading">The same rules for everyone</Text>{all.data.rules.map((rule) => <Text key={rule}>{`\u2022 ${rule}`}</Text>)}</Card>
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function useAct(id: number) {
    const cache = useQueryClient();
    return useMutation({ mutationFn: ({ path, body }: { path: string; body: object | FormData }) => call(`/offers/${id}/${path}`, { method: 'POST', body }), onSettled: () => { void cache.invalidateQueries({ queryKey: ['offer', String(id)] }); void cache.invalidateQueries({ queryKey: ['offers'] }); } });
}

const Terms = ({ one, names }: { one: OfferVersion; names: Record<string, string> }) => <View style={{ gap: 3 }}>{terms(one, names).map((line) => <Text key={line} tone="inkSoft">{line}</Text>)}</View>;

function Buyer({ all }: { all: OfferRound }) {
    const { round, home, mine, others, conditions } = all;
    const [editing, setEditing] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const act = useAct(round.id);
    const last = mine?.versions[0];
    const takes = round.stage === 'takes';
    const words = mine === null ? '' : mine.status === 'chosen' ? (round.stage === 'done' ? 'The contract is signed. Congratulations.' : 'The seller says yes. The contract comes next. Ask a lawyer or conveyancer to read it before you sign.') : mine.status === 'back' ? 'You took your offer back.' : mine.status === 'out' ? 'This offer has ended.' : takes ? 'The seller has your offer.' : round.stage === 'choosing' ? 'Offers are closed. The seller chooses now.' : 'The seller chose another offer. Yours stays here in case that one does not go ahead.';
    const { phone } = home;
    return (
        <>
            {others.count !== null && <Row><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">Offers</Text><Text kind="title">{String(others.count)}</Text></Card></Half>{round.shows === 'best' && <Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">Highest</Text><Text kind="title">{others.best === null ? 'None' : whole(others.best)}</Text></Card></Half>}</Row>}
            {mine && last && !(editing && takes) && <Card style={{ gap: 10 }}><Notice tone={mine.status === 'chosen' ? 'good' : mine.status === 'in' ? 'info' : 'plain'}>{words}</Notice><Text kind="title">{whole(last.price)}</Text>{mine.isBest && <View style={{ flexDirection: 'row' }}><Badge tone="good">Highest now</Badge></View>}<Terms one={last} names={conditions} />
                {(mine.status === 'in' || (mine.status === 'chosen' && round.stage === 'agreed')) && <Row><Half><Button look="line" label="Take it back" onPress={() => setLeaving(true)} /></Half><Half>{takes ? <Button label="Make it better" onPress={() => setEditing(true)} /> : phone ? <Button look="line" icon={Phone} label="Call" onPress={() => void Linking.openURL(`tel:${phone.replace(/[^\d+]/g, '')}`)} /> : <View />}</Half></Row>}
                {mine.status === 'back' && takes && round.mayReturn && <Button label="Offer again" onPress={() => setEditing(true)} />}
            </Card>}
            {takes && (mine === null || (editing && (mine.status === 'in' || (mine.status === 'back' && round.mayReturn)))) && <Form key={last?.at ?? 'new'} all={all} last={last} done={() => setEditing(false)} />}
            {mine === null && !takes && <Notice>Nobody can offer for this home now.</Notice>}
            <Sheet title="Take your offer back?" open={leaving} onClose={() => setLeaving(false)}><Text>{round.mayReturn ? 'The seller cannot choose it any more. You can offer again until it closes.' : 'The seller cannot choose it any more, and you cannot offer again for this home in this round.'}</Text><Row style={{ marginTop: 16 }}><Half><Button look="line" label="Keep it" onPress={() => setLeaving(false)} /></Half><Half><Button label="Take it back" busy={act.isPending} onPress={() => act.mutate({ path: 'back', body: {} }, { onSettled: () => setLeaving(false) })} /></Half></Row></Sheet>
        </>
    );
}

function Form({ all, last, done }: { all: OfferRound; last?: OfferVersion; done: () => void }) {
    const { round, home, conditions, agreement, mine } = all;
    const [step, setStep] = useState(0);
    const [price, setPrice] = useState(last ? String(last.price / 100) : '');
    const [deposit, setDeposit] = useState(String(last?.deposit ?? round.terms.deposit));
    const [days, setDays] = useState(last?.days ?? round.terms.days);
    const [on, setOn] = useState<string[]>(last?.conditions ?? []);
    const [words, setWords] = useState(last?.words ?? '');
    const [paper, setPaper] = useState<ImagePicker.ImagePickerAsset | null>(null);
    const [agree, setAgree] = useState(false);
    const act = useAct(round.id);
    const wrong = act.error instanceof Problem ? (Object.values(act.error.errors)[0] ?? act.error.message) : null;
    const sum = Number(price || 0);
    const low = last !== undefined && !round.mayLower && mine?.status === 'in' && sum * 100 < last.price;
    const needsId = round.needsId && !mine?.hasId;
    const choices = [...new Set([30, 60, 90, round.terms.days, days])].sort((a, b) => a - b);
    const seen: OfferVersion = { price: sum * 100, deposit: Number(deposit || 0), depositCents: sum * Number(deposit || 0), days, conditions: on, words: null, at: '' };
    const photo = async () => { const found = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 }); if (!found.canceled) setPaper(found.assets[0] ?? null); };
    const send = () => {
        const body = new FormData();
        for (const [key, value] of Object.entries({ price, deposit, days: String(days), words, agree: '1', agreement: agreement ?? '' })) body.append(key, value);
        on.forEach((one) => body.append('conditions[]', one));
        if (paper) body.append('papers[]', { uri: paper.uri, name: paper.fileName ?? 'id.jpg', type: paper.mimeType ?? 'image/jpeg' } as unknown as Blob);
        act.mutate({ path: 'offer', body }, { onSuccess: done });
    };
    return (
        <Card style={{ gap: 14 }}>
            <Text kind="heading">{last ? 'Make it better' : 'Make an offer'}</Text>
            <View accessible accessibilityLabel={`Step ${step + 1} of 3`} style={{ flexDirection: 'row', gap: 6 }}>{[0, 1, 2].map((at) => <View key={at} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: at <= step ? color.action : color.line }} />)}</View>
            {wrong && <Notice tone="bad">{wrong}</Notice>}
            {step === 0 && <><Field label="Your price ($)" keyboardType="number-pad" value={price === '' ? '' : formatNumber(sum)} onChangeText={(next) => setPrice(next.replace(/\D/g, '').slice(0, 9))} error={low ? `Your price cannot go down. It was ${whole(last.price)}.` : undefined} />{last && <Row>{[5000, 10000, 25000].map((more) => <Half key={more}><Button look="line" label={`+${formatNumber(more)}`} style={{ paddingHorizontal: 4 }} onPress={() => setPrice(String(sum + more))} /></Half>)}</Row>}<Button label="Next" disabled={sum < 1000 || low} onPress={() => setStep(1)} /></>}
            {step === 1 && <>
                <Field label="Deposit (% of the price)" keyboardType="number-pad" value={deposit} onChangeText={(next) => setDeposit(next.replace(/\D/g, '').slice(0, 2))} help={whole(seen.depositCents)} />
                <Text weight={600}>Settle in</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{choices.map((one) => <Chip key={one} label={`${one} days`} on={one === days} onPress={() => setDays(one)} />)}</View>
                <Text weight={600}>I buy only if</Text>{round.terms.conditions.length === 0 ? <Text tone="inkSoft">The seller takes only offers with no conditions.</Text> : round.terms.conditions.map((key) => <Tick key={key} on={on.includes(key)} onChange={(yes) => setOn(yes ? [...on, key] : on.filter((one) => one !== key))}>{conditions[key] ?? key}</Tick>)}
                <Field label="A few words to the seller" multiline maxLength={500} value={words} onChangeText={setWords} />
                {needsId && <Button look="line" icon={paper ? Check : Camera} label={paper ? 'Your ID is added' : 'Add a photo of your ID'} onPress={() => void photo()} />}
                <Row><Half><Button look="line" label="Back" onPress={() => setStep(0)} /></Half><Half><Button label="Next" disabled={deposit === '' || (needsId && paper === null)} onPress={() => setStep(2)} /></Half></Row>
            </>}
            {step === 2 && <>
                <View style={{ backgroundColor: color.canvas, borderRadius: radius.control, padding: 15, gap: 6 }}><Text kind="title">{whole(seen.price)}</Text><Terms one={seen} names={conditions} /></View>
                <Tick on={agree} onChange={setAgree}>{agreement ?? `I mean this offer to ${home.host}.`}</Tick>
                <Row><Half><Button look="line" label="Back" onPress={() => setStep(1)} /></Half><Half><Button label="Send" disabled={!agree} busy={act.isPending} onPress={send} /></Half></Row>
            </>}
            {last && <Button look="line" label="Keep it as it is" onPress={done} />}
        </Card>
    );
}

function Host({ all, offers }: { all: OfferRound; offers: OfferRow[] }) {
    const { round, home, conditions, isSeller, sellers, proposed } = all;
    const [saying, setSaying] = useState<OfferRow | null>(null);
    const [how, setHow] = useState('');
    const act = useAct(round.id);
    const standing = offers.filter((one) => one.status === 'in' || one.status === 'chosen');
    const best = Math.max(0, ...standing.map((one) => one.versions[0]?.price ?? 0));
    const mayChoose = round.stage === 'choosing' || (round.stage === 'takes' && round.early);
    const decides = isSeller || sellers.length === 0;
    return (
        <>
            <Row><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">Offers</Text><Text kind="title">{String(standing.length)}</Text></Card></Half><Half><Card style={{ gap: 2 }}><Text kind="small" tone="inkSoft">Highest</Text><Text kind="title">{best > 0 ? whole(best) : 'None'}</Text></Card></Half></Row>
            {act.isError && <Notice tone="bad">{act.error.message}</Notice>}
            {offers.length === 0 && <Notice>No offers yet. Buyers see Make an offer on the page of the home.</Notice>}
            {offers.map((one) => { const last = one.versions[0]; return last && <Card key={one.id} style={{ gap: 9, ...(one.status === 'chosen' ? { borderColor: color.good } : {}) }}>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{one.status === 'chosen' && <Badge tone="good">Chosen</Badge>}{one.status === 'back' && <Badge>Taken back</Badge>}{one.status === 'out' && <Badge>Ended</Badge>}{proposed === one.id && <Badge tone="info">{isSeller ? 'Your agent suggests this' : 'The seller decides'}</Badge>}{one.flag && <Badge tone="warn">SRE looks at it</Badge>}{one.marks.map((mark) => <Badge key={mark} tone={mark === 'Highest' ? 'good' : 'info'}>{mark}</Badge>)}</View>
                <Text kind="title">{whole(last.price)}</Text><Text weight={600}>{one.name}</Text><Terms one={last} names={conditions} /><Text kind="small" tone="inkSoft">{when(last.at, home.zone)}{one.versions.length > 1 ? `, made better ${one.versions.length - 1}x` : ''}</Text>{last.words && <Notice tone="plain">{last.words}</Notice>}
                <Split />
                <Row>{one.phone && <Half><Button look="line" icon={Phone} label="Call" onPress={() => void Linking.openURL(`tel:${(one.phone ?? '').replace(/[^\d+]/g, '')}`)} /></Half>}{mayChoose && one.status === 'in' && !one.flag && (decides ? <Half><Button label="Say yes" onPress={() => setSaying(one)} /></Half> : proposed !== one.id ? <Half><Button label="Suggest it" busy={act.isPending} onPress={() => act.mutate({ path: `propose/${one.id}`, body: {} })} /></Half> : null)}</Row>
            </Card>; })}
            <Button look="line" label="Time, record and more on the website" onPress={() => void Linking.openURL(`${site}/offers/${round.id}`)} />
            <Sheet title={saying ? `Yes to ${saying.name}?` : ''} open={saying !== null} onClose={() => setSaying(null)}><View style={{ gap: 14 }}><Text>Every buyer hears it now. This is not a contract: nobody is bound until both have signed one.</Text>{!isSeller && <Field label="How did the seller say yes?" help="Such as: by email on 3 March." value={how} onChangeText={setHow} />}<Row><Half><Button look="line" label="Not yet" onPress={() => setSaying(null)} /></Half><Half><Button label="Yes, choose" disabled={!isSeller && how.trim() === ''} busy={act.isPending} onPress={() => saying && act.mutate({ path: `choose/${saying.id}`, body: { how: how || null } }, { onSettled: () => setSaying(null) })} /></Half></Row></View></Sheet>
        </>
    );
}
