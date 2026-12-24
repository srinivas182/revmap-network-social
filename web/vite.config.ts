import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

export default defineConfig(({ command }) => ({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx'], ssr: 'resources/js/app.tsx', refresh: true }),
        inertia({ ssr: 'resources/js/app.tsx' }),
        react(),
        tailwindcss(),
    ],
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    server: { watch: { ignored: ['**/storage/**'] } },
    // One self-contained file, so the page server needs no node_modules.
    ssr: { noExternal: command === 'build' ? true : undefined },
    test: { environment: 'jsdom', include: ['resources/js/**/*.test.{ts,tsx}'] },
}));
