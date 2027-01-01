import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Button } from '@/ui/button';
import { Sparkles } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { ask } from './parts';

type Found = { found: boolean; name: string; brand: string; model: string; power: string };
type Bar = { x: number; y: number; w: number; h: number };
const keepIn = ({ x, y, w, h }: Bar): Bar => ({ w, h, x: Math.min(100 - w, Math.max(0, x)), y: Math.min(100 - h, Math.max(0, y)) });

/** The owner puts a black bar over the serial number. Only then the photo goes to AI, with the bar painted into it. */
export function LabelReader({ card, file, onRead, onSkip, onBack }: { card: number; file: File; onRead: (found: Found) => void; onSkip: () => void; onBack: () => void }) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const picture = useRef<ImageBitmap | null>(null);
    const [bar, setBar] = useState<Bar>({ x: 15, y: 70, w: 70, h: 12 });
    const [state, setState] = useState<'wait' | 'ready' | 'reading' | 'none' | 'broken'>('wait');
    const [problem, setProblem] = useState<string>();
    useEffect(() => {
        let gone = false;
        createImageBitmap(file, { imageOrientation: 'from-image' }).then((one) => {
            const box = canvas.current;
            if (gone || !box) return;
            const small = Math.min(1, 1400 / Math.max(one.width, one.height));
            box.width = Math.round(one.width * small); box.height = Math.round(one.height * small);
            box.getContext('2d')?.drawImage(one, 0, 0, box.width, box.height);
            picture.current = one; setState('ready');
        }).catch(() => { if (!gone) setState('broken'); });
        return () => { gone = true; };
    }, [file]);
    const move = (event: PointerEvent<HTMLDivElement>) => { if (event.type === 'pointermove' && event.buttons === 0) return; const box = event.currentTarget.getBoundingClientRect(); if (event.type === 'pointerdown') event.currentTarget.setPointerCapture(event.pointerId); setBar((was) => keepIn({ ...was, x: ((event.clientX - box.left) / box.width) * 100 - was.w / 2, y: ((event.clientY - box.top) / box.height) * 100 - was.h / 2 })); };
    const keys = (event: KeyboardEvent) => { const step: Record<string, [number, number]> = { ArrowLeft: [-3, 0], ArrowRight: [3, 0], ArrowUp: [0, -3], ArrowDown: [0, 3] }; const by = step[event.key]; if (!by) return; event.preventDefault(); setBar((was) => keepIn({ ...was, x: was.x + by[0], y: was.y + by[1] })); };
    const grow = (by: number) => setBar((was) => keepIn({ x: was.x - by, y: was.y - by / 4, w: Math.min(100, Math.max(20, was.w + 2 * by)), h: Math.min(50, Math.max(6, was.h + by / 2)) }));
    const read = async () => {
        const one = picture.current;
        if (!one || !canvas.current) return;
        setState('reading'); setProblem(undefined);
        const covered = document.createElement('canvas');
        covered.width = canvas.current.width; covered.height = canvas.current.height;
        const pen = covered.getContext('2d');
        if (!pen) { setState('none'); return; }
        pen.drawImage(one, 0, 0, covered.width, covered.height);
        pen.fillStyle = '#000';
        pen.fillRect((bar.x / 100) * covered.width, (bar.y / 100) * covered.height, (bar.w / 100) * covered.width, (bar.h / 100) * covered.height);
        const blob = await new Promise<Blob | null>((done) => covered.toBlob(done, 'image/jpeg', 0.88));
        if (!blob) { setState('none'); return; }
        const form = new FormData();
        form.append('photo', blob, 'label.jpg');
        const answer = await ask<Found>(`/property-card/${card}/label`, 'POST', form);
        if (typeof answer === 'string') { setProblem(answer); setState('ready'); } else if (answer.found) onRead(answer); else setState('none');
    };
    if (state === 'broken') return <div className="space-y-4"><p role="alert">We cannot open this photo. Please choose another one.</p><Button className="w-full" onClick={onBack}>Back</Button></div>;
    return (
        <div className="space-y-4">
            <p className="text-lg font-semibold">Put the black bar over the serial number.</p>
            <div className="relative mx-auto w-fit touch-none overflow-hidden rounded-2xl bg-ink" onPointerDown={move} onPointerMove={move}>
                <canvas ref={canvas} className="block h-auto max-h-[46dvh] w-auto max-w-full" />
                <div role="slider" tabIndex={0} aria-label="Black bar. Move it with the arrow keys." aria-valuenow={Math.round(bar.y)} aria-valuemin={0} aria-valuemax={100} onKeyDown={keys} className="absolute grid cursor-move place-items-center overflow-hidden bg-black text-xs font-semibold text-white ring-2 ring-white/70" style={{ left: `${bar.x}%`, top: `${bar.y}%`, width: `${bar.w}%`, height: `${bar.h}%` }}>Hidden</div>
            </div>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => grow(-6)}>Smaller bar</Button><Button look="line" onClick={() => grow(6)}>Bigger bar</Button></div>
            {state === 'none' && <p role="alert" className="rounded-2xl bg-warn-soft px-4 py-3">We could not read it. You can type it in, or take a photo from nearer.</p>}
            {problem && <p role="alert" className="font-medium text-bad">{problem}</p>}
            <Button className="min-h-13 w-full rounded-2xl" busy={state === 'reading'} busyText="Reading" disabled={state === 'wait'} onClick={() => void read()}><Sparkles size={19} aria-hidden />It is covered. Read the label</Button>
            <div className="flex justify-between gap-3"><TextButton onClick={onBack}>Another photo</TextButton><TextButton onClick={onSkip}>I type it myself</TextButton></div>
            <p className="text-sm text-ink-soft">AI sees only this picture, with the bar on it. Not your name, and not your address. It does not cost credits.</p>
        </div>
    );
}
