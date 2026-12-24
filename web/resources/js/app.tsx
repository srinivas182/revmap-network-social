import { createInertiaApp } from '@inertiajs/react';
import { AppLayout } from '@/layouts/app-layout';

// These pages bring their own full-page look.
const ownLook = ['welcome', 'error', 'access/login', 'access/join', 'access/protect', 'access/confirm', 'people/invitation', 'search/index', 'search/stopped'];

createInertiaApp({
    pages: './pages',
    title: (title) => (title ? `${title} | Social Real Estate` : 'Social Real Estate'),
    layout: (name: string) => (ownLook.includes(name) ? null : AppLayout),
    progress: { color: '#eb0000' },
});
