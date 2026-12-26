import { FacebookSign, GoogleSign, LinkedInSign, type LucideIcon } from '@/ui/icons';

export type OtherAccount = { key: string; label: string };
const signs: Record<string, [LucideIcon, string]> = { google: [GoogleSign, 'text-[#4285f4]'], facebook: [FacebookSign, 'text-[#0866ff]'], linkedin: [LinkedInSign, 'text-[#0a66c2]'] };

/** A real link, because the browser leaves our site here. */
export function OtherAccounts({ list, role, start }: { list: OtherAccount[]; role?: string; start: string }) {
    if (list.length === 0) return null;
    return (
        <div role="group" aria-label={`${start} another account`} className="flex gap-2.5">{list.map((one) => {
            const [Sign, colour] = signs[one.key] ?? [GoogleSign, ''];
            return <a key={one.key} href={`/sign-in-with/${one.key}${role ? `?role=${role}` : ''}`} className="flex min-h-11 flex-1 items-center justify-center gap-2 rounded-control border border-line-strong font-semibold hover:bg-canvas max-sm:flex-col max-sm:gap-0.5 max-sm:py-1.5 max-sm:text-sm"><Sign size={20} aria-hidden className={colour} /><span className="sr-only">{start}</span>{one.label}</a>;
        })}</div>
    );
}
