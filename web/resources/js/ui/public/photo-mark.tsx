import { useId } from 'react';

/** The number of the member and the time, in even lines across a photo of a home in Early Access. It never takes a press away from the photo. */
export function PhotoMark({ words, small = false }: { words: string | null | undefined; small?: boolean }) {
    const id = useId();
    if (!words) return null;
    const size = small ? 9 : 15;
    const wide = words.length * size * 0.62 + size * 3;
    const high = size * 7;
    return (
        <svg aria-hidden data-photo-mark className="pointer-events-none absolute inset-0 z-[1] size-full select-none">
            <defs><pattern id={id} width={wide} height={high * 2} patternUnits="userSpaceOnUse" patternTransform="rotate(-22)">{[[0, high * 0.6], [-wide / 2, high * 1.6], [wide / 2, high * 1.6]].map(([x, y]) => <text key={x} x={x} y={y} fontSize={size} fontWeight={600} fill="#fff" fillOpacity={0.5} stroke="#000" strokeOpacity={0.22} strokeWidth={0.6} paintOrder="stroke">{words}</text>)}</pattern></defs>
            <rect width="100%" height="100%" fill={`url(#${id})`} />
        </svg>
    );
}
