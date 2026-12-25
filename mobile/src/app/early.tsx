import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Lock } from 'lucide-react-native';
import { useDeferredValue, useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { day, formatNumber } from '@/lib/format';
import type { EarlyPage } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { HomeCard } from '@/ui/home-card';
import { Button, Card, Chip, Empty, Failed, Field, Loading, Sheet } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

const zone = 'Australia/Melbourne';

export default function EarlyScreen() { return <Gate why="Then you see homes before everyone else."><Inside /></Gate>; }

/** The app sells nothing here. It shows members their homes, and lets them choose what they want to hear about. */
function Inside() {
    const page = useQuery({ queryKey: ['early'], queryFn: () => call<EarlyPage>('/early') });
    const [all, setAll] = useState(false);
    const [open, setOpen] = useState(false);
    if (page.isPending) return <Loading />;
    if (page.isError) return <Failed words={page.error.message} again={() => void page.refetch()} />;
    const { isMember, ends, homes, fits, total, suburbs, days, wants } = page.data;
    const some = isMember && fits.length > 0 && fits.length < homes.length;
    const shown = some && !all ? homes.filter((one) => fits.includes(one.id)) : homes;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={page.isRefetching} onRefresh={() => void page.refetch()} tintColor={color.action} />}>
            {isMember && ends && <Card style={{ gap: 12 }}><Text kind="strong">You have Early Access until {day(ends, zone)}</Text><Button look="line" label="Choose what I hear about" onPress={() => setOpen(true)} /></Card>}
            {some && <View style={{ flexDirection: 'row', gap: 8 }}><Chip label={`Fits me (${fits.length})`} on={!all} onPress={() => setAll(false)} /><Chip label={`All (${homes.length})`} on={all} onPress={() => setAll(true)} /></View>}
            {shown.map((one) => <View key={one.id} style={{ gap: 7 }}><HomeCard home={one} saved={false} />{one.opens && <Text kind="small" tone="inkSoft" style={{ paddingHorizontal: 4 }}>Opens for everyone {day(one.opens, zone)}</Text>}</View>)}
            {homes.length === 0 && (isMember ? <Empty icon={Lock} title="No home is in Early Access today" text="You hear it the moment one comes." /> : <Empty icon={Lock} title="For members" text={`Members see new homes about ${days} days before everyone else. ${total === 0 ? 'No home waits today.' : `${total} ${total === 1 ? 'home waits' : 'homes wait'} now${suburbs.length > 0 ? `, in ${suburbs.slice(0, 4).map((one) => one.name).join(', ')}` : ''}.`}`} />)}
            <Sheet title="Tell me when one fits" open={open} onClose={() => setOpen(false)}>{open && <Wants first={wants} done={() => setOpen(false)} />}</Sheet>
        </ScrollView>
    );
}

function Wants({ first, done }: { first: EarlyPage['wants']; done: () => void }) {
    const cache = useQueryClient();
    const toast = useToast();
    const [places, setPlaces] = useState(first.places);
    const [most, setMost] = useState(first.most);
    const [beds, setBeds] = useState(first.beds);
    const [typed, setTyped] = useState('');
    const words = useDeferredValue(typed.trim());
    const found = useQuery({ queryKey: ['places', words], queryFn: () => call<EarlyPage['wants']['places']>(`/places?q=${encodeURIComponent(words)}`), enabled: words.length >= 2, staleTime: 3_600_000 });
    const save = useMutation({ mutationFn: () => call<{ message: string }>('/early/wants', { method: 'PUT', body: { places: places.map((one) => one.slug), most, beds } }), onSuccess: (answer) => { toast(answer.message); void cache.invalidateQueries({ queryKey: ['early'] }); done(); }, onError: (problem) => toast(problem.message) });
    const list = words.length >= 2 ? (found.data ?? []).filter((one) => !places.some((some) => some.slug === one.slug)).slice(0, 5) : [];
    return (
        <>
            <Field label="Suburbs" placeholder={places.length === 0 ? 'Everywhere' : 'Add another'} value={typed} onChangeText={setTyped} autoCorrect={false} />
            {list.length > 0 && <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{list.map((one) => <Chip key={one.slug} label={one.label} on={false} onPress={() => { setTyped(''); if (places.length < 10) setPlaces([...places, one]); }} />)}</View>}
            {places.length > 0 && <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{places.map((one) => <Chip key={one.slug} label={one.label} off onPress={() => setPlaces(places.filter((some) => some.slug !== one.slug))} />)}</View>}
            <Field label="Up to ($)" inputMode="numeric" value={most === null ? '' : formatNumber(most)} onChangeText={(text) => setMost(Number(text.replace(/\D/g, '').slice(0, 9)) || null)} error={errorsOf(save.error).most} />
            <Text kind="strong">Bedrooms</Text>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{[null, 1, 2, 3, 4, 5].map((count) => <Chip equal key={count ?? 0} label={count === null ? 'Any' : `${count}+`} on={beds === count} onPress={() => setBeds(count)} />)}</View>
            <Button label="Save" busy={save.isPending} onPress={() => save.mutate()} />
        </>
    );
}
