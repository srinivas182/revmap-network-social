import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatBytes, formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Empty } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { ArrowLeft, Ban, Flag, Inbox, Mail, Paperclip, PencilLine, Plus, Reply, Search, Send, Star, StarFull, Trash2, Undo2, type LucideIcon } from '@/ui/icons';
import { PageNumbers } from '@/ui/page-numbers';
import { Compose, usePerson, type Paper, type Person, type Start } from './compose';

type Row = { id: number; name: string; subject: string; start: string; at: string; isNew: boolean; isStar: boolean; hasFile: boolean; isMine: boolean };
type Name = { id: number; name: string };
type Letter = { id: number; from: (Person & { photo: string | null }) | null; isMine: boolean; to: Name[]; cc: Name[]; bcc: Name[]; subject: string; body: string; at: string; files: Paper[] };
type Open = { id: number; subject: string; box: string; isStar: boolean; letters: Letter[] };
type Props = { box: string; find: string; page: number; pages: number; found: number; counts: Record<string, number>; mails: Row[]; mail: Open | null; draft: (Start & { id: number }) | null; to: number | null; about: string };
const boxes: [string, string, LucideIcon][] = [['inbox', 'Inbox', Inbox], ['star', 'Starred', Star], ['sent', 'Sent', Send], ['drafts', 'Drafts', PencilLine], ['spam', 'Spam', Ban], ['trash', 'Trash', Trash2]];
const empty: Record<string, [string, string]> = { inbox: ['No mail yet', 'Mail from other members comes here.'], star: ['Nothing starred', 'Press the star of a mail to find it here.'], sent: ['Nothing sent yet', 'Press Write, and choose people by name.'], drafts: ['No drafts', 'What you keep as a draft waits here.'], spam: ['No spam', 'What you mark as spam comes here.'], trash: ['Trash is empty', 'Mail stays here for 30 days, then it is gone.'] };
const whys: [string, string][] = [['scam', 'A payment trick or a scam'], ['rude', 'Rude or threatening'], ['spam', 'Spam'], ['other', 'Something else']];
const change = (ids: number[], what: string, leave = false) => router.put('/mail', { ids, do: what, leave }, { preserveScroll: true, preserveState: !leave });

