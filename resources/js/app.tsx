import '../css/app.css';
import { configureClientBasePath } from './lib/asset';
import { syncCsrfMeta } from './lib/csrf';
import { configureInertiaBasePath } from './lib/inertia';
import { configureRouteHelper } from './lib/route';
import './lib/axios';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';

configureClientBasePath();
configureInertiaBasePath();
configureRouteHelper();

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const appElement = document.getElementById('app');
if (appElement) {
    if (typeof window !== 'undefined' && (!window.history.state || !window.history.state.page)) {
        try {
            const rawPage = appElement.dataset.page;
            if (rawPage) {
                window.history.replaceState({ page: JSON.parse(rawPage) }, '', window.location.href);
            }
        } catch {
            // Ignore parse errors on boot
        }
    }

    createInertiaApp({
        title: (title) => `${title} - ${appName}`,
        resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
        setup({ el, App, props }) {
            syncCsrfMeta((props.initialPage.props as { csrf_token?: string }).csrf_token);
            const root = createRoot(el);
            root.render(<App {...props} />);
        },
        progress: {
            color: '#4B5563',
        },
    });
}

initializeTheme();

window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault();
    window.location.reload();
});

import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.start();

if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js?v=4').then((reg) => {
            reg.update();
        }).catch(() => {
            // SW registration skipped or error
        });
    });
}
