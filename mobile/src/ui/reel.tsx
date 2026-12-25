import { useMutation } from '@tanstack/react-query';
import { Clapperboard, Play } from 'lucide-react-native';
import { useEffect, useRef, useState } from 'react';
import { Linking } from 'react-native';
import { call } from '@/lib/api';
import { shareFile } from '@/lib/share';
import { Button, Card, Half, Notice, Row } from './parts';
import { Text } from './text';

type Answer = { state: 'ready' | 'making' | 'failed' | 'limit' | 'none'; link: string | null };

/** A short film from the real photos. The server makes it, and the phone shares or saves it. */
export function Reel({ src, body, name }: { src: string; body: Record<string, unknown>; name: string }) {
    const [now, setNow] = useState<Answer | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const tries = useRef(0);
    const send = useMutation({ mutationFn: (link: string) => shareFile(link, `${name}.mp4`, 'video/mp4') });
    useEffect(() => () => clearTimeout(timer.current), []);
    const ask = async () => {
        const answer = await call<Answer>(src, { method: 'POST', body }).catch((): Answer => ({ state: 'failed', link: null }));
        setNow(answer);
        if (answer.state === 'making' && tries.current++ < 60) timer.current = setTimeout(() => void ask(), 3000);
    };
    const start = () => { tries.current = 0; setNow({ state: 'making', link: null }); void ask(); };
    const link = now?.state === 'ready' ? now.link : null;
    return (
        <Card style={{ gap: 12 }}>
            <Text kind="heading">Reel</Text>
            {now?.state === 'failed' && <Notice tone="warn">The reel did not work. Please try again.</Notice>}
            {now?.state === 'limit' ? <Notice>You made many reels today. Please try again tomorrow.</Notice>
                : link ? <><Row><Half><Button look="line" icon={Play} label="Watch" onPress={() => void Linking.openURL(link)} /></Half><Half><Button label="Share or save" busy={send.isPending} onPress={() => send.mutate(link)} /></Half></Row><Text kind="small" tone="inkSoft">The music is ours, so you can post it anywhere. Paste your words and link beside it.</Text></>
                    : <><Button look="line" icon={Clapperboard} label={now?.state === 'making' ? 'Making your reel' : 'Make a reel'} busy={now?.state === 'making'} onPress={start} /><Text kind="small" tone="inkSoft">{now?.state === 'making' ? 'This takes about 20 seconds.' : 'A film of about 12 seconds, with your real photos and music.'}</Text></>}
            {send.isError && <Notice tone="bad">{send.error.message}</Notice>}
        </Card>
    );
}
