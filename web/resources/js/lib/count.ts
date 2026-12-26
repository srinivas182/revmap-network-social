import { useEffect, useRef, useState } from 'react';

/** A number that runs to its new value, so someone sees that their change did something. */
export function useCount(target: number): number {
    const [shown, setShown] = useState(target);
    const at = useRef(target);
    useEffect(() => {
        const from = at.current;
        if (from === target) return;
        const time = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 1 : 450;
        let start: number | null = null;
        let frame = requestAnimationFrame(function step(now) {
            start ??= now;
            const part = Math.min(1, (now - start) / time);
            at.current = from + (target - from) * (1 - (1 - part) ** 3);
            setShown(at.current);
            if (part < 1) frame = requestAnimationFrame(step); else at.current = target;
        });
        return () => cancelAnimationFrame(frame);
    }, [target]);
    return shown;
}
