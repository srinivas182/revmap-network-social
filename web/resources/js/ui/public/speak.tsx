import { Mic, X } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { canRecord, MOST, record, toWords, type Recording } from '@/lib/voice';

/** The microphone in the box. The words come into the box, so a person reads them before they send them. */
export function useVoice(words: (words: string) => void) {
    const [state, setState] = useState<'off' | 'on' | 'wait'>('off');
    const [level, setLevel] = useState(0);
    const [seconds, setSeconds] = useState(0);
    const [problem, setProblem] = useState<string | null>(null);
    const now = useRef<Recording | null>(null);
    // A person who closes the chat while the browser still asks for the microphone does not want to be heard.
    const turn = useRef(0);
    useEffect(() => () => { turn.current++; now.current?.drop(); }, []);
    const start = async () => {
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
    const press = () => { if (state === 'on') now.current?.stop(); else void start(); };
    const drop = () => { turn.current++; now.current?.drop(); now.current = null; setState('off'); };
    return { state, level, seconds, problem, press, drop, can: canRecord(), clear: () => setProblem(null) };
}

type Voice = ReturnType<typeof useVoice>;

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

/** Stands beside Send, always. One tap, and it listens. */
export function VoiceButton({ voice, disabled }: { voice: Voice; disabled: boolean }) {
    return <button type="button" onClick={voice.press} disabled={disabled} aria-label="Speak" title="Tap and speak" className="absolute right-12.5 bottom-1 grid size-10 place-items-center rounded-pill text-action transition hover:bg-action-soft disabled:opacity-40"><Mic size={22} aria-hidden /></button>;
}
