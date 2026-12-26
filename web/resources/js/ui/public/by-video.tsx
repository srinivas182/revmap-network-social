import { Phone, MapPin, Webcam } from '@/ui/icons';

/** Two ways to meet, as two large buttons. It stands only where the agent has a video room. */
export function ByVideo({ first, value, onChange }: { first: 'phone' | 'home'; value: boolean; onChange: (video: boolean) => void }) {
    const Other = first === 'phone' ? Phone : MapPin;
    const chip = (on: boolean) => `flex min-h-14 items-center justify-center gap-2.5 rounded-control border-2 px-3 font-semibold transition ${on ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <div>
            <div role="group" aria-label="How" className="grid grid-cols-2 gap-2.5">
                <button type="button" aria-pressed={!value} onClick={() => onChange(false)} className={chip(!value)}><Other size={20} aria-hidden />{first === 'phone' ? 'By phone' : 'At the home'}</button>
                <button type="button" aria-pressed={value} onClick={() => onChange(true)} className={chip(value)}><Webcam size={20} aria-hidden />By video</button>
            </div>
            {value && <p className="mt-2 text-ink-soft">{first === 'phone' ? 'You get a link. It opens in the browser of your phone or computer.' : 'The agent walks through the home with a phone, and you see it live. You get a link.'}</p>}
        </div>
    );
}
