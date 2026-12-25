import { Head, Link } from '@inertiajs/react';
import { SiteShell } from '@/ui/public/site-shell';
import { Conversation, type Batch } from './conversation';

type Props = { thread: Batch & { id: number; key: string; name: string; about: string; isSupport: boolean; email: string; isBlocked: boolean; home: string | null } };

export default function Guest({ thread }: Props) {
    return (
        <SiteShell title={`Your question to ${thread.name}`}>
            <Head><meta name="robots" content="noindex" /><meta name="referrer" content="no-referrer" /></Head>
            <div className="mx-auto w-full max-w-3xl px-4 py-6 md:py-10">
                <h1 className="text-2xl font-bold sm:text-3xl">{thread.name}</h1>
                <p className="mt-1 text-lg text-ink-soft">{thread.home ? <Link href={thread.home} className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">{thread.about}</Link> : thread.about}</p>
                <div data-dock="chat" className="mt-4 flex h-[62dvh] min-h-96 flex-col overflow-hidden rounded-card border border-line"><Conversation address={`/talk/${thread.id}/${thread.key}`} about={null} first={thread} closed={thread.isBlocked ? 'This conversation is closed.' : null} /></div>
                <p className="mt-4 text-ink-soft">We also email you each answer, at {thread.email}. This page is private, so do not share its address. <Link href="/join" className="font-medium text-action-dark underline">Join with the same email</Link> to see all your messages in one place.</p>
            </div>
        </SiteShell>
    );
}
