import { router } from '@inertiajs/react';
import { Component, type ReactNode } from 'react';
import { Button } from '@/ui/button';

/** When a part of a page breaks, people read what happened and go on. They never look at a white page. */
export class Broken extends Component<{ children: ReactNode }, { isBroken: boolean }> {
    override state = { isBroken: false };
    private stop: (() => void) | null = null;

    static getDerivedStateFromError() {
        return { isBroken: true };
    }

    override componentDidMount() {
        // Another page gets a new chance.
        this.stop = router.on('navigate', () => { if (this.state.isBroken) this.setState({ isBroken: false }); });
    }

    override componentDidCatch(error: Error) {
        // Our own monitor hears it, the same as any other fault in this browser.
        if (typeof window.reportError === 'function') window.reportError(error);
    }

    override componentWillUnmount() {
        this.stop?.();
    }

    override render() {
        if (!this.state.isBroken) return this.props.children;
        return (
            <main role="alert" className="grid min-h-dvh place-items-center bg-canvas p-5 text-center">
                <div>
                    <h1 className="text-3xl font-bold">This page did not open</h1>
                    <p className="mt-2 mb-7 text-lg text-ink-soft">What you sent before is kept. Our team can see what went wrong.</p>
                    <div className="flex flex-wrap justify-center gap-2.5"><Button onClick={() => window.location.reload()}>Open it again</Button><Button look="line" onClick={() => window.location.assign('/dashboard')}>Go to my dashboard</Button></div>
                </div>
            </main>
        );
    }
}
