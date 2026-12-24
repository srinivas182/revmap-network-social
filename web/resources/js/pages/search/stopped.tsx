import { WelcomeFrame } from '@/layouts/welcome-frame';
import { ButtonLink } from '@/ui/button';

export default function Stopped({ name }: { name: string | null }) {
    return <WelcomeFrame title="Emails stopped" heading="No more emails" text={name ? `We stopped the emails for “${name}”.` : 'This search was removed, so no more emails will come.'}><ButtonLink href="/saved" className="min-h-13 w-full">See my saved searches</ButtonLink></WelcomeFrame>;
}
