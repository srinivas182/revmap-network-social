import { useForm } from '@inertiajs/react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button, ButtonLink } from '@/ui/button';

/** For the person who got the email. One button, no account and no questions. */
export default function Stop({ token, company, isDone }: { token: string; company: string; isDone: boolean }) {
    const form = useForm({});
    return isDone
        ? <WelcomeFrame title="Emails stopped" heading="Done. No more emails" text={`${company} does not send you campaigns any more. You still get what you ask for yourself, such as a visit.`}><ButtonLink href="/" className="min-h-13 w-full">Go to the home page</ButtonLink></WelcomeFrame>
        : <WelcomeFrame title="Stop these emails" heading="Stop these emails?" text={`You get no more campaigns from ${company}. It works at once.`}><form onSubmit={(event) => { event.preventDefault(); form.post(`/campaigns/stop/${token}`); }}><Button type="submit" className="min-h-13 w-full" busy={form.processing} busyText="One moment">Stop the emails</Button></form></WelcomeFrame>;
}
