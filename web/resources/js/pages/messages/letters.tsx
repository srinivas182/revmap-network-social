import { Head, router } from '@inertiajs/react';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Button } from '@/ui/button';

type Props = { letters: { key: string; name: string; when: string; subject: string }[]; canEmail: boolean; email: string };

export default function Letters({ letters, canEmail, email }: Props) {
    return (
        <>
            <Head title="Emails" />
            <PageTitle title="Emails">Every kind of email people get. The names and homes in these examples are made up.</PageTitle>
            {!canEmail && <div className="mb-4"><Notice tone="warn">Email is not on yet, so tests cannot be sent. Set up Brevo in Integrations.</Notice></div>}
            <Card><ul>{letters.map((one) => (
                <li key={one.key} className="flex flex-col gap-3 border-t border-line py-4 first:border-0 first:pt-0 last:pb-0 sm:flex-row sm:items-center">
                    <div className="min-w-0 flex-1"><h2 className="font-semibold">{one.name}</h2><p className="text-ink-soft">{one.when}</p><p className="truncate text-sm text-ink-soft">Subject: {one.subject}</p></div>
                    <div className="grid grid-cols-2 gap-2.5 sm:w-80"><a href={`/admin/emails/${one.key}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center justify-center rounded-control border border-line-strong bg-surface px-4 font-semibold hover:bg-canvas">See it</a><Button disabled={!canEmail} className="px-4" onClick={() => router.post(`/admin/emails/${one.key}`, {}, { preserveScroll: true })}>Send me a test</Button></div>
                </li>
            ))}</ul></Card>
            {canEmail && <p className="mt-3 text-ink-soft">Tests go to {email}.</p>}
        </>
    );
}
