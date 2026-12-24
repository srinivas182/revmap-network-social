import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { formatDateTime } from '@/lib/format';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';

export default function AdminPages({ pages }: { pages: { slug: string; title: string; legal: boolean; versions: number; changedAt: string | null }[] }) {
    const waiting = pages.some((one) => one.legal && one.versions === 0);
    return (
        <>
            <Head title="Website pages" />
            <PageTitle title="Website pages">Change the words on the site. Every version is kept.</PageTitle>
            {waiting && <div className="mb-4"><Notice tone="warn">The Terms of Use and Privacy Policy are our standard words. Please have a lawyer read them before launch.</Notice></div>}
            <Card><ul>{pages.map((one) => <li key={one.slug} className="border-t border-line first:border-0"><Link href={`/admin/pages/${one.slug}`} className="flex min-h-16 items-center gap-3 py-2 hover:text-action-dark"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong><span className="text-ink-soft">{one.changedAt ? `Changed ${formatDateTime(one.changedAt)}` : 'Standard words'}</span></span><Badge tone={one.versions > 0 ? 'good' : one.legal ? 'warn' : 'plain'}>{one.versions > 0 ? 'Yours' : one.legal ? 'Needs a lawyer' : 'Standard'}</Badge><ChevronRight size={20} aria-hidden className="text-ink-soft" /></Link></li>)}</ul></Card>
        </>
    );
}
