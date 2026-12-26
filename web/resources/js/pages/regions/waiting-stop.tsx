import { useForm } from '@inertiajs/react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { Button, ButtonLink } from '@/ui/button';

export default function StopWaiting({ token, suburb }: { token: string; suburb: string | null }) {
    const form = useForm({});
    return suburb === null
        ? <WelcomeFrame title="Forgotten" heading="We forgot your address" text="You get no email about this."><ButtonLink href="/" className="min-h-13 w-full">Go to the home page</ButtonLink></WelcomeFrame>
        : <WelcomeFrame title="Forget my address" heading="Forget your address?" text={`You wait for ${suburb}. We take your email off the list at once.`}><form onSubmit={(event) => { event.preventDefault(); form.post(`/waiting/stop/${token}`); }}><Button type="submit" className="min-h-13 w-full" busy={form.processing} busyText="One moment">Forget it</Button></form></WelcomeFrame>;
}
