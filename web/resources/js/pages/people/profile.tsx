import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CircleCheck, Landmark, Lock, Sparkles } from '@/ui/icons';
import { Ring } from '@/ui/ring';
import { postJson } from '@/lib/post-json';
import { AiTools, type AiOffer, type AiWay } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { MobileCode } from '@/pages/access/mobile-code';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { AddressParts } from '@/ui/address-parts';
import { TextArea } from '@/ui/text-area';
import { WorksIn } from '@/ui/works-in';

type Me = { show_costs: boolean; worksIn: string[] | null; fields: { value: string; label: string }[]; name: string; email: string; code: string; mobile: string | null; mobileOk: boolean; mobileCan: boolean; mobileWaits: string | null; isPublic: boolean; works: boolean; headline: string | null; about: string | null; phone: string | null; address: string | null; calendar_link: string | null; links: Record<string, string>; is_shown: boolean; photo: string | null; page: string };
type Signature = { look: string; closing: string; name: string; title: string; line: string | null; phone: string | null; email: string; address: string | null; calendar: string | null; photo: string | null; logo: string | null; colour: string; agency: string | null; links: Record<string, string> };
type Agency = { email: string | null; contact: string | null; name: string; about: string | null; phone: string | null; website: string | null; address: string | null; colour: string | null; logo: string | null; page: string };
type Props = { me: Me; agency: Agency | null; ai: AiOffer; approved: boolean; bank: { status: string; end: string; reason: string | null } | null; signature: { on: boolean; card: Signature }; kinds: Record<string, string> };

export default function Profile({ me, agency, ai, approved, bank, signature, kinds }: Props) {
    const [left, setLeft] = useState(ai.left);
    const parts: [string, boolean][] = [...(me.fields.length ? [['What you work with', (me.worksIn ?? []).length > 0] as [string, boolean]] : []), ['Your photo', me.photo !== null], ['One line about you', !!me.headline], ['About you', !!me.about], ['A phone number', !!me.phone], ['Your social pages', Object.keys(me.links).length > 0]];
    const done = parts.filter(([, there]) => there).length;
    return (
        <>
            <Head title="My profile" />
            <PageTitle title="My profile" actions={approved && me.isPublic ? <><ButtonLink look="line" href={me.page}>See my page</ButtonLink>{agency && <ButtonLink look="line" href={agency.page}>See agency page</ButtonLink>}</> : undefined}>{me.isPublic ? 'What buyers and sellers see about you, and the signature under your emails.' : 'Who you are here, and the signature under your emails.'}</PageTitle>
            {!approved && me.isPublic && <div className="mb-4"><Notice>Your page opens when you are approved. You can get it ready now.</Notice></div>}
            {done < parts.length && <div className="mb-4 lg:mb-5"><Card><div className="flex items-center gap-4"><Ring done={done} total={parts.length} /><div className="min-w-0"><h2 className="text-lg font-bold">Finish your profile</h2><p className="text-ink-soft">Still to add: {parts.filter(([, there]) => !there).map(([label]) => label.toLowerCase()).join(', ')}. Your signature then fills itself in.</p></div></div></Card></div>}
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5"><MyPage me={me} kinds={kinds} ai={ai} left={left} setLeft={setLeft} /><div className="grid min-w-0 gap-4 lg:gap-5">{bank && <BankCard {...bank} />}<SignatureCard {...signature} kinds={kinds} />{agency && <AgencyPage agency={agency} ai={ai} left={left} setLeft={setLeft} />}</div></div>
        </>
    );
}

