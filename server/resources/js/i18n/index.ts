import { computed } from 'vue';
import { createI18n, useI18n } from 'vue-i18n';
import type { Locale } from '@/api/types';
import { createFormat } from '@/lib/format';
import { readStored, store } from '@/lib/storage';
import { slovakPlural } from './plural';

const STORAGE_KEY = 'locale';

const loaders: Record<Locale, () => Promise<{ default: object }>> = {
    en: () => import('./en'),
    sk: () => import('./sk'),
};

export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    missingWarn: import.meta.env.DEV,
    fallbackWarn: false,
    messages: {},
    pluralRules: { sk: slovakPlural },
});

export function isLocale(value: unknown): value is Locale {
    return value === 'en' || value === 'sk';
}

export function preferredLocale(): Locale {
    const stored = readStored(STORAGE_KEY);

    if (isLocale(stored)) {
        return stored;
    }

    const isSlovak = navigator.languages.some((language) => language.startsWith('sk') || language.startsWith('cs'));

    return isSlovak ? 'sk' : 'en';
}

export async function setLocale(locale: Locale): Promise<void> {
    if (!i18n.global.availableLocales.includes(locale as never)) {
        const messages = await loaders[locale]();
        i18n.global.setLocaleMessage(locale, messages.default as never);
    }

    i18n.global.locale.value = locale as never;
    document.documentElement.lang = locale;
    store(STORAGE_KEY, locale);
}

export function useText() {
    const { t, te, locale } = useI18n();
    const format = computed(() => createFormat(isLocale(locale.value) ? locale.value : 'en'));

    function counted(key: string, amount: number, values: Record<string, unknown> = {}): string {
        return t(key, { n: format.value.number(amount), ...values }, amount);
    }

    function known(key: string, fallback: string): string {
        return te(key) ? t(key) : fallback;
    }

    return { t, te, locale, format, counted, known };
}
