import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from './button';
import { Dialog } from './dialog';
import { TextField } from './field';

/** Asks why before something important. The reason is kept in the history. */
export function ReasonDialog({ title, text, action, method = 'post', data = {}, danger = false, onClose }: { title: string | null; text: ReactNode; action: string; method?: 'post' | 'put' | 'delete'; data?: Record<string, string>; danger?: boolean; onClose: () => void }) {
    return <Dialog title={title ?? ''} open={title !== null} onClose={onClose}><Body key={title} {...{ text, action, method, data, danger, onClose, title: title ?? '' }} /></Dialog>;
}

function Body({ title, text, action, method, data, danger, onClose }: { title: string; text: ReactNode; action: string; method: 'post' | 'put' | 'delete'; data: Record<string, string>; danger: boolean; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, ...data })); form[method](action, { preserveScroll: true, onSuccess: onClose }); }}>
            <p>{text}</p>
            <TextField label="Why?" help="Kept in the history." required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" look={danger ? 'danger' : 'action'} busy={form.processing} className="w-full">{title}</Button>
        </form>
    );
}
