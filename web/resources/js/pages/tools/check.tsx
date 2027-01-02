import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { copyText } from '@/lib/copy';
import { postJson } from '@/lib/post-json';
import { landSize } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { ArrowLeft, ArrowRight, Camera, ChevronRight, CircleCheck, Copy, ExternalLink, House, Lock, PencilLine, Send, Trash2, TriangleAlert, UserPlus, Users, X } from '@/ui/icons';
import { MarkFace, markColours, markWords, nearest, ScoreRing } from '@/ui/mark-face';
import { PickStars } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';
import { apart, badOf, inWords, scoreOf, thingsOf, type Item, type Parts } from './look';
import { photoOf, useCheck, type Check, type Keeper, type Photo } from './use-check';
import { Walk } from './walk';

export type Place = { id: number | string; address: string; suburb: string; price: string; photos: string[]; beds: number | null; baths: number | null; cars: number | null; land: number | null; slug: string | null; link?: string | null; isOwn?: boolean; rooms?: { name: string; area: number }[]; house?: number | null };
export type Brief = { score: number | null; done: number; stars: number | null; verdict: string | null; words: string | null; parts: Record<string, number | null>; tastes: Record<string, number | null>; bad: string[]; photos: string[]; marks: Record<string, number> };
type Own = { id: number; link: string | null; price: string | null; beds: number | null; baths: number | null; cars: number | null; land: number | null; folder: number | null; mine: boolean; by: string };
type Props = { at: string; home: Place; isHere: boolean; parts: Parts; check: Check; agreement: string; mayTell: boolean; others: (Brief & { name: string })[]; own: Own | null; mayInvite: boolean; enough: number; folders: { id: number; name: string }[] };
export const verdicts: Record<string, string> = { yes: 'I want it', maybe: 'Maybe', no: 'Not for us' };

