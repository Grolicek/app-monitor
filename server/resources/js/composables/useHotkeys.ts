import { onBeforeUnmount, onMounted, readonly, ref } from 'vue';
import { letterOf } from '@/lib/hotkeys';
import { readStored, store } from '@/lib/storage';

const STORAGE_KEY = 'letter-shortcuts';
const isEnabled = ref(readStored(STORAGE_KEY) !== 'off');

export function useShortcutSetting() {
    return {
        isEnabled: readonly(isEnabled),
        choose(value: boolean): void {
            isEnabled.value = value;
            store(STORAGE_KEY, value ? 'on' : 'off');
        },
    };
}

export function useHotkeys(handlers: Record<string, () => void>): void {
    function handle(event: KeyboardEvent): void {
        const letter = letterOf(event);
        const handler = letter === null ? undefined : handlers[letter];

        if (handler === undefined || !isEnabled.value) {
            return;
        }

        event.preventDefault();
        handler();
    }

    onMounted(() => window.addEventListener('keydown', handle));
    onBeforeUnmount(() => window.removeEventListener('keydown', handle));
}
