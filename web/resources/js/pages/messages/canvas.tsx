import { useState, type DragEvent, type ReactNode } from 'react';
import { ArrowDown, ArrowUp, Copy, ImagePlus, Kanban, Lock, Trash2 } from '@/ui/icons';
import { filled, kinds, moved, type Example, type Kind, type Part } from './parts';

type Props = { parts: Part[]; example: Example; chosen: number | null; choose: (id: number | null) => void; change: (parts: Part[]) => void; add: (kind: Kind, at: number) => void; form: (part: Part) => ReactNode; errors: Record<string, string> };

/** The email as people get it, and you change it right there. Parts are dragged with a mouse, or moved with the arrows on a phone. */
export function Canvas({ parts, example, chosen, choose, change, add, form, errors }: Props) {
    const [dragged, setDragged] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const drop = (event: DragEvent, at: number) => {
        event.preventDefault();
        event.stopPropagation();
        const kind = event.dataTransfer.getData('part-kind') as Kind | '';
        if (kind) add(kind, at); else if (dragged !== null) change(moved(parts, dragged, at));
        setDragged(null); setOver(null);
    };
    const hover = (event: DragEvent, at: number) => {
        event.preventDefault();
        event.stopPropagation();
        const box = event.currentTarget.getBoundingClientRect();
        setOver(event.clientY > box.top + box.height / 2 ? at + 1 : at);
    };
    const dropAt = (at: number) => ({ onDragOver: (event: DragEvent) => hover(event, at), onDrop: (event: DragEvent) => drop(event, over ?? at) });
    const whole = {
        onDragOver: (event: DragEvent) => { event.preventDefault(); if (parts.length === 0) setOver(0); }, onDrop: (event: DragEvent) => drop(event, over ?? parts.length),
        onDragLeave: (event: DragEvent) => { if (!event.currentTarget.contains(event.relatedTarget as globalThis.Node | null)) setOver(null); },
    };
    const tool = 'grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas hover:text-ink disabled:opacity-30';
    return (
        <div role="group" aria-label="The email" className="mx-auto max-w-[620px] overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_#1018260a,0_10px_30px_#10182617]" {...whole}>
            <div className="flex items-center justify-between gap-3 px-5 pt-6 sm:px-8"><img src="/brand/email-logo.png" width={166} height={46} alt="Social Real Estate" /><Fixed /></div>
            <ol className="px-2 py-4 sm:px-5">
                {parts.map((part, at) => {
                    const open = chosen === part.id;
                    const problem = Object.entries(errors).find(([key]) => key.startsWith(`blocks.${at}.`))?.[1];
                    const { label, icon: Icon } = kinds[part.type];
                    return (
                        <li key={part.id} className="relative">
                            {over === at && <Mark />}
                            <div role="group" aria-label={`${label} ${at + 1}`} {...dropAt(at)} className={`group relative rounded-xl border-2 transition ${problem ? 'border-bad' : open ? 'border-action' : 'border-transparent hover:border-line-strong'} ${dragged === at ? 'opacity-40' : ''}`}>
                                <div className="relative"><button type="button" aria-expanded={open} aria-label={`Change ${label.toLowerCase()} ${at + 1}`} draggable onDragStart={(event) => { event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', label); setDragged(at); }} onDragEnd={() => { setDragged(null); setOver(null); }} onClick={() => choose(open ? null : part.id)} className="block w-full cursor-grab rounded-xl p-2.5 text-left active:cursor-grabbing sm:p-3"><Look part={part} example={example} /></button>
                                    {!open && <span aria-hidden className="pointer-events-none absolute top-1 right-1 hidden items-center gap-1.5 rounded-pill bg-ink px-2.5 py-1 text-xs font-semibold text-white group-hover:flex"><Icon size={13} />{label}</span>}</div>
                                {open && <div className="border-t border-line p-3 sm:p-4">
                                    <div className="mb-3 flex items-center gap-1"><strong className="mr-auto flex items-center gap-2 font-semibold"><Icon size={18} aria-hidden />{label}</strong>
                                        <button type="button" aria-label="Move up" disabled={at === 0} onClick={() => change(moved(parts, at, at - 1))} className={tool}><ArrowUp size={19} aria-hidden /></button>
                                        <button type="button" aria-label="Move down" disabled={at === parts.length - 1} onClick={() => change(moved(parts, at, at + 2))} className={tool}><ArrowDown size={19} aria-hidden /></button>
                                        {part.type !== 'details' && <><button type="button" aria-label="Copy" onClick={() => change([...parts.slice(0, at + 1), { ...part, id: Math.max(...parts.map((one) => one.id)) + 1 }, ...parts.slice(at + 1)])} className={tool}><Copy size={18} aria-hidden /></button>
                                            <button type="button" aria-label="Remove" onClick={() => { choose(null); change(parts.filter((one) => one.id !== part.id)); }} className={`${tool} hover:!text-bad`}><Trash2 size={18} aria-hidden /></button></>}
                                    </div>
                                    {form(part)}
                                </div>}
                                {problem && <p role="alert" className="px-3 pb-2.5 text-sm font-medium text-bad">{problem}</p>}
                            </div>
                        </li>
                    );
                })}
                {over === parts.length && <li aria-hidden className="relative h-3"><Mark /></li>}
                {parts.length === 0 && <li className="rounded-xl border-2 border-dashed border-line-strong p-8 text-center text-ink-soft"><Kanban size={28} aria-hidden className="mx-auto mb-2" />Drag a part here, or press one.</li>}
            </ol>
            <div className="flex items-center justify-between gap-3 bg-[#1c7d5c] px-5 py-4 text-sm text-white sm:px-8"><span><strong>Real estate, by word of mouth.</strong><br />Your company details</span><Fixed light /></div>
        </div>
    );
}

const Mark = () => <span aria-hidden className="absolute inset-x-2 -top-0.5 z-10 h-1 rounded-pill bg-action" />;
const Fixed = ({ light = false }: { light?: boolean }) => <span className={`flex shrink-0 items-center gap-1.5 text-xs font-medium ${light ? 'text-white/85' : 'text-ink-soft'}`}><Lock size={14} aria-hidden />Always the same</span>;

/** Shows **bold** and links, as the email does. */
function Words({ text }: { text: string }) {
    return <>{text.split(/(\*\*.+?\*\*|\[[^\]\n]+\]\([^\s)]+\))/s).map((bit, at) => bit.startsWith('**') && bit.endsWith('**') && bit.length > 4 ? <strong key={at}>{bit.slice(2, -2)}</strong> : /^\[.+\]\(.+\)$/s.test(bit) ? <span key={at} className="font-semibold text-action-dark underline">{bit.slice(1, bit.indexOf(']('))}</span> : <span key={at} className="whitespace-pre-line">{bit}</span>)}</>;
}

