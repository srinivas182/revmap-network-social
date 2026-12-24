import { Head } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="">
                <meta name="description" content="Social Real Estate connects agents, buyers, sellers, socialisers and community groups across Australia." />
            </Head>
            <header className="grid h-18 place-items-center border-b border-line bg-surface"><img src="/brand/logo.webp" alt="Social Real Estate" width="480" height="133" className="h-11 w-auto" /></header>
            <main className="relative grid min-h-[calc(100dvh-4.5rem)] place-items-center max-md:content-end max-md:pb-16 overflow-hidden bg-[#252b30] bg-[url(/brand/hero.webp)] bg-cover bg-center px-5 max-md:bg-left text-center text-white">
                <div className="absolute inset-0 bg-linear-to-b from-black/45 via-black/30 to-black/60 max-md:from-transparent max-md:via-black/40 max-md:to-black" />
                <div className="relative max-w-3xl">
                    <h1 className="text-4xl leading-tight font-bold sm:text-6xl">The future of real estate is <span className="bg-linear-to-r from-[#4cc3ff] to-[#ff7a6d] bg-clip-text text-transparent">Social</span></h1>
                    <p className="mx-auto mt-5 max-w-xl text-lg sm:text-xl">Real estate, by word of mouth. The new Social Real Estate opens in Geelong soon.</p>
                </div>
            </main>
        </>
    );
}
