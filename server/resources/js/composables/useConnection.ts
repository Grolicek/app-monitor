import { computed, reactive } from 'vue';

const state = reactive<{ failingSince: Date | null; answeredAt: Date | null; isOnline: boolean }>({
    failingSince: null,
    answeredAt: null,
    isOnline: navigator.onLine,
});

window.addEventListener('online', () => {
    state.isOnline = true;
});

window.addEventListener('offline', () => {
    state.isOnline = false;
    state.failingSince ??= new Date();
});

export function markAnswered(): void {
    state.answeredAt = new Date();
    state.failingSince = null;
}

export function markUnreachable(): void {
    state.failingSince ??= new Date();
}

export function useConnection() {
    return {
        isStale: computed(() => state.failingSince !== null && state.answeredAt !== null),
        answeredAt: computed(() => state.answeredAt),
        isOnline: computed(() => state.isOnline),
    };
}
