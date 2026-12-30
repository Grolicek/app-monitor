import { onScopeDispose, readonly, ref } from 'vue';

const TICK_MS = 15_000;
const now = ref(new Date());
let users = 0;
let timer: ReturnType<typeof setInterval> | undefined;

function tick(): void {
    now.value = new Date();
}

export function useNow() {
    users++;

    if (users === 1) {
        tick();
        timer = setInterval(tick, TICK_MS);
        document.addEventListener('visibilitychange', tick);
    }

    onScopeDispose(() => {
        users--;

        if (users === 0) {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        }
    });

    return readonly(now);
}
