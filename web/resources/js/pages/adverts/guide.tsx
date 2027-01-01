/** Where each advert stands, and which picture fits. Drawn small, so HQ and an advertiser see it at one look. */
export function AdvertGuide() {
    const plain = 'rounded bg-canvas';
    const spot = 'grid place-items-center rounded border-2 border-action bg-action-soft px-1 text-center text-xs font-bold text-action-dark';
    const rows: [number, string, string][] = [
        [1, 'End of the page', 'Words and a button on the whole width. No picture.'], [2, 'Middle of the page', 'Words and a button on the whole width. No picture.'], [3, 'Right side, top', 'A picture of 1200 × 800 pixels (3:2), with words under it.'],
        [4, 'Right side, below', 'A picture of 1200 × 800 pixels (3:2), with words under it.'], [5, 'In the photo list', 'A picture of 1200 × 900 pixels (4:3). The sides may be cut a little.'], [6, 'After the last photo', 'A picture of 1600 × 900 pixels (16:9), as large as the photos.'],
    ];
    return (
        <div className="grid gap-6">
            <div className="grid gap-5 md:grid-cols-2">
                <figure><figcaption className="mb-2 font-semibold">The page of a home</figcaption><div aria-hidden className="grid gap-2 rounded-card border border-line bg-surface p-3"><div className={`${plain} h-20`} /><div className="grid grid-cols-[1.7fr_1fr] gap-2"><div className="grid gap-2"><div className={`${plain} h-14`} /><div className={`${spot} h-9`}>2</div><div className={`${plain} h-16`} /></div><div className="grid content-start gap-2"><div className={`${spot} h-16`}>3</div><div className={`${plain} h-7`} /><div className={`${spot} h-12`}>4</div></div></div><div className={`${spot} h-9`}>1</div></div></figure>
                <figure><figcaption className="mb-2 font-semibold">The photos of a home</figcaption><div aria-hidden className="grid gap-2 rounded-card border border-line bg-surface p-3"><div className="grid grid-cols-3 gap-2">{['a', 'b', 'c', 'd'].map((one) => <div key={one} className={`${plain} h-14`} />)}<div className={`${spot} h-14`}>5</div><div className={`${plain} h-14`} /></div><div className={`${spot} h-24`}>6</div></div></figure>
            </div>
            <div className="grid gap-5 md:grid-cols-2">
                <figure><figcaption className="mb-2 font-semibold">The page of a stay</figcaption><div aria-hidden className="grid gap-2 rounded-card border border-line bg-surface p-3"><div className={`${plain} h-20`} /><div className="grid grid-cols-4 gap-2">{['a', 'b', 'c'].map((one) => <div key={one} className={`${plain} h-12`} />)}<div className={`${spot} h-12`}>6</div></div><div className={`${spot} h-9`}>2</div><div className="grid grid-cols-2 gap-2"><div className={`${plain} h-28`} /><div className="grid content-start gap-2"><div className={`${spot} h-12`}>3</div><div className={`${spot} h-12`}>4</div></div></div><div className={`${spot} h-9`}>1</div></div></figure>
                <figure><figcaption className="mb-2 font-semibold">A search for stays</figcaption><div aria-hidden className="grid gap-2 rounded-card border border-line bg-surface p-3"><div className={`${plain} h-14`} /><div className={`${plain} h-14`} /><div className={`${plain} h-14`} /><div className={`${spot} h-11`}>5</div><div className={`${plain} h-14`} /></div></figure>
            </div>
            <ol className="grid gap-x-6 md:grid-cols-2">{rows.map(([at, name, words]) => <li key={at} className="flex gap-3 border-t border-line py-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded bg-action text-sm font-bold text-white">{at}</span><span><strong className="block font-semibold">{name}</strong><span className="text-ink-soft">{words}</span></span></li>)}</ol>
            <p className="text-ink-soft">JPG, PNG or WebP. Keep words out of the picture: they are written beside it, so everybody can read them on a phone.</p>
        </div>
    );
}
