import { useMemo } from 'react';
import { renderSVG } from 'uqr';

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
