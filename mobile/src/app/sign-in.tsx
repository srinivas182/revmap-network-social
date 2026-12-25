import { useMutation } from '@tanstack/react-query';
import * as Device from 'expo-device';
import { useRouter } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { Fingerprint } from 'lucide-react-native';
import { useRef, useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { call } from '@/lib/api';
import { phoneName } from '@/lib/say';
import { canLock, useSession } from '@/lib/session';
import { solve } from '@/lib/puzzle';
import type { SignInNow } from '@/lib/types';
import { Button, Empty, Field, Notice } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';

const ways = { email: 'Email me a code', text: 'Text me a code', password: 'Use my password', app: 'Use my authenticator app', backup: 'Use a backup code' } as const;
const titles = { start: '', email: 'Enter the code', text: 'Enter the code', password: 'Your password', app: 'Open your authenticator app', backup: 'Enter a backup code', passkey: 'One more step on the website' } as const;

export default function SignIn() {
    const router = useRouter();
    const { open, start, setLock } = useSession();
    /* Opened from a link, there is nothing to go back to. */
    const leave = () => (router.canGoBack() ? router.back() : router.replace('/'));
    const attempt = useRef<string | null>(null);
    const [now, setNow] = useState<SignInNow>({ step: 'start' });
    const [email, setEmail] = useState('');
    const [answer, setAnswer] = useState('');
    const [asking, setAsking] = useState(false);
    const step = useMutation({
        mutationFn: async ({ path, body }: { path: string; body: object }) => call<{ now?: SignInNow; token?: string }>(`/sign-in${path}`, { method: 'POST', body: { ...body, puzzle: path === '/way' ? undefined : await solve(now.puzzle) }, headers: attempt.current ? { 'X-Attempt': attempt.current } : {}, seen: (headers) => { attempt.current = headers.get('X-Attempt') ?? attempt.current; } }),
        onSuccess: async (found) => {
            setAnswer('');
            if (found.now) { setNow(found.now); return; }
            if (!found.token) return;
            await open(found.token);
            if (await canLock()) setAsking(true); else leave();
        },
        onError: () => again(),
    });
    /* After some wrong tries the server wants a small sum first, so we ask how it stands. */
    const again = () => { if (now.step !== 'start' && now.step !== 'passkey') void call<{ now: SignInNow }>('/sign-in/now', { headers: attempt.current ? { 'X-Attempt': attempt.current } : {} }).then((found) => setNow(found.now)).catch(() => undefined); };
    const errors = errorsOf(step.error);
    const problem = errors.answer ?? errors.email ?? errors.code ?? (step.isError ? step.error.message : undefined);
    const isSent = now.step === 'email' || now.step === 'text';
    const isCode = isSent || now.step === 'app';
    if (asking) return <View style={{ flex: 1, justifyContent: 'center' }}><Empty icon={Fingerprint} title="Next time, open with your face or finger?" text="Nobody else can open your messages, also when they hold your phone." action={{ label: 'Yes, please', onPress: () => void setLock(true).then(leave) }} /><Button look="line" label="Not now" onPress={leave} style={{ marginHorizontal: 28 }} /></View>;
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 20, gap: 18, maxWidth: 520, width: '100%', alignSelf: 'center' }}>
                {now.step === 'start' ? <>
                    <Text kind="title">What is your email?</Text>
                    <Field label="Email" value={email} onChangeText={setEmail} inputMode="email" autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="username" autoFocus onSubmitEditing={() => step.mutate({ path: '', body: { email: email.trim() } })} error={problem} />
                    <Button label="Continue" busy={step.isPending} disabled={email.trim() === ''} onPress={() => step.mutate({ path: '', body: { email: email.trim() } })} />
                    <View style={{ gap: 9, marginTop: 10 }}><Text tone="inkSoft">New here? Joining is free and takes a minute.</Text><Button look="line" label="Join" onPress={() => { if (start) void WebBrowser.openBrowserAsync(start.links.join); }} /></View>
                </> : <>
                    <Text kind="title">{titles[now.step]}</Text>
                    {now.second && <Notice>One more proof, because your role holds details of other people.</Notice>}
                    {now.step === 'app' && <Text>Type the 6 numbers for Social Real Estate.</Text>}
                    {now.step === 'backup' && <Text>One of the ten codes that you saved. Each works once.</Text>}
                    {now.step === 'passkey' && <Text>Your role needs a second proof. Sign in on the website with your face or fingerprint, open Security, and add an authenticator app or a password. Then come back here.</Text>}
                    {isSent && <Text>We sent 6 numbers to {now.sentTo}. They work for 10 minutes.</Text>}
                    {now.step !== 'passkey' && <Field key={now.step} label={isCode ? 'Code' : now.step === 'backup' ? 'Backup code' : 'Password'} value={answer} onChangeText={(text) => { setAnswer(text); if (isCode && text.replace(/\D/g, '').length === 6 && !step.isPending) step.mutate({ path: '/answer', body: { answer: text, device: phoneName(Device.deviceName ?? Device.modelName) } }); }} onSubmitEditing={() => { if (answer !== '' && !step.isPending) step.mutate({ path: '/answer', body: { answer, device: phoneName(Device.deviceName ?? Device.modelName) } }); }} secureTextEntry={now.step === 'password'} inputMode={isCode ? 'numeric' : 'text'} autoComplete={isCode ? 'one-time-code' : now.step === 'backup' ? 'off' : 'current-password'} textContentType={isCode ? 'oneTimeCode' : now.step === 'backup' ? 'none' : 'password'} autoCapitalize="none" autoFocus error={problem} />}
                    {now.step !== 'passkey' && <Button label="Sign in" busy={step.isPending} disabled={answer === ''} onPress={() => step.mutate({ path: '/answer', body: { answer, device: phoneName(Device.deviceName ?? Device.modelName) } })} />}
                    {isSent && <Button look="line" label="Send a new code" disabled={step.isPending} onPress={() => step.mutate({ path: '/way', body: { way: now.step } })} />}
                    {now.others?.map((way) => <Button key={way} look="line" label={ways[way]} disabled={step.isPending} onPress={() => step.mutate({ path: '/way', body: { way } })} />)}
                    <Button look="line" label="Another email" onPress={() => { attempt.current = null; step.reset(); setNow({ step: 'start' }); }} />
                </>}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
