import { yearNow } from '@/lib/clock';
import { Link, usePage } from '@inertiajs/react';
import { askAgain } from './cookie-choice';

// Only pages that exist. "site" marks the ones that open with the public website.
const groups: [string, [string, string, ('site' | 'prices' | 'help' | 'wall' | 'clubs' | 'sums' | 'hasStays')?][]][] = [
    ['Company', [['About Us', '/about'], ['FAQs', '/faqs'], ['Prices', '/prices', 'prices'], ['Calculators', '/calculators', 'sums'], ['Recognition wall', '/thanks', 'wall'], ['Community groups', '/groups', 'clubs'], ['Contact Us', '/contact']]],
    ['All Member Access', [['Agency login', '/login'], ['Agent login', '/login'], ['Socialiser / Member login', '/login'], ['Join Now', '/join']]],
    ['Support', [['Help', '/help', 'help'], ['Privacy Policy', '/privacy-policy'], ['Terms of Use', '/terms-and-conditions']]],
    ['Search', [['Buy Properties', '/search?market=buy'], ['Rentals', '/search?market=rent'], ['Sold Properties', '/search?market=sold'], ['Stays', '/stays', 'hasStays'], ['Compare Agents', '/agents', 'site'], ['Become a Socialiser', '/for/socialisers', 'site']]],
];

export function SiteFooter() {
    const on = usePage().props as unknown as { site: boolean; hasStays: boolean; prices: boolean; help: boolean; wall: boolean; clubs: boolean; tools: { sums: boolean }; measure?: object | null };
    return (
        <footer className="look-large bg-[#2aa87f] px-5 pt-9 pb-6 font-medium text-white md:px-[4%]">
            <div className="mx-auto grid max-w-[1500px] grid-cols-2 gap-x-6 gap-y-7 lg:grid-cols-[2fr_1fr_1.2fr_1fr_1fr]">
                <div className="col-span-2 lg:col-span-1">
                    <img src="/brand/logo.webp" alt="Social Real Estate" width="480" height="133" loading="lazy" className="mb-3 h-15 w-auto brightness-0 invert" />
                    <p className="font-bold">Real estate, by word of mouth.</p>
                    <p className="mt-2 max-w-sm">We market agents’ properties through people’s social networks, and share our marketing revenue with whoever helps us. The money flows back into the communities it came from.</p>
                </div>
                {groups.map(([title, links]) => (
                    <nav key={title} aria-label={title}>
                        <h2 className="mb-1 font-bold">{title}</h2>
                        <ul>{links.filter((one) => one[2] === undefined || (one[2] === 'help' ? on.help : one[2] === 'wall' ? on.wall : one[2] === 'clubs' ? on.clubs : one[2] === 'sums' ? on.tools.sums : on.site && on[one[2]])).map(([label, href]) => <li key={label}><Link href={href} className="flex min-h-11 items-center hover:underline lg:min-h-8">{label}</Link></li>)}</ul>
                    </nav>
                ))}
            </div>
            <p className="mx-auto mt-7 max-w-[1500px] border-t border-white/50 pt-4">© {yearNow()} Social Real Estate Pty Ltd{on.measure && <button type="button" onClick={askAgain} className="ml-4 min-h-11 hover:underline">Cookie choices</button>}<span className="block text-sm opacity-80">Addresses: G-NAF Core © Geoscape Australia, used under the Open G-NAF Core End User Licence Agreement.</span></p>
        </footer>
    );
}
