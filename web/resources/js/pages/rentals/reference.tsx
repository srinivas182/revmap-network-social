import { useForm, usePage } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { Button } from '@/ui/button';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { monthWords } from './parts';

type Props = { state: 'open' | 'done' | 'over'; name: string | null; you: string | null; home: { address: string; from: string; to: string | null } | null; asks: { key: string; ask: string; answers: string[] }[] };

export default function Reference({ state, name, you, home, asks }: Props) {
    const form = useForm<Record<string, string>>(Object.fromEntries(asks.map((one) => [one.key, ''])));
    const { url } = usePage();
    return (
        <SiteShell title="Three quick questions">
            <div className={`${wide} py-8 lg:py-12`}><div className="mx-auto max-w-xl">
                {state !== 'open' ? <div className="rounded-card border border-line p-8 text-center"><CircleCheck size={44} aria-hidden className="mx-auto text-good" /><h1 className="mt-3 text-2xl font-bold">{state === 'done' ? 'Thank you. That is all.' : 'This link is not needed any more'}</h1><p className="mt-1 text-ink-soft">You can close this page.</p></div> : <>
                    <h1 className="text-3xl font-bold">Do you know {name}?</h1>
                    <p className="mt-2 text-lg text-ink-soft">Hello {you?.split(' ')[0]}. {name} applied to rent a home and gave your name. {home ? <>They say they rented {home.address} from {monthWords(home.from)} to {monthWords(home.to)}.</> : ''}</p>
                    <form className="mt-6 grid gap-6" onSubmit={(event) => { event.preventDefault(); form.post(url, { preserveScroll: true }); }}>
                        {asks.map((one) => <fieldset key={one.key}><legend className="mb-2 text-lg font-semibold">{one.ask}</legend><div className="grid gap-2">{one.answers.map((answer) => <label key={answer} className="flex min-h-12 cursor-pointer items-center rounded-control border border-line-strong px-4 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name={one.key} className="sr-only" checked={form.data[one.key] === answer} onChange={() => form.setData(one.key, answer)} />{answer}</label>)}</div>{form.errors[one.key] && <p role="alert" className="mt-1.5 font-medium text-bad">Choose one.</p>}</fieldset>)}
                        <Button type="submit" className="min-h-13" busy={form.processing}>Send my answers</Button>
                        <p className="text-ink-soft">The agent reads your answers, and {name} can ask to see them. You do not have to answer.</p>
                    </form></>}
            </div></div>
        </SiteShell>
    );
}
