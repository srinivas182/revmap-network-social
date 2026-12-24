import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { AiTools, type AiOffer, type AiWay } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { TextArea } from '@/ui/text-area';

type Me = { name: string; headline: string | null; about: string | null; phone: string | null; is_shown: boolean; photo: string | null; page: string };
type Agency = { name: string; about: string | null; phone: string | null; website: string | null; address: string | null; colour: string | null; logo: string | null; page: string };
type Props = { me: Me; agency: Agency | null; ai: AiOffer; approved: boolean };

export default function Profile({ me, agency, ai, approved }: Props) {
    const [left, setLeft] = useState(ai.left);
    return (
        <>
            <Head title="Public page" />
            <PageTitle title="Public page" actions={approved ? <><ButtonLink look="line" href={me.page}>See my page</ButtonLink>{agency && <ButtonLink look="line" href={agency.page}>See agency page</ButtonLink>}</> : undefined}>What buyers and sellers see about you.</PageTitle>
            {!approved && <div className="mb-4"><Notice>Your page opens when you are approved. You can get it ready now.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5"><MyPage me={me} ai={ai} left={left} setLeft={setLeft} />{agency && <AgencyPage agency={agency} ai={ai} left={left} setLeft={setLeft} />}</div>
        </>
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

function MyPage({ me, ...ai }: { me: Me } & Ai) {
    const form = useForm<{ headline: string; about: string; phone: string; is_shown: boolean; photo: File | null }>({ headline: me.headline ?? '', about: me.about ?? '', phone: me.phone ?? '', is_shown: me.is_shown, photo: null });
    return (
        <Card title={me.name}>
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/profile', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('photo', null) }); }}>
                <div className="flex items-center gap-4">{me.photo && <img src={me.photo} alt="You, as people see you now" className="size-20 shrink-0 rounded-pill object-cover" />}<div className="min-w-0 flex-1"><FileField label={me.photo ? 'Change your photo' : 'Your photo'} help="A clear face, up to 15 MB" accept="image/jpeg,image/png,image/webp" file={form.data.photo} onChange={(file) => form.setData('photo', file)} error={form.errors.photo} /></div></div>
                <TextField label="One line about you" maxLength={120} placeholder="Such as: Homes on the Bellarine" value={form.data.headline} onChange={(event) => form.setData('headline', event.target.value)} error={form.errors.headline} />
                <TextField label="Phone people may call" type="tel" autoComplete="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={form.errors.phone} />
                <About who="me" value={form.data.about} onChange={(text) => form.setData('about', text)} error={form.errors.about} {...ai} />
                <div className="flex items-center justify-between gap-4 rounded-control border border-line p-3"><span><strong className="block">Show my page</strong><span className="text-ink-soft">Off hides you from the agent lists. Your homes stay.</span></span><Toggle on={form.data.is_shown} label="Show my page" onChange={(on) => form.setData('is_shown', on)} /></div>
                <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            </form>
        </Card>
    );
}

function AgencyPage({ agency, ...ai }: { agency: Agency } & Ai) {
    const form = useForm<{ about: string; phone: string; website: string; address: string; colour: string; logo: File | null }>({ about: agency.about ?? '', phone: agency.phone ?? '', website: agency.website ?? '', address: agency.address ?? '', colour: agency.colour ?? '#241f20', logo: null });
    return (
        <Card title={agency.name}>
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/profile/agency', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('logo', null) }); }}>
                <div style={{ backgroundColor: form.data.colour }} className="grid h-18 place-items-center rounded-control px-4 text-lg font-semibold text-white">{agency.logo ? <img src={agency.logo} alt="Your logo now" className="h-11 w-auto" /> : agency.name}</div>
                <FileField label={agency.logo ? 'Change your logo' : 'Your logo'} help="Best: white or light, on a clear background" accept="image/jpeg,image/png,image/webp" file={form.data.logo} onChange={(file) => form.setData('logo', file)} error={form.errors.logo} />
                <div><label className="flex min-h-12 items-center justify-between gap-4 rounded-control border border-line-strong px-3.5 font-medium">Strip colour<input type="color" value={form.data.colour} onChange={(event) => form.setData('colour', event.target.value)} className="h-11 w-16 cursor-pointer" /></label>{form.errors.colour && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.colour}</p>}</div>
                <TextField label="Phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={form.errors.phone} />
                <TextField label="Website" type="url" placeholder="https://" value={form.data.website} onChange={(event) => form.setData('website', event.target.value)} error={form.errors.website} />
                <TextField label="Office address" value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} />
                <About who="agency" value={form.data.about} onChange={(text) => form.setData('about', text)} error={form.errors.about} {...ai} />
                <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            </form>
        </Card>
    );
}
