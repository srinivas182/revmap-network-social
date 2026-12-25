import { usePage } from '@inertiajs/react';
import { Award, Share2 } from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { ShareDialog } from '@/ui/public/share-dialog';
import { SiteShell } from '@/ui/public/site-shell';
import { creditWords } from './thanks';
import { Join, type Person } from './wall';

export default function One({ person }: { person: Person }) {
    const [sharing, setSharing] = useState(false);
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    return (
        <SiteShell title={`Thank you, ${person.name}`}>
            <div className="mx-auto w-full max-w-2xl px-4 py-12 text-center">
                <span aria-hidden className="mx-auto grid size-28 place-items-center rounded-pill bg-warn-soft text-warn"><Award size={60} /></span>
                <h1 className="mt-5 text-3xl font-bold wrap-anywhere sm:text-5xl">Thank you, {person.name}</h1>
                <p className="mt-4 text-xl">{person.message}</p>
                <p className="mt-3 text-ink-soft">Live since {formatDate(person.on)}</p>
                {person.credits > 0 && <p className="mt-1 text-lg font-semibold text-good">Earned {creditWords(person.credits)}</p>}
                <div className="mx-auto mt-6 grid max-w-md grid-cols-2 gap-2.5"><Button onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share</Button><ButtonLink href="/thanks" look="line">See everyone</ButtonLink></div>
                <Join signedIn={signedIn} />
            </div>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/thanks/${person.token}`} title={`${person.name} helped make Social Real Estate better`} />
        </SiteShell>
    );
}
