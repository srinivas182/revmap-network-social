import { router } from '@inertiajs/react';
import { useState } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button, ButtonLink } from '@/ui/button';

/** For someone whom a seller or a buyer wants to tell. Nothing is sent before a yes. */
export default function FriendAsked({ token, from, said }: { token: string; from: string; said: 'yes' | 'no' | null }) {
    const [busy, setBusy] = useState<boolean | null>(null);
    const answer = (yes: boolean) => { setBusy(yes); router.post(`/campaigns/friend/${token}`, { yes }, { onFinish: () => setBusy(null) }); };
    if (said === null) return <WelcomeFrame title="News from a friend" heading={`News from ${from}`} text="Four short emails at most. You can stop them in each one."><div className="grid gap-3"><Button className="min-h-13 w-full" busy={busy === true} busyText="One moment" onClick={() => answer(true)}>Yes, tell me</Button><Button look="line" className="min-h-13 w-full" busy={busy === false} busyText="One moment" onClick={() => answer(false)}>No, thank you</Button></div></WelcomeFrame>;
    return <WelcomeFrame title="Thank you" heading={said === 'yes' ? 'Thank you' : 'No emails for you'} text={said === 'yes' ? `You hear from ${from} when there is news.` : 'Nobody here writes to you about this again.'}><div className="grid gap-3"><ButtonLink href="/" className="min-h-13 w-full">Have a look at homes</ButtonLink><Button look="line" className="min-h-13 w-full" busy={busy !== null} busyText="One moment" onClick={() => answer(said === 'no')}>{said === 'yes' ? 'I changed my mind' : 'Tell me after all'}</Button></div></WelcomeFrame>;
}
