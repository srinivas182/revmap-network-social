import { Head } from '@inertiajs/react';
import { ButtonLink } from '@/ui/button';
import { Card, Empty } from '@/ui/card';

export default function NotYours() {
    return <><Head title="My search" /><Card><Empty title="This page is for another email">Sign in with the email that got the invitation, and confirm that email first.</Empty><div className="flex justify-center pb-4"><ButtonLink href="/home">Go to my home page</ButtonLink></div></Card></>;
}
