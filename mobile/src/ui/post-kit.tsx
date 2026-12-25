import { useMutation, useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { ImageDown, Share2, Sparkles } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Share, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import type { Kit, Place, Shape } from '@/lib/types';
import { shareFile } from '@/lib/share';
import { ForWhom } from './for-whom';
import { Badge, Button, Card, Chip, Failed, Field, Loading, Notice, Row } from './parts';
import { Reel } from './reel';
import { Text } from './text';

const places: [Place, string][] = [['facebook', 'Facebook'], ['instagram', 'Instagram'], ['text', 'Message']];
const shapes: [Shape, string, number][] = [['square', 'Post', 1], ['story', 'Story', 1080 / 1920], ['wide', 'Link', 1200 / 630]];

/** The words can be changed. The first line, which says that someone may earn, and the link cannot. */
export function PostKit({ src, name, body = {}, reel = `${src}/reel` }: { src: string; name: string; body?: Record<string, unknown>; reel?: string }) {
    const [who, setWho] = useState<number | null>(null);
    const [where, setWhere] = useState<Place>('facebook');
    const [shape, setShape] = useState<Shape>('square');
    const [texts, setTexts] = useState<Partial<Record<Place, string>>>({});
    const found = useQuery({ queryKey: ['kit', src, who, body], queryFn: () => call<Kit>(src, { method: 'POST', body: who === null ? body : { ...body, for: who } }), placeholderData: (old) => old, gcTime: 0 });
    const write = useMutation({ mutationFn: () => call<{ text: string; byAi: boolean; left: number | null; problem: string | null }>(`${src}/write`, { method: 'POST', body: { where } }), onSuccess: (answer) => setTexts((was) => ({ ...was, [where]: answer.text })) });
    const picture = useMutation({ mutationFn: () => shareFile(found.data?.pictures[shape] ?? '', `${name}-${shape}.jpg`, 'image/jpeg') });
    if (found.isPending) return <Loading />;
    if (found.isError) return <Failed words={found.error.message} again={() => void found.refetch()} />;
    const kit = found.data;
    const text = texts[where] ?? kit.texts[where];
    const cost = kit.ai.costs['post-draft'] ?? 0;
    const left = write.data?.left ?? kit.ai.left;
    const [, , ratio] = shapes.find(([key]) => key === shape) ?? ['square', 'Post', 1];
    const link = { facebook: `${kit.link}?p=f`, instagram: kit.link, text: `${kit.link}?p=m` }[where];
    const share = () => void Share.share({ message: [kit.ad, text.trim(), link].filter(Boolean).join('\n\n') });
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }}>
                <Card style={{ gap: 14 }}>
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 10 }}><Text kind="heading">{kit.title}</Text>{kit.tag && <Badge tone="info">{kit.tag}</Badge>}</View>
                    <ForWhom made={kit} choose={setWho} />
                    <Row>{places.map(([key, label]) => <Chip key={key} equal label={label} on={where === key} onPress={() => { setWhere(key); write.reset(); }} />)}</Row>
                    {kit.ad && <View style={{ backgroundColor: color.canvas, borderRadius: radius.control, padding: 12 }}><Text weight={600}>{kit.ad}</Text></View>}
                    <Field label="Your words" multiline maxLength={2000} value={text} onChangeText={(value) => setTexts((was) => ({ ...was, [where]: value }))} />
                    <Text kind="small" tone="inkSoft">{kit.link}{'\n'}{kit.ad ? 'The first line and your link are always there. The law asks for the first line.' : 'Your link is always there, so you see who came.'}</Text>
                    {write.data && (write.data.problem ? <Notice>{write.data.problem}</Notice> : write.data.byAi ? <Notice>Written by AI. Read it, and change what is not right.</Notice> : null)}
                    {write.isError && <Notice tone="bad">{write.error.message}</Notice>}
                    {kit.ai.on && <Button look="line" icon={Sparkles} label={`Write it with AI (${cost} ${cost === 1 ? 'credit' : 'credits'})`} busy={write.isPending} disabled={left < cost} onPress={() => write.mutate()} />}
                    <Button icon={Share2} label="Share" onPress={share} />
                </Card>
                <Card style={{ gap: 12 }}>
                    <Text kind="heading">Picture</Text>
                    <Row>{shapes.map(([key, label]) => <Chip key={key} equal label={label} on={shape === key} onPress={() => setShape(key)} />)}</Row>
                    <Image source={{ uri: kit.pictures[shape] }} accessibilityLabel={`${kit.title}, ready to post`} style={{ width: shape === 'story' ? '60%' : '100%', alignSelf: 'center', aspectRatio: ratio, borderRadius: radius.control, backgroundColor: color.canvas }} contentFit="contain" />
                    <Button look="line" icon={ImageDown} label="Share or save it" busy={picture.isPending} onPress={() => picture.mutate()} />
                    {picture.isError && <Notice tone="bad">{picture.error.message}</Notice>}
                </Card>
                {kit.reel && <Reel key={String(kit.for)} src={reel} body={kit.for === null ? body : { ...body, for: kit.for }} name={name} />}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
