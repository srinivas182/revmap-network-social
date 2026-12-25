import { Download, Phone } from 'lucide-react';
import { ButtonLink } from '@/ui/button';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { Sheet, type SheetData } from './sheet';

export default function Shared({ sheet, token }: { sheet: SheetData | null; token: string | null }) {
    if (!sheet) return <SiteShell title="This report has ended"><div className={`${wide} py-14 text-center`}><h1 className="text-3xl font-bold">This report has ended</h1><p className="mx-auto mt-3 max-w-lg text-lg text-ink-soft">Ask the person who sent it for a new link.</p><div className="mt-6 flex justify-center"><ButtonLink href="/">Go to the front page</ButtonLink></div></div></SiteShell>;
    return <SiteShell title={sheet.title}><div className="bg-canvas"><div className="mx-auto max-w-4xl px-4 py-6 lg:py-10"><Sheet sheet={sheet} /><div className="mt-4 grid gap-2.5 sm:grid-cols-2">{sheet.by.phone && <ButtonLink href={`tel:${sheet.by.phone.replace(/\s/g, '')}`} plain><Phone size={18} aria-hidden />Call {sheet.by.name.split(' ')[0]}</ButtonLink>}<ButtonLink href={`/report/${token}/pdf`} look="line" plain><Download size={18} aria-hidden />PDF</ButtonLink></div></div></div></SiteShell>;
}
