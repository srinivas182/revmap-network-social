import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { ScoreMark } from './score';

type Item = { id: number; kind: string; score: number | null; why: string | null; page: string | null; hasPicture: boolean; isPrivate: boolean; title: string; words: string; log: string };

export default function MakePack({ items }: { items: Item[] }) {
    const form = useForm({ items: items.map((one) => ({ id: one.id, title: one.title, words: one.words, picture: false })), read: false });
    const change = (id: number, with_: Partial<{ title: string; words: string; picture: boolean }>) => form.setData('items', form.data.items.map((one) => (one.id === id ? { ...one, ...with_ } : one)));
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <>
            <Head title="Work pack" />
            <Link href="/admin/ideas" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Ideas and issues</Link>
            <PageTitle title={`Work pack with ${items.length} ${items.length === 1 ? 'item' : 'items'}`}>This is everything that leaves SRE. We took out names, emails, phone numbers and keys. Read it once, and change what still says who it was.</PageTitle>
            {items.some((one) => one.isPrivate) && <div className="mb-4"><Notice tone="bad">There is a security report in this pack. Give it only to someone who fixes it, and never put it in a chat with others.</Notice></div>}
            <form onSubmit={(event) => { event.preventDefault(); form.post('/admin/ideas/pack'); }} className="grid gap-4 lg:gap-5">
                {items.map((one, at) => {
                    const now = form.data.items[at];
                    return now && (
                        <Card key={one.id}>
                            <div className="mb-4 flex items-center gap-3"><ScoreMark score={one.score} level={null} /><p className="min-w-0 flex-1 text-ink-soft">Number {one.id}. {one.why ?? 'No score yet'}{one.page && `. Page ${one.page}`}</p></div>
                            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                                <div className="grid gap-4">
                                    <TextField label="Title" required maxLength={200} value={now.title} onChange={(event) => change(one.id, { title: event.target.value })} error={errors[`items.${at}.title`]} />
                                    <TextArea label="What they told us" required rows={6} maxLength={20000} value={now.words} onChange={(event) => change(one.id, { words: event.target.value })} error={errors[`items.${at}.words`]} />
                                </div>
                                <div className="grid min-w-0 gap-4">
                                    {one.log && <div><p className="mb-1.5 font-medium">Log</p><pre className="max-h-64 overflow-auto rounded-control bg-canvas p-3 text-sm whitespace-pre-wrap wrap-anywhere">{one.log}</pre></div>}
                                    {one.hasPicture ? <div><a href={`/admin/ideas/${one.id}/picture`} target="_blank" rel="noopener"><img src={`/admin/ideas/${one.id}/picture`} alt="What they sent. Opens large" className="max-h-64 rounded-control border border-line" /></a><label className="mt-1 flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 accent-action" checked={now.picture} onChange={(event) => change(one.id, { picture: event.target.checked })} />Add this picture. It shows nobody's name or details</label></div> : !one.log && <p className="text-ink-soft">No picture and no log for this one.</p>}
                                </div>
                            </div>
                        </Card>
                    );
                })}
                <Card>
                    <label className="flex min-h-11 items-center gap-3 font-medium"><input type="checkbox" className="size-5 accent-action" checked={form.data.read} onChange={(event) => form.setData('read', event.target.checked)} />I read it, and nothing says who told us</label>
                    {form.errors.read && <p className="mt-1 text-bad" role="alert">{form.errors.read}</p>}
                    <Button type="submit" busy={form.processing} busyText="Making it" className="mt-3 w-full sm:w-72">Make the work pack</Button>
                </Card>
            </form>
        </>
    );
}