/** Mail inside SRE: the boxes, the list, and one conversation. On a phone one of them at a time. */
export default function Mailbox(props: Props) {
    const { box, find, page, pages, found, counts, mails, mail, draft, to, about } = props;
    const person = usePerson(to);
    const [writing, setWriting] = useState<Start | null>(null);
    const [isLeft, setLeft] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const blank: Start = { to: [], cc: [], bcc: [], subject: '', body: '', files: [] };
    const start = writing ?? (isLeft ? null : (draft ?? (person ? { ...blank, to: [person], subject: about ? `About ${about}` : '' } : null)));
    const go = (more: Record<string, string | number>) => router.get('/mail', Object.fromEntries(Object.entries<string | number>({ box, find, ...more }).filter(([, value]) => value !== '' && value !== 1)));
    const query = `?box=${box}${find ? `&find=${encodeURIComponent(find)}` : ''}${page > 1 ? `&page=${page}` : ''}`;
    const chosen = picked.filter((id) => mails.some((one) => one.id === id));
    const close = () => { setWriting(null); setLeft(true); };
    return (
        <>
            <Head title={mail ? mail.subject : 'SRE Mail'} />
            <div className={`mb-4 flex flex-wrap items-center justify-between gap-3 ${mail ? 'max-lg:hidden' : ''}`}><div><h1 className="text-2xl font-bold sm:text-3xl">SRE Mail</h1><p className="text-ink-soft">Mail between members. It stays inside SRE.</p></div><Button onClick={() => setWriting(blank)}><Plus size={19} aria-hidden />Write</Button></div>
            <div className="grid gap-4 *:min-w-0 lg:grid-cols-[13rem_1fr] lg:items-start lg:gap-5">
                <nav aria-label="Boxes" className={`-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:grid lg:rounded-card lg:border lg:border-line lg:bg-surface lg:p-2 ${mail ? 'max-lg:hidden' : ''}`}>{boxes.map(([key, label, Icon]) => <Link key={key} href={`/mail?box=${key}`} aria-current={box === key ? 'page' : undefined} className={`flex min-h-11 shrink-0 items-center gap-2.5 rounded-control px-3.5 font-medium max-lg:border max-lg:border-line ${box === key ? 'bg-action text-white' : 'bg-surface hover:bg-canvas'}`}><Icon size={18} aria-hidden />{label}{(counts[key] ?? 0) > 0 && <span className={`ml-auto rounded-pill px-2 text-sm font-semibold ${box === key ? 'bg-white text-action-dark' : 'bg-action-soft text-action-dark'}`}>{counts[key]}</span>}</Link>)}</nav>
                {mail ? <Reading mail={mail} back={`/mail${query}`} write={setWriting} /> : (
                    <section aria-label={boxes.find(([key]) => key === box)?.[1]} className="rounded-card border border-line bg-surface">
                        <div className="flex flex-wrap items-center gap-2 border-b border-line p-3">
                            <form role="search" onSubmit={(event) => { event.preventDefault(); go({ find: String(new FormData(event.currentTarget).get('find') ?? ''), page: 1 }); }} className="relative min-w-0 flex-1 basis-56"><input name="find" type="search" aria-label="Search mail" placeholder="Name, subject or words" defaultValue={find} className="min-h-11 w-full rounded-control border border-line-strong bg-surface pr-12 pl-3.5" /><button type="submit" aria-label="Search" className="absolute top-0 right-0 grid size-11 place-items-center"><Search size={18} aria-hidden /></button></form>
                            {chosen.length > 0 && <div role="group" aria-label={`${chosen.length} chosen`} className="flex flex-wrap gap-2">{box === 'trash' || box === 'spam' ? <Button look="line" className="px-3" onClick={() => change(chosen, 'back')}><Undo2 size={17} aria-hidden />Put back</Button> : <><Button look="line" className="px-3" onClick={() => change(chosen, 'read')}>Read</Button><Button look="line" className="px-3" onClick={() => change(chosen, 'unread')}>Not read</Button>{box === 'inbox' && <Button look="line" className="px-3" onClick={() => change(chosen, 'spam')}><Ban size={17} aria-hidden />Spam</Button>}</>}<Button look="line" className="px-3" onClick={() => change(chosen, box === 'trash' ? 'gone' : 'trash')}><Trash2 size={17} aria-hidden />{box === 'trash' ? 'Delete for good' : 'Trash'}</Button></div>}
                            <span className="text-sm text-ink-soft">{formatNumber(found)}</span>
                        </div>
                        {mails.length === 0 ? <Empty title={find ? 'Nothing found' : (empty[box]?.[0] ?? '')} icon={Mail}>{find ? 'Try a name, or one word of the subject.' : (empty[box]?.[1] ?? '')}</Empty> : <ul>{mails.map((one) => (
                            <li key={one.id} className={`flex items-center gap-1 border-b border-line pl-1 last:border-0 ${one.isNew ? 'bg-action-soft/40' : ''}`}>
                                <label className="grid size-11 shrink-0 cursor-pointer place-items-center"><input type="checkbox" aria-label={`Choose the mail ${one.subject}`} checked={picked.includes(one.id)} onChange={() => setPicked(picked.includes(one.id) ? picked.filter((id) => id !== one.id) : [...picked, one.id])} className="size-5 accent-action" /></label>
                                <button type="button" aria-pressed={one.isStar} aria-label={one.isStar ? 'Take the star off' : 'Star'} onClick={() => change([one.id], one.isStar ? 'plain' : 'star')} className="grid size-11 shrink-0 place-items-center">{one.isStar ? <StarFull size={18} aria-hidden className="text-[#f0ad00]" /> : <Star size={18} aria-hidden className="text-ink-soft" />}</button>
                                <Link href={`/mail/${one.id}${query}`} className="grid min-h-16 min-w-0 flex-1 content-center gap-x-4 py-2.5 pr-4 hover:text-action-dark md:grid-cols-[12rem_1fr_auto] md:items-center">
                                    <span className={`truncate ${one.isNew ? 'font-bold' : 'font-medium'}`}>{one.name}</span><span className="min-w-0 truncate"><span className={one.isNew ? 'font-bold' : ''}>{one.subject}</span><span className="text-ink-soft"> {one.start}</span></span><span className="flex items-center gap-2 text-sm text-ink-soft">{one.hasFile && <Paperclip size={15} aria-label="Has a file" />}{formatDateTime(one.at)}</span>
                                </Link>
                            </li>
                        ))}</ul>}
                        <div className="pb-4 empty:hidden"><PageNumbers page={page} pages={pages} go={(next) => go({ page: next })} /></div>
                    </section>
                )}
            </div>
            <Dialog wide title={start?.answers ? 'Answer' : 'New SRE Mail'} open={start !== null} onClose={close}>{start && <Compose key={`${start.id ?? 0}-${start.answers ?? 0}-${start.to[0]?.id ?? 0}`} start={start} done={close} />}</Dialog>
        </>
    );
}

