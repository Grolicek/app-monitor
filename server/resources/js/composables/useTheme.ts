import { computed, ref, watchEffect } from 'vue';
import { readStored, store } from '@/lib/storage';

export type ThemeChoice = 'system' | 'light' | 'dark';

const STORAGE_KEY = 'theme';

function storedChoice(): ThemeChoice {
    const value = readStored(STORAGE_KEY);

    return value === 'light' || value === 'dark' ? value : 'system';
}

const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)');
const systemIsDark = ref(systemPrefersDark.matches);
const choice = ref<ThemeChoice>(storedChoice());

systemPrefersDark.addEventListener('change', (event) => {
    systemIsDark.value = event.matches;
});

const isDark = computed(() => choice.value === 'dark' || (choice.value === 'system' && systemIsDark.value));

watchEffect(() => {
    document.documentElement.dataset.theme = isDark.value ? 'dark' : 'light';
});

export function useTheme() {
    function choose(value: ThemeChoice): void {
        choice.value = value;
        store(STORAGE_KEY, value);
    }

    return { choice, isDark, choose };
}
