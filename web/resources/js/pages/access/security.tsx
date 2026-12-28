import { Head, Link, router, useForm } from '@inertiajs/react';
import { Fingerprint, Laptop, Smartphone, Trash2 } from '@/ui/icons';
import { useState } from 'react';
import { formatDate, formatDateTime } from '@/lib/format';
import { addPasskey } from '@/lib/passkey';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { Dialog } from '@/ui/dialog';
import { SecretField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { AppSetup, BackupCodes, startApp, type Setup } from './authenticator';

type Props = {
    passkeys: { id: number; name: string; usedAt: string | null; addedAt: string | null }[]; hasPassword: boolean; others: { key: string; label: string; since: string | null }[]; phone: string | null; phoneVerified: boolean; canText: boolean;
    twoStep: boolean; twoStepNeeded: boolean; phoneWaiting: string | null; devices: { id: string; name: string; seenAt: string; here: boolean; trusted: string | null; answer: 'yes' | 'no' | null }[];
    app: { open: boolean; since: string | null; left: number; setup: Setup | null; codes: string[] | null };
};

export default function Security(props: Props) {
    const { passkeys, hasPassword, others, phone, phoneVerified, canText, twoStep, twoStepNeeded, phoneWaiting, devices, app } = props;
    const [open, setOpen] = useState<'password' | 'phone' | 'app' | null>(null);
    const [codes, setCodes] = useState(app.codes);
    const [last, setLast] = useState(app.codes);
    if (app.codes !== last) { setLast(app.codes); if (app.codes) setCodes(app.codes); }
    const [problem, setProblem] = useState<string | null>(null);
    const [remove, setRemove] = useState(false);
    const password = useForm({ password: '' });
    const mobile = useForm({ phone: phone ?? '' });
    const code = useForm({ code: '' });
    const strong = passkeys.length > 0 || app.since !== null || (hasPassword && twoStep);
    const add = async () => {
        const wrong = await addPasskey();
        setProblem(wrong);
        if (wrong?.startsWith('Please')) router.visit('/account/confirm'); else router.reload();
    };
    const line = 'flex items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0';
    return (
        <>
            <Head title="Security" />
            <PageTitle title={strong ? 'Your account is well protected' : 'Make your account safer'}>How you sign in, and where you are signed in now.</PageTitle>
            <KpiGrid items={[
                { label: 'Protection', value: strong ? 'Strong' : 'Fair', note: strong ? 'Nothing to do' : 'Add face or fingerprint', tone: strong ? 'good' : 'warn' },
                { label: 'Face or fingerprint', value: String(passkeys.length), note: passkeys.length ? 'Devices set up' : 'Not set up', tone: passkeys.length ? 'good' : 'plain' },
                { label: 'Second step', value: twoStep ? 'On' : 'Off', note: twoStepNeeded ? 'Needed for your role' : 'Your choice', tone: twoStep ? 'good' : 'plain' },
                ...(app.open ? [{ label: 'Backup codes', value: String(app.left), note: app.left === 0 ? 'Not made yet' : app.left < 4 ? 'Make new ones soon' : 'Left to use', tone: app.left === 0 ? 'plain' as const : app.left < 4 ? 'warn' as const : 'good' as const }] : []),
                { label: 'Signed in', value: String(devices.length), note: devices.length === 1 ? 'Device' : 'Devices', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-2 lg:gap-5">
                <div className="grid content-start gap-4 lg:gap-5">
                    <Card title="Face or fingerprint">
                        {passkeys.length === 0 ? <Empty title="The easiest way to sign in">No password to remember, and nobody can trick you out of it.</Empty> : (
                            <ul>{passkeys.map((key) => <li key={key.id} className={line}><Fingerprint size={22} aria-hidden className="text-action" /><div className="min-w-0 flex-1"><p className="font-semibold">{key.name}</p><p className="text-ink-soft">{key.usedAt ? `Used ${formatDateTime(key.usedAt)}` : key.addedAt ? `Added ${formatDateTime(key.addedAt)}` : ''}</p></div><button type="button" aria-label={`Remove ${key.name}`} onClick={() => router.delete(`/user/passkeys/${key.id}`, { preserveScroll: true, onFinish: () => router.reload() })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas hover:text-bad"><Trash2 size={20} aria-hidden /></button></li>)}</ul>
                        )}
                        {problem && <p role="alert" className="mt-3 font-medium text-bad">{problem}</p>}
                        <Button onClick={add} className="mt-4 w-full">Add this device</Button>
                    </Card>
                    <Card title="Other ways to sign in">
                        <ul>
                            <li className={line}><div><p className="font-semibold">Email code</p><p className="text-ink-soft">Always ready</p></div><Badge tone="good">On</Badge></li>
                            {others.map((one) => <li key={one.key} className={line}><div><p className="font-semibold">{one.label}</p><p className="text-ink-soft">{one.since ? `Added ${formatDateTime(one.since)}` : 'On'}</p></div><Button look="line" aria-label={`Remove ${one.label}`} onClick={() => router.delete(`/account/other-accounts/${one.key}`, { preserveScroll: true })}>Remove</Button></li>)}
                            {app.open && <li className={line}><div><p className="font-semibold">Authenticator app</p><p className="text-ink-soft">{app.since ? `Added ${formatDateTime(app.since)}` : 'Works without a signal'}</p></div>{app.since ? <Button look="line" onClick={() => setRemove(true)}>Remove</Button> : <Button look="line" onClick={() => { startApp(); setOpen('app'); }}>Add</Button>}</li>}
                            {app.open && <li className={line}><div><p className="font-semibold">Backup codes</p><p className="text-ink-soft">For the day you lose your phone</p></div><Button look="line" onClick={() => router.post('/account/backup-codes', {}, { preserveScroll: true })}>{app.left > 0 ? 'New ones' : 'Make'}</Button></li>}
                            <li className={line}><div><p className="font-semibold">Password</p><p className="text-ink-soft">{hasPassword ? 'Saved' : 'Not set'}</p></div><Button look="line" onClick={() => setOpen('password')}>{hasPassword ? 'Change' : 'Add'}</Button></li>
                            {canText && <li className={line}><div><p className="font-semibold">Mobile code</p><p className="text-ink-soft">{phoneVerified ? `Ends in ${phone?.slice(-3)}` : 'Not set'}</p></div><Button look="line" onClick={() => setOpen('phone')}>{phoneVerified ? 'Change' : 'Add'}</Button></li>}
                            <li className={line}><div><p className="font-semibold">Second step</p><p className="text-ink-soft">{twoStepNeeded ? 'Needed for your role' : 'Ask for a second proof each time'}</p></div><Toggle on={twoStep} disabled={twoStepNeeded} label="Second step" onChange={(on) => router.put('/account/two-step', { on }, { preserveScroll: true })} /></li>
                        </ul>
                    </Card>
                </div>
                <Card title="Where you are signed in" className="self-start">
                    <ul>{devices.map((device) => {
                        const Icon = /iPhone|Android|iPad/.test(device.name) ? Smartphone : Laptop;
                        return <li key={device.id} className={line}><Icon size={22} aria-hidden className="text-ink-soft" /><div className="min-w-0 flex-1"><p className="font-semibold">{device.name}</p><p className="text-ink-soft">{formatDateTime(device.seenAt)}</p>{device.trusted && <p className="text-sm font-medium text-good">Trusted until {formatDate(device.trusted.slice(0, 10))}</p>}</div>{device.here ? <Badge tone="info">This one</Badge> : <Button look="line" onClick={() => router.delete(`/account/devices/${device.id}`, { preserveScroll: true })}>Sign out</Button>}</li>;
                    })}</ul>
                    {devices.length > 1 && <Button look="line" className="mt-4 w-full" onClick={() => router.delete('/account/devices', { preserveScroll: true })}>Sign out everywhere else</Button>}
                </Card>
            </div>
            <p className="mt-6"><Link href="/close-account" className="inline-flex min-h-11 items-center font-medium text-bad underline">Close my account</Link></p>
            <Dialog title={hasPassword ? 'Change password' : 'Add a password'} open={open === 'password'} onClose={() => setOpen(null)}>
                <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); password.put('/account/password', { preserveScroll: true, onSuccess: () => { password.reset(); setOpen(null); } }); }}>
                    <SecretField label="New password" autoComplete="new-password" minLength={12} required help="12 characters or more. Three or four words work well." value={password.data.password} onChange={(event) => password.setData('password', event.target.value)} error={password.errors.password} />
                    <Button type="submit" busy={password.processing} className="w-full">Save</Button>
                </form>
            </Dialog>
            <Dialog title="Add an authenticator app" open={open === 'app' && app.setup !== null} onClose={() => setOpen(null)}>{app.setup && <AppSetup setup={app.setup} onDone={() => setOpen(null)} />}</Dialog>
            <Dialog title="Remove the authenticator app?" open={remove} onClose={() => setRemove(false)}><p>Then your second step is a password or a code. Nobody else can sign in because of this.</p><div className="mt-5 grid grid-cols-2 gap-3"><Button look="line" onClick={() => setRemove(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete('/account/authenticator', { preserveScroll: true, onFinish: () => setRemove(false) })}>Remove</Button></div></Dialog>
            <Dialog title="Your ten backup codes" open={codes !== null} onClose={() => setCodes(null)}>{codes && <BackupCodes codes={codes} onClose={() => setCodes(null)} />}</Dialog>
            <Dialog title="Your mobile" open={open === 'phone'} onClose={() => setOpen(null)}>
                {phoneWaiting ? <CodeField value={code.data.code} onChange={(value) => code.setData('code', value)} onDone={(value) => { code.transform(() => ({ code: value })); code.post('/account/phone/code', { preserveScroll: true, onSuccess: () => setOpen(null), onError: () => code.setData('code', '') }); }} error={code.errors.code} />
                    : <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); mobile.post('/account/phone', { preserveScroll: true }); }}><TextField required label="Mobile" type="tel" autoComplete="tel" placeholder="0412 345 678" value={mobile.data.phone} onChange={(event) => mobile.setData('phone', event.target.value)} error={mobile.errors.phone ?? (mobile.errors as Record<string, string>).code} /><Button type="submit" busy={mobile.processing} className="w-full">Send me a code</Button></form>}
            </Dialog>
        </>
    );
}
