import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { RoleTiles, type RoleChoice } from '@/ui/role-tiles';

export default function Roles({ open }: { open: RoleChoice[] }) {
    const [role, setRole] = useState<string | null>(null);
    return (
        <>
            <Head title="Add a role" />
            <PageTitle title="Add a role">Same account, same sign-in. Change between roles with Login As at the top right.</PageTitle>
            {open.length === 0 ? <Card><Empty title="You have every role">Use Login As to change between them.</Empty></Card> : <><RoleTiles roles={open} chosen={role} onChoose={setRole} /><Button disabled={!role} onClick={() => router.post('/roles', { role })} className="mt-5 min-h-13 px-9 max-sm:w-full">Add this role</Button></>}
        </>
    );
}