/** Everyone can say where their money goes, before they earn the first dollar. The page behind it asks for a sign-in again. */
function BankCard({ status, end, reason }: { status: string; end: string; reason: string | null }) {
    const [tone, word, words] = status === 'none' ? (['plain', 'Not added yet', 'Add your bank account and your tax details now. Then your first reward can be paid without a wait.'] as const) : status === 'ok' ? (['good', 'Ready', `Your money goes to the account ending in ${end}.`] as const) : status === 'refused' ? (['warn', 'Please change it', reason ?? 'SRE could not agree to these details.'] as const) : (['warn', 'SRE is looking at it', `The account ending in ${end}. You hear from us soon.`] as const);
    return <Card title="Bank and tax details" note="only you and SRE see them"><div className="flex flex-wrap items-center gap-x-4 gap-y-3"><Landmark size={26} aria-hidden className="shrink-0 text-action" /><div className="min-w-0 flex-1 basis-52"><Badge tone={tone}>{word}</Badge><p className="mt-1 text-ink-soft">{words}</p></div><ButtonLink look={status === 'none' ? undefined : 'line'} href="/payout/details">{status === 'none' ? 'Add them' : 'See or change'}</ButtonLink></div></Card>;
}

const looks = [['photo', 'With my photo'], ['brand', 'With the logo'], ['plain', 'Only words']] as const;

/** Made from the profile, so nobody has to design one. */
function SignatureCard({ on, card, kinds }: { on: boolean; card: Signature; kinds: Record<string, string> }) {
    const form = useForm({ on, look: card.look, closing: card.closing });
    const { data } = form;
    // One look is in use. Pressing another one only shows it, until it is saved.
    const inUse = looks.find(([key]) => key === card.look)?.[1] ?? looks[0][1];
    const isOther = data.look !== card.look;
    const isChanged = isOther || data.closing !== card.closing || data.on !== on;
    const under = [card.title, card.agency].filter(Boolean).join(', ');
    return (
        <Card title="My email signature" note="made from your profile">
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put('/profile/signature', { preserveScroll: true }); }}>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">{!on && !isOther ? <Badge>Not in your emails</Badge> : isOther ? <Badge tone="warn">Preview</Badge> : <Badge tone="good">In use</Badge>}<p className="text-ink-soft">{!on && !isOther ? 'Your emails end with your name only.' : isOther ? `Your emails still use “${inUse}”.` : 'Every email you send ends like this.'}</p></div>
                {data.look === 'brand' && card.agency && !card.logo && <Notice tone="warn">{card.agency} has no logo yet, so its name stands there. The owner adds it under My profile, Your agency.</Notice>}
                <div className={`rounded-2xl border border-line bg-canvas p-4 sm:p-5 ${data.on ? '' : 'opacity-45'}`}>
                    <p>{data.closing || 'Kind regards'},</p>
                    <div className="mt-3 flex items-start gap-4 border-t-3 pt-4" style={{ borderColor: data.look === 'plain' ? '#dbe4f0' : card.colour }}>
                        {data.look === 'photo' && (card.photo ? <img src={card.photo} alt="" className="size-20 shrink-0 rounded-pill object-cover" /> : <span className="grid size-20 shrink-0 place-items-center rounded-pill bg-action-soft text-center text-sm text-action-dark">Add a photo</span>)}
                        {data.look === 'brand' && <span className="grid min-h-16 shrink-0 place-items-center rounded-xl px-4 font-semibold text-white" style={{ background: card.colour }}>{card.logo || !card.agency ? <img src={card.logo ?? '/brand/logo-light.webp'} alt="" className="h-9 w-auto" /> : card.agency}</span>}
                        <div className="min-w-0 wrap-anywhere"><p className="text-lg font-bold">{card.name}</p><p className="text-ink-soft">{under}</p>{card.line && <p className="text-ink-soft italic">{card.line}</p>}<p className="mt-1">{card.phone && <>{card.phone} | </>}<span className="text-action-dark">{card.email}</span></p>{card.address && <p className="text-ink-soft">{card.address}</p>}{(Object.keys(card.links).length > 0 || card.calendar) && <p className="mt-1 font-semibold text-action-dark">{[...Object.keys(card.links).map((key) => kinds[key] ?? key), ...(card.calendar ? ['Book a time with me'] : [])].join(' · ')}</p>}</div>
                    </div>
                </div>
                <fieldset><legend className="mb-1.5 font-medium">Look <span className="font-normal text-ink-soft">(one at a time)</span></legend><div className="grid grid-cols-3 gap-2">{looks.map(([key, label]) => <button key={key} type="button" aria-pressed={data.look === key} aria-label={key === card.look ? `${label}, in use` : label} onClick={() => form.setData('look', key)} className={`flex min-h-15 flex-col items-center justify-center rounded-control border px-1.5 leading-tight font-medium ${data.look === key ? 'border-action bg-action-soft text-action-dark' : 'border-line hover:bg-canvas'}`}>{label}{key === card.look && <span className="mt-0.5 flex items-center gap-1 text-sm font-semibold text-good"><CircleCheck size={14} aria-hidden />In use</span>}</button>)}</div></fieldset>
                <TextField label="How you end an email" maxLength={60} required placeholder="Kind regards" value={data.closing} onChange={(event) => form.setData('closing', event.target.value)} error={form.errors.closing} />
                <div className="flex items-center justify-between gap-4 rounded-control border border-line p-3"><span><strong className="block">Use it in my emails</strong><span className="text-ink-soft">Leads, answers and thank-you notes.</span></span><Toggle on={data.on} label="Use it in my emails" onChange={(next) => form.setData('on', next)} /></div>
                {isChanged ? <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => form.setData({ on, look: card.look, closing: card.closing })}>Undo</Button><Button type="submit" busy={form.processing}>{isOther ? 'Use this one' : 'Save'}</Button></div> : <p className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-good-soft font-semibold text-good"><CircleCheck size={18} aria-hidden />Saved</p>}
            </form>
        </Card>
    );
}

