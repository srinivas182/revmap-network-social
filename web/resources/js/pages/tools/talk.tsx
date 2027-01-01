import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Check, Mic, X } from '@/ui/icons';
import { MarkFace, markWords } from '@/ui/mark-face';
import { useVoice, VoiceOn } from '@/ui/public/speak';
import type { Mark } from './keep';

type Heard = { key: string; name: string; mark: Mark; note: string };

/** Walk and talk: the words become marks, and nothing counts before the person says yes. */
export function Talk({ at, open, onClose, onYes }: { at: string; open: boolean; onClose: () => void; onYes: (marks: Heard[]) => void }) {
    return <Dialog title="Just talk" open={open} onClose={onClose}>{open && <Body {...{ at, onYes }} />}</Dialog>;
}

function Body({ at, onYes }: { at: string; onYes: (marks: Heard[]) => void }) {
    const { assistantVoice } = usePage().props as unknown as { assistantVoice?: boolean };
    const [words, setWords] = useState('');
    const [marks, setMarks] = useState<Heard[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const sort = async (said: string) => {
        if (said.trim().length < 3) { setProblem('Say or type a few words first.'); return; }
        setBusy(true); setProblem(null);
        const answer = await postJson<{ marks: Heard[] }>(`/home-check/${at}/hear`, { words: said.slice(0, 800) });
        setBusy(false);
        if (!answer) setProblem('That did not work. Is there a signal? Your words are still here.');
        else if (answer.marks.length === 0) setProblem('We did not find anything to mark. Name the thing and how it is, such as “the kitchen is old”.');
        else setMarks(answer.marks);
    };
    const voice = useVoice((said) => { const all = `${words} ${said}`.trim(); setWords(all); void sort(all); });
    const speaks = Boolean(assistantVoice) && voice.can;
    if (marks) return (
        <div className="space-y-4">
            <p className="text-lg font-medium">“{words}”</p>
            <ul className="grid gap-2">{marks.map((one) => <li key={one.key} className="flex min-h-14 items-center gap-3 rounded-2xl bg-canvas py-1.5 pr-1.5 pl-3.5"><MarkFace mark={Number(one.mark)} size={34} /><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.name}</strong><span className="text-ink-soft">{markWords[Number(one.mark)]}</span></span><button type="button" aria-label={`Leave out ${one.name}`} onClick={() => setMarks(marks.filter((two) => two.key !== one.key))} className="grid size-11 place-items-center rounded-pill text-ink-soft hover:bg-surface"><X size={20} aria-hidden /></button></li>)}</ul>
            <div className="grid gap-2.5"><Button className="min-h-13 w-full" disabled={marks.length === 0} onClick={() => onYes(marks)}><Check size={20} aria-hidden />Yes, that is right</Button><Button look="line" className="min-h-13 w-full" onClick={() => setMarks(null)}>Say it again</Button></div>
        </div>
    );
    return (
        <div className="space-y-4">
            <p className="text-lg">Say what you see, such as <strong>“The kitchen is new, the street is loud, no cracks.”</strong></p>
            {speaks && (voice.state === 'off' ? <button type="button" onClick={voice.press} className="mx-auto grid size-28 place-items-center rounded-pill bg-action text-white shadow-lg transition hover:bg-action-dark"><Mic size={44} aria-hidden /><span className="sr-only">Start to speak</span></button> : <VoiceOn voice={voice} />)}
            <label className="block"><span className="font-medium">{speaks ? 'Or type it' : 'Type it, or use the microphone of your keyboard'}</span><textarea rows={3} maxLength={800} value={words} onChange={(event) => { setWords(event.target.value); voice.clear(); }} className="mt-1.5 block w-full rounded-control border border-line-strong bg-surface p-3.5" /></label>
            {(problem ?? voice.problem) && <p role="alert" className="font-medium text-bad">{problem ?? voice.problem}</p>}
            <Button className="min-h-13 w-full" busy={busy} busyText="Sorting it" onClick={() => void sort(words)}>Fill it in for me</Button>
            <p className="text-sm text-ink-soft">{speaks && 'OpenAI turns your voice into words. We do not keep the sound. '}AI may sort your words. It does not get the address or your name.</p>
        </div>
    );
}
