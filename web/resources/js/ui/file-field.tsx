import { FileCheck2, Upload } from '@/ui/icons';
import { useId, useState } from 'react';
import { Must } from '@/ui/field';

/** What is wrong with a file, before it is sent: the wrong kind, or too big. */
export function fileProblem(file: File, accept: string, most: number): string | undefined {
    const fits = accept.split(',').some((one) => { const kind = one.trim().toLowerCase(); return kind.startsWith('.') ? file.name.toLowerCase().endsWith(kind) : kind.endsWith('/*') ? file.type.startsWith(kind.slice(0, -1)) : file.type === kind; });
    const kinds = accept.includes('image') ? (accept.includes('pdf') ? 'a PDF or a photo' : 'a photo, such as JPG or PNG') : accept.includes('pdf') ? 'a PDF' : accept;
    if (!fits) return `This kind of file does not fit here. Choose ${kinds}.`;
    return file.size > most * 1048576 ? `This file has ${Math.ceil(file.size / 1048576)} MB. Choose one under ${most} MB.` : undefined;
}

/** For the button of a form with a file: how much has gone. */
export const sending = (progress: { percentage?: number } | null) => (progress?.percentage === undefined ? 'Please wait' : progress.percentage < 100 ? `Sending ${Math.round(progress.percentage)}%` : 'Almost done');

export function FileField({ label, help, error: said, most = Number(/(\d+) MB/.exec(help)?.[1] ?? 15), file, required = false, onChange, onMany, count = 1, accept = '.pdf,image/*' }: { label: string; help: string; accept?: string; /** The biggest file, in MB. Without it, the number in the help counts. */ most?: number; error?: string; required?: boolean; file: File | null; onChange: (file: File | null) => void; onMany?: (files: File[]) => void; count?: number }) {
    const id = useId();
    const [wrong, setWrong] = useState<string>();
    const error = wrong ?? said;
    const take = (files: File[]) => {
        const problem = files.map((one) => fileProblem(one, accept, most)).find(Boolean);
        setWrong(problem);
        const good = files.filter((one) => !fileProblem(one, accept, most));
        if (onMany) { if (good.length > 0) onMany(good); } else onChange(good[0] ?? null);
    };
    const Icon = file ? FileCheck2 : Upload;
    return (
        <div>
            <label htmlFor={id} className={`flex min-h-18 cursor-pointer items-center gap-3.5 rounded-control border-2 border-dashed px-4 py-3 focus-within:border-action hover:bg-canvas ${error ? 'border-bad' : file ? 'border-chart-3 bg-good-soft' : 'border-line-strong'}`}>
                <Icon size={24} aria-hidden className="shrink-0" />
                <span className="min-w-0"><span className="block font-medium">{label}{required && <Must />}</span><span className="block truncate text-ink-soft">{file ? (count > 1 ? `${count} files` : file.name) : help}</span></span>
                <input id={id} type="file" accept={accept} multiple={onMany !== undefined} className="sr-only" onChange={(event) => { take([...(event.target.files ?? [])]); event.target.value = ''; }} />
            </label>
            {error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}
        </div>
    );
}
