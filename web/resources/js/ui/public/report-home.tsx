import { Flag } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextArea } from '@/ui/text-area';

const wrong = [['fake', 'It is not a real home, or not theirs to sell'], ['wrong', 'The price or the facts are wrong'], ['gone', 'It is sold or rented already'], ['photos', 'The photos are not of this home'], ['unfair', 'It treats people unfairly'], ['other', 'Something else']] as const;

/** A quiet link at the end of a home. A person at SRE reads each report. */
export function ReportHome({ id }: { id: number }) {
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ why: '', words: '', company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [sent, setSent] = useState(false);
    const send = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        const answer = await sendForm(`/report/home/${id}`, form);
        setBusy(false);
        if (answer.ok) setSent(true); else setErrors(answer.errors);
    };
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className="inline-flex min-h-11 items-center gap-2 font-medium text-ink-soft hover:underline"><Flag size={18} aria-hidden />Report this home</button>
            <Dialog title="Report this home" open={open} onClose={() => setOpen(false)}>
                {sent ? <div role="status"><p>Thank you. A person at SRE looks at it.</p><Button className="mt-5 w-full" onClick={() => setOpen(false)}>Done</Button></div> : (
                    <form onSubmit={send} className="space-y-4">
                        <fieldset><legend className="mb-2 font-medium">What is wrong?</legend><div className="space-y-2">{wrong.map(([key, label]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft"><input type="radio" name="why" checked={form.why === key} onChange={() => setForm({ ...form, why: key })} className="size-5 shrink-0 accent-action" />{label}</label>)}</div>{errors.why && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.why}</p>}</fieldset>
                        <TextArea label="Tell us more" rows={2} maxLength={1000} value={form.words} onChange={(event) => setForm({ ...form, words: event.target.value })} error={errors.words} />
                        <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
                        {errors.form && <p role="alert" className="font-medium text-bad">{errors.form}</p>}
                        <p className="text-ink-soft">Did you pay someone? Call your bank at once.</p>
                        <Button type="submit" busy={busy} className="w-full">Send to SRE</Button>
                    </form>
                )}
            </Dialog>
        </>
    );
}
