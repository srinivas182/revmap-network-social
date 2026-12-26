import { ExternalLink } from 'lucide-react';
import { ButtonLink } from '@/ui/button';
import { Card } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';

type Step = { words: string; open: [string, string] | null; copy: { label: string; value: string }[] };
export type Guide = {
    opens: string; minutes: number; cost: string; need: string[]; steps: Step[];
    after: { words: string; href?: string; label?: string }[];
    trouble: { problem: string; do: string }[];
    live: string | null; listens: boolean;
};

function Numbered({ number, children }: { number: number; children: React.ReactNode }) {
    return <li className="flex gap-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action-soft text-sm font-semibold text-action-dark">{number}</span><div className="min-w-0 flex-1 pt-0.5">{children}</div></li>;
}

/** Everything to do at the service, in order, with its pages to open and our values to paste. */
export function GuideCard({ guide }: { guide: Guide }) {
    return (
        <Card title="How to connect it">
            <p className="mb-4"><strong className="font-semibold">What it does: </strong>{guide.opens}</p>
            {guide.need.length > 0 && <div className="mb-5 rounded-control bg-canvas px-4 py-3"><h3 className="font-semibold">Have ready</h3><ul className="mt-1 list-disc space-y-0.5 pl-5">{guide.need.map((one) => <li key={one}>{one}</li>)}</ul></div>}
            <ol className="space-y-5">{guide.steps.map((step, index) => (
                <Numbered key={step.words} number={index + 1}>
                    <p>{step.words}</p>
                    {step.open && <a href={step.open[1]} target="_blank" rel="noopener noreferrer" className="mt-2 flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas sm:w-64">{step.open[0]}<ExternalLink size={17} aria-hidden /><span className="sr-only">(opens in a new tab)</span></a>}
                    {step.copy.map((one) => {
                        const lines = one.value.split('\n');
                        return <div key={one.label} className={`mt-2 flex gap-3 rounded-control border border-line bg-canvas p-3 ${lines.length > 1 ? 'flex-col' : 'flex-col sm:flex-row sm:items-center'}`}><div className="min-w-0 flex-1"><p className="text-sm text-ink-soft">{one.label}{lines.length > 1 && ` (${lines.length})`}</p>{lines.length > 1 ? <ul className="mt-1 space-y-1 font-mono text-sm sm:text-base">{lines.map((line) => <li key={line} className="wrap-anywhere">{line}</li>)}</ul> : <p className="font-mono text-sm wrap-anywhere sm:text-base">{one.value}</p>}</div><CopyButton text={one.value} name={one.label} label={lines.length > 1 ? 'Copy all' : 'Copy'} className={`bg-surface ${lines.length > 1 ? 'w-full' : 'w-full sm:w-28'}`} /></div>;
                    })}
                </Numbered>
            ))}</ol>
            {guide.live && <div className="mt-5 rounded-control bg-action-soft px-4 py-3"><h3 className="font-semibold">Good to know</h3><p>{guide.live}</p></div>}
        </Card>
    );
}

/** What to do once it is on, and what to try when it does not work. */
export function NextCard({ guide }: { guide: Guide }) {
    return (
        <>
            {guide.after.length > 0 && <Card title="When it is on"><ol className="space-y-4">{guide.after.map((one, index) => <Numbered key={one.words} number={index + 1}><p>{one.words}</p>{one.href && <ButtonLink href={one.href} look="line" className="mt-2 w-full">{one.label}</ButtonLink>}</Numbered>)}</ol></Card>}
            {guide.trouble.length > 0 && <Card title="If it does not work"><dl className="space-y-3">{guide.trouble.map((one) => <div key={one.problem} className="border-t border-line pt-3 first:border-0 first:pt-0"><dt className="font-semibold">{one.problem}</dt><dd className="mt-0.5 text-ink-soft">{one.do}</dd></div>)}</dl></Card>}
        </>
    );
}
