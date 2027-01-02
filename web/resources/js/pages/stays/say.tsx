import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { Seeking } from './seek';
import { Notice } from '@/ui/card';
import { ArrowRight, Sparkles } from '@/ui/icons';

export type Heard = { typed: string; left: string[] } | null;
const example = 'Beach house for 8 with a dog, last weekend of January';

/** Say it in your own words. What it found stands in the normal search, so everybody can see and change it. */
export function Say({ start = '', with: chosen, onFound }: { start?: string; /** What stands in the boxes. It counts when the words do not say it. */ with?: Seeking; onFound?: () => void }) {
    const [words, setWords] = useState(start);
    const go = (said: string) => said.trim() !== '' && router.post('/stays/words', { words: said, ...(chosen ? { place: chosen.place?.slug ?? null, arrive: chosen.leave ? chosen.arrive : null, leave: chosen.leave, guests: chosen.guests } : {}) }, { onSuccess: onFound });
    return (
        <form className="mt-4" onSubmit={(event) => { event.preventDefault(); go(words); }}>
            <label className="flex min-h-13 items-center gap-2.5 rounded-2xl bg-stay-soft py-1 pr-1.5 pl-4 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-stay"><Sparkles size={20} aria-hidden className="shrink-0 text-stay" /><span className="sr-only">Or just say it</span>
                <input value={words} maxLength={300} onChange={(event) => setWords(event.target.value)} placeholder="Or just say it" className="min-h-11 min-w-0 flex-1 bg-transparent outline-none placeholder:text-ink-soft" />
                <button type="submit" aria-label="Search with these words" disabled={words.trim() === ''} className="grid size-11 shrink-0 place-items-center rounded-xl bg-stay text-white hover:bg-stay-dark disabled:opacity-35"><ArrowRight size={21} aria-hidden /></button></label>
            {words === '' && <button type="button" onClick={() => go(example)} className="mt-1 min-h-11 text-left text-sm text-ink-soft underline hover:text-ink">{example}</button>}
        </form>
    );
}

/** What was understood, and what was not. */
export function HeardLine({ heard }: { heard: Heard }) {
    return heard && <div className="mb-4"><Notice tone={heard.left.length > 0 ? 'warn' : 'info'}>This is what we understood from “{heard.typed}”.{heard.left.length > 0 && <> We could not use: <strong>{heard.left.join(', ')}</strong>.</>}</Notice></div>;
}
