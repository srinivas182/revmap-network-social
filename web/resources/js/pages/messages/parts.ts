import { FileText, ImagePlus, Lightbulb, List, Minus, Sheet, Star, ToggleRight, type LucideIcon } from '@/ui/icons';

export type Kind = 'heading' | 'text' | 'list' | 'box' | 'picture' | 'button' | 'line' | 'details';
export type Block = { type: Kind; text?: string; label?: string; link?: string; src?: string; alt?: string };
/** On the screen each part has its own number, so it keeps its place in the hand while others move. */
export type Part = Block & { id: number };
export type Example = { subject: string; title: string; first: string; lines: string[]; code: string | null; button: string | null; note: string | null; items: { title: string; text: string; link: string }[] };

export const kinds: Record<Kind, { label: string; icon: LucideIcon; start: Block }> = {
    heading: { label: 'Heading', icon: Star, start: { type: 'heading', text: 'A new heading' } },
    text: { label: 'Text', icon: FileText, start: { type: 'text', text: 'Write your words here.' } },
    picture: { label: 'Picture', icon: ImagePlus, start: { type: 'picture', alt: '' } },
    button: { label: 'Button', icon: ToggleRight, start: { type: 'button', label: 'See it now', link: '/dashboard' } },
    list: { label: 'List', icon: List, start: { type: 'list', text: 'First\nSecond\nThird' } },
    box: { label: 'Tip box', icon: Lightbulb, start: { type: 'box', text: '**Good to know**\nWrite a tip here.' } },
    line: { label: 'Line', icon: Minus, start: { type: 'line' } },
    details: { label: 'What happened', icon: Sheet, start: { type: 'details' } },
};

/** The part lands where it was dropped: before the part that has this place now. */
export function moved<Item>(list: Item[], from: number, to: number): Item[] {
    const next = [...list];
    const [one] = next.splice(from, 1);
    if (one === undefined) return list;
    next.splice(to > from ? to - 1 : to, 0, one);
    return next;
}

export const filled = (words: string, example: Example) => words.replaceAll('{first}', example.first).replaceAll('{title}', example.title).replaceAll('{subject}', example.subject).replaceAll('{company}', 'Social Real Estate');

/** Everything in one text, so the AI can improve it. */
export const asWords = (blocks: Block[]) => blocks.map((one) => (one.type === 'heading' ? `# ${one.text ?? ''}` : one.type === 'button' ? `[button] ${one.label ?? ''} | ${one.link ?? ''}` : one.type === 'list' ? (one.text ?? '').split('\n').map((line) => `- ${line}`).join('\n') : one.type === 'box' ? `> ${one.text ?? ''}` : (one.text ?? ''))).filter(Boolean).join('\n');