export default function CheckHome({ at, home, isHere, parts, check, agreement, mayTell, others, own, folders, mayInvite, enough }: Props) {
    const keeper = useCheck(at, check);
    const { now, photos } = keeper;
    const [walking, setWalking] = useState<{ part: string; first?: string } | null>(() => (Object.keys(check.items).length === 0 ? { part: 'street' } : null));
    const [telling, setTelling] = useState(false);
    const [editing, setEditing] = useState(false);
    // What was marked is saved first, so nothing is lost on the way to the folder.
    const invite = () => { void keeper.flush().then(() => router.post(`/home-check/${at}/invite`)); };
    const [sentAt, setSentAt] = useState(check.sentAt);
    const things = Object.keys(parts).flatMap((part) => thingsOf(part, parts, now.items));
    const score = scoreOf(things, now.items);
    const bad = badOf(things, now.items);
    const serious = bad.filter(([, one]) => one.weight === 3);
    const looked = things.filter(([key]) => now.items[key]?.mark).length;
    const partOf = (key: string) => Object.keys(parts).find((part) => thingsOf(part, parts, now.items).some(([one]) => one === key)) ?? 'street';
    const front = photos.find((one) => one.item === 'front');
    const picture = front ? photoOf(front) : home.photos[0];
    const facts = [home.beds !== null && `${home.beds} bed`, home.baths !== null && `${home.baths} bath`, home.cars !== null && `${home.cars} car`, home.land && landSize(home.land)].filter(Boolean).join(', ');

    if (walking) return <><Head title={`Look at ${home.address}`} /><Walk key={walking.part} {...{ at, parts, keeper }} address={home.address} photos={home.photos} part={walking.part} first={walking.first} done={() => { setWalking(null); window.scrollTo({ top: 0 }); }} /></>;
    return (
        <>
            <Head title={`My look at ${home.address}`} />
            <div className="grid gap-4 lg:grid-cols-[1.55fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <section className="-mx-4 -mt-5 overflow-hidden bg-surface sm:mx-0 sm:mt-0 sm:rounded-3xl sm:border sm:border-line">
                        <div className="relative h-72 bg-linear-to-b from-[#1b3f6e] to-[#14263f] text-white lg:h-96">
                            {picture ? <img src={picture} alt="" className="absolute inset-0 size-full object-cover" /> : <House size={80} aria-hidden className="absolute top-1/3 left-1/2 -translate-1/2 opacity-50" />}
                            <div aria-hidden className="absolute inset-x-0 bottom-0 h-2/3 bg-linear-to-t from-[#0b1220]/90 to-transparent" />
                            <Link href="/my-homes" aria-label="Homes I look at" className="absolute top-3.5 left-3.5 grid size-11 place-items-center rounded-pill bg-[#0b1220]/65 hover:bg-[#0b1220]"><ArrowLeft size={21} aria-hidden /></Link>
                            <div className="absolute inset-x-5 bottom-10 lg:inset-x-7"><h1 className="text-2xl leading-tight font-bold tracking-tight lg:text-3xl">{home.address}</h1><p className="mt-1 text-white/90">{[home.price, facts].filter(Boolean).join(' · ')}</p></div>
                            {!isHere && <span className="absolute top-3.5 right-3.5 rounded-pill bg-white px-3.5 py-1.5 text-sm font-semibold text-ink">{home.isOwn ? 'My own home' : 'Not on SRE'}</span>}
                        </div>
                        <div className="relative -mt-6 rounded-t-[1.9rem] bg-surface p-5 lg:p-7">
                            <div className="flex flex-wrap items-center gap-4.5"><ScoreRing score={score} size={104} /><div className="min-w-0 flex-1"><h2 className="text-2xl leading-tight font-bold tracking-tight">{inWords(score, serious.length)}</h2><p className="mt-1 text-ink-soft">{looked} of {things.length} things looked at</p></div>{mayInvite && <Button className="min-h-12 rounded-2xl max-sm:w-full" onClick={invite}><UserPlus size={20} aria-hidden />Invite</Button>}</div>
                            {mayInvite && others.length === 0 && <section aria-label="Rate it together" className="mt-4 flex gap-3.5 rounded-2xl bg-action-soft p-4"><span className="grid size-12 shrink-0 place-items-center rounded-pill bg-surface text-action-dark"><Users size={23} aria-hidden /></span><p><strong className="block text-lg">Rate it together</strong>Press Invite, and your partner rates this home on their own phone. SRE shows you both where you do not agree.</p></section>}
                            {bad.slice(0, 3).map(([key, one], index) => <Problem key={key} {...{ item: one, mark: Number(now.items[key]?.mark), note: now.items[key]?.note, isFirst: index === 0 && one.weight === 3, photo: photos.find((two) => two.item === key) }} onPress={() => setWalking({ part: partOf(key), first: key })} />)}
                            {bad.length > 3 && <p className="mt-2 text-ink-soft">And {bad.length - 3} more: {bad.slice(3).map(([, one]) => one.name.toLowerCase()).join(', ')}.</p>}
                            {bad.length > 0 && (mayTell ? <button type="button" onClick={() => setTelling(true)} className={`mt-3 flex min-h-15 w-full items-center gap-3 rounded-2xl px-4 py-2.5 text-left font-semibold ${sentAt ? 'bg-good-soft text-good' : 'bg-action-soft text-action-dark hover:brightness-97'}`}>{sentAt ? <CircleCheck size={22} aria-hidden /> : <Send size={20} aria-hidden />}<span className="flex-1">{sentAt ? 'The agent has your questions. Send more?' : `Ask the agent${bad[0] ? `: ${bad[0][1].ask}` : ''}`}</span><ChevronRight size={18} aria-hidden /></button> : !isHere && <Asks questions={bad.map(([, one]) => one.ask)} />)}
                            <div className="mt-5 grid grid-cols-2 gap-2.5 lg:grid-cols-4">{Object.entries(parts).map(([part, { title }]) => { const mine = thingsOf(part, parts, now.items); const value = scoreOf(mine, now.items); const many = mine.filter(([key]) => now.items[key]?.mark).length; return (
                                <button key={part} type="button" onClick={() => setWalking({ part })} className="rounded-2xl bg-canvas p-4 text-left transition hover:bg-action-soft"><strong className="block text-[1.7rem] leading-none font-bold tabular-nums">{value === null ? '–' : value.toFixed(1)}</strong><span className="mt-1.5 block font-medium">{title}</span><span aria-hidden className="mt-2.5 block h-1.5 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill" style={{ width: `${((value ?? 0) / 5) * 100}%`, background: value === null ? undefined : markColours[nearest(value)] }} /></span><span className="mt-2 flex items-center justify-between text-sm font-semibold text-action-dark">{many === 0 ? 'Start' : many < mine.length ? `${many} of ${mine.length}` : 'Done'}<ArrowRight size={15} aria-hidden /></span></button>); })}</div>
                            <ButtonLink href={`/compare?homes=${at}`} className="mt-5 min-h-14 w-full rounded-2xl text-lg">Which home fits me?</ButtonLink>
                        </div>
                    </section>
                    {Object.entries(parts).some(([part]) => thingsOf(part, parts, now.items).some(([key]) => now.items[key])) && <Card title="Everything you marked"><div className="grid gap-x-8 sm:grid-cols-2">{things.filter(([key]) => now.items[key]?.mark || now.items[key]?.note).map(([key, one]) => { const mine = now.items[key]; return <button key={key} type="button" onClick={() => setWalking({ part: partOf(key), first: key })} className="flex min-h-12 items-start gap-3 border-t border-line py-2.5 text-left hover:bg-canvas">{typeof mine?.mark === 'number' ? <MarkFace mark={mine.mark} size={26} /> : <i aria-hidden className="size-6.5 shrink-0 rounded-pill border-2 border-line-strong bg-line" />}<span className="min-w-0 flex-1"><span className="font-semibold">{one.name}</span>{mine?.note && <span className="block text-ink-soft wrap-anywhere">“{mine.note}”</span>}</span><span className="text-sm text-ink-soft">{typeof mine?.mark === 'number' ? markWords[mine.mark] : mine?.mark === 'none' ? 'Not here' : mine?.mark === 'unknown' ? 'Not sure' : ''}</span></button>; })}</div></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Mine keeper={keeper} />
                    {others.length > 0 && <Card title={others.length === 1 ? `You and ${others[0]?.name}` : 'In your folder'}>{others.map((one) => <div key={one.name} className="border-t border-line py-3.5 first:border-0 first:pt-0"><div className="flex items-start gap-3.5"><ScoreRing score={one.score} size={56} /><div className="min-w-0 flex-1"><p className="flex flex-wrap items-center gap-2 font-semibold">{one.name}{one.verdict && <Badge tone={one.verdict === 'yes' ? 'good' : one.verdict === 'no' ? 'bad' : 'warn'}>{verdicts[one.verdict]}</Badge>}</p>{one.words && <p className="wrap-anywhere">“{one.words}”</p>}{one.bad.length > 0 && <p className="text-ink-soft">To check: {one.bad.join(', ').toLowerCase()}</p>}</div></div><Apart name={one.name} list={apart(things, now.items, one.marks)} /></div>)}</Card>}
                    {mayTell && <Card title="Tell the agent">{sentAt ? <p className="flex items-center gap-2 font-medium text-good"><CircleCheck size={19} aria-hidden />They have it, and can answer you.</p> : <p>What you marked is private. You choose what the agent reads.</p>}<Button className="mt-3 w-full" look="line" onClick={() => setTelling(true)}><Send size={17} aria-hidden />{sentAt ? 'Send something more' : 'Choose what to send'}</Button></Card>}
                    {home.isOwn && <Card title="Your own home"><p>Its photo and facts come from your Property Card. Compare it with the homes you look at.</p><Button look="line" className="mt-3 w-full" onClick={() => router.delete(`/my-homes/${at.slice(1)}`)}>Remove it from here</Button></Card>}
                    {own && <Card title="About this home"><dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2"><dt className="text-ink-soft">Price</dt><dd>{own.price || 'Not known'}</dd><dt className="text-ink-soft">Home</dt><dd>{facts || 'Not known'}</dd><dt className="text-ink-soft">Folder</dt><dd>{folders.find((one) => one.id === own.folder)?.name ?? (own.mine ? 'Only for you' : `From ${own.by}`)}</dd></dl>{own.link && <a href={own.link} target="_blank" rel="noopener noreferrer nofollow" className="mt-2 inline-flex min-h-11 items-center gap-2 font-semibold text-action-dark hover:underline"><ExternalLink size={17} aria-hidden />Where you saw it</a>}{own.mine && <div className="mt-2 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setEditing(true)}><PencilLine size={17} aria-hidden />Change</Button><Button look="line" className="text-bad" onClick={() => { if (window.confirm('Remove this home, with your marks and photos?')) router.delete(`/my-homes/${own.id}`); }}><Trash2 size={17} aria-hidden />Remove</Button></div>}</Card>}
                    {isHere && home.slug && <ButtonLink href={`/property/${home.slug}`} look="line" className="min-h-12 w-full">Open the page of this home</ButtonLink>}
                    <Card><div className="flex items-start gap-3"><Lock size={20} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" /><p>Only you see this{now.is_shown ? ', and people in the same folder' : ''}. We never show a rating of someone’s home to the public.</p></div><div className="mt-3"><Toggle on={now.is_shown} label="People in the same folder may see it" onChange={(is_shown) => keeper.change({ is_shown })} /></div>{isHere && mayTell && <div className="mt-4 border-t border-line pt-4"><p className="font-semibold">Help the agent and the seller</p><p className="mb-3 text-ink-soft">Your marks go into a total, without your name, words or photos. They see it only when {enough} buyers or more said yes.</p><Toggle on={now.counts ?? false} label="Count my marks in the total" onChange={(counts) => keeper.change({ counts })} /></div>}</Card>
                    {keeper.problem && <p role="alert" className="rounded-card bg-warn-soft px-4 py-3 font-medium">{keeper.problem}</p>}
                    {keeper.state === 'phone' && <p role="status" className="flex items-center gap-2 rounded-card bg-warn-soft px-4 py-3 font-medium"><TriangleAlert size={18} aria-hidden />Weak signal. It is safe on this phone, and goes on by itself.</p>}
                </div>
            </div>
            <Dialog title="What may the agent read?" open={telling} onClose={() => setTelling(false)}>{telling && <Tell {...{ at, agreement, verdict: now.verdict, price: now.price, flush: keeper.flush }} questions={bad.filter(([key]) => !key.startsWith('room-'))} done={(when) => { setSentAt(when); setTelling(false); }} />}</Dialog>
            <Dialog title="About this home" open={editing} onClose={() => setEditing(false)}>{editing && own && <Edit own={own} folders={folders} done={() => setEditing(false)} />}</Dialog>
        </>
    );
}

