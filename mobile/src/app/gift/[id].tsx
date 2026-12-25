import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import type { HomeGift } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { helps, ways } from '@/ui/gift';
import { Button, Card, Failed, Field, Half, Loading, Notice, Row } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function GiftScreen() { return <Gate why="Then you pick who your home helps."><Inside /></Gate>; }

function Inside() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const all = useQuery({ queryKey: ['gift', id], queryFn: () => call<HomeGift>(`/sell/homes/${id}/gift`) });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    return <Pick id={id} start={all.data} />;
}

function Pick({ id, start }: { id: string; start: HomeGift }) {
    const router = useRouter();
    const cache = useQueryClient();
    const { gift } = start;
    const [find, setFind] = useState('');
    const [picked, setPicked] = useState<{ id: number; name: string; raised: number } | null>(gift ? { id: gift.group, name: gift.name, raised: gift.raised } : null);
    const [shows, setShows] = useState(gift?.shows ?? 'total');
    const list = useQuery({ queryKey: ['gift', id, find], queryFn: () => call<HomeGift>(`/sell/homes/${id}/gift?find=${encodeURIComponent(find)}`), placeholderData: (before) => before ?? start });
    const save = useMutation({ mutationFn: (group: number | null) => call<HomeGift>(`/sell/homes/${id}/gift`, { method: 'POST', body: { group, shows } }), onSuccess: (now) => { cache.setQueryData(['gift', id], now); router.back(); } });
    const groups = list.data?.groups ?? [];
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }}>
                {picked === null ? <>
                    <Field label="Find a charity, club or school" value={find} onChangeText={setFind} />
                    {groups.length === 0 ? <Notice>Nothing with that name yet.</Notice> : groups.map((one) => <Pressable key={one.id} accessibilityRole="button" onPress={() => setPicked(one)} style={{ minHeight: 56, justifyContent: 'center', borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.control, backgroundColor: color.surface, paddingHorizontal: 15, paddingVertical: 10 }}><Text weight={600}>{one.name}</Text>{(one.suburb ?? one.aim) && <Text kind="small" tone="inkSoft">{[one.suburb, one.aim].filter(Boolean).join(', ')}</Text>}</Pressable>)}
                </> : <>
                    <Card style={{ gap: 10 }}><Text kind="heading">{picked.name}</Text><Button look="line" label="Another one" onPress={() => setPicked(null)} /></Card>
                    <Card style={{ gap: 10 }}><Text kind="heading">What people see</Text>{ways.map(([key, label]) => <Pressable key={key} accessibilityRole="radio" accessibilityState={{ checked: shows === key }} onPress={() => setShows(key)} style={{ minHeight: 48, flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: shows === key ? color.action : color.lineStrong, borderRadius: radius.control, paddingHorizontal: 14 }}><View style={{ width: 20, height: 20, borderRadius: 10, borderWidth: shows === key ? 6 : 2, borderColor: shows === key ? color.action : color.lineStrong }} /><Text>{label}</Text></Pressable>)}<Notice>{shows === 'private' ? 'Your page says nothing about it. The group still gets the money.' : helps(picked.name, shows === 'total' ? picked.raised : null)}</Notice></Card>
                    {save.isError && <Notice tone="bad">{save.error.message}</Notice>}
                    <Row><Half><Button look="line" label={gift ? 'Help nobody' : 'Not now'} busy={save.isPending} onPress={() => (gift ? save.mutate(null) : router.back())} /></Half><Half><Button label="Save" busy={save.isPending} onPress={() => save.mutate(picked.id)} /></Half></Row>
                    <Text kind="small" tone="inkSoft">SRE gives this from its own part, after the sale is sure and your package is paid. It is never more than a part of what SRE keeps from your home.</Text>
                </>}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
