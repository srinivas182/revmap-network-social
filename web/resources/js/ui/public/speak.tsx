import { Mic, X } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { canRecord, MOST, record, toWords, type Recording } from '@/lib/voice';

const TOLD = 'ask-sre-voice';
const told = () => { try { return localStorage.getItem(TOLD) === '1'; } catch { return false; } };

/** The microphone in the box. The words come into the box, so a person reads them before they send them. */
export function useVoice(words: (words: string) => void) {
    const [state, setState] = useState<'off' | 'ask' | 'on' | 'wait'>('off');
    const [level, setLevel] = useState(0);
    const [seconds, setSeconds] = useState(0);
    const [problem, setProblem] = useState<string | null>(null);
    const now = useRef<Recording | null>(null);
    // A person who closes the chat while the browser still asks for the microphone does not want to be heard.
    const turn = useRef(0);
    useEffect(() => () => { turn.current++; now.current?.drop(); }, []);
    const start = async () => {
        try { localStorage.setItem(TOLD, '1'); } catch { /* A private window may refuse. */ }
        setProblem(null);
        setSeconds(0);
        setState('on');
        const mine = ++turn.current;
        try {
            const recording = await record({
                level: (loud, at) => { setLevel(loud); setSeconds(at); },
                done: (sound) => {
                    if (mine !== turn.current) return;
                    now.current = null; setState('wait'); void toWords(sound).then((answer) => { setState('off'); if ('words' in answer) words(answer.words); else setProblem(answer.problem); }); },
            });
            if (mine === turn.current) now.current = recording; else recording.drop();
        } catch (reason) {
            if (mine !== turn.current) return;
            setState('off');
            setProblem(reason instanceof DOMException && reason.name === 'NotAllowedError' ? 'Your browser does not let us use the microphone. Allow it in the settings of this page, or type.' : 'We found no microphone. Please type it.');
        }
    };
    const press = () => { if (state === 'on') now.current?.stop(); else if (told()) void start(); else { setProblem(null); setState('ask'); } };
    const drop = () => { turn.current++; now.current?.drop(); now.current = null; setState('off'); };
    return { state, level, seconds, problem, press, start, drop, can: canRecord(), clear: () => setProblem(null) };
}

type Voice = ReturnType<typeof useVoice>;

/** Once, before the first time: where the sound goes. */
export function VoiceAsk({ voice }: { voice: Voice }) {
    if (voice.state !== 'ask') return null;
    return (
        <div className="border-t border-line bg-action-soft px-4 py-3.5">
            <p className="font-bold">Speak instead of typing</p>
            <p className="mt-1 text-sm">Say it in one or two sentences. OpenAI turns your voice into words, and we do not keep the sound. You read the words before you send them.</p>
            <div className="mt-3 grid grid-cols-2 gap-2.5"><button type="button" onClick={() => void voice.start()} className="min-h-11 rounded-pill bg-action px-4 text-sm font-semibold text-white hover:bg-action-dark">Start speaking</button><button type="button" onClick={voice.drop} className="min-h-11 rounded-pill border border-line-strong bg-surface px-4 text-sm font-semibold hover:border-action">Not now</button></div>
        </div>
    );
}

/** In the place of the box, while someone speaks: it moves with the voice, so they see that it hears them. */
export function VoiceOn({ voice }: { voice: Voice }) {
    if (voice.state === 'wait') return <p role="status" className="flex min-h-12 items-center justify-center rounded-pill bg-canvas text-ink-soft">Writing down what you said</p>;
    return (
        <div className="flex min-h-12 items-center gap-2 rounded-pill bg-action pr-1 pl-1 text-white">
            <button type="button" onClick={voice.drop} aria-label="Do not use it" className="grid size-10 shrink-0 place-items-center rounded-pill hover:bg-white/15"><X size={20} aria-hidden /></button>
            <span aria-hidden className="flex h-8 flex-1 items-center justify-center gap-1">{[0.35, 0.6, 0.85, 1, 0.75, 1, 0.55, 0.8, 0.4].map((part, at) => <span key={at} className="w-1 rounded-pill bg-white transition-[height] duration-100" style={{ height: `${Math.max(5, voice.level * part * 32)}px` }} />)}</span>
            <span role="timer" className="w-10 text-right text-sm tabular-nums">{`0:${String(Math.min(MOST, Math.floor(voice.seconds))).padStart(2, '0')}`}</span>
            <button type="button" onClick={voice.press} className="min-h-10 shrink-0 rounded-pill bg-white px-4 text-sm font-semibold text-action-dark hover:bg-canvas">Done</button>
        </div>
    );
}

export function VoiceButton({ voice }: { voice: Voice }) {
    return <button type="button" onClick={voice.press} aria-label="Speak" title="Speak" className="absolute right-1 bottom-1 grid size-10 place-items-center rounded-pill bg-action text-white hover:bg-action-dark"><Mic size={20} aria-hidden /></button>;
}
