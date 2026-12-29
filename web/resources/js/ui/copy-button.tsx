import { copyText } from '@/lib/copy';
import { Check, Copy } from '@/ui/icons';
import { useState } from 'react';
import { Button } from './button';

/** Copies one text. The name says to a screen reader what is copied. */
export function CopyButton({ text, name, label = 'Copy', className = '' }: { text: string; name: string; label?: string; className?: string }) {
    const [copied, setCopied] = useState(false);
    const copy = () => copyText(text).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    return <Button look="line" className={className} aria-label={`Copy ${name}`} onClick={() => void copy()}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : label}</span></Button>;
}
