import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { File, Paths } from 'expo-file-system';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { Stack, useIsFocused, useLocalSearchParams, useRouter } from 'expo-router';
import * as Sharing from 'expo-sharing';
import { ArrowUp, EllipsisVertical, FileText, House, ImagePlus, Inbox, MessageSquareText } from 'lucide-react-native';
import { useEffect, useMemo, useRef, useState } from 'react';
import { FlatList, KeyboardAvoidingView, Platform, Pressable, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color } from '@/brand';
import { call, secret } from '@/lib/api';
import { merge } from '@/lib/chat';
import { day, hour } from '@/lib/format';
import type { Message, News, Talks } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { MiniHome } from '@/ui/home-card';
import { Button, Chip, Failed, IconButton, Line, Loading, Notice, Sheet } from '@/ui/parts';
import { face, Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

type Waiting = { key: string; words: string; photo: ImagePicker.ImagePickerAsset | null; failed: boolean };
const whys = [['scam', 'A trick or a scam'], ['rude', 'Rude or threatening'], ['spam', 'Spam'], ['other', 'Something else']] as const;

export default function TalkScreen() {
    const id = Number(useLocalSearchParams<{ id: string }>().id);
    return <><Stack.Screen options={{ title: 'Message' }} /><Gate why="Then you can read and answer."><Inside key={id} id={id} /></Gate></>;
}


function Inside({ id }: { id: number }) {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const focus = useIsFocused();
    const space = useSafeAreaInsets();
    const first = useQuery({ queryKey: ['talk', id], queryFn: () => call<Talks>(`/talks/${id}`), staleTime: 0, gcTime: 0 });
    const [more, setMore] = useState<Message[]>([]);
    const [seenTo, setSeenTo] = useState(0);
    const [words, setWords] = useState('');
    const [photo, setPhoto] = useState<ImagePicker.ImagePickerAsset | null>(null);
    const [waiting, setWaiting] = useState<Waiting[]>([]);
    const [open, setOpen] = useState<'menu' | 'replies' | 'report' | null>(null);
    const [older, setOlder] = useState<boolean | null>(null);
    const talk = first.data?.talk ?? null;
    const messages = useMemo(() => merge(talk?.messages ?? [], more), [talk, more]);
    const last = useRef(0);
    useEffect(() => { last.current = messages.at(-1)?.id ?? 0; }, [messages]);
    const take = (news: News) => { setMore((old) => merge(old, news.messages)); if (news.seenTo !== undefined) setSeenTo(news.seenTo); };
    const ready = talk !== null;
    // While this screen is open and looked at, news comes within a few seconds.
    useEffect(() => {
        if (!focus || !ready) return;
        const look = () => void call<News>(`/talks/${id}/news?after=${last.current}&look=1`).then((news) => { take(news); }).catch(() => undefined);
        const timer = setInterval(look, 4000);
        return () => { clearInterval(timer); void cache.invalidateQueries({ queryKey: ['talks'] }); void cache.invalidateQueries({ queryKey: ['count'] }); };
    }, [focus, ready, id, cache]);
    const send = async (one: Waiting) => {
        setWaiting((now) => [...now.filter((old) => old.key !== one.key), { ...one, failed: false }]);
        const body = new FormData();
        body.append('key', one.key);
        if (one.words !== '') body.append('words', one.words);
        if (one.photo) body.append('files[]', one.photo.file ?? ({ uri: one.photo.uri, name: one.photo.fileName ?? 'photo.jpg', type: one.photo.mimeType ?? 'image/jpeg' } as unknown as Blob));
        try {
            take(await call<News>(`/talks/${id}`, { method: 'POST', body }));
            setWaiting((now) => now.filter((old) => old.key !== one.key));
        } catch (problem) {
            setWaiting((now) => now.map((old) => (old.key === one.key ? { ...old, failed: true } : old)));
            toast(problem instanceof Error ? problem.message : null);
        }
    };
    const press = () => { if (words.trim() === '' && !photo) return; void send({ key: `app-${Date.now()}-${Math.round(Math.random() * 1e6)}`, words: words.trim(), photo, failed: false }); setWords(''); setPhoto(null); };
    const choose = async () => { const found = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.8 }); if (!found.canceled) setPhoto(found.assets[0] ?? null); };
    const back = async () => { const top = messages[0]; if (!top || older === false) return; const news = await call<News>(`/talks/${id}/news?before=${top.id}`).catch(() => null); if (news) { take({ messages: news.messages, hasOlder: news.hasOlder }); setOlder(news.hasOlder); } };
    const act = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'PUT' | 'POST'; body: object }) => call<{ message: string }>(`/talks/${id}/${path}`, { method, body }), onSuccess: (answer) => { toast(answer.message); setOpen(null); void first.refetch(); void cache.invalidateQueries({ queryKey: ['talks'] }); }, onError: (problem) => toast(problem.message) });
    if (first.isPending) return <Loading />;
    if (first.isError || !talk) return <Failed words={first.error?.message ?? 'This is no longer here.'} again={() => void first.refetch()} />;
    const seen = Math.max(seenTo, talk.seenTo);
    const theirs = [...messages].reverse().find((one) => !one.isOurs && !one.isGone && one.side !== 'event');
    return (
        <KeyboardAvoidingView style={{ flex: 1, backgroundColor: color.surface }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={space.top + 44}>
            <Stack.Screen options={{ title: talk.name, headerRight: () => <IconButton icon={EllipsisVertical} says="More" onPress={() => setOpen('menu')} /> }} />
            {talk.home ? <View style={{ borderBottomWidth: 1, borderColor: color.line, paddingHorizontal: 16 }}><Line icon={House} title={talk.about} href={`/home/${talk.home}`} /></View> : null}
            <FlatList inverted data={[...waiting.map((one) => ({ wait: one })).reverse(), ...[...messages].reverse().map((one) => ({ one }))]} keyExtractor={(row) => ('wait' in row ? row.wait.key : String(row.one.id))} contentContainerStyle={{ padding: 16, gap: 10 }} keyboardShouldPersistTaps="handled" keyboardDismissMode="interactive" onEndReachedThreshold={0.3} onEndReached={() => { if (older ?? talk.hasOlder) void back(); }}
                renderItem={({ item }) => 'wait' in item ? <View style={{ alignItems: 'flex-end', gap: 4 }}><View style={{ maxWidth: '84%', backgroundColor: color.action, opacity: 0.6, borderRadius: 18, paddingHorizontal: 15, paddingVertical: 10 }}><Text tone="white">{item.wait.words || 'A photo'}</Text></View>{item.wait.failed ? <Button look="line" label="Not sent. Try again" onPress={() => void send(item.wait)} /> : <Text kind="small" tone="inkSoft">Sending</Text>}</View> : <Bubble one={item.one} seen={item.one.isOurs && item.one.id <= seen} isLast={item.one.id === messages.at(-1)?.id} />} />
            {talk.isBlocked ? <View style={{ padding: 16, paddingBottom: 16 + space.bottom }}><Notice>This conversation is blocked. No messages can come or go.</Notice></View> : <View style={{ borderTopWidth: 1, borderColor: color.line, padding: 10, paddingBottom: 10 + space.bottom, gap: 8 }}>
                {photo && <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><Image source={{ uri: photo.uri }} style={{ width: 62, height: 62, borderRadius: 8 }} contentFit="cover" /><Button look="line" label="Take it out" onPress={() => setPhoto(null)} /></View>}
                <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 4 }}><IconButton icon={ImagePlus} says="Add a photo" ink={color.actionDark} onPress={() => void choose()} />{(first.data?.replies.length ?? 0) > 0 && <IconButton icon={MessageSquareText} says="Ready answers" ink={color.actionDark} onPress={() => setOpen('replies')} />}<TextInput accessibilityLabel="Your message" multiline value={words} onChangeText={setWords} maxLength={4000} placeholder="Write a message" placeholderTextColor={color.inkSoft} maxFontSizeMultiplier={1.6} style={[{ flex: 1, minHeight: 46, maxHeight: 140, borderWidth: 1, borderColor: color.lineStrong, borderRadius: 23, paddingHorizontal: 16, paddingVertical: 11, fontSize: 16, color: color.ink }, face(400)]} /><Pressable accessibilityRole="button" accessibilityLabel="Send" disabled={words.trim() === '' && !photo} onPress={press} style={{ width: 46, height: 46, borderRadius: 23, marginLeft: 4, backgroundColor: color.action, opacity: words.trim() === '' && !photo ? 0.4 : 1, alignItems: 'center', justifyContent: 'center' }}><ArrowUp size={22} color="#ffffff" /></Pressable></View>
            </View>}
            <Sheet title={talk.name} open={open === 'menu'} onClose={() => setOpen(null)}>
                {talk.lead ? <Button look="line" icon={Inbox} label="Open the lead" onPress={() => { setOpen(null); router.push(`/lead/${talk.lead}`); }} /> : null}
                <Button look="line" label={talk.isClosed ? 'Open it again' : 'Move to Done'} onPress={() => act.mutate({ path: 'done', method: 'PUT', body: { done: !talk.isClosed } })} />
                {talk.canBlock && <Button look="line" label={talk.isBlocked ? 'Stop blocking' : 'Block'} onPress={() => act.mutate({ path: 'block', method: 'PUT', body: { on: !talk.isBlocked } })} />}
                {theirs && talk.canBlock && <Button look="line" label="Report to SRE" onPress={() => setOpen('report')} />}
            </Sheet>
            <Sheet title="What is wrong?" open={open === 'report'} onClose={() => setOpen(null)}><Text>SRE reads the last message and the two before it. We do not say who reported it.</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{whys.map(([key, label]) => <Chip key={key} label={label} onPress={() => act.mutate({ path: 'report', method: 'POST', body: { message: theirs?.id, why: key } })} />)}</View></Sheet>
            <Sheet title="Ready answers" open={open === 'replies'} onClose={() => setOpen(null)}>{first.data?.replies.map((one) => <Line key={one.title} title={one.title} detail={one.words} onPress={() => { setWords(one.words); setOpen(null); }} />)}</Sheet>
        </KeyboardAvoidingView>
    );
}

