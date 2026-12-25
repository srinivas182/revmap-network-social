import { Clapperboard } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button } from './button';
import { Notice } from './card';

type Answer = { state: 'ready' | 'making' | 'failed' | 'limit' | 'none'; link: string | null };

/** A short film from the real photos. The server makes it, so any phone can show and save it. */
export function Reel({ src, body, name }: { src: string; body: Record<string, unknown>; name: string }) {
    const [now, setNow] = useState<Answer | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const tries = useRef(0);
    useEffect(() => () => clearTimeout(timer.current), []);
    const ask = async () => {
        const answer = (await postJson<Answer>(src, body)) ?? { state: 'failed' as const, link: null };
        setNow(answer);
        if (answer.state === 'making' && tries.current++ < 60) timer.current = setTimeout(() => void ask(), 3000);
    };
    const start = () => { tries.current = 0; setNow({ state: 'making', link: null }); void ask(); };
    const share = async (link: string) => {
        const file = await fetch(link).then((answer) => answer.blob()).then((blob) => new File([blob], `${name}.mp4`, { type: 'video/mp4' })).catch(() => null);
        if (file && navigator.canShare?.({ files: [file] })) await navigator.share({ files: [file] }).catch(() => undefined);
        else window.location.assign(link);
    };
    return (
        <div>
            <h3 className="mb-2 font-semibold">Reel</h3>
            {now?.state === 'ready' && now.link ? (
                <>
                    {/* eslint-disable-next-line jsx-a11y/media-has-caption -- music only, and every word is in the picture */}
                    <video src={now.link} controls playsInline preload="metadata" className="mx-auto max-h-[26rem] rounded-card border border-line bg-ink" aria-label="Your reel" />
                    <div className="mt-3 grid grid-cols-2 gap-2.5"><Button onClick={() => void share(now.link ?? '')}>Share</Button><a href={now.link} download={`${name}.mp4`} className="flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">Save</a></div>
                    <p className="mt-2 text-sm text-ink-soft">The real photos, with moving words. The music is ours, so you can post it anywhere. Paste your words and link beside it.</p>
                </>
            ) : (
                <>
                    {now?.state === 'failed' && <div className="mb-3"><Notice tone="warn">The reel did not work. Please try again.</Notice></div>}
                    {now?.state === 'limit' ? <Notice>You made many reels today. Please try again tomorrow.</Notice> : <Button look="line" className="w-full" busy={now?.state === 'making'} busyText="Making your reel" onClick={start}><Clapperboard size={18} aria-hidden />Make a reel</Button>}
                    <p role="status" className="mt-1.5 text-sm text-ink-soft">{now?.state === 'making' ? 'This takes about 20 seconds. You can post your words meanwhile.' : now?.state === 'limit' ? '' : 'A film of about 12 seconds for Instagram, Facebook and TikTok.'}</p>
                </>
            )}
        </div>
    );
}
