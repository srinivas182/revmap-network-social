import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { useState, type FormEvent } from 'react';
import { TestServer } from '@/layouts/test-server';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { TextField } from '@/ui/field';
import { OtherAccounts, type OtherAccount } from '@/ui/other-accounts';
import { RoleTiles, type RoleChoice } from '@/ui/role-tiles';
import { TextButton } from '@/ui/text-button';

type Props = { open: boolean; test: boolean; by: string | null; later: string | null; waiting: { role: string; name: string; email: string } | null; chosen: string | null; roles: RoleChoice[]; others: OtherAccount[]; with: With | null };
type With = { label: string; name: string; email: string; sure: boolean };

const Steps = ({ now }: { now: 1 | 2 | 3 }) => (
    <div className="mb-3"><p className="mb-1 text-sm font-medium text-ink-soft">Step {now} of 3</p><div aria-hidden className="grid grid-cols-3 gap-1.5">{[1, 2, 3].map((step) => <span key={step} className={`h-1.5 rounded-pill ${step <= now ? 'bg-action' : 'bg-line'}`} />)}</div></div>
);

export default function Join({ open, test, by, later, waiting, chosen, roles, others, with: from }: Props) {
    const [role, setRole] = useState<string | null>(roles.some((one) => one.key === chosen) ? chosen : null);
    const [step, setStep] = useState<1 | 2>(role ? 2 : 1);

    if (!open) return <WelcomeFrame title="Join" heading="Joining opens soon" text="We are getting ready. Please come back in a few days."><Link href="/" className="font-semibold text-action-dark hover:underline">Go to the home page</Link></WelcomeFrame>;
    if (waiting) return <Code email={waiting.email} test={test} />;
    if (step === 1 || !role) {
        return (
            <WelcomeFrame wide title="Join" heading="Join Now" text="What brings you here? Choose one to start. You can add more later.">
                <Steps now={1} />
                <RoleTiles compact roles={roles} chosen={role} onChoose={setRole} />
                <div data-dock className="sticky bottom-0 -mx-5 mt-3 flex items-center justify-between gap-4 border-t border-line bg-surface px-5 py-3 sm:static sm:mx-0 sm:border-0 sm:px-0 sm:pb-0 lg:pr-14">
                    <p className="max-sm:hidden">Already a member? <Link href="/login" className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Sign in</Link></p>
                    <Button disabled={!role} onClick={() => setStep(2)} className="min-h-12 px-9 text-lg max-sm:w-full">Continue</Button>
                </div>
                <p className="sm:hidden">Already a member? <Link href="/login" className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Sign in</Link></p>
            </WelcomeFrame>
        );
    }
    return <Details role={roles.find((one) => one.key === role) as RoleChoice} back={() => setStep(1)} test={test} by={by} later={later} others={others} from={from} />;
}

function Details({ role, back, test, by, later, others, from }: { role: RoleChoice; back: () => void; test: boolean; by: string | null; later: string | null; others: OtherAccount[]; from: With | null }) {
    const form = useForm({ role: role.key, name: from?.name ?? '', email: from?.email ?? '', agree: false });
    const submit = (event: FormEvent) => { event.preventDefault(); if (!form.data.agree) { form.setError('agree', 'Tick this first. Without it we cannot open an account.'); return; } form.post('/join'); };
    return (
        <WelcomeFrame title="Join" heading={`Join as ${/^[aeiou]/i.test(role.label) ? 'an' : 'a'} ${role.label.toLowerCase()}`} text="It is free and takes about a minute.">
            {test && <TestServer />}
            <Steps now={2} />
            {by && <p className="mb-3 rounded-control bg-action-soft px-4 py-2.5"><strong className="font-semibold">{by} invited you.</strong> They will see your first name and your role.{later && <button type="button" onClick={() => router.post('/join/by', {}, { preserveState: true, preserveScroll: true })} className="block min-h-11 font-medium text-action-dark underline">No, {later} invited me</button>}</p>}
            {from ? <p role="status" className="mb-3 rounded-control bg-good-soft px-4 py-2.5 font-medium">From your {from.label} account. Check it, then continue.</p> : others.length > 0 && <><OtherAccounts list={others} role={role.key} start="Join with" /><p className="my-2 flex items-center gap-4 text-ink-soft before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">or</p></>}
            <form onSubmit={submit} className="space-y-3">
                <TextField label="Full name" name="name" autoComplete="name" required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <TextField label="Email" type="email" name="email" autoComplete="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email ?? (form.errors as Record<string, string>).code} help={from?.sure && form.data.email.toLowerCase() === from.email ? 'No code needed.' : 'We send a code here. No password needed.'} />
                {role.checked && <Notice>Next you add your ABN{['agent', 'agency', 'buyers-agent', 'property-manager'].includes(role.key) ? ' and licence' : ''}. We email you when your dashboard opens.</Notice>}
                <div><label className="flex min-h-11 items-start gap-3 pt-1"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-5 shrink-0 accent-action" /><span>I agree to the <a href="/terms-and-conditions" target="_blank" className="font-medium text-action-dark underline">Terms of Use</a> and <a href="/privacy-policy" target="_blank" className="font-medium text-action-dark underline">Privacy Policy</a>.</span></label>{form.errors.agree && <p role="alert" className="font-medium text-bad">{form.errors.agree}</p>}</div>
                <Button type="submit" busy={form.processing} busyText="One moment" className="min-h-12 w-full text-lg">Continue</Button>
            </form>
            <TextButton onClick={back} className="mt-1"><ArrowLeft size={18} aria-hidden />Choose something else</TextButton>
        </WelcomeFrame>
    );
}

function Code({ email, test }: { email: string; test: boolean }) {
    const form = useForm({ code: '' });
    const send = (code: string) => { form.transform(() => ({ code })); form.post('/join/code', { onError: () => form.setData('code', '') }); };
    return (
        <WelcomeFrame title="Join" heading="Check your email" text={<>We sent a code to <strong className="font-semibold text-ink">{email}</strong>.</>}>
            {test && <TestServer />}
            <Steps now={3} />
            <form onSubmit={(event) => { event.preventDefault(); send(form.data.code); }} className="space-y-5">
                <CodeField value={form.data.code} onChange={(code) => form.setData('code', code)} onDone={send} error={form.errors.code} />
                <Button type="submit" busy={form.processing} busyText="Checking" className="min-h-12 w-full text-lg">Finish</Button>
            </form>
            <p className="mt-4 rounded-control bg-canvas px-4 py-3">Do you already have an account with this email? <Link href="/login" className="font-semibold text-action-dark underline">Sign in</Link>. You can add another role there.</p>
            <div className="mt-1 flex flex-wrap items-center justify-between gap-x-5"><TextButton onClick={() => router.post('/join/again')}>Send a new code</TextButton><TextButton onClick={() => router.post('/join/change')}><ArrowLeft size={18} aria-hidden />Change my email</TextButton></div>
        </WelcomeFrame>
    );
}