type Ai = { ai: AiOffer; left: number; setLeft: (left: number) => void };

function About({ value, onChange, error, who, ai, left, setLeft }: Ai & { value: string; onChange: (text: string) => void; error?: string; who: 'me' | 'agency' }) {
    const [busy, setBusy] = useState(false);
    const [mine, setMine] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const ask = async (how?: AiWay) => {
        setBusy(true);
        setProblem(null);
        const answer = await postJson<{ about: string | null; left: number; problem: string | null }>('/profile/words', { for: who, about: value, how: how ?? null });
        setBusy(false);
        if (answer?.about) { setMine(value); onChange(answer.about); }
        if (answer) setLeft(answer.left);
        setProblem(answer === null ? 'That did not work. Please try again.' : answer.problem);
    };
    return (
        <div className="space-y-3">
            <TextArea label="About" rows={8} maxLength={3000} value={value} onChange={(event) => onChange(event.target.value)} error={error} help="Two short paragraphs are plenty." />
            {ai.on && <AiTools offer={ai} task="profile" hasText={value.trim().length > 20} busy={busy} left={left} draft={() => ask()} improve={(way) => ask(way)} undo={mine === null ? null : () => { onChange(mine); setMine(null); }} />}
            {problem && <Notice tone="warn">{problem}</Notice>}
        </div>
    );
}

const Locked = ({ label, value }: { label: string; value: string }) => <div className="min-w-0 rounded-control bg-canvas px-3.5 py-2.5"><p className="flex items-center gap-1.5 text-sm text-ink-soft"><Lock size={13} aria-hidden />{label}</p><p className="truncate font-medium">{value}</p></div>;

/** With a confirmed mobile an agent can check you in at an open home, and you hear news by text. */
function MyMobile({ me }: { me: Me }) {
    const [open, setOpen] = useState(false);
    if (!me.mobile && !me.mobileCan) return null;
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-control border border-line p-3.5"><div className="min-w-0"><p className="text-sm text-ink-soft">Your own mobile, from when you joined</p><p className="font-medium">{me.mobile ?? 'No mobile yet'} {me.mobileOk ? <Badge tone="good">Confirmed</Badge> : <Badge tone="warn">Not confirmed</Badge>}</p><p className="text-sm text-ink-soft">{me.mobileOk ? 'Agents find you by this number at an open home.' : me.mobileCan ? 'Confirm it, and agents find you by this number at an open home.' : 'You can confirm it when our text messages are on. Your member code always works.'}</p></div>
            {me.mobileCan && <Button look="line" onClick={() => setOpen(true)}>{me.mobileOk ? 'Change' : 'Confirm mobile'}</Button>}
            <Dialog title="Your mobile" open={open} onClose={() => setOpen(false)}><MobileCode phone={me.mobile} waiting={me.mobileWaits} done={() => setOpen(false)} /></Dialog></div>
    );
}

