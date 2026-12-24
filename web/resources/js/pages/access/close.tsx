import { useForm } from '@inertiajs/react';
import { ButtonLink, Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { SiteShell } from '@/ui/public/site-shell';

export default function Close({ days, signedIn, why }: { days: number; signedIn: boolean; why: string | null }) {
    const form = useForm({ sure: false });
    return (
        <SiteShell title="Close your account">
            <div className="mx-auto max-w-2xl px-4 py-10 md:py-14">
                <h1 className="text-3xl font-bold sm:text-4xl">Close your account</h1>
                <p className="mt-3 text-lg">You are signed out on every device at once. For {days} days you can come back by signing in. After that we remove your details, and nobody can bring them back.</p>
                <h2 className="mt-7 text-xl font-bold">What we remove</h2>
                <ul className="mt-2 list-disc space-y-1 pl-6"><li>Your name, email, phone number and ways to sign in</li><li>Saved homes, folders and searches</li><li>Your alerts and coming visits</li></ul>
                <h2 className="mt-7 text-xl font-bold">What stays, and why</h2>
                <ul className="mt-2 list-disc space-y-1 pl-6"><li>Questions you sent to an agent stay with that agent for as long as our Privacy Policy says</li><li>Invoices stay for as long as tax law asks</li></ul>
                <div className="mt-8 rounded-card border border-line bg-canvas p-5">
                    {!signedIn ? <><p className="mb-4">Sign in first, so we know it is your account. Then open this page again.</p><ButtonLink href="/login" className="w-full">Sign in</ButtonLink></> : why ? <Notice tone="warn">{why}</Notice> : <form onSubmit={(event) => { event.preventDefault(); form.post('/account/close'); }}>
                        <label className="flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.sure} onChange={(event) => form.setData('sure', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" />I want to close my account.</label>
                        {form.errors.sure && <p role="alert" className="mt-2 font-medium text-bad">{form.errors.sure}</p>}
                        <Button type="submit" look="danger" busy={form.processing} className="mt-4 min-h-13 w-full">Close my account</Button>
                    </form>}
                </div>
            </div>
        </SiteShell>
    );
}
