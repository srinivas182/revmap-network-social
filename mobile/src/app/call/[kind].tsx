import { useMutation, useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { PhoneCall } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import { hour, longDay } from '@/lib/format';
import type { Choices, Form } from '@/lib/types';
import { Button, Empty, Face, Failed, Field, Loading, Notice } from '@/ui/parts';
import { errorsOf, PersonFields, usePerson } from '@/ui/person-form';
import { PickTime, type Pick } from '@/ui/pick-time';
import { Text } from '@/ui/text';

type Agent = { id: number; name: string; photo: string | null; agency: string | null; live: number; sold: number };
type Suburb = { slug: string; label: string };

/** One person gets the details: the one named here, or the agent that the visitor chooses. */
export default function CallScreen() {
    const { kind, id } = useLocalSearchParams<{ kind: string; id: string }>();
    const [chosen, setChosen] = useState<number | null>(null);
    if (kind === 'choose' && chosen === null) return <Choose onChoose={setChosen} />;
    return <Book kind={kind === 'choose' ? 'agent' : kind} id={chosen ?? Number(id)} />;
}

function Choose({ onChoose }: { onChoose: (id: number) => void }) {
    const [typed, setTyped] = useState('');
    const [suburb, setSuburb] = useState<Suburb | null>(null);
    const places = useQuery({ queryKey: ['places', typed], queryFn: () => call<Suburb[]>(`/places?q=${encodeURIComponent(typed)}`), enabled: suburb === null && typed.length >= 2, staleTime: 3_600_000 });
    const agents = useQuery({ queryKey: ['agents', suburb?.slug], queryFn: () => call<{ agents: Agent[] }>(`/assistant/agents?suburb=${encodeURIComponent(suburb?.slug ?? '')}`), enabled: suburb !== null });
    const row = { minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.card, padding: 11, backgroundColor: color.surface } as const;
    return (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 12, paddingBottom: 60 }}>
            <Text kind="heading">Choose an agent</Text>
            <Field label="Where is the home?" placeholder="Suburb or postcode" value={typed} onChangeText={(next) => { setTyped(next); setSuburb(null); }} autoCorrect={false} />
            {suburb === null && (places.data ?? []).map((one) => <Pressable key={one.slug} accessibilityRole="button" onPress={() => { setSuburb(one); setTyped(one.label); }} style={row}><Text>{one.label}</Text></Pressable>)}
            {agents.data?.agents.length === 0 && <Notice>No agent has a home there yet. Try a suburb close by.</Notice>}
            {(agents.data?.agents.length ?? 0) > 0 && <Text tone="inkSoft">Only the one you choose gets your details.</Text>}
            {(agents.data?.agents ?? []).map((one) => <Pressable key={one.id} accessibilityRole="button" onPress={() => onChoose(one.id)} style={row}><Face name={one.name} photo={one.photo} size={46} /><View style={{ flex: 1 }}><Text weight={700}>{one.name}</Text><Text kind="small" tone="inkSoft">{[one.agency, `${one.live} ${one.live === 1 ? 'home' : 'homes'} now`, one.sold > 0 ? `${one.sold} sold` : null].filter(Boolean).join(', ')}</Text></View></Pressable>)}
        </ScrollView>
    );
}

function Book({ kind, id }: { kind: string; id: number }) {
    const { about = 'other', home, chat, words: said = '' } = useLocalSearchParams<{ about?: string; home?: string; chat?: string; words?: string }>();
    const router = useRouter();
    const form = useQuery({ queryKey: ['call', kind, id], queryFn: () => call<Form & Choices>(`/assistant/calls/${kind}/${id}`), staleTime: 0 });
    const { person, set, body } = usePerson(form.data);
    const [pick, setPick] = useState<Pick>(null);
    const [words, setWords] = useState(said);
    const at = pick !== null && 'at' in pick ? pick.at : null;
    const send = useMutation({ mutationFn: () => call<{ link: string | null }>(`/assistant/calls/${kind}/${id}`, { method: 'POST', body: { ...body, at, about, chat, words: words || null, home: home ? Number(home) : null, agreement: form.data?.agreement } }) });
    if (form.isPending) return <Loading />;
    if (form.isError) return <Failed words="Nobody can take a call here now." again={() => void form.refetch()} />;
    if (send.data && at) return <Empty icon={PhoneCall} title="Your call is booked" text={`${longDay(at, form.data.zone)}, ${hour(at, form.data.zone)}. ${form.data.to} calls you on ${person.phone}.`} action={{ label: 'Done', onPress: () => router.back() }} />;
    const errors = errorsOf(send.error);
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 16, paddingBottom: 60 }}>
                <Text tone="inkSoft">With {form.data.to}</Text>
                <PickTime choices={form.data} pick={pick} onPick={setPick} error={errors.at} title="When?" note={`They call you. ${form.data.zone.split('/')[1]?.replace('_', ' ') ?? ''} time.`} />
                <Field label="What is it about?" multiline maxLength={500} value={words} onChangeText={setWords} error={errors.words} />
                <PersonFields person={person} set={set} errors={errors} agreement={form.data.agreement} />
                {send.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{send.error.message}</Notice>}
                <Button label="Book the call" busy={send.isPending} disabled={at === null} onPress={() => send.mutate()} />
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
