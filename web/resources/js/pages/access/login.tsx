import { Link, router, useForm } from '@inertiajs/react';
import { Passkeys } from '@laravel/passkeys';
import { ArrowLeft, Fingerprint } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { usePasskeySupport } from '@/lib/passkey';
import { solve, type Puzzle } from '@/lib/puzzle';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { SecretField, TextField } from '@/ui/field';
import { TextButton } from '@/ui/text-button';

type Step = 'start' | 'email' | 'text' | 'password' | 'app' | 'backup' | 'passkey';
type Now = { step: Step; email?: string; sentTo?: string; second?: boolean; others?: string[]; passkey?: boolean; trust?: number; puzzle: Puzzle | null };
const other: Record<string, string> = { email: 'Send a code to my email', text: 'Send a code to my mobile', password: 'Use my password', app: 'Use my authenticator app', backup: 'Use a backup code' };

export default function Login({ now, test }: { now: Now; test: boolean }) {
    return now.step === 'start' ? <Start now={now} test={test} /> : <Answer key={now.step} now={now} test={test} />;
}

const TestServer = () => <div className="mb-5"><Notice tone="warn">This is a test server. Test accounts use the code 123456.</Notice></div>;

function Start({ now, test }: { now: Now; test: boolean }) {
    const form = useForm({ email: '' });
    const [solving, setSolving] = useState(false);
    const passkeys = usePasskeySupport();
    const [trying, setTrying] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setSolving(true);
        const puzzle = await solve(now.puzzle);
        form.transform((data) => ({ ...data, puzzle }));
        form.post('/login', { onFinish: () => setSolving(false) });
    };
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
            {test && <TestServer />}
            {passkeys && (
                <>
                    <Button onClick={usePasskey} busy={trying} busyText="Waiting for your device" className="min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>
                    {problem && <div className="mt-3"><Notice tone="warn">{problem}</Notice></div>}
                    <p className="my-5 flex items-center gap-4 text-ink-soft before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">or</p>
                </>
            )}
            <form onSubmit={submit} className="space-y-4">
                <TextField label="Email" type="email" name="email" autoComplete="username webauthn" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email ?? (form.errors as Record<string, string>).code} />
                <Button type="submit" look={passkeys ? 'line' : 'action'} busy={form.processing || solving} className="min-h-13 w-full text-lg">Continue</Button>
            </form>
            <p className="mt-6 text-lg">New here? <Link href="/join" className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Join free</Link></p>
        </WelcomeFrame>
    );
}

const heads: Record<Step, string> = { start: '', email: 'Check your email', text: 'Check your phone', password: 'Enter your password', app: 'Open your authenticator app', backup: 'Enter a backup code', passkey: 'Use your face or fingerprint' };

function Answer({ now, test }: { now: Now; test: boolean }) {
    const form = useForm({ answer: '', remember: true, trust: false });
    const supported = usePasskeySupport();
    const [solving, setSolving] = useState(false);
    const [problem, setProblem] = useState(false);
    const typed = now.step === 'password' || now.step === 'backup';
    const send = async (answer: string) => {
        if (solving) return;
        setSolving(true);
        const puzzle = await solve(now.puzzle);
        form.transform((data) => ({ ...data, answer, puzzle }));
        form.post('/login/answer', { onError: () => form.setData('answer', ''), onFinish: () => setSolving(false) });
    };
    const submit = (event: FormEvent) => { event.preventDefault(); void send(form.data.answer); };
    const usePasskey = async () => {
        setProblem(false);
        try {
            const done = await Passkeys.verify({ remember: form.data.remember });
            window.location.href = done.redirect ?? '/dashboard';
        } catch { setProblem(true); }
    };
    const error = form.errors.answer ?? (form.errors as Record<string, string>).code;
    const text = now.step === 'password' ? (now.second ? 'This keeps your account safe.' : <>For <strong className="font-semibold text-ink">{now.email}</strong></>)
        : now.step === 'app' ? 'Type the six numbers for Social Real Estate.' : now.step === 'backup' ? 'One of the ten codes that you saved. Each works once.' : now.step === 'passkey' ? 'Your account asks for it, because you work with details of other people.'
            : <>We sent a code to <strong className="font-semibold text-ink">{now.sentTo}</strong>.</>;
    return (
        <WelcomeFrame title="Sign in" heading={heads[now.step]} text={text}>
            {test && <TestServer />}
            {now.second && <p className="mb-4 font-medium text-ink-soft">Step 2 of 2</p>}
            {now.passkey && supported && <Button onClick={usePasskey} look={now.step === 'passkey' ? 'action' : 'line'} className="mb-5 min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>}
            {problem && <div className="mb-4"><Notice tone="warn">That did not work. Try again, or use another way.</Notice></div>}
            {now.step === 'passkey' ? !supported && <Notice tone="warn">This device cannot do that. Sign in on the phone or computer where you set it up, then add an authenticator app or a password under Security.</Notice> : (
                <form onSubmit={submit} className="space-y-5">
                    {now.step === 'password' ? <SecretField label="Password" name="password" autoComplete="current-password" required value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={error} />
                        : now.step === 'backup' ? <TextField label="Backup code" name="backup" autoComplete="off" autoCapitalize="none" spellCheck={false} placeholder="abcde-12345" required value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={error} />
                            : <CodeField value={form.data.answer} onChange={(code) => form.setData('answer', code)} onDone={send} error={error} />}
                    <div>
                        <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.remember} onChange={(event) => form.setData('remember', event.target.checked)} className="size-5 shrink-0 accent-action" />Keep me signed in on this device</label>
                        {(now.trust ?? 0) > 0 && <label className="flex min-h-11 items-start gap-3 py-2.5"><input type="checkbox" checked={form.data.trust} onChange={(event) => form.setData('trust', event.target.checked)} className="mt-0.5 size-5 shrink-0 accent-action" /><span>Skip step 2 here for {now.trust} days<span className="block text-sm text-ink-soft">Only on your own device. Money and bank details always ask again.</span></span></label>}
                    </div>
                    <Button type="submit" busy={form.processing || solving} busyText="Checking" className="min-h-13 w-full text-lg">Continue</Button>
                </form>
            )}
            <div className="mt-4 flex flex-col items-start">
                {!typed && now.step !== 'app' && now.step !== 'passkey' && <TextButton onClick={() => router.post('/login/way', { way: now.step })}>Send a new code</TextButton>}
                {now.others?.map((way) => <TextButton key={way} onClick={() => router.post('/login/way', { way })}>{other[way]}</TextButton>)}
                <TextButton onClick={() => router.post('/login/restart')}><ArrowLeft size={18} aria-hidden />Use another email</TextButton>
            </div>
        </WelcomeFrame>
    );
}
