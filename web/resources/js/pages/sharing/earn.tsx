import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { Card as Home } from '@/pages/search/types';
import { Card, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { FindHome, grid, HomeCard, HomeList, type Page } from './homes';
import { PostKit } from './post-kit';
import { Chips, ShareTabs } from './tabs';

type News = { kind: string; tag: string; words: string; home: Home };
type Props = { today: News[]; mine: Page | null; fresh: Page };

export default function Earn({ today, mine, fresh }: Props) {
    // The server knows the address too, so both draw the same page.
    const address = usePage().url;
    const [open, setOpen] = useState<number | null>(() => Number(new URLSearchParams(address.split('?')[1] ?? '').get('home')) || null);
    const [why, setWhy] = useState<string | null>(null);
    const [finding, setFinding] = useState(false);
    const [kind, setKind] = useState('');
    const kinds = [...new Map(today.map((one) => [one.kind, one.tag])).entries()];
    const news = today.filter((one) => kind === '' || one.kind === kind);
    return (
        <>
            <Head title="Homes to share" />
            <PageTitle title="Share and earn">Find a home and press a sign under it. It opens with the picture, the words and your own link.</PageTitle>
            <ShareTabs />
            <FindHome onOpen={setOpen} onFind={setFinding} />
            {!finding && <div className="mb-5 grid gap-4 lg:gap-5">
                {mine !== null && <HomeList title="Your homes" note="for sale and rent first" first={mine} query={{ mine: '1' }} empty="The homes that you list come here by themselves." onOpen={setOpen} />}
                {today.length > 0 && <Card title="Good to share today">{kinds.length > 1 && <div className="mb-3.5"><Chips label="Why today" items={[{ key: '', label: 'Everything' }, ...kinds.map(([key, label]) => ({ key, label }))]} value={kind} onChange={setKind} /></div>}<ul className={grid}>{news.map((one) => <HomeCard key={one.home.id} home={one.home} tag={one.tag} note={one.words} body={{ why: one.kind }} onMore={() => { setWhy(one.kind); setOpen(one.home.id); }} />)}</ul></Card>}
                <HomeList title={mine === null ? 'Just listed' : 'Just listed by others'} first={fresh} query={{ others: '1' }} empty="New homes come here as soon as they are listed." onOpen={setOpen} />
                <p className="text-sm text-ink-soft">SNB is the money set aside for everyone who shares that home. Who gets it, and if anyone does, depends on the <Link href="/rewards" className="underline">reward rules</Link>.</p>
            </div>}
            <Dialog wide title="Share this home" open={open !== null} onClose={() => { setOpen(null); setWhy(null); }}>{open !== null && <PostKit src={`/share/${open}`} reel={`/share/${open}/reel`} name={`home-${open}`} body={why ? { why } : {}} />}</Dialog>
        </>
    );
}
