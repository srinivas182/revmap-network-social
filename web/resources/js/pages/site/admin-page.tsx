import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Words } from '@/ui/public/words';
import { TextArea } from '@/ui/text-area';

type Props = { slug: string; legal: boolean; title: string; body: string; original: string; versions: { id: number; at: string; by: string | null }[] };

export default function AdminPage({ slug, legal, title, body, original, versions }: Props) {
    const form = useForm({ title, body });
    const [seen, setSeen] = useState<string | null>(null);
    const look = async () => setSeen((await postJson<{ html: string }>('/admin/pages/look', { body: form.data.body }))?.html ?? null);
    return (
        <>
            <Head title={title} />
            <Link href="/admin/pages" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All pages</Link>
            <PageTitle title={title}>socialrealestate.ai/{slug}</PageTitle>
            {legal && <div className="mb-4"><Notice tone="warn">People agree to these words when they join. Have a lawyer read each change, and tell members about important ones.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[2fr_1fr] lg:items-start lg:gap-5">
                <Card><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/pages/${slug}`, { preserveScroll: true }); }}><TextField label="Title" required maxLength={100} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} /><TextArea label="Words" required rows={24} value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={form.errors.body} /><div className="flex flex-wrap gap-2.5"><Button type="submit" busy={form.processing}>Save</Button><Button look="line" onClick={look}>See how it looks</Button><Button look="line" onClick={() => form.setData('body', original)} disabled={form.data.body === original}>Use the standard words</Button></div></form></Card>
                <div className="grid gap-4 lg:gap-5">
                    <Card title="How to write"><ul className="space-y-1.5"><li><code>## Heading</code> makes a heading</li><li><code>- Line</code> makes a list</li><li><code>**Bold**</code> makes bold words</li><li><code>[Words](https://…)</code> makes a link</li></ul><p className="mt-3 text-ink-soft">{'{company}'}, {'{email}'} and {'{website}'} are filled in from Settings.</p></Card>
                    <Card title="Versions">{versions.length === 0 ? <p className="text-ink-soft">Standard words. Nothing changed yet.</p> : <ul>{versions.map((one) => <li key={one.id} className="border-t border-line py-2 first:border-0">{formatDateTime(one.at)}<span className="block text-ink-soft">{one.by ?? 'Someone who left'}</span></li>)}</ul>}</Card>
                </div>
            </div>
            <Dialog title="How it looks" open={seen !== null} onClose={() => setSeen(null)}>{seen !== null && <div className="max-h-[70dvh] overflow-y-auto"><Words html={seen} /></div>}</Dialog>
        </>
    );
}
