import { router, useForm } from '@inertiajs/react';
import { Fingerprint, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { addPasskey, usePasskeySupport } from '@/lib/passkey';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { SecretField } from '@/ui/field';
import { TextButton } from '@/ui/text-button';
import { AppSetup, startApp, type Setup } from './authenticator';

export default function Protect({ needed, email, team, app, setup }: { needed: boolean; email: string; team: boolean; app: boolean; setup: Setup | null }) {
    const supported = usePasskeySupport();
    const [choosePassword, setChoosePassword] = useState(false);
    const password = !team && (choosePassword || !supported);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const form = useForm({ password: '', first: true });
    const add = async () => {
        setBusy(true);
        const wrong = await addPasskey();
        if (wrong) { setProblem(wrong); setBusy(false); } else router.visit('/dashboard');
    };
    return (
        <WelcomeFrame title="Protect your account" heading="Protect your account" text={team ? 'You can open the accounts of other people, so a password is not enough. Add one of these.' : needed ? 'You work with other people’s homes, so your account needs a strong sign-in.' : 'Next time, sign in with a look or a touch.'}>
            <div className="space-y-4">
                {supported && <Button onClick={add} busy={busy} busyText="Waiting for your device" className="min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>}
                {problem && <Notice tone="warn">{problem}</Notice>}
                {app && (setup ? <AppSetup setup={setup} /> : <Button look={supported ? 'line' : 'action'} onClick={startApp} className="min-h-14 w-full text-lg"><Smartphone size={24} aria-hidden />Use an authenticator app</Button>)}
                {password ? (
                    <form onSubmit={(event) => { event.preventDefault(); form.put('/account/password'); }} className="space-y-4">
                        <input type="text" name="email" value={email} autoComplete="username" readOnly hidden />
                        <SecretField label="Choose a password" name="password" autoComplete="new-password" required minLength={12} help="12 characters or more. Three or four words work well." value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} />
                        <Button type="submit" look={supported ? 'line' : 'action'} busy={form.processing} className="min-h-13 w-full text-lg">Save password</Button>
                    </form>
                ) : !team && <TextButton onClick={() => setChoosePassword(true)}>Use a password instead</TextButton>}
                {!needed && <div><TextButton onClick={() => router.visit('/dashboard')}>Not now</TextButton></div>}
            </div>
        </WelcomeFrame>
    );
}
