import { Head, router } from '@inertiajs/react';
import { Download } from '@/ui/icons';
import { Card, Empty, PageTitle } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';
import { SelectField } from '@/ui/field';

type Home = { id: number; address: string; photos: string[]; link: string; words: string };

/** Canva opens in its own window, so nothing here gets lost. */
const designs: [string, string, string][] = [
    ['New listing', 'Flyers and posts for a home that is new.', 'https://www.canva.com/templates/s/listing/'],
    ['Any property', 'Flyers, posters, stories and presentations.', 'https://www.canva.com/templates/s/property/'],
    ['Just sold', 'Say thank you, and win the next seller.', 'https://www.canva.com/templates/s/just-sold/'],
];

export default function Canva({ homes, home }: { homes: Record<string, string>; home: Home | null }) {
    const list = Object.entries(homes);
    const away = 'flex min-h-11 items-center justify-center rounded-control px-5 font-semibold';
    return (
        <>
            <Head title="Canva promotion" />
            <PageTitle title="Canva promotion" actions={<a href="https://www.canva.com/login" target="_blank" rel="noopener noreferrer" className={`${away} bg-action text-white hover:bg-action-dark`}>Sign in to Canva</a>}>Make a flyer or a post in Canva, with the photos and words of your home.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="1. Choose a home">
                        {list.length === 0 ? <Empty title="No home yet">When a home is on the site, you find its photos and words here.</Empty> : <SelectField label="Home" options={[{ value: '', label: 'Choose a home' }, ...list.map(([value, label]) => ({ value, label }))]} value={home === null ? '' : String(home.id)} onChange={(event) => router.get('/share/canva', event.target.value === '' ? {} : { home: event.target.value }, { preserveScroll: true })} />}
                    </Card>
                    {home && <Card title="2. Take along">
                        <p className="mb-1.5 font-medium">Words, with your own link</p>
                        <p className="rounded-control bg-canvas p-4 whitespace-pre-line wrap-anywhere">{home.words}</p>
                        <div className="mt-3 grid gap-2.5 sm:grid-cols-2"><CopyButton text={home.words} name="the words" label="Copy the words" /><CopyButton text={home.link} name="the link" label="Copy the link" /></div>
                        {home.photos.length > 0 && <><p className="mt-5 mb-1.5 font-medium">Photos: press one to save it</p>
                            <ul className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">{home.photos.map((one, at) => <li key={one}><a href={one} download={`home-${home.id}-photo-${at + 1}`} className="group relative block overflow-hidden rounded-control border border-line"><img src={one} alt="" loading="lazy" className="aspect-[4/3] w-full object-cover" /><span className="absolute right-2 bottom-2 grid size-11 place-items-center rounded-full bg-surface shadow"><Download size={19} aria-hidden /><span className="sr-only">Save photo {at + 1}</span></span></a></li>)}</ul></>}
                    </Card>}
                </div>
                <Card title={home ? '3. Open Canva' : 'Templates in Canva'}>
                    <ul className="grid gap-4">{designs.map(([title, words, href]) => <li key={title} className="border-t border-line pt-4 first:border-0 first:pt-0"><p className="font-semibold">{title}</p><p className="mb-2.5 text-ink-soft">{words}</p><a href={href} target="_blank" rel="noopener noreferrer" className={`${away} border border-line-strong hover:bg-canvas`} aria-label={`Open Canva: ${title}`}>Open in Canva</a></li>)}</ul>
                    <p className="mt-4 text-sm text-ink-soft">Canva is another company. You sign in there with Google, your email or your phone, and SRE never sees that account. Some templates cost money in Canva.</p>
                </Card>
            </div>
        </>
    );
}
