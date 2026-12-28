import { CircleHelp } from '@/ui/icons';

/** A few plain lines for a page that is not clear by itself. Closed after the first look, on this device. */
export function HowItWorks({ title = 'What is this page for?', lines }: { title?: string; lines: [string, string][] }) {
    return (
        <details className="mb-5 rounded-card border border-line bg-surface">
            <summary className="flex min-h-12 cursor-pointer items-center gap-2.5 px-4 font-semibold text-action-dark"><CircleHelp size={19} aria-hidden />{title}</summary>
            <dl className="grid gap-3 border-t border-line p-4 sm:grid-cols-2 lg:grid-cols-3">{lines.map(([what, words]) => <div key={what}><dt className="font-semibold">{what}</dt><dd className="mt-0.5 text-ink-soft">{words}</dd></div>)}</dl>
        </details>
    );
}
