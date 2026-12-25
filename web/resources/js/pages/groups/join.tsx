import { Head, useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';

type Props = { token: string; name: string; email: string; isMine: boolean; me: string };

export default function JoinGroup({ token, name, email, isMine, me }: Props) {
    const form = useForm({});
    return (
        <div className="mx-auto max-w-xl">
            <Head title={name} />
            <PageTitle title={`Look after ${name}`} />
            <Card><ul className="list-disc space-y-1.5 pl-5"><li>You see its page, its supporters and its money.</li><li>Two managers must agree before money moves.</li><li>Money goes only to the bank account of the group.</li></ul>{isMine ? <Button className="mt-5 w-full" busy={form.processing} onClick={() => form.post(`/group/join/${token}`)}>Yes, I want to help</Button> : <div className="mt-5"><Notice tone="warn">{`This invitation is for ${email}. You are signed in as ${me}. Sign in with the other email first.`}</Notice></div>}</Card>
        </div>
    );
}
