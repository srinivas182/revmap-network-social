import { Head, useForm } from '@inertiajs/react';
import { ChevronRight, Copy, Plus } from 'lucide-react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { Words } from '@/ui/public/words';
import { TextArea } from '@/ui/text-area';

type Article = { id: number; slug: string; title: string; topic: string; body: string; isPublic: boolean; yes: number; no: number };
type Props = { articles: Article[]; topics: { key: string; label: string }[]; inbound: { domain: string | null; address: string } };

const isWeak = (one: Article) => one.no >= 3 && one.no > one.yes;

export default function AdminHelp({ articles, topics, inbound }: Props) {
    const [open, setOpen] = useState<Article | null>(null);
    const [copied, setCopied] = useState(false);
    const yes = articles.reduce((sum, one) => sum + one.yes, 0);
    const votes = yes + articles.reduce((sum, one) => sum + one.no, 0);
    return (
        <>
            <Head title="Help pages" />
            <PageTitle title="Help pages" actions={<Button onClick={() => setOpen({ id: 0, slug: '', title: '', topic: topics[0]?.key ?? 'other', body: '', isPublic: true, yes: 0, no: 0 })}><Plus size={19} aria-hidden />New page</Button>}>People read these before they ask. Pages that do not help show a warning.</PageTitle>
            <KpiGrid items={[{ label: 'Pages', value: String(articles.length), note: `${articles.filter((one) => !one.isPublic).length} hidden`, tone: 'plain' }, { label: 'It helped', value: votes === 0 ? 'No votes yet' : `${Math.round((yes / votes) * 100)}%`, note: votes === 0 ? 'People vote under each page' : `Of ${votes} votes`, tone: votes === 0 ? 'plain' : yes / votes >= 0.7 ? 'good' : 'warn' }, { label: 'Need work', value: String(articles.filter(isWeak).length), note: 'More say no than yes', tone: articles.some(isWeak) ? 'warn' : 'good' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card><ul>{[...articles].sort((a, b) => Number(isWeak(b)) - Number(isWeak(a))).map((one) => { return <li key={one.id} className="border-t border-line first:border-0"><button type="button" onClick={() => setOpen(one)} className="flex min-h-16 w-full items-center gap-3 py-2.5 text-left hover:text-action-dark"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong><span className="text-ink-soft">{topics.find((topic) => topic.key === one.topic)?.label}. {one.yes} helped, {one.no} not</span>{one.yes + one.no > 0 && <span aria-hidden className="mt-1.5 block h-1.5 max-w-60 overflow-hidden rounded-pill bg-warn-soft"><span className="block h-full rounded-pill bg-chart-3" style={{ width: `${(one.yes / (one.yes + one.no)) * 100}%` }} /></span>}</span>{!one.isPublic && <Badge>Hidden</Badge>}{isWeak(one) && <Badge tone="warn">Needs work</Badge>}<ChevronRight size={20} aria-hidden className="text-ink-soft" /></button></li>; })}</ul></Card>
                <Card title="Answers by email"><p className="mb-3">{inbound.domain ? <Badge tone="good">On for {inbound.domain}</Badge> : <Badge>Off</Badge>}</p><p className="text-ink-soft">People without an account answer on a private page. With these steps they can also reply to the email itself.</p><ol className="mt-3 list-decimal space-y-1.5 pl-5"><li>In Brevo, add a domain only for this, such as reply.socialrealestate.ai, and set the two MX records Brevo shows.</li><li>In Brevo, make an inbound webhook with the address below.</li><li>Put the domain in Modules and switches, under Messages and help.</li></ol><p className="mt-3 rounded-control bg-canvas px-3.5 py-3 text-sm wrap-anywhere">{inbound.address}</p><Button look="line" className="mt-3 w-full" onClick={() => { void navigator.clipboard.writeText(inbound.address).then(() => setCopied(true)); }}><Copy size={18} aria-hidden />{copied ? 'Copied' : 'Copy the address'}</Button></Card>
            </div>
            <Dialog title={open?.id ? 'Change this page' : 'New help page'} open={open !== null} onClose={() => setOpen(null)}>{open && <Edit article={open} topics={topics} done={() => setOpen(null)} />}</Dialog>
        </>
    );
}

function Edit({ article, topics, done }: { article: Article; topics: Props['topics']; done: () => void }) {
    const form = useForm({ title: article.title, topic: article.topic, body: article.body, is_public: article.isPublic });
    const [seen, setSeen] = useState<string | null>(null);
    const send = { preserveScroll: true, onSuccess: done };
    if (seen !== null) return <div><div className="max-h-[62dvh] overflow-y-auto"><h3 className="text-xl font-bold">{form.data.title}</h3><Words html={seen} /></div><Button look="line" className="mt-4 w-full" onClick={() => setSeen(null)}>Back to the words</Button></div>;
    return (
        <form className="max-h-[74dvh] space-y-4 overflow-y-auto px-1 pb-1" onSubmit={(event) => { event.preventDefault(); if (article.id) form.put(`/admin/help/${article.id}`, send); else form.post('/admin/help', send); }}>
            <TextField label="Title" required maxLength={90} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} />
            <SelectField label="Group" value={form.data.topic} onChange={(event) => form.setData('topic', event.target.value)} error={form.errors.topic} options={topics.map((one) => ({ value: one.key, label: one.label }))} />
            <TextArea label="Words" required rows={11} help="## makes a heading, - makes a list, **words** makes them bold" value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={form.errors.body} />
            <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={form.data.is_public} onChange={(event) => form.setData('is_public', event.target.checked)} className="size-6 accent-action" />Everyone can read it</label>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={async () => setSeen((await postJson<{ html: string }>('/admin/help/look', { body: form.data.body }))?.html ?? null)}>See how it looks</Button><Button type="submit" busy={form.processing}>Save</Button></div>
        </form>
    );
}
