import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button } from './button';

/** Agents decide if a tool is worth keeping, so we ask them, and once a day is enough. */
export function SavedTime({ tool }: { tool: 'calls' | 'post' | 'home' }) {
    const [said, setSaid] = useState(false);
    const say = (good: boolean) => { setSaid(true); void postJson('/assistant/saved-time', { tool, good }); };
    if (said) return <p role="status" className="py-2.5 text-ink-soft">Thank you. It helps us make this better.</p>;
    return <div className="flex flex-wrap items-center gap-2.5"><p className="flex-1 basis-40 font-medium">Did this save you time?</p><Button look="line" className="w-20 px-2" onClick={() => say(true)}>Yes</Button><Button look="line" className="w-20 px-2" onClick={() => say(false)}>No</Button></div>;
}
