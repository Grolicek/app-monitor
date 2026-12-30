import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';

type Answer = (mayLeave: boolean) => void;

const waiting = ref<Answer | null>(null);

export function useLeaveQuestion() {
    function answer(mayLeave: boolean): void {
        const resolve = waiting.value;
        waiting.value = null;
        resolve?.(mayLeave);
    }

    return { waiting, answer };
}

/** Asks before the person leaves while the given check says that something would be lost. */
export function useLeaveGuard(wouldLose: () => boolean): void {
    const router = useRouter();
    let stop: (() => void) | undefined;

    function warnOnClose(event: BeforeUnloadEvent): void {
        if (wouldLose()) {
            event.preventDefault();
        }
    }

    onMounted(() => {
        window.addEventListener('beforeunload', warnOnClose);
        stop = router.beforeEach((to, from) => {
            if (to.path === from.path || !wouldLose()) {
                return true;
            }

            return new Promise<boolean>((resolve) => {
                waiting.value?.(false);
                waiting.value = resolve;
            });
        });
    });
    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', warnOnClose);
        stop?.();
    });
}
