import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from '@/ui/icons';
import { Qr, saveQr } from '@/ui/qr';
import { Button } from '@/ui/button';

type Props = { link: string; title: string; ad: string | null; home: { photo: string | null; price: string; beds: number | null; baths: number | null; cars: number | null } | null };

/** One sheet for a window or a board. The line about earning is on it, as on every post. */
export default function Print({ link, title, ad, home }: Props) {
    const rooms = home ? [home.beds && `${home.beds} bed`, home.baths && `${home.baths} bath`, home.cars && `${home.cars} car`].filter(Boolean).join(', ') : '';
    return (
        <div className="min-h-dvh bg-canvas px-4 py-5 print:bg-white print:p-0">
            <Head title="QR code" />
            <div className="mx-auto mb-5 flex max-w-2xl items-center justify-between gap-3 print:hidden"><Link href="/shares" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My shares</Link><div className="flex gap-2.5"><Button look="line" onClick={() => void saveQr(`${link}?p=q`, title, title)}><Download size={18} aria-hidden />Download</Button><Button onClick={() => window.print()} className="max-sm:hidden"><Printer size={18} aria-hidden />Print</Button></div></div>
            <main className="mx-auto flex max-w-2xl flex-col items-center gap-6 rounded-card border border-line bg-white p-6 text-center text-ink sm:p-10 print:max-w-none print:border-0 print:p-6">
                {ad && <p className="w-full text-left text-sm text-ink-soft">{ad.length < 4 ? `${ad}: the person who shares this may earn a reward` : ad}</p>}
                {home?.photo && <img src={home.photo} alt="" className="aspect-3/2 w-full rounded-card object-cover" />}
                <div><h1 className="text-2xl font-bold sm:text-3xl">{home ? home.price : title}</h1>{home && <p className="mt-1.5 text-lg">{title}</p>}{rooms && <p className="mt-1 text-lg font-semibold">{rooms}</p>}</div>
                <Qr link={`${link}?p=q`} label={`QR code for ${title}`} className="size-60" />
                <p className="text-lg"><strong className="block text-xl font-bold">Point your camera here</strong><span className="wrap-anywhere">{link.replace(/^https?:\/\//, '')}</span></p>
                <img src="/brand/logo.webp" alt="Social Real Estate" className="h-12 w-auto" />
            </main>
        </div>
    );
}
