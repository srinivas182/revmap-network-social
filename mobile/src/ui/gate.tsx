import { useRouter } from 'expo-router';
import { LockKeyhole, UserRound } from 'lucide-react-native';
import type { ReactNode } from 'react';
import { Linking } from 'react-native';
import { useSession } from '@/lib/session';
import { Empty, Loading } from './parts';

/** Shows a screen to someone who has signed in, and says why to everyone else. */
export function Gate({ why, children }: { why: string; children: ReactNode }) {
    const router = useRouter();
    const { signedIn, me, start } = useSession();
    if (!signedIn) return <Empty icon={UserRound} title="Sign in first" text={why} action={{ label: 'Sign in', onPress: () => router.push('/sign-in') }} />;
    if (!me) return <Loading />;
    if (me.mustProtect) return <Empty icon={LockKeyhole} title="Protect your account first" text="Your work holds details of other people. Add a password or your face on the website. It takes a minute." action={{ label: 'Open the website', onPress: () => void Linking.openURL(start?.links.protect ?? '') }} />;
    return children;
}
