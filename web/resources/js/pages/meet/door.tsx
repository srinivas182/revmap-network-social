import { useEffect, useState } from 'react';
import { clockDay, clockSpan } from '@/lib/clock';
import { Badge } from '@/ui/card';
import { Phone, Webcam } from '@/ui/icons';
import { SiteShell } from '@/ui/public/site-shell';

type Props = { room: { token: string; state: 'early' | 'open' | 'over' | 'off'; about: string; with: string; photo: string | null; phone: string | null; start: string; end: string; zone: string; isHost: boolean; isReady: boolean; isThere: boolean } };
const early = 15 * 60_000;
const minutes = (left: number) => { const all = Math.max(1, Math.ceil(left / 60_000)); const days = Math.floor(all / 1440); const hours = Math.floor((all % 1440) / 60); return days > 0 ? `${days} ${days === 1 ? 'day' : 'days'}${hours ? ` and ${hours} ${hours === 1 ? 'hour' : 'hours'}` : ''}` : hours > 0 ? `${hours} ${hours === 1 ? 'hour' : 'hours'} and ${all % 60} minutes` : `${all} ${all === 1 ? 'minute' : 'minutes'}`; };

export default function Door({ room }: Props) {
    const [left, setLeft] = useState<number | null>(null);
    // The clock of the device only counts down. The server decides if the door is open.
    useEffect(() => { const look = () => setLeft(new Date(room.start).getTime() - early - Date.now()); look(); const timer = setInterval(look, 20_000); return () => clearInterval(timer); }, [room.start]);
    const isOpen = room.state === 'open' || (room.state === 'early' && left !== null && left <= 0);
    const title = room.state === 'off' ? 'This video call is off' : room.state === 'over' ? 'This video call is over' : `Video call with ${room.with}`;
    return (
        <SiteShell title={title}>
            <div className="mx-auto w-full max-w-xl px-4 py-8">
                <div className="overflow-hidden rounded-card border border-line bg-surface shadow-lg">
                    <div className="relative grid min-h-52 place-content-center justify-items-center gap-3 overflow-hidden bg-[linear-gradient(135deg,#141a26,#0d6efd)] p-6 text-white">
                        <span aria-hidden className="absolute -top-14 -right-10 size-44 rounded-pill bg-[#1fa67a]/50" /><span aria-hidden className="absolute -bottom-16 -left-10 size-40 rounded-pill bg-[#f0a020]/50" />
                        {room.photo ? <img src={room.photo} alt="" className="relative size-24 rounded-pill border-4 border-white object-cover" /> : <span aria-hidden className="relative grid size-24 place-items-center rounded-pill border-4 border-white bg-white/15"><Webcam size={40} /></span>}
                        <p className="relative text-xl font-bold">{room.with}</p>
                    </div>
                    <div className="p-5 text-center sm:p-7">
                        <h1 className="text-2xl font-bold">{title}</h1>
                        <p className="mt-1 text-ink-soft">{room.about}</p>
                        <p className="mt-4 text-xl font-bold">{clockDay(room.start, room.zone)}</p>
                        <p className="text-lg">{clockSpan(room.start, room.end, room.zone)}</p>
                        <p className="text-ink-soft">{room.zone.split('/')[1]?.replace('_', ' ')} time</p>
                        {isOpen && room.isThere && <p className="mt-3"><Badge tone="good">{room.with} is there</Badge></p>}
                        {isOpen && <><a href={`/meet/${room.token}/join`} className="mt-5 flex min-h-14 w-full items-center justify-center gap-2.5 rounded-control bg-action text-lg font-semibold text-white hover:bg-action-dark"><Webcam size={22} aria-hidden />Join the video call</a><p className="mt-2 text-sm text-ink-soft">Your browser asks for your camera and microphone. Press Allow.</p></>}
                        {room.state === 'early' && !isOpen && <div className="mt-5 rounded-control bg-canvas p-4"><p className="font-semibold">{left === null ? 'The door opens 15 minutes before' : `The door opens in ${minutes(left)}`}</p><p className="text-ink-soft">Come back to this page then. The link stays the same.</p></div>}
                        {room.state === 'off' && <p className="mt-5 rounded-control bg-canvas p-4">It was cancelled or has another time. The newest email has the right link.</p>}
                        {room.phone && room.state !== 'over' && <a href={`tel:${room.phone.replace(/[^\d+]/g, '')}`} className="mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-control border border-line-strong font-semibold hover:bg-canvas"><Phone size={18} aria-hidden />{isOpen ? 'It does not work? Call' : 'Call'}</a>}
                    </div>
                </div>
            </div>
        </SiteShell>
    );
}
