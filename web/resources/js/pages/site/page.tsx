import { formatDateTime } from '@/lib/format';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { Words } from '@/ui/public/words';

export default function Page({ title, html, changedAt }: { title: string; html: string; changedAt: string | null }) {
    return <SiteShell title={title}><article className={`${wide} py-10 text-lg md:py-14`}><div className="mx-auto max-w-3xl"><h1 className="text-3xl font-bold sm:text-4xl">{title}</h1>{changedAt && <p className="mt-1 text-ink-soft">Last changed {formatDateTime(changedAt)}</p>}<Words html={html} /></div></article></SiteShell>;
}
