import { Award, Share2 } from 'lucide-react';
import { useState } from 'react';
import { formatNumber, formatDate } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { ShareDialog } from '@/ui/public/share-dialog';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { creditWords } from './thanks';

export type Person = { token: string; name: string; message: string; credits: number; on: string };
type Props = { people: Person[]; older: string | null; newer: string | null; total: number; live: number; signedIn: boolean };

export default function Wall({ people, older, newer, total, live, signedIn }: Props) {
    const [share, setShare] = useState<Person | null>(null);
    return (
        <SiteShell title="Recognition wall">
            <div className="bg-strip px-4 py-12 text-center text-white md:py-16"><h1 className="text-3xl font-bold sm:text-5xl">Recognition wall</h1><p className="mx-auto mt-3 max-w-2xl text-lg">These people told us how to make Social Real Estate better. We listened, and it is live.</p>{total > 0 && <p className="mt-4 text-lg font-semibold">{formatNumber(total)} {total === 1 ? 'person' : 'people'} on the wall, {formatNumber(live)} {live === 1 ? 'idea' : 'ideas'} live</p>}</div>
            <div className={`${wide} py-10`}>
                {people.length === 0 ? <p className="py-10 text-center text-lg">The first name could be yours.</p> : <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-5">{people.map((one) => <li key={one.token} className="flex flex-col rounded-card border border-line bg-surface p-5"><Name one={one} /><p className="mt-3 flex-1 text-lg">{one.message}</p><Button look="line" className="mt-4 w-full" aria-label={`Share the thank-you to ${one.name}`} onClick={() => setShare(one)}><Share2 size={18} aria-hidden />Share</Button></li>)}</ul>}
                {(older || newer) && <div className="mx-auto mt-6 grid max-w-md grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Newer</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Older</ButtonLink>}</div>}
                <Join signedIn={signedIn} />
            </div>
            {share && <ShareDialog open onClose={() => setShare(null)} path={`/thanks/${share.token}`} title={`${share.name} helped make Social Real Estate better`} />}
        </SiteShell>
    );
}

export function Name({ one }: { one: Person }) {
    return <div className="flex items-center gap-3.5"><span aria-hidden className="grid size-14 shrink-0 place-items-center rounded-pill bg-warn-soft text-warn"><Award size={30} /></span><div className="min-w-0"><h2 className="text-xl leading-tight font-bold wrap-anywhere">{one.name}</h2><p className="text-ink-soft">Live since {formatDate(one.on)}</p>{one.credits > 0 && <p className="font-semibold text-good">Earned {creditWords(one.credits)}</p>}</div></div>;
}

export function Join({ signedIn }: { signedIn: boolean }) {
    return <div className="mx-auto mt-10 max-w-2xl rounded-card bg-action-soft p-6 text-center"><p className="text-xl font-bold">Do you have an idea too?</p><p className="mt-1">Every member can send one. A person reads it, and you see each step.</p><ButtonLink href={signedIn ? '/ideas' : '/join'} className="mt-4 w-full sm:w-60">{signedIn ? 'Send an idea' : 'Join free'}</ButtonLink></div>;
}
