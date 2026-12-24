import { Link, router, useForm } from '@inertiajs/react';
import { Passkeys } from '@laravel/passkeys';
import { ArrowLeft, Fingerprint } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { usePasskeySupport } from '@/lib/passkey';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { SecretField, TextField } from '@/ui/field';
import { TextButton } from '@/ui/text-button';

type Now = { step: 'start' | 'email' | 'text' | 'password'; email?: string; sentTo?: string; second?: boolean; others?: string[] };
const other: Record<string, string> = { email: 'Send a code to my email', text: 'Send a code to my mobile', password: 'Use my password' };

export default function Login({ now }: { now: Now }) {
    return now.step === 'start' ? <Start /> : <Answer key={now.step} now={now} />;
}

function Start() {
    const form = useForm({ email: '' });
    const passkeys = usePasskeySupport();
    const [trying, setTrying] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const submit = (event: FormEvent) => { event.preventDefault(); form.post('/login'); };
    const usePasskey = async () => {
        setTrying(true);
        setProblem(null);
        try {
            const done = await Passkeys.verify({ remember: true });
            window.location.href = done.redirect ?? '/dashboard';
        } catch {
            setProblem('That did not work. Try again, or use your email below.');
            setTrying(false);
        }
    };
    return (
        <WelcomeFrame title="Sign in" heading="Sign in" text="Welcome back.">
            {passkeys && (
                <>
                    <Button onClick={usePasskey} busy={trying} busyText="Waiting for your device" className="min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>
                    {problem && <div className="mt-3"><Notice tone="warn">{problem}</Notice></div>}
                    <p className="my-5 flex items-center gap-4 text-ink-soft before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">or</p>
                </>
            )}
            <form onSubmit={submit} className="space-y-4">
                <TextField label="Email" type="email" name="email" autoComplete="username webauthn" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email ?? (form.errors as Record<string, string>).code} />
                <Button type="submit" look={passkeys ? 'line' : 'action'} busy={form.processing} className="min-h-13 w-full text-lg">Continue</Button>
            </form>
            <p className="mt-6 text-lg">New here? <Link href="/join" className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Join free</Link></p>
        </WelcomeFrame>
    );
}

function Answer({ now }: { now: Now }) {
    const form = useForm({ answer: '', remember: true });
    const password = now.step === 'password';
    const send = (answer: string) => { form.transform((data) => ({ ...data, answer })); form.post('/login/answer', { onError: () => form.setData('answer', '') }); };
    const submit = (event: FormEvent) => { event.preventDefault(); send(form.data.answer); };
    const error = form.errors.answer ?? (form.errors as Record<string, string>).code;
    return (
        <WelcomeFrame title="Sign in" heading={now.second ? 'One more step' : password ? 'Enter your password' : 'Check your email'} text={password ? (now.second ? 'Enter your password to keep your account safe.' : <>For <strong className="font-semibold text-ink">{now.email}</strong></>) : <>We sent a code to <strong className="font-semibold text-ink">{now.sentTo}</strong>.</>}>
            <form onSubmit={submit} className="space-y-5">
                {password
                    ? <SecretField label="Password" name="password" autoComplete="current-password" required value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={error} />
                    : <CodeField value={form.data.answer} onChange={(code) => form.setData('answer', code)} onDone={send} error={error} />}
                <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.remember} onChange={(event) => form.setData('remember', event.target.checked)} className="size-5 accent-action" />Keep me signed in on this device</label>
                <Button type="submit" busy={form.processing} busyText="Checking" className="min-h-13 w-full text-lg">Continue</Button>
            </form>
            <div className="mt-4 flex flex-col items-start">
                {!password && <TextButton onClick={() => router.post('/login/way', { way: now.step })}>Send a new code</TextButton>}
                {now.others?.map((way) => <TextButton key={way} onClick={() => router.post('/login/way', { way })}>{other[way]}</TextButton>)}
                <TextButton onClick={() => router.post('/login/restart')}><ArrowLeft size={18} aria-hidden />Use another email</TextButton>
            </div>
        </WelcomeFrame>
    );
}
