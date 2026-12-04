import '../css/app.css';
import '../css/tailwind.css';
import 'primeicons/primeicons.css';
import 'flag-icons/css/flag-icons.min.css';

import { createApp, h } from 'vue';
import { createInertiaApp, Head, Link, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';

import Container from '@/components/Container.vue';
import PageTitleSection from '@/components/PageTitleSection.vue';

import { themePreset } from '@/theme/shopTheme';
import { useDark } from '@vueuse/core';

// Each shop has its own name (browser tab titles) and may have an accent colour: both come
// from the shared "shop" prop (App\Services\ShopBranding).
let shopName = import.meta.env.VITE_APP_NAME || 'Laravel';
const darkMode = useDark(); // sets Light/Dark Mode
darkMode.value = false;

createInertiaApp({
    title: (title) => (title ? `${title} - ${shopName}` : shopName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob('./pages/**/*.vue')
        ),
    setup({ el, App, props, plugin }) {
        const shop = props.initialPage.props.shop;
        shopName = shop?.name || shopName;
        // A renamed shop shows its new name without a full reload.
        router.on('navigate', (event) => {
            shopName = event.detail.page.props.shop?.name || shopName;
        });

        return createApp({ render: () => h(App, props) })
            .provide('darkMode', darkMode)
            .use(plugin)
            .use(ZiggyVue, Ziggy)
            .use(PrimeVue, {
                theme: {
                    preset: themePreset(shop),
                    options: {
                        darkModeSelector: '.dark',
                        cssLayer: {
                            name: 'primevue',
                            order: 'tailwind-theme, tailwind-base, primevue, tailwind-utilities',
                        },
                    },
                },
            })
            .use(ToastService)
            .use(ConfirmationService)
            .component('InertiaHead', Head)
            .component('InertiaLink', Link)
            .component('Container', Container)
            .component('PageTitleSection', PageTitleSection)
            .mount(el);
    },
    progress: {
        color: 'var(--p-primary-500)',
    },
});
