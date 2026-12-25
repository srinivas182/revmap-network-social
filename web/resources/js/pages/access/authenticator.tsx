import { router, useForm } from '@inertiajs/react';
import { Copy, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { renderSVG } from 'uqr';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CodeField } from '@/ui/code-field';
import { TextButton } from '@/ui/text-button';

export type Setup = { secret: string; link: string };

/** Scan, type the code, done. On the phone itself there is nothing to scan, so a button opens the app. */
export function AppSetup({ setup, onDone }: { setup: Setup; onDone?: () => void }) {
    const form = useForm({ code: '' });
    const [shown, setShown] = useState(false);
    const send = (code: string) => { form.transform(() => ({ code })); form.post('/account/authenticator/code', { preserveScroll: true, onSuccess: onDone, onError: () => form.setData('code', '') }); };
    return (
        <div className="space-y-5">
            <div>
                <p><strong>1.</strong> Open Google Authenticator, Microsoft Authenticator or your password manager, and scan this.</p>
                <div className="mt-3 grid justify-items-center gap-2 rounded-card border border-line bg-white p-4">
                    <div role="img" aria-label="QR code for your authenticator app" className="size-44 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: renderSVG(setup.link, { border: 1 }) }} />
                    <a href={setup.link} className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">Open the app on this phone</a>
                    {shown ? <p className="text-center font-mono text-sm break-all">{setup.secret.match(/.{1,4}/g)?.join(' ')}</p> : <TextButton onClick={() => setShown(true)}>I cannot scan it</TextButton>}
                </div>
            </div>
            <div><p className="mb-3"><strong>2.</strong> Type the six numbers that the app shows.</p><CodeField value={form.data.code} onChange={(code) => form.setData('code', code)} onDone={send} error={form.errors.code} /></div>
        </div>
    );
}

export const startApp = () => router.post('/account/authenticator', {}, { preserveScroll: true });

/** Shown once. After that we only have their fingerprints. */
export function BackupCodes({ codes, onClose }: { codes: string[]; onClose: () => void }) {
    const [copied, setCopied] = useState(false);
    const text = `Social Real Estate backup codes\nEach code works once.\n\n${codes.join('\n')}\n`;
    const copy = () => void navigator.clipboard.writeText(text).then(() => setCopied(true));
    const save = () => {
        const link = document.createElement('a');
        link.href = `data:text/plain;charset=utf-8,${encodeURIComponent(text)}`;
        link.download = 'social-real-estate-backup-codes.txt';
        link.click();
    };
    return (
        <div className="space-y-4">
            <Notice tone="warn">We show these once. Keep them where a thief of your phone cannot find them.</Notice>
            <ol className="grid grid-cols-2 gap-2 font-mono text-lg">{codes.map((code) => <li key={code} className="rounded-control bg-canvas px-3 py-2 text-center">{code}</li>)}</ol>
            <div className="grid grid-cols-3 gap-2.5">
                <Button look="line" className="px-2" onClick={copy}><Copy size={18} aria-hidden />{copied ? 'Copied' : 'Copy'}</Button>
                <Button look="line" className="px-2" onClick={save}><Download size={18} aria-hidden />Save</Button>
                <Button look="line" className="px-2" onClick={() => window.print()}><Printer size={18} aria-hidden />Print</Button>
            </div>
            <Button className="w-full" onClick={onClose}>I have saved them</Button>
        </div>
    );
}
