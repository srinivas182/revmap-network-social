import { FileCheck2, Upload } from 'lucide-react';
import { useId } from 'react';

export function FileField({ label, help, error, file, onChange, accept = '.pdf,image/*' }: { label: string; help: string; accept?: string; error?: string; file: File | null; onChange: (file: File | null) => void }) {
    const id = useId();
    const Icon = file ? FileCheck2 : Upload;
    return (
        <div>
            <label htmlFor={id} className={`flex min-h-18 cursor-pointer items-center gap-3.5 rounded-control border-2 border-dashed px-4 py-3 focus-within:border-action hover:bg-canvas ${error ? 'border-bad' : file ? 'border-chart-3 bg-good-soft' : 'border-line-strong'}`}>
                <Icon size={24} aria-hidden className="shrink-0" />
                <span className="min-w-0"><span className="block font-medium">{label}</span><span className="block truncate text-ink-soft">{file ? file.name : help}</span></span>
                <input id={id} type="file" accept={accept} className="sr-only" onChange={(event) => onChange(event.target.files?.[0] ?? null)} />
            </label>
            {error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}
        </div>
    );
}
