import { router } from '@inertiajs/react';
import { Laptop, ShieldCheck, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';

type Props = { token: string; device: { name: string; at: string | null; answer: 'yes' | 'no' | null; place: string | null } | null };

export default function WasThisYou({ token, device }: Props) {
    const [busy, setBusy] = useState<'yes' | 'no' | null>(null);
    const answer = (yes: boolean) => { setBusy(yes ? 'yes' : 'no'); router.post(`/was-this-you/${token}`, { yes }, { onFinish: () => setBusy(null) }); };
    if (!device) return <WelcomeFrame title="Was this you?" heading="This link is too old" text="It worked for 7 days. You can still see every device under Security."><ButtonLink href="/account/security" className="min-h-13 w-full">Open Security</ButtonLink></WelcomeFrame>;
    if (device.answer === 'no') return (
        <WelcomeFrame title="Your account is safe" heading="Your account is locked" text="We signed out every device and removed your password. SRE knows about it too.">
            <ol className="mb-6 space-y-3">{['If someone can read your email, change the password of your email first.', 'Sign in here with a code by email.', 'Set up a new way to sign in. A face or fingerprint is best.'].map((step, index) => <li key={step} className="flex gap-3"><span className="grid size-7 shrink-0 place-items-center rounded-full bg-action font-semibold text-white">{index + 1}</span><span className="pt-0.5">{step}</span></li>)}</ol>
            <ButtonLink href="/login" className="min-h-13 w-full text-lg">Sign in again</ButtonLink>
        </WelcomeFrame>
    );
    const Icon = /iPhone|Android|iPad/.test(device.name) ? Smartphone : Laptop;
    return (
        <WelcomeFrame title="Was this you?" heading={device.answer === 'yes' ? 'Thank you' : 'Was this you?'} text={device.answer === 'yes' ? 'There is nothing else to do.' : 'Someone signed in to your account.'}>
            <div className="mb-6 flex items-center gap-4 rounded-card border border-line p-4"><Icon size={30} aria-hidden className="shrink-0 text-action" /><div><p className="text-lg font-semibold">{device.name}</p><p className="text-ink-soft">{[device.at && formatDateTime(device.at), device.place].filter(Boolean).join(', ')}</p></div></div>
            {device.answer === 'yes' ? <><Notice tone="good"><span className="flex items-center gap-2"><ShieldCheck size={20} aria-hidden />You said that this was you.</span></Notice><Button look="line" className="mt-4 min-h-13 w-full" busy={busy === 'no'} onClick={() => answer(false)}>It was not me after all</Button></> : (
                <div className="grid grid-cols-2 gap-3">
                    <Button look="line" className="min-h-14 text-lg" busy={busy === 'yes'} disabled={busy !== null} onClick={() => answer(true)}>Yes, it was me</Button>
                    <Button look="danger" className="min-h-14 text-lg" busy={busy === 'no'} disabled={busy !== null} onClick={() => answer(false)}>No</Button>
                </div>
            )}
            {device.answer === null && <p className="mt-4 text-ink-soft">With No, we sign out every device and lock your account at once. You open it again with a code by email.</p>}
        </WelcomeFrame>
    );
}
