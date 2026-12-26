import { useMutation, useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter, type Href } from 'expo-router';
import { ArrowUp } from 'lucide-react-native';
import { useRef, useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Linking, Platform, Pressable, ScrollView, TextInput, View, type ScrollViewInstance } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color } from '@/brand';
import { call, site } from '@/lib/api';
import { toApp } from '@/lib/links';
import { useSession } from '@/lib/session';
import type { Answer, Caller, CallTo } from '@/lib/types';
import { ChatMark } from '@/ui/chat-mark';
import { MiniHome } from '@/ui/home-card';
import { Button, Face, Line, Notice, Split } from '@/ui/parts';
import { face, Text } from '@/ui/text';

type Turn = { question: string; answer: Answer | null; problem?: string };

export default function Assistant() {
    const home = Number(useLocalSearchParams<{ home?: string }>().home) || null;
    const router = useRouter();
    const space = useSafeAreaInsets();
    const { me, start } = useSession();
    const [chat] = useState(() => Math.random().toString(36).slice(2).padEnd(10, '0') + Date.now().toString(36));
    const who = useQuery({ queryKey: ['caller', home, me?.id], queryFn: () => call<{ person: Caller | null }>(`/assistant/who${home ? `?home=${home}` : ''}`), enabled: !!start?.on.calls });
    const ring = (to: CallTo, words: string) => router.push(`/call/${to.kind ?? 'choose'}?id=${to.id ?? 0}&about=${to.about}&chat=${chat}&words=${encodeURIComponent(words)}${home ? `&home=${home}` : ''}` as Href);
    const list = useRef<ScrollViewInstance>(null);
    const [turns, setTurns] = useState<Turn[]>([]);
    const [typed, setTyped] = useState('');
    const ask = useMutation({
        mutationFn: (question: string) => call<Answer>('/assistant/ask', { method: 'POST', body: { question, home, chat, talk: turns.filter((one) => one.answer).slice(-6).map((one) => ({ q: one.question, a: (one.answer?.text ?? '').slice(0, 1400) })), before: turns.at(-1)?.question ?? null, search: turns.at(-1)?.answer?.search ?? {} } }),
        onMutate: (question) => { setTyped(''); setTurns((now) => [...now, { question, answer: null }]); },
        onSuccess: (answer) => setTurns((now) => now.map((one, at) => (at === now.length - 1 ? { ...one, answer } : one))),
        onError: (problem) => setTurns((now) => now.map((one, at) => (at === now.length - 1 ? { ...one, problem: problem.message } : one))),
    });
    const go = (href: string) => { if (href.startsWith('http')) { void Linking.openURL(href); return; } const to = toApp(href); if (to) router.push(to as Href); else void Linking.openURL(site + href); };
    const send = (words: string) => { if (words.trim().length > 1 && !ask.isPending) ask.mutate(words.trim()); };
    const ideas = home ? ['When can I see it?', 'What is the price?', 'How big is the land?'] : me?.mayLeads ? ['Who should I call first?', 'What do I do today?'] : ['3 bed homes under $800k', start?.on.calls ? 'I want to sell my home' : 'What does it cost to list a home?'];
    return (
        <KeyboardAvoidingView style={{ flex: 1, backgroundColor: color.surface }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={space.top + 44}>
            <ScrollView ref={list} onContentSizeChange={() => list.current?.scrollToEnd({ animated: true })} keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 22 }}>
                {turns.length === 0 && <View style={{ gap: 10 }}><Says><Text>{home ? 'Hi. Ask me anything about this home.' : 'Hi. Ask me about homes, prices, or how something here works.'}</Text></Says><Text kind="small" tone="inkSoft">AI helper. People help too.</Text>{ideas.map((one) => <Button key={one} look="line" label={one} onPress={() => send(one)} />)}</View>}
                {turns.map((turn, index) => (
                    <View key={index} style={{ gap: 11 }}>
                        <View style={{ alignSelf: 'flex-end', maxWidth: '85%', backgroundColor: color.action, borderRadius: 18, borderBottomRightRadius: 5, paddingHorizontal: 15, paddingVertical: 10 }}><Text tone="white">{turn.question}</Text></View>
                        {!turn.answer ? <Says><Text>{turn.problem ?? 'One moment'}</Text></Says> : <>
                            <Says><Text>{turn.answer.text.replace(/^- /gm, '• ')}</Text></Says>
                            {turn.answer.note && <Notice>{turn.answer.note}</Notice>}
                            {turn.answer.points.map((one) => <View key={one} style={{ backgroundColor: color.canvas, borderRadius: 8, paddingHorizontal: 13, paddingVertical: 9 }}><Text>{one}</Text></View>)}
                            {turn.answer.homes.map((one) => <MiniHome key={one.id} home={one} photo={one.photo} />)}
                            {turn.answer.items.map((one, at) => <View key={one.href + one.title}>{at > 0 && <Split />}<Line title={one.title} detail={one.detail} onPress={() => go(one.href)} /></View>)}
                            {turn.answer.call && <Button label={turn.answer.call.label} onPress={() => turn.answer?.call && ring(turn.answer.call, turn.question)} />}
                            {turn.answer.steps.map((one, at) => <Button key={one.label} look={at === 0 && !turn.answer?.call ? 'action' : 'line'} label={one.label} onPress={() => (one.kind === 'book' && home ? router.push(`/book/${home}`) : one.kind === 'ask' && home ? router.push(`/ask/${home}?words=${encodeURIComponent(turn.question)}`) : go(one.href ?? '/'))} />)}
                            {turn.answer.sources.filter((one) => !one.href.startsWith('/property/')).map((one) => <Line key={one.href} title={one.title} detail="From this page" onPress={() => go(one.href)} />)}
                            {turn.answer.ai && <Text kind="small" tone="inkSoft">{turn.answer.note ? 'Written by AI.' : 'Written by AI. Check the page.'}</Text>}
                            {turn.answer.invite && <View style={{ backgroundColor: color.actionSoft, borderRadius: 14, padding: 14, gap: 10 }}><Text>{turn.answer.invite.text}</Text><Button look="line" label={turn.answer.invite.label} onPress={() => router.push('/sign-in')} /></View>}
                        </>}
                    </View>
                ))}
            </ScrollView>
            {who.data?.person && <View style={{ flexDirection: 'row', alignItems: 'center', gap: 11, borderTopWidth: 1, borderColor: color.line, backgroundColor: color.canvas, paddingHorizontal: 14, paddingVertical: 8 }}><Face name={who.data.person.name} photo={who.data.person.photo} size={42} /><View style={{ flex: 1 }}><Text weight={600} numberOfLines={1}>{who.data.person.name}</Text><Text kind="small" tone="inkSoft">can call you</Text></View><Button label="Book a call" onPress={() => who.data.person && ring(who.data.person, turns.at(-1)?.question ?? '')} /></View>}
            <View style={{ flexDirection: 'row', gap: 8, borderTopWidth: 1, borderColor: color.line, padding: 10, paddingBottom: 10 + space.bottom }}><TextInput accessibilityLabel="Your question" value={typed} onChangeText={setTyped} onSubmitEditing={() => send(typed)} returnKeyType="send" maxLength={500} placeholder="Type your question" placeholderTextColor={color.inkSoft} style={[{ flex: 1, minHeight: 48, borderWidth: 1, borderColor: color.lineStrong, borderRadius: 24, paddingHorizontal: 18, fontSize: 16, color: color.ink }, face(400)]} /><Pressable accessibilityRole="button" accessibilityLabel="Send" disabled={typed.trim().length < 2} onPress={() => send(typed)} style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: color.action, opacity: typed.trim().length < 2 ? 0.4 : 1, alignItems: 'center', justifyContent: 'center' }}><ArrowUp size={22} color="#ffffff" /></Pressable></View>
        </KeyboardAvoidingView>
    );
}

/** What Ask SRE says: its sign and name, then a bubble. */
function Says({ children }: { children: ReactNode }) {
    return (
        <View style={{ gap: 6, alignItems: 'flex-start' }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><View style={{ width: 28, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: color.action }}><ChatMark size={17} /></View><Text kind="small" weight={600}>Ask SRE</Text></View>
            <View style={{ maxWidth: '100%', backgroundColor: color.canvas, borderRadius: 18, borderTopLeftRadius: 5, paddingHorizontal: 15, paddingVertical: 11 }}>{children}</View>
        </View>
    );
}
