import { Head, useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';

type Props = { token: string; address: string; email: string; isMine: boolean; me: string };

export default function JoinSale({ token, address, email, isMine, me }: Props) {
    const form = useForm({});
    return <div className="mx-auto max-w-xl"><Head title="Follow your home" /><PageTitle title="Follow your home, live">{address}</PageTitle><Card><ul className="list-disc space-y-1.5 pl-5"><li>See how many people look, ask and visit.</li><li>Get a short report each Monday.</li><li>It is free.</li></ul>{isMine ? <Button className="mt-5 w-full" busy={form.processing} onClick={() => form.post(`/sell/join/${token}`)}>Show me my home</Button> : <div className="mt-5"><Notice tone="warn">{`This invitation is for ${email}. You are signed in as ${me}. Sign in with the other email first.`}</Notice></div>}</Card></div>;
}
