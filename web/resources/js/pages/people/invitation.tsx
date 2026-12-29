import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { TextField } from '@/ui/field';

export default function Invitation({ token, invitation, signedInAs, other }: { other: string | null; token: string; invitation: { agency: string; role: string; email: string } | null; signedInAs: string | null }) {
    const form = useForm({ name: '', agree: false });
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    if (!invitation) return <WelcomeFrame title="Invitation" heading="This link no longer works" text="It was used, cancelled or is older than 7 days. Ask for a new one."><Link href="/login" className="font-semibold text-action-dark hover:underline">Sign in</Link></WelcomeFrame>;
    const mine = signedInAs?.toLowerCase() === invitation.email.toLowerCase();
    return (
        <WelcomeFrame title="Invitation" heading={`Join ${invitation.agency}`} text={`As ${invitation.role.toLowerCase()}, with ${invitation.email}.`}>
            {mine && other ? <div className="space-y-4"><Notice tone="warn">You work for {other} now. An agent works for one agency at a time. Leave {other} first, then open this link again. Your network, your people and your rewards stay with you.</Notice><Link href="/roles" className="flex min-h-13 w-full items-center justify-center rounded-control bg-action px-5 text-lg font-semibold text-white hover:bg-action-dark">Open My roles</Link></div>
                : mine ? <div className="space-y-4">{Object.values(errors)[0] && <Notice tone="bad">{Object.values(errors)[0]}</Notice>}<Button className="min-h-13 w-full text-lg" busy={busy} busyText="Joining" onClick={() => router.post(`/invite/${token}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Accept</Button></div>
                : signedInAs ? <div className="space-y-4"><Notice tone="warn">You are signed in as {signedInAs}. Sign out, then open the link again.</Notice><Button look="line" onClick={() => router.post('/sign-out')}>Sign out</Button></div>
                    : <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/invite/${token}`); }}>
                        <TextField required label="Full name" autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                        <label className="flex min-h-11 items-start gap-3 pt-2"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-5 shrink-0 accent-action" /><span>I agree to the <a href="/terms-and-conditions" target="_blank" className="font-medium text-action-dark underline">Terms of Use</a> and <a href="/privacy-policy" target="_blank" className="font-medium text-action-dark underline">Privacy Policy</a>.</span></label>
                        {form.errors.agree && <p role="alert" className="font-medium text-bad">Please agree to join.</p>}
                        <Button type="submit" busy={form.processing} className="min-h-13 w-full text-lg">Join the team</Button>
                    </form>}
        </WelcomeFrame>
    );
}