/** Where two people see the same thing differently, so they talk about that and not about everything. */
function Apart({ name, list }: { name: string; list: { name: string; mine: number; theirs: number }[] }) {
    return list.length === 0 ? null : (
        <table className="mt-3 w-full rounded-2xl bg-canvas text-left *:block *:px-4">
            <caption className="block px-4 pt-3.5 pb-1 text-left font-semibold">Talk about this</caption>
            <tbody className="pb-3">{list.slice(0, 5).map((one) => <tr key={one.name} className="flex items-center gap-4 py-1.5"><th scope="row" className="flex-1 font-normal">{one.name}</th>{([['You', one.mine], [name, one.theirs]] as const).map(([who, mark]) => <td key={who} className="grid w-13 justify-items-center text-sm"><MarkFace mark={mark} size={28} /><span className="max-w-full truncate">{who}</span><span className="sr-only">{markWords[mark]}</span></td>)}</tr>)}</tbody>
        </table>
    );
}

function Problem({ item, mark, note, photo, isFirst, onPress }: { item: Item; mark: number; note?: string | null; photo?: Photo; isFirst: boolean; onPress: () => void }) {
    return (
        <button type="button" onClick={onPress} className={`mt-3.5 flex w-full items-center gap-3.5 rounded-2xl p-3 text-left ${item.weight === 3 ? 'bg-bad-soft' : 'bg-warn-soft'}`}>
            {photo ? <img src={photoOf(photo)} alt="" className="size-20 shrink-0 rounded-xl object-cover" /> : <span className="grid size-14 shrink-0 place-items-center"><MarkFace mark={mark} size={44} /></span>}
            <span className="min-w-0 flex-1">{isFirst && <strong className="block text-bad">Check this before you offer</strong>}<span className="block font-semibold">{item.name}: {(markWords[mark] ?? '').toLowerCase()}</span><span className="block text-ink-soft wrap-anywhere">{note ? `“${note}”` : item.worst}{item.weight === 3 && '. Hard and expensive to fix.'}</span></span>
            <ChevronRight size={18} aria-hidden className="shrink-0 text-ink-soft" />
        </button>
    );
}