function MyPage({ me, kinds, ...ai }: { me: Me; kinds: Record<string, string> } & Ai) {
    const form = useForm<{ show_costs: boolean; works_in: string[]; headline: string; about: string; phone: string; address: string; calendar_link: string; links: Record<string, string>; is_shown: boolean; photo: File | null }>({ show_costs: me.show_costs, works_in: me.worksIn ?? [], headline: me.headline ?? '', about: me.about ?? '', phone: me.phone ?? '', address: me.address ?? '', calendar_link: me.calendar_link ?? '', links: Object.fromEntries(Object.keys(kinds).map((key) => [key, me.links[key] ?? ''])), is_shown: me.is_shown, photo: null });
    const [writing, setWriting] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const errors = form.errors as Record<string, string>;
    const line = async () => { setWriting(true); setProblem(null); const answer = await postJson<{ line: string | null; left: number; problem: string | null }>('/profile/line', { about: form.data.about }); setWriting(false); if (answer?.line) form.setData('headline', answer.line); if (answer) ai.setLeft(answer.left); setProblem(answer === null ? 'That did not work. Please try again.' : answer.problem); };
    return (
        <Card title={me.name}>
            <div className="mb-4"><MyMobile me={me} /></div>
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); if (me.fields.length && form.data.works_in.length === 0) { form.setError('works_in', 'Choose one or more.'); return; } form.post('/profile', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('photo', null) }); }}>
                <div className="flex items-center gap-4">{me.photo ? <img src={me.photo} alt="You, as people see you now" className="size-20 shrink-0 rounded-pill object-cover" /> : <span aria-hidden className="grid size-20 shrink-0 place-items-center rounded-pill bg-action-soft text-2xl font-bold text-action-dark">{me.name.split(' ').slice(0, 2).map((part) => part[0]).join('')}</span>}<div className="min-w-0 flex-1"><FileField label={me.photo ? 'Change your photo' : 'Your photo'} help="A clear face, up to 15 MB" accept="image/jpeg,image/png,image/webp" file={form.data.photo} onChange={(file) => form.setData('photo', file)} error={form.errors.photo} /></div></div>
                {me.fields.length > 0 && <WorksIn options={me.fields} value={form.data.works_in} onChange={(next) => { form.setData('works_in', next); form.clearErrors('works_in'); }} error={errors.works_in} />}
                <div className="grid gap-2.5 sm:grid-cols-2"><Locked label="Email you signed up with" value={me.email} /><Locked label="Your member code, so people find you in SRE Mail" value={me.code} /></div>
                <div><TextField label="One line about you" maxLength={120} placeholder="Such as: Homes on the Bellarine" value={form.data.headline} onChange={(event) => form.setData('headline', event.target.value)} error={form.errors.headline} />{ai.ai.on && <Button look="line" className="mt-2" busy={writing} busyText="Writing" onClick={line}><Sparkles size={17} aria-hidden />Write it with AI</Button>}{problem && <div className="mt-2"><Notice tone="warn">{problem}</Notice></div>}</div>
                <div><TextField label="Phone people may call" help="Everybody sees it on your public page." type="tel" autoComplete="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={form.errors.phone} />{me.mobile && form.data.phone.trim() === '' && <button type="button" onClick={() => form.setData('phone', me.mobile ?? '')} className="min-h-11 font-semibold text-action-dark hover:underline">Use {me.mobile}</button>}</div>
                <AddressParts label="Address" help={me.works ? 'It stands in your signature. Leave it empty if you like.' : 'Only you see it. Your offers are filled in with it.'} value={form.data.address} onChange={(address) => form.setData('address', address)} error={form.errors.address} />
                <TextField label="Link where people book a time" type="url" placeholder="https://calendly.com/you" value={form.data.calendar_link} onChange={(event) => form.setData('calendar_link', event.target.value)} error={form.errors.calendar_link} />
                <fieldset><legend className="mb-2 font-bold">Your social pages</legend><div className="grid gap-3 sm:grid-cols-2">{Object.entries(kinds).map(([key, label]) => <TextField key={key} label={label} type="url" placeholder="https://" value={form.data.links[key] ?? ''} onChange={(event) => form.setData('links', { ...form.data.links, [key]: event.target.value })} error={errors[`links.${key}`]} />)}</div></fieldset>
                <About who="me" value={form.data.about} onChange={(text) => form.setData('about', text)} error={form.errors.about} {...ai} />
                {me.isPublic && <div className="flex items-center justify-between gap-4 rounded-control border border-line p-3"><span><strong className="block">Show “Cost to buy” on my homes</strong><span className="text-ink-soft">Stamp duty, deposit and loan. Off takes it from all your homes. You can also choose it for one home, under Price.</span></span><Toggle on={form.data.show_costs} label="Show Cost to buy on my homes" onChange={(on) => form.setData('show_costs', on)} /></div>}
                {me.isPublic && <div className="flex items-center justify-between gap-4 rounded-control border border-line p-3"><span><strong className="block">Show my page</strong><span className="text-ink-soft">Off hides you from the agent lists. Your homes stay.</span></span><Toggle on={form.data.is_shown} label="Show my page" onChange={(on) => form.setData('is_shown', on)} /></div>}
                <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            </form>
        </Card>
    );
}

