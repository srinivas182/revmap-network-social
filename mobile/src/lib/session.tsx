import { useQuery, useQueryClient } from '@tanstack/react-query';
import * as LocalAuthentication from 'expo-local-authentication';
import { createContext, use, useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState, Platform } from 'react-native';
import { call, useToken as setToken, whenSignedOut } from './api';
import { drop, read, write } from './keep';
import { forgetPush } from './push';
import type { Me, Start } from './types';

type Session = {
    ready: boolean; signedIn: boolean; locked: boolean; me: Me | null; start: Start | null; hasLock: boolean; startProblem: boolean;
    open: (token: string) => Promise<void>; close: () => Promise<void>; unlock: () => Promise<void>; setLock: (on: boolean) => Promise<boolean>; again: () => void;
};
const Context = createContext<Session | null>(null);
/** Away for longer than this, and the app asks who is there. */
const AWAY = 5 * 60_000;

export const askWho = async (why: string) => (await LocalAuthentication.authenticateAsync({ promptMessage: why, cancelLabel: 'Cancel' }).catch(() => ({ success: false }))).success;
export const canLock = async () => Platform.OS !== 'web' && (await LocalAuthentication.hasHardwareAsync()) && (await LocalAuthentication.isEnrolledAsync());

export function SessionProvider({ children }: { children: ReactNode }) {
    const cache = useQueryClient();
    const [ready, setReady] = useState(false);
    const [signedIn, setSignedIn] = useState(false);
    const [hasLock, setHasLock] = useState(false);
    const [locked, setLocked] = useState(false);
    const left = useRef<number | null>(null);

    const forget = useCallback(async () => {
        setToken(null);
        setSignedIn(false);
        setLocked(false);
        setHasLock(false);
        await Promise.all([drop('token'), drop('lock')]);
        cache.clear();
    }, [cache]);

    useEffect(() => {
        whenSignedOut(() => { void forget(); });
        void (async () => {
            const [token, lock] = await Promise.all([read('token'), read('lock')]);
            setToken(token);
            setSignedIn(token !== null);
            setHasLock(lock === 'on');
            setLocked(token !== null && lock === 'on');
            setReady(true);
        })();
    }, [forget]);

    useEffect(() => {
        const watch = AppState.addEventListener('change', (now) => {
            if (now === 'background') left.current = Date.now();
            if (now === 'active' && hasLock && left.current !== null && Date.now() - left.current > AWAY) setLocked(true);
            if (now === 'active') left.current = null;
        });
        return () => watch.remove();
    }, [hasLock]);

    const start = useQuery({ queryKey: ['start', signedIn], queryFn: () => call<Start>('/start'), enabled: ready, staleTime: 10 * 60_000 });
    const me = useQuery({ queryKey: ['me'], queryFn: () => call<Me>('/me'), enabled: ready && signedIn && !locked, staleTime: 60_000 });
    const { refetch: startAgain } = start;

    const value = useMemo<Session>(() => ({
        ready, signedIn, locked, hasLock, me: me.data ?? null, start: start.data ?? null, startProblem: start.isError,
        open: async (token) => { await write('token', token); setToken(token); cache.clear(); setSignedIn(true); },
        close: async () => { await forgetPush(); await call('/sign-out', { method: 'POST' }).catch(() => undefined); await forget(); },
        unlock: async () => { if (await askWho('Open Social Real Estate')) setLocked(false); },
        setLock: async (on) => {
            if (on && (!(await canLock()) || !(await askWho('Use this to open the app')))) return false;
            await (on ? write('lock', 'on') : drop('lock'));
            setHasLock(on);
            return true;
        },
        again: () => { void startAgain(); },
    }), [ready, signedIn, locked, hasLock, me.data, start.data, start.isError, cache, forget, startAgain]);
    return <Context value={value}>{children}</Context>;
}

export function useSession(): Session {
    const session = use(Context);
    if (!session) throw new Error('SessionProvider is missing.');
    return session;
}