function Reading({ mail, back, write }: { mail: Open; back: string; write: (start: Start) => void }) {
    const [telling, setTelling] = useState(false);
    const form = useForm({ why: '' });
    const last = mail.letters[mail.letters.length - 1];
    const lastIn = [...mail.letters].reverse().find((one) => !one.isMine && one.from !== null);
    const me = (all: Name[]): Person[] => all.filter((one) => one.name !== 'Me').map((one) => ({ ...one, label: '' }));
    const answer = (isAll: boolean) => {
        const from = lastIn ?? last;
        if (!from) return;
        const to = from.isMine ? me(from.to) : from.from ? [from.from] : [];
        const cc = isAll ? [...(from.isMine ? [] : me(from.to)), ...me(from.cc)].filter((one) => !to.some((two) => two.id === one.id)) : [];
        write({ answers: from.id, to, cc, bcc: [], subject: /^re:/i.test(mail.subject) ? mail.subject : `Re: ${mail.subject}`, body: '', files: [] });
    };
    const others = lastIn ? me(lastIn.to).length + me(lastIn.cc).length : 0;
    const names = (all: Name[]) => all.map((one) => one.name).join(', ');
    const small = 'px-3';
    return (
        <section aria-label="Mail" className="rounded-card border border-line bg-surface">
            <div className="flex flex-wrap items-center gap-2 border-b border-line p-3">
                <Link href={back} className="inline-flex min-h-11 items-center gap-2 px-1 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back</Link>
                <div className="ml-auto flex flex-wrap gap-2">
                    <Button look="line" className={small} aria-pressed={mail.isStar} aria-label={mail.isStar ? 'Take the star off' : 'Star'} onClick={() => change([mail.id], mail.isStar ? 'plain' : 'star')}>{mail.isStar ? <StarFull size={18} aria-hidden className="text-[#f0ad00]" /> : <Star size={18} aria-hidden />}</Button>
                    {mail.box === 'spam' || mail.box === 'trash' ? <Button look="line" className={small} onClick={() => change([mail.id], 'back', true)}><Undo2 size={17} aria-hidden />Put back</Button> : mail.box === 'inbox' && <><Button look="line" className={small} onClick={() => change([mail.id], 'spam', true)}><Ban size={17} aria-hidden />Spam</Button><Button look="line" className={small} onClick={() => setTelling(true)}><Flag size={17} aria-hidden />Report</Button></>}
                    <Button look="line" className={small} onClick={() => change([mail.id], mail.box === 'trash' ? 'gone' : 'trash', true)}><Trash2 size={17} aria-hidden />{mail.box === 'trash' ? 'Delete for good' : 'Trash'}</Button>
                </div>
            </div>
            <h1 className="px-4 pt-4 text-xl font-bold wrap-anywhere sm:px-5 sm:text-2xl">{mail.subject}</h1>
            <ol>{mail.letters.map((one) => (
                <li key={one.id} className="border-b border-line px-4 py-5 last:border-0 sm:px-5">
                    <div className="flex items-start gap-3"><span aria-hidden className="grid size-11 shrink-0 place-items-center overflow-hidden rounded-pill bg-action-soft font-semibold text-action-dark">{one.from?.photo ? <img src={one.from.photo} alt="" className="size-full object-cover" /> : (one.from?.name ?? 'M').slice(0, 1).toUpperCase()}</span>
                        <div className="min-w-0 flex-1"><p className="flex flex-wrap items-baseline justify-between gap-x-3"><strong className="font-semibold">{one.from?.name ?? 'Member who left'}{one.from && !one.isMine && <span className="font-normal text-ink-soft">, {one.from.label}</span>}</strong><span className="text-sm text-ink-soft">{formatDateTime(one.at)}</span></p>
                            <p className="text-sm text-ink-soft wrap-anywhere">To {names(one.to) || 'nobody'}{one.cc.length > 0 && `. CC ${names(one.cc)}`}{one.bcc.length > 0 && `. BCC ${names(one.bcc)}`}</p></div></div>
                    <p className="mt-4 leading-relaxed whitespace-pre-line wrap-anywhere">{one.body}</p>
                    {one.files.length > 0 && <ul className="mt-4 flex flex-wrap gap-2.5">{one.files.map((file) => <li key={file.id}><a href={file.link} target="_blank" rel="noopener" className="flex min-h-12 items-center gap-2.5 rounded-control border border-line-strong px-3.5 font-medium hover:bg-canvas"><Paperclip size={17} aria-hidden />{file.name}<span className="text-sm font-normal text-ink-soft">{formatBytes(file.size)}</span></a></li>)}</ul>}
                </li>
            ))}</ol>
            {mail.box !== 'trash' && <div className="flex flex-wrap gap-2.5 border-t border-line p-4 sm:px-5"><Button onClick={() => answer(false)}><Reply size={18} aria-hidden />Answer</Button>{others > 0 && <Button look="line" onClick={() => answer(true)}>Answer everyone</Button>}</div>}
            <Dialog title="Report this mail" open={telling} onClose={() => setTelling(false)}><form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/mail/${lastIn?.id ?? mail.id}/report`); }}><fieldset><legend className="mb-2 font-medium">What is wrong?</legend>{whys.map(([key, label]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3"><input type="radio" name="why" value={key} checked={form.data.why === key} onChange={() => form.setData('why', key)} className="size-5 accent-action" />{label}</label>)}</fieldset>{form.errors.why && <p role="alert" className="font-medium text-bad">{form.errors.why}</p>}<p className="text-ink-soft">SRE reads this one mail, and it goes to your Spam.</p><Button type="submit" busy={form.processing}>Send the report</Button></form></Dialog>
        </section>
    );
}