/** A home from somewhere else has no agent on SRE, so the questions go along on the phone. */
function Asks({ questions }: { questions: string[] }) {
    const [copied, setCopied] = useState(false);
    return <div className="mt-3 rounded-2xl bg-action-soft p-4"><p className="font-semibold">Ask the agent</p><ul className="mt-1.5 list-disc space-y-1 pl-5">{questions.slice(0, 5).map((one) => <li key={one}>{one}</li>)}</ul><Button look="line" className="mt-3" onClick={() => copyText(questions.join('\n')).then(() => setCopied(true))}><Copy size={17} aria-hidden /><span aria-live="polite">{copied ? 'Copied' : 'Copy the questions'}</span></Button></div>;
}

/** What someone thinks of the home as a whole. */
function Mine({ keeper }: { keeper: Keeper }) {
    const { now, photos, change, drop, took } = keeper;
    const loose = photos.filter((one) => one.item === null || one.item === 'front');
    return (
        <Card title="In all">
            <div role="group" aria-label="Do you want it?" className="grid grid-cols-3 gap-2">{Object.entries(verdicts).map(([key, label]) => <button key={key} type="button" aria-pressed={now.verdict === key} onClick={() => change({ verdict: now.verdict === key ? null : key })} className={`min-h-13 rounded-2xl px-1 font-semibold ${now.verdict === key ? 'bg-action text-white' : 'bg-canvas hover:bg-line'}`}>{label}</button>)}</div>
            <p className="mt-4 font-medium">The price is</p><div role="group" aria-label="The price is" className="mt-1.5 grid grid-cols-3 gap-2">{[['low', 'Low'], ['right', 'About right'], ['high', 'Too high']].map(([key, label]) => <button key={key} type="button" aria-pressed={now.price === key} onClick={() => change({ price: now.price === key ? null : (key ?? null) })} className={`min-h-13 rounded-2xl px-1 leading-tight font-semibold ${now.price === key ? 'bg-action text-white' : 'bg-canvas hover:bg-line'}`}>{label}</button>)}</div>
            <div className="mt-4"><PickStars value={now.stars ?? 0} onPick={(stars) => change({ stars })} /></div>
            <div className="mt-4"><TextArea label="Your words" rows={3} maxLength={2000} value={now.words ?? ''} onChange={(event) => change({ words: event.target.value })} /></div>
            {loose.length > 0 && <ul className="mt-3 flex flex-wrap gap-2.5">{loose.map((one) => <li key={one.key} className="relative"><img src={photoOf(one)} alt="Taken by you" className="size-24 rounded-xl object-cover" /><button type="button" aria-label="Remove this photo" onClick={() => void drop(one)} className="absolute top-0 right-0 grid size-11 place-items-start justify-items-end p-1"><span className="grid size-7 place-items-center rounded-pill bg-white text-ink shadow"><X size={14} aria-hidden /></span></button></li>)}</ul>}
            <label className="mt-3 flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-2xl bg-canvas font-semibold hover:bg-line has-focus-visible:outline-3 has-focus-visible:outline-action"><Camera size={19} aria-hidden />Add a photo<input type="file" accept="image/*" multiple className="sr-only" onChange={(event) => { void took(event.target.files, null); }} /></label>
        </Card>
    );
}

