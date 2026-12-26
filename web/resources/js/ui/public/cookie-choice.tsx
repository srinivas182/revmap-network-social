import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { measure, type Measure } from '@/lib/measure';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';

const OPEN = 'sre-cookies';
/** The link in the footer opens the question again. */
export const askAgain = () => window.dispatchEvent(new Event(OPEN));

/** One question, two buttons of the same size. Nothing loads before a yes, and "No" is as easy as "Yes". */
export function CookieChoice() {
    const one = (usePage().props as { measure?: Measure | null }).measure ?? null;
    const [open, setOpen] = useState(false);
    const [said, setSaid] = useState<string | null>(null);
    useEffect(() => { if (one) measure(one); }, [one]);
    useEffect(() => { const show = () => setOpen(true); window.addEventListener(OPEN, show); return () => window.removeEventListener(OPEN, show); }, []);
    if (!one || (!open && (one.said !== null || said !== null))) return null;
    const answer = async (yes: boolean) => {
        const worked = await postJson('/choice', { yes });
        setSaid(yes ? 'yes' : 'no'); setOpen(false);
        // The page opens again with the choice: with the counting after a yes, and without any of it after a no.
        if (worked && (yes || one.said === 'yes')) window.location.reload();
    };
    return (
        <section aria-label="Cookies" className="fixed inset-x-3 bottom-3 z-40 mx-auto max-w-xl rounded-2xl border border-line bg-surface p-4 shadow-2xl sm:p-5">
            <h2 className="font-bold">May we count your visit?</h2>
            <p className="mt-1 text-ink-soft">With a yes, Google and Meta tell us which pages help people. We never give them your name, email or searches. The site works the same with a no. <a href="/privacy-policy" className="font-medium text-action-dark underline">Privacy Policy</a></p>
            <div className="mt-3 grid grid-cols-2 gap-2.5"><Button look="line" className="w-full" onClick={() => void answer(false)}>No, thank you</Button><Button look="line" className="w-full" onClick={() => void answer(true)}>Yes, that is fine</Button></div>
        </section>
    );
}
