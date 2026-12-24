import '../css/app.css';
import '../css/storefront.css';

import { CartProvider, useCartUI } from '@/components/storefront/cart-context';
import { configureAnalytics, trackPageView } from '@/lib/analytics';
import type { FlashMessages, SharedPageProps } from '@/types';
import { createInertiaApp, router } from '@inertiajs/react';
import { MotionConfig } from 'framer-motion';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Toaster, toast } from 'sonner';

const appName = import.meta.env.VITE_APP_NAME || 'Vape Circuit';

function AppToaster() {
    const { open } = useCartUI();
    const [wide, setWide] = useState(
        () =>
            typeof window !== 'undefined' &&
            window.matchMedia('(min-width: 900px)').matches,
    );

    useEffect(() => {
        const query = window.matchMedia('(min-width: 900px)');
        const sync = () => setWide(query.matches);

        sync();
        query.addEventListener('change', sync);

        return () => query.removeEventListener('change', sync);
    }, []);

    // Keep toasts visible beside the open cart drawer instead of covering it.
    const offset = open
        ? wide
            ? { top: 20, right: 'calc(min(26rem, 92vw) + 32px)' }
            : { top: 96, right: 12, left: 12 }
        : { top: 20, right: 20 };

    return (
        <Toaster
            position="top-right"
            theme="light"
            richColors
            closeButton
            offset={offset}
            mobileOffset={open ? { top: 96, right: 12, left: 12 } : 20}
            toastOptions={{
                className: 'font-sans',
                style: {
                    borderRadius: '16px',
                },
            }}
        />
    );
}

const flashKinds: Array<'success' | 'error' | 'warning' | 'info'> = [
    'success',
    'error',
    'warning',
    'info',
];

function announceFlash(flash?: FlashMessages | null) {
    if (!flash) {
        return;
    }

    const detail =
        typeof flash.detail === 'string' && flash.detail.length > 0
            ? flash.detail
            : undefined;

    for (const kind of flashKinds) {
        const message = flash[kind];

        if (typeof message === 'string' && message.length > 0) {
            toast[kind](
                message,
                detail ? { description: detail, duration: 4500 } : undefined,
            );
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

        router.on('navigate', (event) => {
            const page = event.detail.page;
            const pageProps = page.props as Partial<SharedPageProps> & {
                seo?: { title?: string };
            };
            configureAnalytics(pageProps.storefront?.analytics);

            if ((page.props as { preview?: boolean }).preview === true) {
                return;
            }

            const seoTitle = pageProps.seo?.title;
            if (typeof seoTitle === 'string' && seoTitle.length > 0) {
                const title = seoTitle
                    .toLowerCase()
                    .includes(appName.toLowerCase())
                    ? seoTitle
                    : `${seoTitle} - ${appName}`;
                trackPageView(page.url, title);
            } else {
                window.setTimeout(() => trackPageView(page.url), 60);
            }
        });

        const initialPage = props.initialPage.props as Partial<SharedPageProps>;
        announceFlash(initialPage.flash);
        configureAnalytics(initialPage.storefront?.analytics);

        createRoot(el).render(
            <MotionConfig reducedMotion="user">
                <CartProvider>
                    <App {...props} />
                    <AppToaster />
                </CartProvider>
            </MotionConfig>,
        );
    },
    progress: {
        color: '#0B66FF',
    },
});