/** A private file needs our token, so another app can never open it by its address. */
async function openFile(link: string, name: string) {
    const target = new File(Paths.cache, name.replace(/[^\w.-]/g, '_'));
    if (target.exists) target.delete();
    const file = await File.downloadFileAsync(link, target, { headers: secret() });
    await Sharing.shareAsync(file.uri);
}

function Bubble({ one, seen, isLast }: { one: Message; seen: boolean; isLast: boolean }) {
    const toast = useToast();
    if (one.side === 'event') return <Text kind="small" tone="inkSoft" style={{ textAlign: 'center', paddingVertical: 4 }}>{one.words}</Text>;
    return (
        <View style={{ alignItems: one.isOurs ? 'flex-end' : 'flex-start', gap: 4 }}>
            <View style={{ maxWidth: '84%', gap: 8, backgroundColor: one.isOurs ? color.action : color.canvas, borderRadius: 18, borderBottomRightRadius: one.isOurs ? 5 : 18, borderBottomLeftRadius: one.isOurs ? 18 : 5, paddingHorizontal: 15, paddingVertical: 10 }}>
                {one.isGone ? <Text tone={one.isOurs ? 'white' : 'inkSoft'}>SRE took this message away.</Text> : one.words && <Text selectable tone={one.isOurs ? 'white' : 'ink'}>{one.words}</Text>}
                {one.files.map((file) => file.isPicture ? <Image key={file.id} source={{ uri: file.link, headers: secret() }} style={{ width: 210, height: 160, borderRadius: 10 }} contentFit="cover" accessibilityLabel={file.name} /> : <Pressable key={file.id} accessibilityRole="button" onPress={() => void openFile(file.link, file.name).catch(() => toast('The file did not open. Try again.'))} style={{ flexDirection: 'row', gap: 8, minHeight: 44, alignItems: 'center' }}><FileText size={20} color={one.isOurs ? '#ffffff' : color.actionDark} /><Text weight={500} tone={one.isOurs ? 'white' : 'actionDark'}>{file.name}</Text></Pressable>)}
            </View>
            {one.home && <View style={{ width: '84%' }}><MiniHome home={one.home} photo={one.home.photos[0] ?? null} /></View>}
            {one.warn && <View style={{ maxWidth: '84%' }}><Notice tone="warn">Never pay after a message with bank details. Call the agent on a number you know first.</Notice></View>}
            <Text kind="small" tone="inkSoft">{day(one.at)}, {hour(one.at)}{isLast && seen ? ', seen' : ''}</Text>
        </View>
    );
}
