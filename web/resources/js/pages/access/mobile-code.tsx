import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { CodeField } from '@/ui/code-field';
import { TextField } from '@/ui/field';

/** A code goes to the mobile, and the person types it here. After that the number is theirs. */
export function MobileCode({ phone, waiting, done }: { phone: string | null; waiting: string | null; done: () => void }) {
    const mobile = useForm({ phone: phone ?? '' });
    const code = useForm({ code: '' });
    const [again, setAgain] = useState(false);
    if (waiting && !again) return <><p className="mb-3">We sent a code to {waiting}.</p><CodeField value={code.data.code} onChange={(value) => code.setData('code', value)} onDone={(value) => { code.transform(() => ({ code: value })); code.post('/account/phone/code', { preserveScroll: true, onSuccess: done, onError: () => code.setData('code', '') }); }} error={code.errors.code} /><button type="button" onClick={() => setAgain(true)} className="mt-3 min-h-11 font-medium text-action-dark underline">Use another number</button></>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); mobile.post('/account/phone', { preserveScroll: true, onSuccess: () => setAgain(false) }); }}><TextField required label="Mobile" type="tel" autoComplete="tel" placeholder="0412 345 678" value={mobile.data.phone} onChange={(event) => mobile.setData('phone', event.target.value)} error={mobile.errors.phone ?? (mobile.errors as Record<string, string>).code} /><Button type="submit" busy={mobile.processing} className="w-full">Send me a code</Button></form>;
}
