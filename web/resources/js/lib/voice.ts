/** Records one sentence in the browser and gets the words back from our server. The sound is thrown away at once, here and there. */
export const MOST = 30;

/** Loud enough to be a voice, on a scale from 0 to 1. Below it, a room is only a room. */
const VOICE = 0.012;
/** Stops by itself after this long without a voice, once someone spoke. */
const QUIET = 2500;

const kinds = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'];

export const canRecord = () => typeof window !== 'undefined' && typeof MediaRecorder !== 'undefined' && !!navigator.mediaDevices?.getUserMedia;

export type Sound = { file: Blob; seconds: number; heard: boolean };
export type Recording = { stop: () => void; drop: () => void };

/** How loud a moment is: the root of the mean of the squares. */
export const loudness = (wave: ArrayLike<number>) => {
    let sum = 0;
    for (let at = 0; at < wave.length; at++) sum += (wave[at] ?? 0) ** 2;
    return wave.length === 0 ? 0 : Math.sqrt(sum / wave.length);
};

export async function record(on: { level: (level: number, seconds: number) => void; done: (sound: Sound) => void }): Promise<Recording> {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
    const kind = kinds.find((one) => MediaRecorder.isTypeSupported(one));
    const recorder = new MediaRecorder(stream, { ...(kind ? { mimeType: kind } : {}), audioBitsPerSecond: 32000 });
    const parts: Blob[] = [];
    const context = new AudioContext();
    const meter = context.createAnalyser();
    // Nearly the whole time between two looks, so no short word is missed.
    meter.fftSize = 4096;
    context.createMediaStreamSource(stream).connect(meter);
    // An iPhone may start this asleep. Then we cannot measure, and let the server decide what was said.
    void context.resume().catch(() => undefined);
    const wave = new Float32Array(meter.fftSize);
    const start = performance.now();
    let lastVoice = 0;
    let heard = false;
    let dropped = false;
    const timer = window.setInterval(() => {
        meter.getFloatTimeDomainData(wave);
        const level = loudness(wave);
        const now = performance.now();
        if (context.state !== 'running') { heard = true; lastVoice = now; }
        if (level > VOICE) { heard = true; lastVoice = now; }
        on.level(Math.min(1, level * 8), (now - start) / 1000);
        if (now - start >= MOST * 1000 || (heard && now - lastVoice > QUIET)) stop();
    }, 100);
    const stop = () => { if (recorder.state !== 'inactive') recorder.stop(); };
    recorder.ondataavailable = (event) => { if (event.data.size > 0) parts.push(event.data); };
    recorder.onstop = () => {
        window.clearInterval(timer);
        // The red sign of the microphone goes away at once.
        stream.getTracks().forEach((one) => one.stop());
        void context.close();
        if (!dropped) on.done({ file: new Blob(parts, { type: recorder.mimeType.split(';')[0] }), seconds: Math.min(MOST + 1, (performance.now() - start) / 1000), heard });
    };
    recorder.start();
    return { stop, drop: () => { dropped = true; stop(); } };
}

export async function toWords(sound: Sound): Promise<{ words: string } | { problem: string }> {
    if (!sound.heard) return { problem: 'I heard nothing. Is the microphone on?' };
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const form = new FormData();
    form.append('sound', sound.file, 'sound');
    form.append('seconds', sound.seconds.toFixed(1));
    try {
        const answer = await fetch('/assistant/hear', { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: form });
        if (answer.ok) return { words: ((await answer.json()) as { words: string }).words };
        if (answer.status === 422) return { problem: Object.values(((await answer.json()) as { errors: Record<string, string[]> }).errors)[0]?.[0] ?? 'Please type it.' };
        return { problem: answer.status === 429 ? 'That was too fast. Please wait a minute, or type it.' : 'That did not work. Please type it.' };
    } catch {
        return { problem: 'You seem to be offline. Please type it.' };
    }
}
