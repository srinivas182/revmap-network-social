import { ButtonLink } from '@/ui/button';
import { SiteShell, wide } from '@/ui/public/site-shell';

export default function NotYours() {
    return <SiteShell title="Invitation"><div className={`${wide} py-14 text-center`}><h1 className="text-3xl font-bold">This invitation is for another email</h1><p className="mx-auto mt-3 max-w-lg text-lg text-ink-soft">Sign in with the email that got the invitation, and check that email first under Security. Or ask the agent for a new one.</p><div className="mt-6 flex justify-center"><ButtonLink href="/early">See Early Access</ButtonLink></div></div></SiteShell>;
}
