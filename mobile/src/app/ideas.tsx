import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as ImagePicker from 'expo-image-picker';
import { ImagePlus } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { day, fullDate } from '@/lib/format';
import type { Ideas, Thank } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Chip, Failed, Field, Half, Loading, Notice, Row, Split } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { creditWords, shareThanks, WallChoice } from '@/ui/thanks';
import { useToast } from '@/ui/toast';

export default function IdeasScreen() { return <Gate why="Then you see each step of what you tell us."><Inside /></Gate>; }

function Inside() {
    const all = useQuery({ queryKey: ['ideas'], queryFn: () => call<Ideas>('/ideas') });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { ideas, thanks, steps, wall } = all.data;
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }}>
                {thanks.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">Thank you</Text>{thanks.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<Thanked one={one} wall={wall} /></View>)}</Card>}
                <Tell />
                {ideas.length > 0 && <Card style={{ gap: 4 }}><Text kind="heading">What you told us</Text>{ideas.map((one, at) => <View key={one.id}>{at > 0 && <Split />}<View style={{ paddingVertical: 12, gap: 6 }}><Text weight={600}>{one.title}</Text><Text kind="small" tone="inkSoft">{day(one.at)}</Text>{one.step === 'notnow' ? <View style={{ flexDirection: 'row' }}><Badge>Not now</Badge></View> : <Steps step={one.step} steps={steps} />}{one.answer && <Notice>{one.answer}</Notice>}</View></View>)}</Card>}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function Steps({ step, steps }: { step: string; steps: Ideas['steps'] }) {
    const at = steps.findIndex((one) => one.key === step);
    return <View accessible accessibilityLabel={`Step ${at + 1} of ${steps.length}: ${steps[at]?.label ?? ''}`} style={{ gap: 5 }}><View style={{ flexDirection: 'row', gap: 5 }}>{steps.map((one, index) => <View key={one.key} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: index > at ? color.line : step === 'live' ? color.good : color.action }} />)}</View><Text kind="small" weight={600}>{steps[at]?.label ?? ''}</Text></View>;
}

function Thanked({ one, wall }: { one: Thank; wall: boolean }) {
    const [changing, setChanging] = useState(false);
    return (
        <View style={{ paddingVertical: 12, gap: 10 }}>
            <View><Text weight={600}>{one.message}</Text><Text kind="small" tone="inkSoft">Live since {fullDate(one.on)}{one.credits > 0 ? `, +${creditWords(one.credits)}` : ''}</Text></View>
            {wall && (one.wall === 'ask' || changing ? <WallChoice one={one} done={() => setChanging(false)} /> : <><Text>{one.wall === 'yes' ? `On the wall as ${one.name}` : 'Your name is not on the wall.'}</Text>{one.wall === 'yes' ? <Row><Half><Button label="Share" onPress={() => shareThanks(one)} /></Half><Half><Button look="line" label="Change" onPress={() => setChanging(true)} /></Half></Row> : <Button look="line" label="Change" onPress={() => setChanging(true)} />}</>)}
        </View>
    );
}

function Tell() {
    const cache = useQueryClient();
    const toast = useToast();
    const [kind, setKind] = useState('idea');
    const [title, setTitle] = useState('');
    const [words, setWords] = useState('');
    const [photo, setPhoto] = useState<ImagePicker.ImagePickerAsset | null>(null);
    const send = useMutation({
        mutationFn: () => {
            const body = new FormData();
            body.append('kind', kind); body.append('title', title); body.append('words', words);
            if (photo) {
                body.append('picture', photo.file ?? ({ uri: photo.uri, name: photo.fileName ?? 'photo.jpg', type: photo.mimeType ?? 'image/jpeg' } as unknown as Blob));
            }
            return call<{ message: string }>('/ideas', { method: 'POST', body });
        },
        onSuccess: (answer) => { toast(answer.message); setTitle(''); setWords(''); setPhoto(null); setKind('idea'); void cache.invalidateQueries({ queryKey: ['ideas'] }); },
    });
    const choose = async () => { const found = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.8 }); if (!found.canceled) setPhoto(found.assets[0] ?? null); };
    const errors = errorsOf(send.error);
    return (
        <Card style={{ gap: 14 }}>
            <View><Text kind="heading">Tell us</Text><Text tone="inkSoft">A person reads every one.</Text></View>
            <View style={{ gap: 8 }}>{([['idea', 'An idea'], ['issue', 'Something is wrong'], ['security', 'A security problem']] as const).map(([key, label]) => <Chip wide="100%" key={key} label={label} on={kind === key} onPress={() => setKind(key)} />)}</View>
            {kind === 'security' && <Notice>Only the few people who look after our systems can read this. Never send a password.</Notice>}
            <Field label="In a few words" maxLength={120} value={title} onChangeText={setTitle} error={errors.title} />
            <Field label={kind === 'idea' ? 'How would it help you?' : 'What did you do, and what happened?'} multiline maxLength={4000} value={words} onChangeText={setWords} error={errors.words} />
            <Button icon={ImagePlus} look="line" label={photo ? 'Picture added. Change it' : 'Add a picture'} onPress={() => void choose()} />
            {errors.picture && <Text tone="bad">{errors.picture}</Text>}
            {send.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{send.error.message}</Notice>}
            <Button label="Send" busy={send.isPending} onPress={() => send.mutate()} />
        </Card>
    );
}
