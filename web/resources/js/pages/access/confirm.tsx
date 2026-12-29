import { router } from '@inertiajs/react';
import { WelcomeFrame } from '@/layouts/welcome-frame';
import { ProofWays, type Ways } from '@/ui/proof-ways';

export default function Confirm(ways: Ways) {
    return (
        <WelcomeFrame title="Confirm it is you" heading="Confirm it is you" text="We ask this before money, bank details and changes to your sign-in.">
            <ProofWays {...ways} onDone={() => router.visit('/account/confirm?done=1')} />
        </WelcomeFrame>
    );
}
