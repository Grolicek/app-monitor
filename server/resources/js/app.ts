import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import { createApp } from 'vue';
import { ApiError, listenToClient } from './api/client';
import App from './App.vue';
import { markAnswered, markUnreachable } from './composables/useConnection';
import { forgetUser } from './composables/useSession';
import { i18n, preferredLocale, setLocale } from './i18n';
import { reloadAfterUpdate } from './lib/pageLoading';
import { createAppRouter } from './router';

const MAXIMUM_RETRIES = 2;

async function start(): Promise<void> {
    reloadAfterUpdate();

    if (import.meta.env.DEV && import.meta.env.VITE_MOCK === '1') {
        const { installMock } = await import('./mocks');
        installMock();
    }

    await setLocale(preferredLocale());

    const queryClient = new QueryClient({
        defaultOptions: {
            queries: {
                staleTime: 5_000,
                retry: (failures, error) =>
                    error instanceof ApiError && error.status === 0 && failures < MAXIMUM_RETRIES,
            },
        },
    });
    const router = createAppRouter();

    listenToClient({
        answered: markAnswered,
        unreachable: markUnreachable,
        signedOut: () => {
            const route = router.currentRoute.value;
            forgetUser();

            if (route.meta.isGuest !== true) {
                queryClient.clear();
                void router.push({ name: 'login', query: { next: route.fullPath } });
            }
        },
    });

    createApp(App).use(i18n).use(VueQueryPlugin, { queryClient }).use(router).mount('#app');
}

void start();
