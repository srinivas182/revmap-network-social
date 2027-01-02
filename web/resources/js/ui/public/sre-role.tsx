import { Megaphone } from '@/ui/icons';

/** What SRE does and does not do, in the same words on every page of Stays (Wes, 2 January 2027). */
export function SreRole({ host }: { host?: string }) {
    const owner = host ?? 'the owner';
    return (
        <section aria-label="What SRE does" className="rounded-3xl border-2 border-stay/25 bg-stay-soft p-5">
            <h2 className="flex items-center gap-2.5 text-lg font-bold"><Megaphone size={22} aria-hidden className="shrink-0 text-stay" />SRE only advertises this property</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
                <li>Questions about the property go to {owner}.</li>
                <li>Your booking, your money and any refund are between you and {owner}.</li>
                <li>SRE does not own, manage, insure or guard the property, and does not answer for the property or its owner.</li>
                <li>SRE is not the police. In danger, call <a href="tel:000" className="font-semibold underline">000</a>.</li>
            </ul>
        </section>
    );
}

export const roleLine = 'SRE only advertises this property. The owner answers for it.';