function AgencyPage({ agency, ...ai }: { agency: Agency } & Ai) {
    const form = useForm<{ about: string; phone: string; website: string; email: string; contact: string; address: string; colour: string; logo: File | null }>({ about: agency.about ?? '', phone: agency.phone ?? '', website: agency.website ?? '', email: agency.email ?? '', contact: agency.contact ?? '', address: agency.address ?? '', colour: agency.colour ?? '#241f20', logo: null });
    return (
        <Card title={agency.name}>
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/profile/agency', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('logo', null) }); }}>
                <div style={{ backgroundColor: form.data.colour }} className="grid h-18 place-items-center rounded-control px-4 text-lg font-semibold text-white">{agency.logo ? <img src={agency.logo} alt="Your logo now" className="h-11 w-auto" /> : agency.name}</div>
                <FileField label={agency.logo ? 'Change your logo' : 'Your logo'} help="Best: white or light, on a clear background" accept="image/jpeg,image/png,image/webp" file={form.data.logo} onChange={(file) => form.setData('logo', file)} error={form.errors.logo} />
                <div><label className="flex min-h-12 items-center justify-between gap-4 rounded-control border border-line-strong px-3.5 font-medium">Strip colour<input type="color" value={form.data.colour} onChange={(event) => form.setData('colour', event.target.value)} className="h-11 w-16 cursor-pointer" /></label>{form.errors.colour && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.colour}</p>}</div>
                <TextField label="Main contact" placeholder="Name of the person to ask for" maxLength={120} value={form.data.contact} onChange={(event) => form.setData('contact', event.target.value)} error={form.errors.contact} />
                <TextField label="Office email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
                <TextField label="Office phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={form.errors.phone} />
                <TextField label="Website" type="url" placeholder="https://" value={form.data.website} onChange={(event) => form.setData('website', event.target.value)} error={form.errors.website} />
                <AddressParts label="Office address" value={form.data.address} onChange={(address) => form.setData('address', address)} error={form.errors.address} />
                <About who="agency" value={form.data.about} onChange={(text) => form.setData('about', text)} error={form.errors.about} {...ai} />
                <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            </form>
        </Card>
    );
}
