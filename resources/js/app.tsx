import '../css/app.css';
import '../css/storefront.css';

import type { FlashMessages, SharedPageProps } from '@/types';
import { createInertiaApp, router } from '@inertiajs/react';
import { MotionConfig } from 'framer-motion';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { Toaster, toast } from 'sonner';

const appName = import.meta.env.VITE_APP_NAME || 'Vape Circuit';

const flashKinds: Array<keyof FlashMessages> = [
    'success',
    'error',
    'warning',
    'info',
];

function announceFlash(flash?: FlashMessages | null) {
    if (!flash) {
        return;
    }

    for (const kind of flashKinds) {
        const message = flash[kind];

        if (typeof message === 'string' && message.length > 0) {
            toast[kind](message);
        }
    }
}

createInertiaApp({
    title: (title) =>
        title
            ? title.toLowerCase().includes(appName.toLowerCase())
                ? title
                : `${title} - ${appName}`
            : appName,
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob('./pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        router.on('success', (event) => {
            const pageProps = event.detail.page
                .props as Partial<SharedPageProps>;
            announceFlash(pageProps.flash);
        });

        const initialPage = props.initialPage.props as Partial<SharedPageProps>;
        announceFlash(initialPage.flash);

        createRoot(el).render(
            <MotionConfig reducedMotion="user">
                <App {...props} />
                <Toaster
                    position="top-right"
                    theme="light"
                    richColors
                    closeButton
                    offset={20}
                    toastOptions={{
                        className: 'font-sans',
                        style: {
                            borderRadius: '16px',
                        },
                    }}
                />
            </MotionConfig>,
        );
    },
    progress: {
        color: '#0B66FF',
    },
});
