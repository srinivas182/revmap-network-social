import { Head } from '@inertiajs/react';
import { ButtonLink } from '@/ui/button';

const words: Record<number, [string, string]> = {
    403: ['You cannot open this page', 'Ask an Admin if you need access.'],
    404: ['We could not find that page', 'The address may have changed, or the page may be gone.'],
    429: ['That was a little too fast', 'Please wait a minute and try again.'],
    503: ['We are making improvements', 'Please come back in a few minutes.'],
};

export default function ErrorPage({ status }: { status: number }) {
    const [title, text] = words[status] ?? ['Something went wrong', 'It is not your fault. Our team can see it, and you can try again.'];
    return (
        <main className="grid min-h-dvh place-items-center bg-canvas p-5 text-center">
            <Head title={title} />
            <div>
                <img src="/brand/logo.webp" alt="Social Real Estate" width="480" height="133" className="mx-auto mb-8 h-12 w-auto" />
                <h1 className="text-3xl font-bold">{title}</h1>
                <p className="mt-2 mb-7 text-lg text-ink-soft">{text}</p>
                <ButtonLink href="/">Go to the home page</ButtonLink>
            </div>
        </main>
    );
}
