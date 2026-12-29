import { useMemo } from 'react';
import { encode, renderSVG } from 'uqr';

/** A QR code with the SRE sign in the middle. It is made with the strongest correction, so the sign hides nothing a camera needs. */
export function Qr({ link, label, className = '' }: { link: string; label: string; className?: string }) {
    const drawing = useMemo(() => renderSVG(link, { border: 1, ecc: 'H' }), [link]);
    return (
        <div role="img" aria-label={label} className={`relative ${className}`}>
            <div className="[&_svg]:size-full size-full" dangerouslySetInnerHTML={{ __html: drawing }} />
            <span aria-hidden className="absolute top-1/2 left-1/2 grid size-[21%] -translate-x-1/2 -translate-y-1/2 place-items-center rounded-[12%] bg-white p-[2%]"><img src="/brand/mark.webp" alt="" className="w-full" /></span>
        </div>
    );
}

/** The same code as a picture to keep, big enough to print, with the words under it. */
export async function saveQr(link: string, name: string, words: string) {
    const { data, size } = encode(link, { border: 2, ecc: 'H' });
    const dot = Math.floor(1000 / size);
    const wide = dot * size;
    const canvas = document.createElement('canvas');
    canvas.width = wide; canvas.height = wide + 90;
    const pen = canvas.getContext('2d');
    if (!pen) return;
    pen.fillStyle = '#ffffff'; pen.fillRect(0, 0, canvas.width, canvas.height); pen.fillStyle = '#000000';
    data.forEach((row, y) => row.forEach((on, x) => { if (on) pen.fillRect(x * dot, y * dot, dot, dot); }));
    const mark = new Image();
    await new Promise<void>((done) => { mark.onload = () => done(); mark.onerror = () => done(); mark.src = '/brand/mark.webp'; });
    if (mark.naturalWidth > 0) { const box = wide * 0.21; const at = (wide - box) / 2; pen.fillStyle = '#ffffff'; pen.fillRect(at, at, box, box); const high = (box * 0.9 * mark.naturalHeight) / mark.naturalWidth; pen.drawImage(mark, at + box * 0.05, (wide - high) / 2, box * 0.9, high); }
    pen.fillStyle = '#1b2532'; pen.textAlign = 'center'; pen.font = '600 34px Silka, Arial, sans-serif'; pen.fillText(words, wide / 2, wide + 48, wide - 40);
    const link2 = document.createElement('a');
    link2.href = canvas.toDataURL('image/png'); link2.download = `${name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'page'}-qr.png`; link2.click();
}
