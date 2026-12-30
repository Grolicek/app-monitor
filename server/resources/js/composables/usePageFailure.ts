import {
    computed,
    inject,
    onScopeDispose,
    provide,
    shallowReactive,
    shallowRef,
    watchEffect,
    type InjectionKey,
} from 'vue';
import type { Failure } from './useFailure';

type Failures = Map<symbol, Failure>;

const KEY: InjectionKey<Failures> = Symbol('page failures');
const failedPages = shallowReactive(new Set<symbol>());

/** The server restarts for a new version, which its page explains. */
export const isUpdating = shallowRef(false);

/** The whole page already explains the failure, so the banner above it has nothing to add. */
export const isPageFailing = computed(() => failedPages.size > 0);

function reportWhile(id: symbol, isFailing: () => boolean): void {
    watchEffect(() => {
        if (isFailing()) {
            failedPages.add(id);
        } else {
            failedPages.delete(id);
        }
    });
    onScopeDispose(() => failedPages.delete(id));
}

/** The page can read the query of its own title too, besides what its content reports. */
export function providePageFailure(own: () => Failure | null = () => null) {
    const failures: Failures = shallowReactive(new Map());
    const failure = computed(() => own() ?? [...failures.values()][0] ?? null);

    provide(KEY, failures);
    reportWhile(Symbol('page'), () => failure.value !== null);

    return failure;
}

/** Hands a failure of the main content to the page. Answers whether the page shows it. */
export function useMainFailure(read: () => Failure | null, isPart: () => boolean) {
    const failures = inject(KEY, null);
    const id = Symbol('content');

    if (failures !== null) {
        watchEffect(() => {
            const failure = isPart() ? null : read();

            if (failure === null) {
                failures.delete(id);
            } else {
                failures.set(id, failure);
            }
        });
        onScopeDispose(() => failures.delete(id));
    }

    return computed(() => failures !== null && !isPart());
}
