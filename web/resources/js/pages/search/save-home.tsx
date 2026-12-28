import { useEffect, useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { TextField } from '@/ui/field';
import { FolderPlus, HeartFull, Inbox } from '@/ui/icons';

type Way = 'first' | 'folder' | 'new';
const ways = [['first', HeartFull, 'Save Property', 'Add to your general saved list.'], ['folder', Inbox, 'Add to Existing Folder', 'Choose one of your folders.'], ['new', FolderPlus, 'Create New Folder', 'Start a folder of your own.']] as const;

/** Where to keep this home: the general list, one of the folders or a new one. */
export function SaveHome({ id, onDone, onClose }: { id: number; onDone: (folder: string) => void; onClose: () => void }) {
    const [way, setWay] = useState<Way>('first');
    const [folders, setFolders] = useState<{ id: number; name: string }[] | null>(null);
    const [folder, setFolder] = useState<number | null>(null);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    useEffect(() => { fetch('/saved/folders', { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<{ id: number; name: string }[]>) : [])).then(setFolders).catch(() => setFolders([])); }, []);
    const save = async () => {
        if (way === 'folder' && folder === null) { setProblem('Choose a folder.'); return; }
        if (way === 'new' && name.trim() === '') { setProblem('Give the folder a name.'); return; }
        setBusy(true);
        const sent = await sendForm<{ folder: string }>(`/saved/homes/${id}`, { on: true, ...(way === 'folder' ? { folder } : way === 'new' ? { name } : {}) });
        setBusy(false);
        if (sent.ok) onDone(sent.answer.folder); else setProblem(Object.values(sent.errors)[0] ?? 'That did not work. Please try again.');
    };
    return (
        <form onSubmit={(event) => { event.preventDefault(); void save(); }}>
            <fieldset className="grid gap-2.5"><legend className="sr-only">Where to keep it</legend>{ways.map(([key, Icon, label, help]) => <label key={key} className="flex min-h-16 cursor-pointer items-center gap-3.5 rounded-card border border-line px-4 py-2.5 has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-action"><input type="radio" name="way" className="sr-only" checked={way === key} onChange={() => { setWay(key); setProblem(null); }} /><Icon size={22} aria-hidden className={key === 'first' ? 'text-[#dc3545]' : 'text-action-dark'} /><span><strong className="block">{label}</strong><span className="text-ink-soft">{help}</span></span></label>)}</fieldset>
            {way === 'folder' && (folders === null ? <p className="mt-3 text-ink-soft">One moment…</p> : folders.length === 0 ? <p className="mt-3 text-ink-soft">You have no folder yet. Choose Create New Folder.</p> : <ul className="mt-3 grid max-h-52 gap-1.5 overflow-y-auto">{folders.map((one) => <li key={one.id}><label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control px-3 hover:bg-canvas"><input type="radio" name="folder" checked={folder === one.id} onChange={() => { setFolder(one.id); setProblem(null); }} className="size-5 accent-action" />{one.name}</label></li>)}</ul>)}
            {way === 'new' && <div className="mt-3"><TextField label="Name of the folder" maxLength={60} placeholder="Such as Near Mum" value={name} onChange={(event) => { setName(event.target.value); setProblem(null); }} /></div>}
            {problem && <p role="alert" className="mt-3 text-bad">{problem}</p>}
            <div className="mt-5 grid grid-cols-2 gap-3"><Button type="submit" busy={busy}>Continue</Button><Button look="line" onClick={onClose}>Cancel</Button></div>
        </form>
    );
}
