import { useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter, type Href } from 'expo-router';
import { useEffect, useRef } from 'react';
import { call } from '@/lib/api';
import { toApp } from '@/lib/links';
import { useSession } from '@/lib/session';
import { Gate } from '@/ui/gate';
import { Loading } from '@/ui/parts';
import { useToast } from '@/ui/toast';

export default function OpenScreen() { return <Gate why="Then you see what this link is about."><Inside /></Gate>; }

/** A link from an alert, an email or another app. It opens in the role that it is for, and nobody has to change it first. */
function Inside() {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const { me } = useSession();
    const { to = '/' } = useLocalSearchParams<{ to?: string }>();
    const done = useRef(false);
    const several = (me?.roles.length ?? 0) > 1;
    useEffect(() => {
        if (done.current) return;
        done.current = true;
        void (async () => {
            const answer = several ? await call<{ changed: boolean; message: string | null }>('/role/for', { method: 'POST', body: { path: to } }).catch(() => null) : null;
            if (answer?.changed) { toast(answer.message); await cache.invalidateQueries({ queryKey: ['me'] }); void cache.invalidateQueries(); }
            router.replace((toApp(to) ?? '/') as Href);
        })();
    }, [several, to, cache, router, toast]);
    return <Loading />;
}
