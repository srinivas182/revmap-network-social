import { formatDate, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge } from '@/ui/card';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { CreditLine, type Credit, type Test } from './parts';

type Props = { tests: Test[]; least: number; months: number; close: number; sources: (Credit & { what: string; state: string })[] };

export default function HowGood({ tests, least, months, close, sources }: Props) {
    return (
        <SiteShell title="How good our price ranges are">
            <div className="bg-canvas"><div className={`${wide} py-7 lg:py-10`}>
                <h1 className="text-3xl font-bold sm:text-4xl">How good are our ranges?</h1>
                <p className="mt-2 max-w-2xl text-lg text-ink-soft">Each week we try them on homes that already sold. We use only the sales that were known the day before.</p>
                {tests.length === 0 ? <p className="mt-6 rounded-card border border-line bg-surface p-5">The first test has not run yet.</p> : <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{tests.map((one) => <li key={one.state} className="rounded-card border border-line bg-surface p-5"><div className="flex items-center justify-between gap-3"><h2 className="text-xl font-bold">{one.state}</h2><Badge tone={one.open ? 'good' : 'warn'}>{one.open ? 'We show ranges' : 'Not yet'}</Badge></div>
                    <p className="mt-3 text-4xl font-bold">{one.close} <span className="text-lg font-medium">of 100</span></p><p>sold within 15% of our middle</p><span aria-hidden className="mt-3 block h-3 overflow-hidden rounded-pill bg-canvas"><span className={`block h-full rounded-pill ${one.open ? 'bg-chart-3' : 'bg-chart-2'}`} style={{ width: `${one.close}%` }} /></span>
                    <dl className="mt-4 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1.5"><dt className="text-ink-soft">Inside the range</dt><dd className="text-right font-semibold">{one.inside} of 100</dd><dt className="text-ink-soft">Usually off by</dt><dd className="text-right font-semibold">{one.off}%</dd><dt className="text-ink-soft">Homes tried</dt><dd className="text-right font-semibold">{formatNumber(one.tried)}</dd><dt className="text-ink-soft">We gave a range for</dt><dd className="text-right font-semibold">{formatNumber(one.given)}</dd></dl><p className="mt-3 text-sm text-ink-soft">{formatDate(one.day)}</p></li>)}</ul>}
                <div className="mt-6 grid gap-5 lg:grid-cols-2 lg:items-start"><section className="rounded-card border border-line bg-surface p-5 sm:p-6"><h2 className="text-xl font-bold">The rules</h2><ul className="mt-3 list-disc space-y-1.5 pl-5"><li>We need {least} sales or more. With fewer we say so.</li><li>We look at the last {months} months in the suburb first. Then longer ago, then suburbs beside it.</li><li>Sales with the same beds, similar land and a recent date count most.</li><li>A state shows ranges only when {close} of 100 homes were within 15%.</li><li>We never change a range because someone paid.</li></ul></section>
                    <section className="rounded-card border border-line bg-surface p-5 sm:p-6"><h2 className="text-xl font-bold">Where the sales come from</h2><div className="mt-3 grid gap-3">{sources.map((one, index) => <div key={index}><p className="font-medium">{one.what}, {one.state}</p><CreditLine credit={one} /></div>)}<p className="text-sm text-ink-soft">And homes that sold on Social Real Estate, when the agent shows the price.</p></div></section></div>
                <div className="mt-6 max-w-xs"><ButtonLink href="/price-range" className="w-full">Try your home</ButtonLink></div>
            </div></div>
        </SiteShell>
    );
}
