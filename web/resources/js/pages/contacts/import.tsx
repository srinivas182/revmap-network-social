import { router } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { FileField } from '@/ui/file-field';
import { CircleCheck } from '@/ui/icons';
import type { Found } from './parts';

const who = [
    ['client', 'Our clients', 'We helped them to buy, sell or rent, or we work with them now.'],
    ['yes', 'They said yes', 'They agreed to get emails from us, and we can show it.'],
    ['ask', 'I am not sure', 'They come in, but get no campaigns until you change it.'],
] as const;

/** The file that every CRM can write. First we show what is in it, then somebody says who these people are, then they come in. */
export function ImportContacts({ done }: { done: () => void }) {
    const [file, setFile] = useState<File | null>(null);
    const [found, setFound] = useState<Found | null>(null);
    const [agree, setAgree] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | undefined>();
    const look = async (next: File | null) => {
        setFile(next); setFound(null); setProblem(undefined);
        if (!next) return;
        setBusy(true);
        const body = new FormData();
        body.append('file', next);
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        try {
            const answer = await fetch('/contacts/file/look', { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }, body });
            if (answer.ok) setFound((await answer.json()) as Found);
            else setProblem(answer.status === 422 ? Object.values(((await answer.json()) as { errors: Record<string, string[]> }).errors)[0]?.[0] : 'That did not work. Please try again.');
        } catch { setProblem('You seem to be offline.'); }
        setBusy(false);
    };
    const add = () => { setBusy(true); router.post('/contacts/file', { file, agree }, { forceFormData: true, onSuccess: done, onError: (errors) => setProblem(Object.values(errors)[0]), onFinish: () => setBusy(false) }); };
    return (
        <div className="space-y-5">
            {!found && <ol className="grid gap-3">{['Open your CRM, such as Rex, VaultRE, AgentBox, Eagle or MRI.', 'Export your contacts as a CSV file. It is often under Contacts, Export.', 'Choose the file here. We read names, tags, birthdays and dates by ourselves.'].map((words, at) => <li key={words} className="flex items-start gap-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action-soft text-sm font-bold text-action-dark">{at + 1}</span>{words}</li>)}</ol>}
            <FileField label={busy && !found ? 'Reading your file' : 'File from your CRM'} help="CSV or vCard, up to 10 MB" accept=".csv,.txt,.vcf,text/csv,text/vcard" file={file} onChange={(next) => void look(next)} error={problem} />
            {found && <>
                <section aria-live="polite" className="rounded-2xl bg-canvas p-4">
                    <p className="flex items-center gap-2 text-lg font-bold"><CircleCheck size={20} aria-hidden className="text-good" />{formatNumber(found.total)} {found.total === 1 ? 'person' : 'people'} in this file</p>
                    <dl className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">{found.has.map((one) => <div key={one.label} className={`rounded-xl bg-surface px-3 py-2 ${one.value === 0 ? 'opacity-60' : ''}`}><dt className="text-sm text-ink-soft">{one.label}</dt><dd className="font-bold">{one.value === 0 ? 'None' : formatNumber(one.value)}</dd></div>)}</dl>
                    <ul className="mt-3">{found.some.map((one, at) => <li key={at} className="flex items-baseline justify-between gap-3 border-t border-line py-2 text-sm"><strong className="truncate font-semibold">{one.name}</strong><span className="truncate text-ink-soft">{one.tags.join(', ') || one.email || one.phone}</span></li>)}</ul>
                    {(found.skipped > 0 || found.no > 0) && <p className="mt-2 text-sm text-ink-soft">{[found.skipped > 0 && `${formatNumber(found.skipped)} lines without a name, email or phone stay out.`, found.no > 0 && `${formatNumber(found.no)} said no to emails. We keep that.`].filter(Boolean).join(' ')}</p>}
                </section>
                <fieldset><legend className="mb-2 font-medium">Who are these people?</legend><div className="grid gap-2">{who.map(([key, label, words]) => <label key={key} className={`flex min-h-14 cursor-pointer items-start gap-3 rounded-control border p-3 ${agree === key ? 'border-action bg-action-soft' : 'border-line-strong hover:bg-canvas'}`}><input type="radio" name="agree" value={key} checked={agree === key} onChange={() => setAgree(key)} className="mt-1 size-5 accent-action" /><span className="font-semibold">{label}<span className="block text-sm font-normal text-ink-soft">{words}</span></span></label>)}</div></fieldset>
                <Notice>We write down who said this and when. The Spam Act asks for it.</Notice>
                <Button className="w-full" busy={busy} busyText="Adding" disabled={agree === null || found.total === 0} onClick={add}>Add {formatNumber(found.total)} {found.total === 1 ? 'contact' : 'contacts'}</Button>
            </>}
        </div>
    );
}
