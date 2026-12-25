import { Link } from '@inertiajs/react';

const tabs = [['/admin/launch', 'Ready?'], ['/admin/launch/switches', 'Switches'], ['/admin/launch/move', 'Old site'], ['/admin/launch/pilot', 'Pilot']] as const;

export function LaunchTabs({ now }: { now: string }) {
    return <nav aria-label="Launch" className="mb-4 grid grid-cols-4 gap-1.5 rounded-card border border-line bg-surface p-1.5 lg:mb-5 lg:max-w-2xl">{tabs.map(([href, label]) => <Link key={href} href={href} aria-current={now === href ? 'page' : undefined} className={`flex min-h-11 items-center justify-center rounded-control px-1 text-center font-medium ${now === href ? 'bg-action text-white' : 'hover:bg-canvas'}`}>{label}</Link>)}</nav>;
}
