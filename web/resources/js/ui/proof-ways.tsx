import { Passkeys } from '@laravel/passkeys';
import { useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { SecretField } from '@/ui/field';
import { Fingerprint } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';

export type Ways = { email: string; hasPassword: boolean; hasPasskey: boolean; hasApp: boolean; canEmail: boolean };

/** Proves once more who is here: a face, a password, the app, or a code by email. */
export function ProofWays({ email, hasPassword, hasPasskey, hasApp, canEmail, onDone }: Ways & { onDone: () => void }) {
    const [way, setWay] = useState<'password' | 'email' | 'app' | null>(hasPasskey ? null : hasApp ? 'app' : hasPassword ? 'password' : 'email');
    const [sent, setSent] = useState(false);
    const [busy, setBusy] = useState(false);
    const [answer, setAnswer] = useState('');
    const [problem, setProblem] = useState('');
    const choose = (next: typeof way) => { setWay(next); setAnswer(''); setProblem(''); };
    const send = async (typed: string) => {
        setBusy(true);
        const back = await sendForm('/account/confirm', { way: way ?? 'password', answer: typed });
        setBusy(false);
        if (back.ok) { onDone(); return; }
        setProblem(back.errors.answer ?? back.errors.form ?? 'That is not right. Please try again.');
        setAnswer('');
    };
    const mail = async () => {
        setBusy(true);
        const back = await sendForm('/account/confirm/send', {});
        setBusy(false);
        if (back.ok) { setSent(true); setProblem(''); } else setProblem(Object.values(back.errors)[0] ?? 'That did not work. Please try again.');
    };
    const usePasskey = async () => {
        try {
            await Passkeys.verify({ routes: { options: '/passkeys/confirm/options', submit: '/passkeys/confirm' } });
            onDone();
        } catch { setProblem('That did not work. Try again or use another way.'); }
    };
    return (
        <div className="space-y-4">
            {hasPasskey && <Button onClick={usePasskey} className="min-h-14 w-full text-lg"><Fingerprint size={24} aria-hidden />Use face or fingerprint</Button>}
            {problem && (way === null || (way === 'email' && !sent)) && <Notice tone="warn">{problem}</Notice>}
            {way === 'password' && <form onSubmit={(event) => { event.preventDefault(); void send(answer); }} className="space-y-4"><SecretField label="Password" autoComplete="current-password" required value={answer} onChange={(event) => setAnswer(event.target.value)} error={problem || undefined} /><Button type="submit" busy={busy} className="min-h-13 w-full">Continue</Button></form>}
            {way === 'app' && <CodeField label="Code from your authenticator app" value={answer} onChange={setAnswer} onDone={(code) => void send(code)} error={problem || undefined} />}
            {way === 'email' && (sent ? <><p>We sent a code to {email}.</p><CodeField value={answer} onChange={setAnswer} onDone={(code) => void send(code)} error={problem || undefined} /></>
                : <Button busy={busy} className="min-h-13 w-full" onClick={() => void mail()}>Send a code to {email}</Button>)}
            <div className="flex flex-col items-start">
                {hasApp && way !== 'app' && <TextButton onClick={() => choose('app')}>Use my authenticator app</TextButton>}
                {hasPassword && way !== 'password' && <TextButton onClick={() => choose('password')}>Use my password</TextButton>}
                {canEmail && way !== 'email' && <TextButton onClick={() => choose('email')}>Send a code to my email</TextButton>}
            </div>
        </div>
    );
}
