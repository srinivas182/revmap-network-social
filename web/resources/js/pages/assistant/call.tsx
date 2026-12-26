import { router } from '@inertiajs/react';
import { CalendarPlus, Webcam } from '@/ui/icons';
import { useState } from 'react';
import { clockDay, clockSpan } from '@/lib/clock';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SiteShell } from '@/ui/public/site-shell';

type Props = { call: { token: string; name: string; with: string; about: string; phone: string | null; video: string | null; start: string; end: string; zone: string; isOff: boolean; isOver: boolean; reason: string | null } };

export default function Call({ call }: Props) {
    const [stopping, setStopping] = useState(false);
    const title = call.isOff ? 'This call is cancelled' : call.isOver ? 'This call is over' : `Your call is booked, ${call.name}`;
    return (
        <SiteShell title={title}>
            <div className="mx-auto w-full max-w-xl px-4 py-8">
                <h1 className="mb-4 text-3xl font-bold">{title}</h1>
                <Card>
                    <Badge tone={call.isOff ? 'bad' : call.isOver ? 'plain' : 'good'}>{call.isOff ? 'Cancelled' : call.isOver ? 'Over' : 'Booked'}</Badge>
                    <p className="mt-3 text-2xl font-bold">{clockDay(call.start, call.zone)}</p>
                    <p className="text-xl">{clockSpan(call.start, call.end, call.zone)}</p>
                    <p className="text-ink-soft">{call.zone.split('/')[1]?.replace('_', ' ')} time</p>
                    <p className="mt-3 text-lg"><strong>{call.with}</strong> {call.isOff ? 'will not call you.' : call.isOver ? 'had your number.' : call.video ? 'meets you by video.' : `calls you on ${call.phone}.`}</p>
                    <p className="text-ink-soft">{call.about}</p>
                    {call.video && !call.isOver && <a href={call.video} className="mt-4 flex min-h-13 items-center justify-center gap-2 rounded-control bg-action font-semibold text-white hover:bg-action-dark"><Webcam size={20} aria-hidden />Open the video call</a>}
                    {call.reason && <div className="mt-3"><Notice tone="warn">{call.reason}</Notice></div>}
                    {!call.isOff && !call.isOver && <div className="mt-5 grid grid-cols-2 gap-2.5"><a href={`/call/${call.token}/calendar.ics`} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><CalendarPlus size={18} aria-hidden />Calendar</a><Button look="line" className="min-h-12" onClick={() => setStopping(true)}>Cancel</Button></div>}
                    {(call.isOff || call.isOver) && <div className="mt-5 grid gap-2.5 sm:grid-cols-2"><ButtonLink href="/agents" look="line">Find an agent</ButtonLink><ButtonLink href="/search">See homes</ButtonLink></div>}
                </Card>
            </div>
            <Dialog title="Cancel this call?" open={stopping} onClose={() => setStopping(false)}><p>We tell them. You can book again any time.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setStopping(false)}>Keep it</Button><Button look="danger" onClick={() => router.post(`/call/${call.token}/cancel`, {}, { onSuccess: () => setStopping(false) })}>Cancel it</Button></div></Dialog>
        </SiteShell>
    );
}
