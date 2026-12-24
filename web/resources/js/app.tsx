import { createInertiaApp } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/admin-layout';

// These pages bring their own full-page look.
const ownLook = ['welcome', 'error', 'access/sign-in'];

createInertiaApp({
    pages: './pages',
    title: (title) => (title ? `${title} | Social Real Estate` : 'Social Real Estate'),
    layout: (name: string) => (ownLook.includes(name) ? null : AdminLayout),
    progress: { color: '#eb0000' },
});
