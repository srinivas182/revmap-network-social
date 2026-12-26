import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { TextField, Toggle } from '@/ui/field';
import { TextArea } from '@/ui/text-area';

export type Mail = { key: string; name: string; when: string; who: string; icon: string; people: number; sent: number; opened: number; on: boolean; byAgency: boolean; own: string | null; subject: string; title: string; lines: string[]; button: string | null };
export type Group = { key: string; title: string; words: string; mails: Mail[] };
export type From = { name: string; reply: string | null; company: string; abn: string | null; logo: string | null; colour: string; signature: { name: string; title: string; phone: string | null; photo: string | null; closing: string } | null };

/** One email: how it looks on the right, and the few things to choose on the left. The words themselves stay as they are. */
export function One({ mail, from, problem, put }: { mail: Mail; from: From; problem: string | null; put: (value: boolean) => void }) {
    const [own, setOwn] = useState(mail.own ?? '');
    const [said, setSaid] = useState<{ good: boolean; text: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const test = async () => {
        setBusy(true); setSaid(null);
        const sent = await sendForm<{ text: string }>(`/campaigns/${mail.key}/test`, { own });
        setBusy(false);
        setSaid(sent.ok ? { good: true, text: sent.answer.text } : { good: false, text: Object.values(sent.errors)[0] ?? 'That did not work.' });
    };
    const isOn = mail.on || mail.byAgency;
    return (
        <div className="grid gap-6 lg:grid-cols-[1fr_1.35fr] lg:items-start">
            <div className="grid gap-5">
                <div className={`flex items-center justify-between gap-3 rounded-2xl px-4 py-3 ${isOn ? 'bg-good-soft' : 'bg-canvas'}`}><span><strong className="block">{mail.byAgency ? 'On for the whole agency' : mail.on ? 'On' : 'Off'}</strong><span className="text-sm text-ink-soft">{isOn ? 'Goes by itself' : 'Nothing is sent'}</span></span>{!mail.byAgency && <Toggle on={mail.on} label={mail.name} disabled={problem !== null && !mail.on} onChange={put} />}</div>
                <dl className="grid gap-3">{([['When', `${mail.when}, from 9 am`], ['Who', `${mail.who}. ${formatNumber(mail.people)} now.`], ['Not to', 'People who said no, or never said yes']] as const).map(([label, value]) => <div key={label}><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-medium">{value}</dd></div>)}</dl>
                <TextArea label="A line of your own" rows={3} maxLength={200} help="Only if you like. The other words are ready." value={own} onChange={(event) => { setOwn(event.target.value); setSaid(null); }} />
                <div className="grid grid-cols-2 gap-2.5"><Button disabled={own === (mail.own ?? '')} onClick={() => router.put(`/campaigns/${mail.key}/own`, { own }, { preserveScroll: true, preserveState: true, onError: (errors) => setSaid({ good: false, text: errors.own ?? 'That did not work.' }) })}>Save</Button><Button look="line" busy={busy} busyText="Sending" onClick={() => void test()}>Send me a test</Button></div>
                {said && <div aria-live="polite"><Notice tone={said.good ? 'good' : 'bad'}>{said.text}</Notice></div>}
            </div>
            <div className="min-w-0 rounded-2xl bg-canvas p-3 sm:p-5">
                <p className="mb-3 text-sm text-ink-soft">Subject<strong className="ml-2 text-base text-ink">{mail.subject}</strong></p>
                <article aria-label="How the email looks" className="overflow-hidden rounded-xl bg-white shadow-sm">
                    <div className="px-5 py-4">{from.logo ? <img src={from.logo} alt={from.company} className="h-11 w-auto max-w-44 object-contain object-left" /> : <strong className="text-lg">{from.company}</strong>}</div>
                    <p className="px-5 py-7 text-center text-2xl leading-tight font-bold text-white" style={{ background: from.colour }}>{mail.title}</p>
                    <div className="space-y-3 px-5 py-5 leading-relaxed"><p>Hi Ava,</p>{mail.lines.map((line) => <p key={line}>{line}</p>)}{mail.button && <p className="w-fit rounded-control bg-action px-5 py-2.5 font-semibold text-white">{mail.button}</p>}{own.trim() !== '' && <p className="rounded-lg bg-canvas px-3 py-2 wrap-anywhere">{own}</p>}</div>
                    {from.signature && <div className="mx-5 flex items-center gap-3.5 border-t border-line py-4">{from.signature.photo && <img src={from.signature.photo} alt="" className="size-14 rounded-pill object-cover" />}<p className="text-sm leading-snug">{from.signature.closing}<strong className="block text-base">{from.signature.name}</strong>{[from.signature.title, from.company].filter(Boolean).join(', ')}{from.signature.phone && <><br />{from.signature.phone}</>}</p></div>}
                    <p className="bg-canvas px-5 py-3 text-xs text-ink-soft">Sent by {from.company}{from.abn && `, ABN ${from.abn}`}, with Social Real Estate. <span className="underline">Stop these emails</span></p>
                </article>
            </div>
        </div>
    );
}

/** Who the email comes from. The logo and the signature are on the profile, where every other email takes them from too. */
export function Names({ from, done }: { from: From; done: () => void }) {
    const form = useForm({ name: from.name, reply: from.reply ?? '' });
    return (
        <form onSubmit={(event) => { event.preventDefault(); form.put('/campaigns/names', { preserveScroll: true, onSuccess: done }); }} className="space-y-5">
            <TextField label="From name" required maxLength={60} help="This is what people see first in their mailbox." value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
            <TextField label="Answers go to" type="email" required maxLength={190} value={form.data.reply} onChange={(event) => form.setData('reply', event.target.value)} error={form.errors.reply} />
            <Button type="submit" className="w-full" busy={form.processing} busyText="Saving">Save</Button>
            <ButtonLink look="line" href="/profile" className="w-full">Logo, photo and signature</ButtonLink>
        </form>
    );
}
