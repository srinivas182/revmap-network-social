import { Head, Link } from '@inertiajs/react';
import { ButtonLink } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';

type Props = { checked: boolean; supports: { id: number; name: string; slug: string }[] };

export default function NoGroup({ checked, supports }: Props) {
    return (
        <>
            <Head title="My group" />
            <PageTitle title="My group">For clubs, schools and charities that raise money together.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                <Card title={checked ? 'Your group is here already' : 'Start a group'}><p>{checked ? 'Another person looks after it. Ask them to invite you as a manager.' : 'A person at SRE checks your group first, with its ABN. Then you make its page, and members share homes for it.'}</p>{!checked && <ButtonLink href="/roles" className="mt-4 w-full">Add my group</ButtonLink>}</Card>
                <Card title="Groups you support">{supports.length === 0 ? <p>None yet. When you support a group, what your links earn can go to it.</p> : <ul>{supports.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/groups/${one.slug}`} className="flex min-h-13 items-center font-medium hover:text-action-dark">{one.name}</Link></li>)}</ul>}<ButtonLink href="/groups" look="line" className="mt-4 w-full">See all groups</ButtonLink></Card>
            </div>
        </>
    );
}
