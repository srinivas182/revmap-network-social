import { Fragment } from 'react';
import { BedDouble, BriefcaseBusiness, Building2, Heart, House, KeyRound, Luggage, Megaphone, Search, ShareLine, ShieldCheck, UserRound, UsersRound, type LucideIcon } from '@/ui/icons';

export type RoleChoice = { key: string; label: string; purpose: string; checked: boolean };

export const roleIcons: Record<string, LucideIcon> = { admin: ShieldCheck, staff: UsersRound, buyer: Search, seller: House, socialiser: ShareLine, community: Heart, agent: UserRound, agency: Building2, 'buyers-agent': BriefcaseBusiness, 'property-manager': KeyRound, advertiser: Megaphone, guest: Luggage, host: BedDouble };

const works = ['agent', 'buyers-agent', 'property-manager', 'agency', 'advertiser'];

/** Compact is for the page to join, where all of them fit on one screen of a computer. */
export function RoleTiles({ roles, chosen, onChoose, compact = false }: { compact?: boolean; roles: RoleChoice[]; chosen: string | null; onChoose: (key: string) => void }) {
    // The kinds of agent stand together. Each keeps its own licence check and its own pages.
    const ordered = compact ? [...roles].sort((a, b) => works.indexOf(a.key) - works.indexOf(b.key)) : roles;
    return (
        <fieldset>
            <legend className="sr-only">Choose one</legend>
            <div className={`grid sm:grid-cols-2 ${compact ? 'gap-2.5 lg:grid-cols-3 lg:gap-2' : 'gap-2.5 xl:grid-cols-3'}`}>
                {ordered.map((role, at) => {
                    const Icon = roleIcons[role.key] ?? UserRound;
                    return (
                        <Fragment key={role.key}>{compact && (at === 0 || works.includes(role.key) !== works.includes(ordered[at - 1]?.key ?? '')) && <p className="col-span-full mt-1 font-semibold first:mt-0">{works.includes(role.key) ? 'I work in real estate' : 'For myself or my group'}</p>}<label className={`flex cursor-pointer items-start gap-3.5 rounded-card border border-line-strong ${compact ? 'p-3 lg:gap-2.5 lg:p-2.5' : 'p-4 sm:flex-col sm:gap-2.5'} has-checked:border-action has-checked:bg-action-soft has-checked:ring-2 has-checked:ring-action has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action hover:bg-canvas`}>
                            <input type="radio" name="role" value={role.key} checked={chosen === role.key} onChange={() => onChoose(role.key)} className="sr-only" />
                            <span className={`grid shrink-0 place-items-center rounded-pill bg-action text-white ${compact ? 'size-9' : 'size-11'}`}><Icon size={21} aria-hidden /></span>
                            <span><strong className={`block leading-tight font-semibold ${compact ? '' : 'text-lg'}`}>{role.label}</strong><span className={`mt-1 block text-ink-soft ${compact ? 'text-sm leading-snug' : ''}`}>{role.purpose}</span><span className={`block text-sm font-medium ${compact ? 'mt-0.5' : 'mt-1.5'}`}>{role.checked ? 'We check your details first' : 'Ready at once'}</span></span>
                        </label></Fragment>
                    );
                })}
            </div>
        </fieldset>
    );
}
