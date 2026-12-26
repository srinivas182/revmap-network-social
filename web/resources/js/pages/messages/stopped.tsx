import { WelcomeFrame } from '@/layouts/welcome-frame';
import { ButtonLink } from '@/ui/button';

export default function Stopped() {
    return <WelcomeFrame title="Emails stopped" heading="No more news" text="We do not send you news by email any more. You still get what you asked for, such as answers and visits."><ButtonLink href="/alerts" className="min-h-13 w-full">Choose what we email me</ButtonLink></WelcomeFrame>;
}
