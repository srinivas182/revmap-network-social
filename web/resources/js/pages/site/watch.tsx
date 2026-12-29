import { CirclePlay } from '@/ui/icons';
import { useState } from 'react';

export type Player = { frame: string | null; link: string } | null;

/** The other company's player loads only after a press, so it cannot follow people who do not watch. */
export function Watch({ player, label, picture, onPlay }: { player: Player; label: string; picture?: string; onPlay?: () => void }) {
    const [on, setOn] = useState(false);
    if (!player) return null;
    if (!player.frame) return <a href={player.link} onClick={onPlay} target="_blank" rel="noopener nofollow" className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas hover:text-ink"><CirclePlay size={20} aria-hidden />{label}</a>;
    if (on) return <iframe src={player.frame} title={label} allow="autoplay; fullscreen; picture-in-picture; xr-spatial-tracking" allowFullScreen className="aspect-video w-full rounded-card" />;
    return <button type="button" onClick={() => { onPlay?.(); setOn(true); }} className="relative block aspect-video w-full overflow-hidden rounded-card bg-strip">{picture && <img src={picture} alt="" loading="lazy" className="size-full object-cover opacity-80" />}<span className="absolute inset-0 grid place-content-center justify-items-center gap-2 font-semibold text-white [text-shadow:0_1px_6px_#000]"><CirclePlay size={64} aria-hidden />{label}</span></button>;
}
