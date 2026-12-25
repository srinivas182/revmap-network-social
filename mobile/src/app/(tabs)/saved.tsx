import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter, type Href } from 'expo-router';
import { FolderPlus, Heart, Share2, Trash2 } from 'lucide-react-native';
import { useState } from 'react';
import { RefreshControl, ScrollView, Share, View } from 'react-native';
import { color } from '@/brand';
import { call, toQuery } from '@/lib/api';
import type { Saved } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { MiniHome } from '@/ui/home-card';
import { Badge, Button, Card, Chip, Empty, Failed, Field, IconButton, Line, Loading, Screen, Sheet, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function SavedScreen() {
    const [adding, setAdding] = useState(false);
    return <Screen title="Saved" right={<IconButton icon={FolderPlus} says="New folder" onPress={() => setAdding(true)} />}><Gate why="Your saved homes are the same here and on the website."><Inside adding={adding} close={() => setAdding(false)} /></Gate></Screen>;
}

function Inside({ adding, close }: { adding: boolean; close: () => void }) {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const saved = useQuery({ queryKey: ['saved'], queryFn: () => call<Saved>('/saved') });
    const [at, setAt] = useState<number | null>(null);
    const [name, setName] = useState('');
    const [search, setSearch] = useState<Saved['searches'][number] | null>(null);
    const act = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'PUT' | 'DELETE'; body?: object }) => call<{ message?: string }>(path, { method, body }), onSuccess: (answer) => { toast(answer.message); void cache.invalidateQueries({ queryKey: ['saved'] }); void cache.invalidateQueries({ queryKey: ['homes'] }); }, onError: (problem) => toast(problem.message) });
    if (saved.isPending) return <Loading />;
    if (saved.isError) return <Failed words={saved.error.message} again={() => void saved.refetch()} />;
    const { folders, searches, often } = saved.data;
    const folder = folders.find((one) => one.id === at) ?? folders[0];
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 16, paddingBottom: 104 }} refreshControl={<RefreshControl refreshing={saved.isRefetching} onRefresh={() => void saved.refetch()} tintColor={color.action} />}>
            {folders.length > 1 && <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -16 }} contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }}>{folders.map((one) => <Chip key={one.id} label={`${one.name} ${one.homes.length}`} on={one.id === folder?.id} onPress={() => setAt(one.id)} />)}</ScrollView>}
            {!folder || folder.homes.length === 0 ? <Card><Empty icon={Heart} title="No saved homes yet" text="Press the heart on a home, and it waits for you here and on the website." action={{ label: 'Search homes', onPress: () => router.navigate('/') }} /></Card> : (
                <View style={{ gap: 10 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center' }}><View style={{ flex: 1 }}><Text kind="heading">{folder.name}</Text><Text tone="inkSoft">{folder.mine ? (folder.people > 0 ? `Shared with ${folder.people}` : 'Only you see it') : `From ${folder.owner}`}</Text></View>{folder.link && <IconButton icon={Share2} says="Share this folder" onPress={() => void Share.share({ message: `Look at these homes with me: ${folder.link}` })} />}</View>
                    {folder.homes.map((one) => one.card ? <View key={one.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}><View style={{ flex: 1 }}><MiniHome home={one.card} photo={one.card.photos[0] ?? null} />{one.note && <Text kind="small" style={{ paddingHorizontal: 10, paddingTop: 4 }}>{one.by}: {one.note}</Text>}</View><IconButton icon={Trash2} says={`Take out ${one.card.address}`} ink={color.inkSoft} onPress={() => act.mutate({ path: `/saved/homes/${one.id}`, method: 'DELETE' })} /></View> : <Card key={one.id}><Text tone="inkSoft">A home that is no longer on the site.</Text></Card>)}
                </View>
            )}
            {searches.length > 0 && <Card><Text kind="strong">Saved searches</Text>{searches.map((one, index) => <View key={one.id}>{index > 0 && <Split />}<Line title={one.name} detail={`Email: ${(often[one.often] ?? one.often).toLowerCase()}`} onPress={() => setSearch(one)} right={one.new > 0 ? <Badge tone="good">{`${one.new} new`}</Badge> : undefined} /></View>)}</Card>}
            <Sheet title={search?.name ?? ''} open={search !== null} onClose={() => setSearch(null)}>{search && <><Button label="See the homes" onPress={() => { setSearch(null); router.navigate(`/?${toQuery(search.filters)}` as Href); }} /><Text weight={500}>Email me</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{Object.entries(often).map(([key, label]) => <Chip key={key} label={label} on={search.often === key} onPress={() => { act.mutate({ path: `/saved/searches/${search.id}`, method: 'PUT', body: { often: key } }); setSearch({ ...search, often: key }); }} />)}</View><Button look="line" icon={Trash2} label="Remove this search" onPress={() => { act.mutate({ path: `/saved/searches/${search.id}`, method: 'DELETE' }); setSearch(null); }} /></>}</Sheet>
            <Sheet title="New folder" open={adding} onClose={close}><Field label="Name" value={name} onChangeText={setName} maxLength={60} error={errorsOf(act.error).name} /><Button label="Add" busy={act.isPending} disabled={name.trim() === ''} onPress={() => act.mutate({ path: '/saved/folders', method: 'POST', body: { name } }, { onSuccess: () => { setName(''); close(); } })} /></Sheet>
        </ScrollView>
    );
}
