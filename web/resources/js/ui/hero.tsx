import type { ReactNode } from 'react';

const pictures: Record<string, string> = { agent: 'agents', agency: 'agents', staff: 'agents', 'property-manager': 'agents', 'buyers-agent': 'buyers', buyer: 'buyers', seller: 'sellers', socialiser: 'socialisers', community: 'community', advertiser: 'socialisers' };

/** The top of a first page: who it is for, the one thing to do now, and the picture of that role from the website. */
export function Hero({ title, text, role, children }: { title: string; text: string; role?: string; children?: ReactNode }) {
    const picture = pictures[role ?? ''];
    return (
        <section className="relative mb-5 overflow-hidden rounded-2xl bg-[linear-gradient(115deg,#141a26_0%,#12467b_52%,#0d6efd_100%)] p-5 text-white shadow-[0_10px_30px_#0d3a7a33] sm:p-7">
            <svg aria-hidden viewBox="0 0 400 200" className="absolute -right-6 -bottom-6 h-56 w-auto text-white/10" fill="none" stroke="currentColor" strokeWidth="3"><path d="M20 200v-70l50-40 50 40v70M120 200V90l70-56 70 56v110M260 200v-90l45-36 45 36v90" /><path d="M55 200v-34h30v34M172 200v-48h36v48M292 200v-40h26v40" /></svg>
            <div className="relative flex items-center gap-6">
                <div className="min-w-0 flex-1"><h1 className="text-2xl font-bold sm:text-3xl">{title}</h1><p className="mt-1 max-w-2xl text-white/85">{text}</p>{children && <div className="mt-4">{children}</div>}</div>
                {picture && <img src={`/brand/home/${picture}.webp`} alt="" className="hidden h-36 w-auto shrink-0 rounded-2xl bg-white shadow-xl xl:block" onError={(event) => { event.currentTarget.remove(); }} />}
            </div>
        </section>
    );
}
