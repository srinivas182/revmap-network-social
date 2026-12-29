import { useRef, useState, type PointerEvent } from 'react';
import { Button } from '@/ui/button';

const wide = 600;
const high = 180;

/** Someone signs with a finger, a pen or the mouse. It is kept as lines, not as a picture, so it is small and sharp. The typed name stays needed: not everybody can draw. */
export function SignBox({ value, onChange, error }: { value: string; onChange: (path: string) => void; error?: string }) {
    const box = useRef<SVGSVGElement>(null);
    const [isDown, setDown] = useState(false);
    const at = (event: PointerEvent) => {
        const place = box.current?.getBoundingClientRect();
        if (!place) return '0 0';
        const part = (now: number, from: number, size: number, most: number) => Math.round(Math.min(1, Math.max(0, (now - from) / size)) * most);
        return `${part(event.clientX, place.left, place.width, wide)} ${part(event.clientY, place.top, place.height, high)}`;
    };
    return (
        <div>
            <p className="font-medium">Or sign by hand as well <span className="font-normal text-ink-soft">(if you like)</span></p>
            <svg ref={box} viewBox={`0 0 ${wide} ${high}`} role="img" aria-label={value ? 'Your signature' : 'Empty box for your signature'} className={`mt-1.5 block w-full cursor-crosshair touch-none rounded-control border-2 border-dashed bg-surface ${error ? 'border-bad' : 'border-line-strong'}`}
                onPointerDown={(event) => { event.currentTarget.setPointerCapture(event.pointerId); setDown(true); onChange(`${value} M${at(event)}`.trim()); }}
                onPointerMove={(event) => { if (isDown && value.length < 11_000) onChange(`${value} L${at(event)}`); }} onPointerUp={() => setDown(false)} onPointerCancel={() => setDown(false)}>
                <line x1="30" x2={wide - 30} y1={high - 38} y2={high - 38} stroke="#c9d3e0" strokeWidth="1.5" />
                {value ? <path d={value} fill="none" stroke="#1b2532" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round" /> : <text x={wide / 2} y={high / 2 + 5} textAnchor="middle" fill="#5b6675" fontSize="17">Draw here with your finger or the mouse</text>}
            </svg>
            {error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}
            {value && <Button look="line" className="mt-2 px-4" onClick={() => onChange('')}>Draw it again</Button>}
        </div>
    );
}

export const Signature = ({ path }: { path: string }) => <svg viewBox={`0 0 ${wide} ${high}`} role="img" aria-label="Signature by hand" className="mt-3 w-full max-w-sm rounded-control border border-line bg-surface"><path d={path} fill="none" stroke="#1b2532" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round" /></svg>;
