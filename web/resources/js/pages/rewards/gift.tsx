import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { TextField } from '@/ui/field';
import { Check, HandHeart } from '@/ui/icons';
import { SiteShell } from '@/ui/public/site-shell';

type Group = { account: number; name: string; suburb: string | null; isNear: boolean };
type Props = { token: string; home: string | null; money: number | null; groups: Group[]; chosen: number | null; chosenName: string | null; wish: string | null; name: string | null; isGiven: boolean };

/** The seller chooses who gets the bonus that nobody earned. One page, one choice. */
export default function Gift({ token, home, money, groups, chosen, chosenName, wish, name, isGiven }: Props) {
    const [changes, setChanges] = useState(false);
    const [find, setFind] = useState('');
    const [other, setOther] = useState(wish !== null);
    const form = useForm<{ group: number | null; wish: string; name: string }>({ group: chosen, wish: wish ?? '', name: name ?? '' });
    const shown = groups.filter((one) => `${one.name} ${one.suburb ?? ''}`.toLowerCase().includes(find.trim().toLowerCase()));
    const send = () => { form.transform((data) => ({ ...data, group: other ? null : data.group, wish: other ? data.wish : null, name: data.name || null }) as unknown as typeof data); form.post(`/gift/${token}`, { onSuccess: () => { setChanges(false); window.scrollTo({ top: 0 }); } }); };
    const isDone = (chosenName !== null || wish !== null || isGiven) && !changes;
    return (
        <SiteShell title="Choose a community group">
            <div className="bg-canvas"><div className="mx-auto w-full max-w-2xl px-4 py-8 md:py-12">
                <div className="rounded-3xl bg-surface p-5 shadow-sm sm:p-8">
                    <span aria-hidden className="grid size-18 place-items-center rounded-pill bg-good-soft text-good">{isDone ? <Check size={38} /> : <HandHeart size={38} />}</span>
                    {isDone ? <div role="status">
                        <h1 className="mt-4 text-3xl font-bold">{isGiven ? 'Your gift is there. Thank you' : 'Thank you'}</h1>
                        <p className="mt-2 text-lg">{wish !== null ? <>You chose <strong>{wish}</strong>. It is not on Social Real Estate yet, so we invite it. When that does not work, we call you.</> : <><strong>{chosenName ?? 'Your group'}</strong> {isGiven ? 'has the gift, from you and from us.' : `gets ${money === null ? 'the gift' : formatMoney(money)}, from you and from us. A person at SRE takes one last look.`}</>}</p>
                        {!isGiven && <Button look="line" className="mt-5" onClick={() => setChanges(true)}>Choose another group</Button>}
                    </div> : <>
                        <h1 className="mt-4 text-3xl font-bold">Who gets {money === null ? 'this gift' : formatMoney(money)}?</h1>
                        <p className="mt-2 text-lg">A part of the fee{home ? ` for ${home}` : ''} was for people who share the home. This time nobody did enough to earn it. So we want to give it to a community group that <strong>you</strong> like.</p>
                        <p className="mt-2 text-ink-soft">The gift is from you and from Social Real Estate, together. It costs you nothing.</p>
                        {!other && <>
                            {groups.length > 6 && <div className="mt-5"><TextField label="Find a group" type="search" value={find} onChange={(event) => setFind(event.target.value)} /></div>}
                            <fieldset className="mt-5"><legend className="sr-only">Community groups</legend><div className="grid gap-2.5">{shown.map((one) => <label key={one.account} className="flex min-h-15 cursor-pointer items-center gap-3 rounded-2xl border border-line-strong px-4 py-3 has-checked:border-good has-checked:bg-good-soft"><input type="radio" name="group" checked={form.data.group === one.account} onChange={() => form.setData('group', one.account)} className="size-6 shrink-0 accent-good" /><span className="min-w-0 flex-1"><strong className="block wrap-anywhere">{one.name}</strong>{one.suburb && <span className="block text-ink-soft">{one.suburb}{one.isNear ? ', near your home' : ''}</span>}</span></label>)}</div></fieldset>
                            {shown.length === 0 && <p className="mt-3 text-ink-soft">No group with this name here yet.</p>}
                        </>}
                        {other && <div className="mt-5"><TextField label="Which group, and in which town?" required maxLength={200} placeholder="Such as Torquay Surf Club" value={form.data.wish} onChange={(event) => form.setData('wish', event.target.value)} error={form.errors.wish} help="We invite it for you." /></div>}
                        <Button look="line" className="mt-3" onClick={() => setOther(!other)}>{other ? 'Back to the list' : 'Another group'}</Button>
                        <div className="mt-5"><TextField label="Your name for the group" maxLength={80} help="Leave it empty, and the group reads: from the seller and Social Real Estate." value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /></div>
                        {form.errors.group && <p role="alert" className="mt-3 font-medium text-bad">{form.errors.group}</p>}
                        <Button className="mt-5 min-h-13 w-full" busy={form.processing} disabled={other ? form.data.wish.trim().length < 3 : form.data.group === null} onClick={send}>Give it to this group</Button>
                    </>}
                </div>
            </div></div>
        </SiteShell>
    );
}