const Press = ({ children }: { children: ReactNode }) => <span className="inline-block rounded-lg bg-action px-6.5 py-3.5 font-bold text-white">{children}</span>;

function Look({ part, example }: { part: Part; example: Example }) {
    const text = filled(part.text ?? '', example);
    switch (part.type) {
        case 'heading': return <span className="block text-[25px] leading-tight font-bold">{text || 'Heading'}</span>;
        case 'list': return <span className="grid gap-1.5">{text.split('\n').filter((line) => line.trim()).map((line, at) => <span key={at} className="flex gap-2.5"><span aria-hidden className="font-bold text-action">✓</span><span><Words text={line} /></span></span>)}</span>;
        case 'box': return <span className="block rounded-xl bg-action-soft px-4.5 py-4"><Words text={text} /></span>;
        case 'picture': return part.src ? <img src={part.src} alt={part.alt ?? ''} draggable={false} className="w-full rounded-xl" /> : <span className="grid min-h-36 place-items-center rounded-xl border-2 border-dashed border-line-strong bg-canvas text-ink-soft"><span className="text-center"><ImagePlus size={30} aria-hidden className="mx-auto mb-1.5" />Press to choose a picture</span></span>;
        case 'button': return <Press>{part.label || 'Button'}</Press>;
        case 'line': return <span className="block py-2"><span className="block border-t border-line-strong" /></span>;
        case 'details': return (
            <span className="block rounded-xl bg-canvas p-3.5">
                <span className="mb-2 flex items-center gap-1.5 text-xs font-semibold text-ink-soft"><Lock size={13} aria-hidden />What happened: filled in for each person. An example:</span>
                {example.lines.map((line) => <span key={line} className="mb-2.5 block">{line}</span>)}
                {example.code && <span className="mb-3 block rounded-xl bg-action-soft py-3 text-center text-3xl font-bold tracking-[0.25em]">{example.code}</span>}
                {example.items.map((one) => <span key={one.text} className="mb-2 block rounded-xl border border-line bg-white p-3"><strong className="block">{one.title}</strong>{one.text}</span>)}
                {example.button && <Press>{part.label || example.button}</Press>}
                {example.note && <span className="mt-3 block text-sm text-ink-soft">{example.note}</span>}
            </span>
        );
        default: return <span className="block"><Words text={text || 'Text'} /></span>;
    }
}