function Edit({ own, folders, done }: { own: Own; folders: { id: number; name: string }[]; done: () => void }) {
    const text = (value: number | string | null) => (value === null ? '' : String(value));
    const form = useForm({ link: text(own.link), price: text(own.price), beds: text(own.beds), baths: text(own.baths), cars: text(own.cars), land: text(own.land), folder: text(own.folder) });
    const box = (key: 'beds' | 'baths' | 'cars' | 'land', label: string) => <TextField label={label} inputMode="numeric" maxLength={9} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value.replace(/\D/g, ''))} error={form.errors[key]} />;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/my-homes/${own.id}`, { preserveScroll: true, preserveState: true, onSuccess: done }); }}>
            <TextField label="Price" maxLength={60} placeholder="Such as $750,000 to $800,000" value={form.data.price} onChange={(event) => form.setData('price', event.target.value)} error={form.errors.price} />
            <div className="grid grid-cols-3 gap-3">{box('beds', 'Beds')}{box('baths', 'Baths')}{box('cars', 'Cars')}</div>
            {box('land', 'Land in m²')}
            <TextField label="Link, where you saw it" type="url" maxLength={500} placeholder="https://" value={form.data.link} onChange={(event) => form.setData('link', event.target.value)} error={form.errors.link} />
            <SelectField label="Folder" options={folders.map((one) => ({ value: String(one.id), label: one.name }))} value={form.data.folder} onChange={(event) => form.setData('folder', event.target.value)} error={form.errors.folder} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

function Tell({ at, agreement, questions, verdict, price, flush, done }: { at: string; agreement: string; questions: [string, Item][]; verdict: string | null; price: string | null; flush: () => Promise<void>; done: (at: string) => void }) {
    const [asks, setAsks] = useState<string[]>(questions.slice(0, 8).map(([key]) => key));
    const [words, setWords] = useState('');
    const [when, setWhen] = useState<string | null>(null);
    const [loan, setLoan] = useState<string | null>(null);
    const [agree, setAgree] = useState(false);
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    const go = async () => {
        if (!agree) { setWrong('Tick the box first.'); return; }
        setBusy(true);
        await flush();
        const answer = await postJson<{ at: string }>(`/home-check/${at}/tell`, { agree, words, asks, when, loan });
        setBusy(false);
        if (answer) done(answer.at); else setWrong('That did not work. Is there a signal? Please try again.');
    };
    return (
        <div className="space-y-4">
            {(verdict || price) && <p>They read: <strong>{[verdict && verdicts[verdict], price && { low: 'the price is low', right: 'the price is about right', high: 'the price is too high' }[price]].filter(Boolean).join(', ')}</strong>.</p>}
            {questions.length > 0 && <fieldset><legend className="font-medium">Your questions</legend><div className="mt-2 space-y-2">{questions.slice(0, 8).map(([key, one]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={asks.includes(key)} onChange={() => setAsks(asks.includes(key) ? asks.filter((two) => two !== key) : [...asks, key])} className="size-5 shrink-0 accent-action" />{one.ask}</label>)}</div></fieldset>}
            <Pick label="When do you want to buy?" options={{ now: 'Soon as I can', soon: 'In 3 months', later: 'Still looking' }} value={when} onPick={setWhen} />
            <Pick label="Your loan" options={{ yes: 'Approved', soon: 'Asked for', no: 'Not yet', none: 'Not needed' }} value={loan} onPick={setLoan} />
            <TextArea label="Anything else?" rows={3} maxLength={600} value={words} onChange={(event) => setWords(event.target.value)} />
            <label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={agree} onChange={(event) => setAgree(event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" />{agreement}</label>
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
            <Button className="w-full" busy={busy} busyText="Sending" onClick={() => void go()}>Send to the agent</Button>
        </div>
    );
}

/** Only if they want to say it. Pressing again takes it back. */
function Pick({ label, options, value, onPick }: { label: string; options: Record<string, string>; value: string | null; onPick: (key: string | null) => void }) {
    return <div><p className="font-medium">{label} <span className="font-normal text-ink-soft">if you want to say it</span></p><div role="group" aria-label={label} className="mt-1.5 flex flex-wrap gap-2">{Object.entries(options).map(([key, words]) => <button key={key} type="button" aria-pressed={value === key} onClick={() => onPick(value === key ? null : key)} className={`min-h-11 rounded-pill px-4 font-semibold ${value === key ? 'bg-action text-white' : 'bg-canvas hover:bg-line'}`}>{words}</button>)}</div></div>;
}
