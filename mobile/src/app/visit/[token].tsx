import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { CalendarPlus, House, Navigation, Phone, QrCode } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, Platform, ScrollView, View } from 'react-native';
import { call } from '@/lib/api';
import { addToCalendar } from '@/lib/calendar';
import { hour, longDay } from '@/lib/format';
import type { OneVisit } from '@/lib/types';
import { Badge, Button, Card, Chip, Failed, Field, Half, Loading, Notice, Row, Sheet } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { PickTime, type Pick } from '@/ui/pick-time';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function VisitScreen() {
    const { token } = useLocalSearchParams<{ token: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const one = useQuery({ queryKey: ['visit', token], queryFn: () => call<OneVisit>(`/visits/${token}`) });
    const [open, setOpen] = useState<'move' | 'cancel' | null>(null);
    const [pick, setPick] = useState<Pick>(null);
    const [words, setWords] = useState('');
    const [said, setSaid] = useState<{ like?: string; price?: string; next: string[] }>({ next: [] });
    const act = useMutation({ mutationFn: ({ what, body }: { what: 'change' | 'cancel' | 'feedback'; body: object }) => call<{ message: string }>(`/visits/${token}/${what}`, { method: 'POST', body }), onSuccess: (answer) => { toast(answer.message); setOpen(null); void cache.invalidateQueries({ queryKey: ['visit', token] }); void cache.invalidateQueries({ queryKey: ['visits'] }); } });
    if (one.isPending) return <Loading />;
    if (one.isError) return <Failed words={one.error.message} again={() => void one.refetch()} />;
    const { visit, choices } = one.data;
    const errors = errorsOf(act.error);
    const directions = () => void Linking.openURL(Platform.OS === 'ios' ? `https://maps.apple.com/?daddr=${encodeURIComponent(visit.address)}` : visit.directions);
    return (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 16, paddingBottom: 60 }}>
            <Stack.Screen options={{ title: 'Your visit' }} />
            <Card style={{ gap: 8 }}>
                {visit.status === 'cancelled' ? <Badge tone="bad">Cancelled</Badge> : visit.status === 'asked' ? <Badge tone="warn">The agent has not said yes</Badge> : <Badge tone="good">{visit.came ? 'You were there' : visit.over ? 'It was booked' : 'Booked'}</Badge>}
                <Text kind="title">{longDay(visit.start, visit.zone)}</Text><Text kind="strong">{hour(visit.start, visit.zone)} to {hour(visit.end, visit.zone)}</Text><Text>{visit.address}</Text><Text tone="inkSoft">With {visit.host}</Text>
                {visit.reason && <Notice>{visit.reason}</Notice>}
            </Card>
            {visit.status !== 'cancelled' && !visit.over && <>
                <Row><Half><Button icon={Navigation} label="Directions" onPress={directions} /></Half><Half><Button icon={QrCode} look="line" label="Check in" onPress={() => router.push('/scan')} /></Half></Row>
                <Row><Half><Button icon={CalendarPlus} look="line" label="My calendar" onPress={() => void addToCalendar({ title: `Visit, ${visit.address}`, place: visit.address, start: visit.start, end: visit.end })} /></Half><Half>{visit.phone ? <Button icon={Phone} look="line" label="Call" onPress={() => void Linking.openURL(`tel:${(visit.phone ?? '').replace(/[^\d+]/g, '')}`)} /> : visit.home ? <Button icon={House} look="line" label="The home" onPress={() => router.push(`/home/${visit.home}`)} /> : null}</Half></Row>
                <Row><Half><Button look="line" label="Another time" disabled={!choices} onPress={() => setOpen('move')} /></Half><Half><Button look="line" label="Cancel" onPress={() => setOpen('cancel')} /></Half></Row>
            </>}
            {visit.over && visit.status === 'booked' && !visit.feedback && <Card style={{ gap: 14 }}>
                <Text kind="heading">How was it?</Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{([['yes', 'I like it'], ['maybe', 'Not sure'], ['no', 'Not for me']] as const).map(([key, label]) => <Chip key={key} label={label} on={said.like === key} onPress={() => setSaid({ ...said, like: key })} />)}</View>
                {said.like && said.like !== 'no' && <><Text weight={500}>What next?</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{([['visit', 'See it again'], ['contract', 'Send me the contract']] as const).map(([key, label]) => <Chip key={key} label={label} on={said.next.includes(key)} onPress={() => setSaid({ ...said, next: said.next.includes(key) ? said.next.filter((now) => now !== key) : [...said.next, key] })} />)}</View></>}
                <Field label="Anything to add?" multiline maxLength={500} value={words} onChangeText={setWords} />
                <Button label="Send" disabled={!said.like} busy={act.isPending} onPress={() => act.mutate({ what: 'feedback', body: { ...said, words: words || null } })} />
            </Card>}
            {act.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{act.error.message}</Notice>}
            <Sheet title="Another time" open={open === 'move'} onClose={() => setOpen(null)}>{choices && <><PickTime choices={choices} pick={pick} onPick={setPick} error={errors.visit ?? errors.at} /><Button label="Change it" disabled={pick === null} busy={act.isPending} onPress={() => act.mutate({ what: 'change', body: pick ?? {} })} /></>}</Sheet>
            <Sheet title="Cancel this visit?" open={open === 'cancel'} onClose={() => setOpen(null)}><Text>The agent hears it at once, and does not wait for you.</Text><Field label="Why? (you can leave it empty)" value={words} onChangeText={setWords} maxLength={300} /><Row><Half><Button look="line" label="Keep it" onPress={() => setOpen(null)} /></Half><Half><Button look="danger" label="Cancel it" busy={act.isPending} onPress={() => act.mutate({ what: 'cancel', body: { reason: words || null } })} /></Half></Row></Sheet>
        </ScrollView>
    );
}
