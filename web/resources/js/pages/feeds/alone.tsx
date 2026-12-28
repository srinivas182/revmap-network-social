import { Head } from '@inertiajs/react';
import { ButtonLink } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';

/** An agent without an agency: say why nothing can be connected yet, and what to do. */
export default function AloneFeeds() {
    return (
        <>
            <Head title="Integrations" />
            <PageTitle title="Integrations">Your homes come here from Rex, VaultRE, Agentbox and others by themselves.</PageTitle>
            <div className="grid gap-4 md:grid-cols-2 lg:gap-5">
                <Card title="You work for an agency"><p>A CRM belongs to an agency. Tell us where you work. When the owner says yes, you can connect a CRM of your own here, and it brings only your homes.</p><ButtonLink href="/roles" className="mt-4 w-full">Choose my agency</ButtonLink></Card>
                <Card title="You work for yourself"><p>Then you are the agency too. Add the role Agency owner with your business name and licence. After our check you can connect your CRM.</p><ButtonLink href="/roles" look="line" className="mt-4 w-full">Add the role Agency owner</ButtonLink></Card>
            </div>
        </>
    );
}
