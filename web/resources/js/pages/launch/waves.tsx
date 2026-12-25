import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { SegmentBar } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import type { Tone } from '@/ui/tone';
import { LaunchTabs } from './tabs';

type Wave = { key: string; title: string; words: string; together: boolean; switches: { key: string; name: string; audience: string }[]; counts: Record<string, number> };
type To = 'off' | 'pilot' | 'everyone';
const names: Record<string, string> = { everyone: 'Everyone', pilot: 'Pilot', team: 'Team', off: 'Off' };
const tones: Record<string, Tone> = { off: 'plain', team: 'info', pilot: 'warn', everyone: 'good' };

export default function Waves({ waves, must }: { waves: Wave[]; must: number }) {
    const [ask, setAsk] = useState<{ wave: Wave; to: To } | null>(null);
    return (
        <>
            <Head title="Launch switches" />
            <PageTitle title="Open in waves">One press opens a whole wave, first for the pilot agencies, then for everyone. Each switch can still be changed alone.</PageTitle>
            <LaunchTabs now="/admin/launch/switches" />
            <ol className="grid gap-4 lg:gap-5">{waves.map((wave, index) => {
                const total = wave.switches.length;
                const isOpen = wave.counts.everyone === total;
                const isPilot = !isOpen && (wave.counts.everyone ?? 0) + (wave.counts.pilot ?? 0) === total;
                return (
                    <li key={wave.key}><Card>
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                            <span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-pill text-lg font-bold max-lg:hidden ${isOpen ? 'bg-chart-3 text-white' : 'bg-action-soft text-action-dark'}`}>{index + 1}</span>
                            <div className="min-w-0 flex-1"><div className="flex flex-wrap items-center gap-2.5"><h2 className="text-lg font-semibold">{wave.title}</h2>{isOpen ? <Badge tone="good">Open for everyone</Badge> : isPilot ? <Badge tone="warn">Open for the pilot</Badge> : null}</div><p className="mt-1 max-w-3xl text-ink-soft">{wave.words}</p>
                                <div className="mt-3 max-w-xl"><SegmentBar items={['everyone', 'pilot', 'team', 'off'].map((key) => ({ label: names[key] ?? key, value: wave.counts[key] ?? 0 }))} /></div>
                                <details className="group mt-1"><summary className="flex min-h-11 w-fit cursor-pointer list-none items-center gap-1.5 font-medium text-action-dark [&::-webkit-details-marker]:hidden">{total} {total === 1 ? 'switch' : 'switches'}<ChevronDown size={18} aria-hidden className="transition group-open:rotate-180" /></summary><ul className="grid gap-x-6 sm:grid-cols-2">{wave.switches.map((one) => <li key={one.key} className="flex min-h-11 items-center justify-between gap-3 border-t border-line"><Link href={`/admin/modules?find=${encodeURIComponent(one.name)}`} className="flex min-h-11 items-center hover:text-action-dark hover:underline">{one.name}</Link><Badge tone={tones[one.audience]}>{names[one.audience]}</Badge></li>)}</ul></details>
                            </div>
                            {wave.together && <div className="grid shrink-0 gap-2.5 max-lg:grid-cols-2 lg:w-52">{!isOpen && !isPilot && <Button look="line" className="px-3" onClick={() => setAsk({ wave, to: 'pilot' })}>For the pilot</Button>}{!isOpen && <Button className="px-3" onClick={() => setAsk({ wave, to: 'everyone' })}>For everyone</Button>}{(isOpen || isPilot) && <Button look="line" className="px-3" onClick={() => setAsk({ wave, to: 'off' })}>Close it</Button>}</div>}
                        </div>
                    </Card></li>
                );
            })}</ol>
            <Dialog title={ask ? `${ask.wave.title}: ${ask.to === 'off' ? 'close' : ask.to === 'pilot' ? 'open for the pilot' : 'open for everyone'}` : ''} open={ask !== null} onClose={() => setAsk(null)}>{ask && <Ask key={ask.wave.key + ask.to} {...ask} must={must} done={() => setAsk(null)} />}</Dialog>
        </>
    );
}

function Ask({ wave, to, must, done }: { wave: Wave; to: To; must: number; done: () => void }) {
    const form = useForm({ to, reason: '' });
    const early = to === 'everyone' && wave.key !== 'safety' && must > 0;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/launch/switches/${wave.key}`, { preserveScroll: true, onSuccess: done }); }}>
            {early ? <Notice tone="warn">{must} {must === 1 ? 'thing' : 'things'} that must be done {must === 1 ? 'is' : 'are'} still open.</Notice> : <p>{to === 'off' ? 'People stop seeing these at once. Nothing is deleted.' : to === 'pilot' ? 'Only pilot agencies and the SRE team see these.' : 'Every visitor and member sees these at once.'}</p>}
            {(early || to === 'off') && <TextField label="Why?" help="Kept in the history." required maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />}
            <Button type="submit" look={to === 'off' || early ? 'danger' : 'action'} className="w-full" busy={form.processing}>{to === 'off' ? 'Close it' : early ? 'Open it anyway' : 'Open it'}</Button>
        </form>
    );
}
