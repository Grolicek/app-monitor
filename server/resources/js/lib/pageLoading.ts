import { ref } from 'vue';
import type { Router } from 'vue-router';

const SHOWN_AFTER_MS = 120;
const PREFETCH_AFTER_MS = 1500;

export const isPageLoading = ref(false);

type Loader = () => Promise<unknown>;

function isLoader(value: unknown): value is Loader {
    return typeof value === 'function';
}

async function fetchPages(router: Router): Promise<void> {
    const loaders = router.getRoutes().flatMap((route) => Object.values(route.components ?? {}).filter(isLoader));

    for (const load of new Set(loaders)) {
        await load().catch(() => undefined);
    }
}

const RELOADED_KEY = 'reloaded-for';

/** After an update the files of the open version are gone, so the page loads the new version once. */
export function reloadAfterUpdate(): void {
    window.addEventListener('vite:preloadError', (event) => {
        if (sessionStorage.getItem(RELOADED_KEY) !== window.location.href) {
            event.preventDefault();
            sessionStorage.setItem(RELOADED_KEY, window.location.href);
            window.location.reload();
        }
    });
}

/** Shows the strip only for a slow page and fetches the code of the other pages once the first one rests. */
export function trackNavigation(router: Router): void {
    let timer: ReturnType<typeof setTimeout> | undefined;

    function finish(): void {
        clearTimeout(timer);
        isPageLoading.value = false;
    }

    router.beforeResolve(() => {
        finish();
    });
    router.beforeEach((to, from) => {
        if (to.path !== from.path) {
            clearTimeout(timer);
            timer = setTimeout(() => {
                isPageLoading.value = true;
            }, SHOWN_AFTER_MS);
        }
    });
    router.afterEach(finish);
    router.onError(finish);

    if (import.meta.env.PROD) {
        void router.isReady().then(() => setTimeout(() => void fetchPages(router), PREFETCH_AFTER_MS));
    }
}
