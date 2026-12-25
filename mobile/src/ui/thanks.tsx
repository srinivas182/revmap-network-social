import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Award } from 'lucide-react-native';
import { useState } from 'react';
import { Share, View } from 'react-native';
import { color } from '@/brand';
import { call, site } from '@/lib/api';
import { fullDate } from '@/lib/format';
import type { Thank } from '@/lib/types';
import { Button, Chip, Half, Row, Sheet } from './parts';
import { Text } from './text';

export const creditWords = (credits: number) => `${credits} AI ${credits === 1 ? 'credit' : 'credits'}`;
export const shareThanks = (one: Thank) => void Share.share({ message: `${one.name ?? one.full} helped make Social Real Estate better\n${site}/thanks/${one.token}` });

/** Comes once, when something this person told us is live. */
export function ThanksSheet({ on }: { on: boolean }) {
    const cache = useQueryClient();
    const fresh = useQuery({ queryKey: ['thanked'], queryFn: () => call<{ thanks: Thank | null; wall: boolean }>('/ideas/thanks'), enabled: on, staleTime: 5 * 60_000 });
    const [closed, setClosed] = useState<number | null>(null);
    const one = fresh.data?.thanks ?? null;
    const seen = useMutation({ mutationFn: (id: number) => call(`/ideas/thanks/${id}/seen`, { method: 'POST' }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['thanked'] }) });
    if (!one || closed === one.id) return null;
    const close = () => { setClosed(one.id); seen.mutate(one.id); };
    return (
        <Sheet title={`Congratulations, ${one.full.split(' ')[0]}`} open onClose={close}>
            <View style={{ alignItems: 'center', gap: 10 }}><View style={{ width: 84, height: 84, borderRadius: 42, backgroundColor: color.warnSoft, alignItems: 'center', justifyContent: 'center' }}><Award size={44} color={color.warn} /></View>{one.credits > 0 && <Text kind="heading" tone="good">+{creditWords(one.credits)}</Text>}<Text kind="heading" style={{ textAlign: 'center' }}>{one.message}</Text><Text tone="inkSoft" style={{ textAlign: 'center' }}>What you told us is live since {fullDate(one.on)}.</Text></View>
            {fresh.data?.wall && <WallChoice one={one} done={(yes) => { setClosed(one.id); if (yes) shareThanks(one); }} />}
            <Button look="line" label={fresh.data?.wall ? 'I decide later' : 'Close'} onPress={close} />
        </Sheet>
    );
}

/** Nobody is on the wall before they say yes. */
export function WallChoice({ one, done }: { one: Thank; done: (yes: boolean) => void }) {
    const cache = useQueryClient();
    const [full, setFull] = useState(true);
    const say = useMutation({ mutationFn: (yes: boolean) => call(`/ideas/thanks/${one.id}/wall`, { method: 'POST', body: { yes, full } }), onSuccess: (_, yes) => { void cache.invalidateQueries({ queryKey: ['ideas'] }); void cache.invalidateQueries({ queryKey: ['thanked'] }); done(yes); } });
    return (
        <View style={{ backgroundColor: color.canvas, borderRadius: 14, padding: 14, gap: 11 }}>
            <View><Text weight={600}>May we put your name on our Recognition wall?</Text><Text tone="inkSoft">Everyone can see it. We never say what your idea was.</Text></View>
            {one.full !== one.short && <Row><Half><Chip wide="100%" label={one.full} on={full} onPress={() => setFull(true)} /></Half><Half><Chip wide="100%" label={one.short} on={!full} onPress={() => setFull(false)} /></Half></Row>}
            <Row><Half><Button look="line" label="No, thank you" onPress={() => say.mutate(false)} /></Half><Half><Button label="Yes, show it" busy={say.isPending} onPress={() => say.mutate(true)} /></Half></Row>
            {say.isError && <Text tone="bad">{say.error.message}</Text>}
        </View>
    );
}
