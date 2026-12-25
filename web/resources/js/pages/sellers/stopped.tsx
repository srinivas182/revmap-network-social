import { WelcomeFrame } from '@/layouts/welcome-frame';
import { ButtonLink } from '@/ui/button';

export default function Stopped() {
    return <WelcomeFrame title="Emails stopped" heading="No more weekly emails" text="Your reports stay on your page. You can start the emails there again."><ButtonLink href="/sell" className="min-h-13 w-full">See my home</ButtonLink></WelcomeFrame>;
}
