import { Link, router, useForm } from '@inertiajs/react';
import { Passkeys } from '@laravel/passkeys';
import { ArrowLeft, Fingerprint } from '@/ui/icons';
import { useState, type FormEvent } from 'react';
import { TestServer } from '@/layouts/test-server';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { usePasskeySupport } from '@/lib/passkey';
import { solve, type Puzzle } from '@/lib/puzzle';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { SecretField, TextField } from '@/ui/field';
import { OtherAccounts, type OtherAccount } from '@/ui/other-accounts';
import { TextButton } from '@/ui/text-button';

type Step = 'start' | 'email' | 'text' | 'password' | 'app' | 'backup' | 'passkey';
type Now = { step: Step; email?: string; sentTo?: string; second?: boolean; others?: string[]; passkey?: boolean; trust?: number; puzzle: Puzzle | null };
const other: Record<string, string> = { email: 'Send a code to my email', text: 'Send a code to my mobile', password: 'Use my password', app: 'Use my authenticator app', backup: 'Use a backup code' };

export default function Login({ now, test, others, problem }: { now: Now; test: boolean; others: OtherAccount[]; problem: string | null }) {
    return now.step === 'start' ? <Start now={now} test={test} others={others} wrong={problem} /> : <Answer key={now.step} now={now} test={test} />;
}


function Start({ now, test, others, wrong }: { now: Now; test: boolean; others: OtherAccount[]; wrong: string | null }) {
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
            setProblem('That did not work. Try again, or use your email above.');
            setTrying(false);
        }
    };
    return (
        <WelcomeFrame title="Login" heading="Member Login" text="Welcome back! Please sign in to your account">
            {test && <TestServer />}
            {wrong && <div className="mb-3"><Notice tone="warn">{wrong}</Notice></div>}
            <form onSubmit={submit} className="space-y-3.5">
                <TextField label="Email address" type="email" name="email" placeholder="Enter your email" autoComplete="username webauthn" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email ?? (form.errors as Record<string, string>).code} />
                <Button type="submit" busy={form.processing || solving} className="min-h-12 w-full text-lg">Continue</Button>
            </form>
            {(passkeys || others.length > 0) && (
                <>
                    <p className="my-3 flex items-center gap-4 text-ink-soft before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">or</p>
                    <OtherAccounts list={others} start="Sign in with" />
                    {passkeys && <Button look="line" onClick={usePasskey} busy={trying} busyText="Waiting for your device" className={`w-full ${others.length > 0 ? 'mt-2.5' : 'min-h-12'}`}><Fingerprint size={22} aria-hidden />Use face or fingerprint</Button>}
                    {problem && <div className="mt-3"><Notice tone="warn">{problem}</Notice></div>}
                </>
            )}
            <p className="mt-3 text-center text-ink-soft lg:border-t lg:border-line lg:pt-2">No account yet? <Link href="/join" className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Join Now</Link></p>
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
            {test && (now.step === 'email' || now.step === 'text') && <TestServer />}
            {now.second && <p className="mb-4 font-medium text-ink-soft">Step 2 of 2</p>}
            {now.passkey && supported && <Button onClick={usePasskey} look={now.step === 'passkey' ? 'action' : 'line'} className="mb-5 min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>}
            {problem && <div className="mb-4"><Notice tone="warn">That did not work. Try again, or use another way.</Notice></div>}
            {now.step === 'passkey' ? !supported && <Notice tone="warn">This device cannot do that. Sign in on the phone or computer where you set it up, then add an authenticator app or a password under Security.</Notice> : (
                <form onSubmit={submit} className="space-y-3">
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
            <div className="mt-1 flex flex-wrap items-center justify-between gap-x-5">
                {!typed && now.step !== 'app' && now.step !== 'passkey' && <TextButton onClick={() => router.post('/login/way', { way: now.step })}>Send a new code</TextButton>}
                {now.others?.map((way) => <TextButton key={way} onClick={() => router.post('/login/way', { way })}>{other[way]}</TextButton>)}
                <TextButton onClick={() => router.post('/login/restart')}><ArrowLeft size={18} aria-hidden />Use another email</TextButton>
            </div>
        </WelcomeFrame>
    );
}
