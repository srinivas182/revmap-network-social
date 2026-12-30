import { Link, router } from '@inertiajs/react';
import { Flag, House, X } from '@/ui/icons';
import { useState } from 'react';
import { postJson, sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { TextArea } from '@/ui/text-area';
import { dollars, FactsForm, noFacts, RangeBar, reasons, sold, toBody, trusts, type Asked, type Facts, type Test, type Used } from './parts';

type Mine = { id: number; name: string; facts: { kind: string; suburb: string; beds: number | null; baths: number | null; cars: number | null; land: number | null }; leftOut: number[]; suburb: string | null };
type Props = { /** The suburb someone came from. */ at: { slug: string; label: string } | null; homes: Mine[]; signedIn: boolean; tests: Test[]; sellers: boolean };

export default function PriceRange({ homes, signedIn, sellers, at }: Props) {
    const [facts, setFacts] = useState<Facts>(() => (at ? { ...noFacts, suburb: at.slug, label: at.label } : noFacts));
    const [form, setForm] = useState(0);
    const [asked, setAsked] = useState<Asked | null>(null);
    const [out, setOut] = useState<Used[]>([]);
    const [gone, setGone] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [open, setOpen] = useState<number | null>(null);
    const [doubt, setDoubt] = useState<Used | null>(null);
    const ask = async (now: Facts, leftOut: number[]) => { setBusy(true); const answer = await sendForm<Asked>('/price-range', toBody(now, leftOut)); setBusy(false); if (answer.ok) { setAsked(answer.answer); setErrors({}); document.getElementById('answer')?.scrollIntoView({ block: 'start' }); } else setErrors(answer.errors); };
    const all = [...new Set([...gone, ...out.map((one) => one.id)])];
    const leave = (one: Used) => { setOut([...out, one]); void ask(facts, [...all, one.id]); };
    const back = (one: Used) => { const rest = out.filter((some) => some.id !== one.id); setOut(rest); void ask(facts, [...gone, ...rest.map((some) => some.id)]); };
    const load = (one: Mine) => { const text = (value: number | null) => (value === null ? '' : String(value)); const now = { address: one.name, kind: one.facts.kind, suburb: one.facts.suburb, label: one.suburb ?? '', beds: text(one.facts.beds), baths: text(one.facts.baths), cars: text(one.facts.cars), land: text(one.facts.land) }; setFacts(now); setForm(form + 1); setOut([]); setGone(one.leftOut); setOpen(one.id); void ask(now, one.leftOut); };
    const keep = () => { const body = toBody(facts, all); if (open === null) router.post('/price-range/homes', body, { preserveScroll: true, preserveState: true }); else router.put(`/price-range/homes/${open}`, body, { preserveScroll: true, preserveState: true }); };
    const answer = asked?.answer;
    return (
        <SiteShell title="What homes like yours sold for">
            <div className="bg-canvas"><div className={`${wide} py-7 lg:py-10`}>
                <h1 className="text-3xl font-bold sm:text-4xl">What homes like yours sold for</h1>
                <p className="mt-2 max-w-2xl text-lg text-ink-soft">A range from real sales. You see every sale we used, and you can correct us.</p>
                <div className="mt-6 grid gap-5 lg:grid-cols-[1fr_1.15fr] lg:items-start lg:gap-7">
                    <div className="grid gap-5">
                        {homes.length > 0 && <section className="rounded-card border border-line bg-surface p-5"><h2 className="mb-2 text-xl font-bold">My homes</h2><ul>{homes.map((one) => <li key={one.id} className="flex items-center gap-2 border-t border-line first:border-0"><button type="button" onClick={() => load(one)} className="flex min-h-12 min-w-0 flex-1 items-center gap-3 text-left font-medium hover:text-action-dark"><House size={19} aria-hidden className="shrink-0 text-ink-soft" /><span className="truncate">{one.name}</span></button><button type="button" aria-label={`Take away ${one.name}`} onClick={() => { router.delete(`/price-range/homes/${one.id}`, { preserveScroll: true, preserveState: true }); if (open === one.id) setOpen(null); }} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={18} aria-hidden /></button></li>)}</ul></section>}
                        <form className="rounded-card border border-line bg-surface p-5 sm:p-6" onSubmit={(event) => { event.preventDefault(); setOut([]); setGone([]); void ask(facts, []); }}><FactsForm key={form} facts={facts} onChange={setFacts} errors={errors} /><Button type="submit" className="mt-5 w-full" busy={busy}>Show the range</Button>{errors.form && <div className="mt-3"><Notice tone="bad">{errors.form}</Notice></div>}</form>
                    </div>
                    <div id="answer" className="grid scroll-mt-4 gap-5" aria-live="polite">
                        {asked === null ? <section className="rounded-card border border-line bg-surface p-5 sm:p-6"><h2 className="text-xl font-bold">How it works</h2><ol className="mt-3 list-decimal space-y-1.5 pl-5"><li>Tell us about the home.</li><li>We look for homes like it that sold near it.</li><li>Take out a sale that is not like yours, and the range changes at once.</li></ol><p className="mt-4 text-ink-soft">It is not a valuation. An agent who has seen your home knows more.</p><Link href="/price-range/how" className="mt-2 inline-flex min-h-11 items-center font-medium text-action-dark underline">How good are our ranges?</Link></section>
                            : <section className="rounded-card border border-line bg-surface p-5 sm:p-6"><p className="text-ink-soft">{asked.place}</p>{answer ? <>
                                <h2 className="mt-1 text-3xl font-bold sm:text-4xl">{dollars(answer.low)} to {dollars(answer.high)}</h2>
                                <div className="mt-3 flex flex-wrap items-center gap-2.5"><Badge tone={trusts[answer.trust].tone}>{trusts[answer.trust].label}</Badge><span className="text-ink-soft">{answer.sales.length} sales in {answer.months} months</span></div>
                                <p className="mt-2">{answer.why}</p><div className="mt-3"><RangeBar {...answer} prices={answer.sales.map((one) => one.price)} /></div>
                                {asked.test && <p className="mt-4 text-ink-soft">In our own test, {asked.test.close} of 100 homes in {asked.test.state} sold within 15% of our middle. <Link href="/price-range/how" className="font-medium text-action-dark underline">See the test</Link></p>}
                            </> : <><h2 className="mt-1 text-2xl font-bold">We give no range here</h2><p className="mt-2">{asked.problem}</p></>}
                                <div className="mt-5 grid gap-2.5 sm:grid-cols-2">{signedIn ? <Button look="line" onClick={keep}>{open === null ? 'Keep this home' : 'Keep my changes'}</Button> : <ButtonLink look="line" href="/join">Join to keep it</ButtonLink>}<ButtonLink href={sellers && signedIn ? '/sell' : `/agents?suburb=${facts.suburb}`}>{sellers && signedIn ? 'Compare agents' : 'Ask an agent'}</ButtonLink></div>
                                <p className="mt-4 text-sm text-ink-soft">This is not a valuation, not advice, and not a promise of a price.</p>
                            </section>}
                        {answer && <section className="rounded-card border border-line bg-surface p-5 sm:p-6"><h2 className="text-xl font-bold">The sales behind it</h2><p className="mt-1 text-ink-soft">The one most like yours comes first.</p>
                            <ul className="mt-3">{answer.sales.map((one) => <li key={one.id} className="border-t border-line py-3.5"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><p className="font-semibold">{one.listing ? <Link href={`/property/${one.listing}`} className="text-action-dark hover:underline">{one.address}</Link> : one.address}</p><p className="text-ink-soft">{reasons(one.why)}</p></div><strong className="shrink-0 text-lg">{dollars(one.price)}</strong></div><p className="mt-0.5 text-sm text-ink-soft">{sold(one)}. From {one.from}.</p><div className="mt-1.5 flex flex-wrap gap-2.5"><Button look="line" className="flex-1 sm:flex-none sm:w-44" disabled={busy} onClick={() => leave(one)}>Not like mine</Button>{signedIn && <Button look="line" className="flex-1 sm:flex-none sm:w-44" onClick={() => setDoubt(one)}><Flag size={17} aria-hidden />This is wrong</Button>}</div></li>)}</ul></section>}
                        {out.length > 0 && <section className="rounded-card border border-line bg-surface p-5"><h2 className="text-lg font-bold">You left out</h2><ul className="mt-1">{out.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-1.5 first:border-0"><span className="min-w-0 truncate">{one.address}</span><Button look="line" className="w-28 shrink-0" onClick={() => back(one)}>Use it</Button></li>)}</ul></section>}
                    </div>
                </div>
            </div></div>
            <Dialog title="What is wrong with this sale?" open={doubt !== null} onClose={() => setDoubt(null)}>{doubt && <Doubt sale={doubt} done={() => setDoubt(null)} />}</Dialog>
        </SiteShell>
    );
}

function Doubt({ sale, done }: { sale: Used; done: () => void }) {
    const [words, setWords] = useState('');
    const [state, setState] = useState<'write' | 'busy' | 'sent' | 'bad'>('write');
    if (state === 'sent') return <div className="grid gap-4"><p>Thank you. A person at SRE looks at it. If it is wrong, nobody sees it any more.</p><Button onClick={done}>Close</Button></div>;
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); setState('busy'); void postJson(`/price-range/sales/${sale.id}/doubt`, { words }).then((answer) => setState(answer ? 'sent' : 'bad')); }}><p className="font-medium">{sale.address}, {dollars(sale.price)}</p><TextArea label="Tell us" required minLength={5} maxLength={500} rows={3} value={words} onChange={(event) => setWords(event.target.value)} />{state === 'bad' && <Notice tone="bad">That did not work. Please try again.</Notice>}<Button type="submit" busy={state === 'busy'}>Send</Button></form>;
}
