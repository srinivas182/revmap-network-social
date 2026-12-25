import { focusManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import * as Notifications from 'expo-notifications';
import { Stack, useRouter, type Href } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { Fingerprint, Sparkles } from 'lucide-react-native';
import { useEffect, useRef } from 'react';
import { AppState, Linking, Platform, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { color } from '@/brand';
import { isOlder, Problem, site, version } from '@/lib/api';
import { fromOutside } from '@/lib/links';
import { turnOnPush } from '@/lib/push';
import { SessionProvider, useSession } from '@/lib/session';
import { watch } from '@/lib/watch';
import { Button, Empty } from '@/ui/parts';
import { face } from '@/ui/text';
import { ToastProvider } from '@/ui/toast';

void SplashScreen.preventAutoHideAsync();
watch();
const cache = new QueryClient({ defaultOptions: { queries: { staleTime: 15_000, gcTime: 30 * 60_000, retry: (times, problem) => times < 2 && !(problem instanceof Problem && problem.status >= 400 && problem.status < 500) } } });
/* Back in the app, everything on the screen is read again, so it always agrees with the website. */
AppState.addEventListener('change', (now) => { if (Platform.OS !== 'web') focusManager.setFocused(now === 'active'); });

/** Behind a screen that a link opened are the tabs, so there is always a way back. */
export const unstable_settings = { initialRouteName: '(tabs)' };

export default function Root() {
    return <SafeAreaProvider><QueryClientProvider client={cache}><SessionProvider><ToastProvider><Door /></ToastProvider></SessionProvider></QueryClientProvider></SafeAreaProvider>;
}

function Door() {
    const { ready, locked, unlock, start, startProblem, close, signedIn, again } = useSession();
    useAlertPress(signedIn && !locked);
    useEffect(() => { if (ready) void SplashScreen.hideAsync(); }, [ready]);
    useEffect(() => { if (locked) void unlock(); }, [locked, unlock]);
    useEffect(() => { if (signedIn && !locked && start?.on.push) void turnOnPush(false).catch(() => undefined); }, [signedIn, locked, start?.on.push]);
    if (!ready) return null;
    if (locked) return <Full><Empty icon={Fingerprint} title="Is it you?" text="Use your face, your finger or the code of this phone." action={{ label: 'Open the app', onPress: () => void unlock() }} /><Button look="line" label="Sign in another way" onPress={() => void close()} style={{ marginHorizontal: 28 }} /></Full>;
    if (start && isOlder(version, start.oldest)) return <Full><Empty icon={Sparkles} title="There is a new version" text="This one is too old to be safe. Updating takes a minute." action={{ label: 'Update', onPress: () => void Linking.openURL(Platform.OS === 'ios' ? 'itms-apps://apps.apple.com/au/search?term=social%20real%20estate' : 'market://details?id=ai.socialrealestate.app') }} /></Full>;
    if (start && (!start.open || (signedIn && !start.mine))) return <Full><Empty icon={Sparkles} title="The app opens soon" text="Everything works on the website already." action={{ label: 'Open the website', onPress: () => void Linking.openURL(site) }} /></Full>;
    if (!start && startProblem) return <Full><Empty icon={Sparkles} title="We cannot reach Social Real Estate" text="Check your internet, and try again." action={{ label: 'Try again', onPress: again }} /></Full>;
    return (
        <Stack screenOptions={{ headerTintColor: color.ink, headerTitleStyle: { ...face(600), fontSize: 18 }, headerBackButtonDisplayMode: 'minimal', headerShadowVisible: false, headerStyle: { backgroundColor: color.surface }, contentStyle: { backgroundColor: color.canvas } }}>
            <Stack.Screen name="(tabs)" options={{ headerShown: false, title: 'Start' }} />
            <Stack.Screen name="home/[id]" options={{ title: '', headerTransparent: true, headerStyle: { backgroundColor: 'transparent' } }} />
            <Stack.Screen name="sign-in" options={{ title: 'Sign in', presentation: 'modal' }} />
            <Stack.Screen name="scan" options={{ title: 'Check in', presentation: 'modal' }} />
            <Stack.Screen name="book/[id]" options={{ title: 'Book a visit', presentation: 'modal' }} />
            <Stack.Screen name="ask/[id]" options={{ title: 'Ask the agent', presentation: 'modal' }} />
            <Stack.Screen name="open" options={{ title: '' }} />
            <Stack.Screen name="roles" options={{ title: 'My roles' }} />
            <Stack.Screen name="moments" options={{ title: 'Moments' }} />
            <Stack.Screen name="moment/[id]" options={{ title: 'Share it' }} />
            <Stack.Screen name="alerts" options={{ title: 'Alerts' }} />
            <Stack.Screen name="share" options={{ title: 'Share and earn' }} />
            <Stack.Screen name="post/[id]" options={{ title: 'Share this home' }} />
            <Stack.Screen name="sell/index" options={{ title: 'My home' }} />
            <Stack.Screen name="sell/[id]" options={{ title: 'My sale' }} />
            <Stack.Screen name="gift/[id]" options={{ title: 'Who it helps', presentation: 'modal' }} />
            <Stack.Screen name="early" options={{ title: 'Early Access' }} />
            <Stack.Screen name="offers" options={{ title: 'Offers' }} />
            <Stack.Screen name="offer/[id]" options={{ title: 'Offer' }} />
            <Stack.Screen name="group" options={{ title: 'My group' }} />
            <Stack.Screen name="payout" options={{ title: 'Move money to my bank' }} />
            <Stack.Screen name="payout-details" options={{ title: 'Tax and bank details' }} />
            <Stack.Screen name="wallet" options={{ title: 'My wallet' }} />
            <Stack.Screen name="rewards" options={{ title: 'My rewards' }} />
            <Stack.Screen name="call/[kind]" options={{ title: 'Book a call', presentation: 'modal' }} />
            <Stack.Screen name="my-assistant" options={{ title: 'My assistant' }} />
            <Stack.Screen name="ideas" options={{ title: 'Ideas' }} />
            <Stack.Screen name="assistant" options={{ title: 'Ask SRE' }} />
        </Stack>
    );
}

const Full = ({ children }: { children: React.ReactNode }) => <View style={{ flex: 1, justifyContent: 'center', backgroundColor: color.surface }}>{children}</View>;

/** Someone pressed an alert on their phone: open what it is about, also when the app was closed. */
function useAlertPress(open: boolean) {
    const router = useRouter();
    const done = useRef<string | null>(null);
    useEffect(() => {
        if (Platform.OS === 'web' || !open) return;
        const go = (press: Notifications.NotificationResponse | null) => {
            const id = press?.notification.request.identifier ?? null;
            if (!press || id === done.current) return;
            done.current = id;
            const link = press.notification.request.content.data?.link;
            const to = typeof link === 'string' ? fromOutside(link) : null;
            router.push((to ?? '/alerts') as Href);
        };
        go(Notifications.getLastNotificationResponse());
        const watch = Notifications.addNotificationResponseReceivedListener(go);
        return () => watch.remove();
    }, [open, router]);
}
