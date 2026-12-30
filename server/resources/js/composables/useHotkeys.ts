import { computed, onBeforeUnmount, onMounted, readonly, ref, shallowReactive, type ComputedRef } from 'vue';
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

export interface Shortcut {
    keys: string[];
    text: string;
}

interface ShortcutSource {
    area: 'page' | 'everywhere';
    shortcuts: ComputedRef<Shortcut[]>;
}

export interface Hotkey {
    text: string;
    run?: () => void;
}

const sources = shallowReactive(new Set<ShortcutSource>());

export function shortcutsOf(area: ShortcutSource['area']): Shortcut[] {
    return [...sources].filter((source) => source.area === area).flatMap((source) => source.shortcuts.value);
}

export function useHotkeys(read: () => Record<string, Hotkey>, area: ShortcutSource['area'] = 'page'): void {
    const hotkeys = computed(read);
    const source: ShortcutSource = {
        area,
        shortcuts: computed(() =>
            Object.entries(hotkeys.value)
                .filter(([key]) => isEnabled.value || key.includes('+'))
                .map(([key, hotkey]) => ({ keys: key.split('+'), text: hotkey.text })),
        ),
    };

    function handle(event: KeyboardEvent): void {
        const letter = letterOf(event);
        const handler = letter === null ? undefined : hotkeys.value[letter]?.run;

        if (handler === undefined || !isEnabled.value) {
            return;
        }

        event.preventDefault();
        handler();
    }

    onMounted(() => {
        sources.add(source);
        window.addEventListener('keydown', handle);
    });
    onBeforeUnmount(() => {
        sources.delete(source);
        window.removeEventListener('keydown', handle);
    });
}
