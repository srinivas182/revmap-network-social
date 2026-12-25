import { usePage } from '@inertiajs/react';

/** A link to a page that this role does not have would lead nowhere, so ask the menu first. */
export function useMayOpen() {
    const { menu } = usePage().props as unknown as { menu?: { href: string }[] };
    return (page: string) => (menu ?? []).some((item) => item.href === page);
}
