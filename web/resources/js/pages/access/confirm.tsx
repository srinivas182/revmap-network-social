import { router, useForm } from '@inertiajs/react';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint } from '@/ui/icons';
import { useState } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { SecretField } from '@/ui/field';
import { TextButton } from '@/ui/text-button';

export default function Confirm({ email, hasPassword, hasPasskey, hasApp, canEmail }: { email: string; hasPassword: boolean; hasPasskey: boolean; hasApp: boolean; canEmail: boolean }) {
    const [way, setWay] = useState<'password' | 'email' | 'app' | null>(hasPasskey ? null : hasApp ? 'app' : hasPassword ? 'password' : 'email');
    const [sent, setSent] = useState(false);
    const [problem, setProblem] = useState(false);
    const form = useForm({ way: way ?? 'password', answer: '' });
    const send = (answer: string) => { form.transform(() => ({ way: way ?? 'password', answer })); form.post('/account/confirm', { onError: () => form.setData('answer', '') }); };
    const usePasskey = async () => {
        try {
            await Passkeys.verify({ routes: { options: '/passkeys/confirm/options', submit: '/passkeys/confirm' } });
            router.visit('/account/confirm?done=1');
        } catch { setProblem(true); }
    };
    return (
        <WelcomeFrame title="Confirm it is you" heading="Confirm it is you" text="We ask this before money, bank details and changes to your sign-in.">
            <div className="space-y-4">
                {hasPasskey && <Button onClick={usePasskey} className="min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>}
                {problem && <Notice tone="warn">That did not work. Try again or use another way.</Notice>}
                {way === 'password' && <form onSubmit={(event) => { event.preventDefault(); send(form.data.answer); }} className="space-y-4"><SecretField label="Password" autoComplete="current-password" required value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} /><Button type="submit" busy={form.processing} className="min-h-13 w-full">Continue</Button></form>}
                {way === 'app' && <CodeField label="Code from your authenticator app" value={form.data.answer} onChange={(code) => form.setData('answer', code)} onDone={send} error={form.errors.answer} />}
                {way === 'email' && (sent ? <CodeField value={form.data.answer} onChange={(code) => form.setData('answer', code)} onDone={send} error={form.errors.answer} />
                    : <Button className="min-h-13 w-full" onClick={() => router.post('/account/confirm/send', {}, { onSuccess: () => setSent(true) })}>Send a code to {email}</Button>)}
                <div className="flex flex-col items-start">
                    {hasApp && way !== 'app' && <TextButton onClick={() => setWay('app')}>Use my authenticator app</TextButton>}
                    {hasPassword && way !== 'password' && <TextButton onClick={() => setWay('password')}>Use my password</TextButton>}
                    {canEmail && way !== 'email' && <TextButton onClick={() => setWay('email')}>Send a code to my email</TextButton>}
                </div>
            </div>
        </WelcomeFrame>
    );
}
