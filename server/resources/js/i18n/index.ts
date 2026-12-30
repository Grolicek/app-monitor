import { computed } from 'vue';
import { createI18n, useI18n } from 'vue-i18n';
import { createFormat } from '@/lib/format';
import { readStored, store } from '@/lib/storage';
import { bestLanguage, isLocale, LANGUAGES, languageOf, type Locale } from './languages';
import { pluralRule } from './plural';

const STORAGE_KEY = 'locale';
const FALLBACK: Locale = 'en';
const loaders = import.meta.glob<{ default: object }>('./*/index.ts');

export const i18n = createI18n({
    legacy: false,
    locale: FALLBACK as string,
    fallbackLocale: FALLBACK,
    missingWarn: import.meta.env.DEV,
    fallbackWarn: false,
    messages: {},
    pluralRules: Object.fromEntries(LANGUAGES.map(({ code, format }) => [code, pluralRule(format)])),
});

export function preferredLocale(): Locale {
    const stored = readStored(STORAGE_KEY);

    return isLocale(stored) ? stored : (bestLanguage(navigator.languages)?.code ?? FALLBACK);
}

/** Fetches the texts, so that a change to this language shows at once. */
export async function loadLanguage(locale: Locale): Promise<void> {
    if (i18n.global.availableLocales.includes(locale as never)) {
        return;
    }

    const messages = await loaders[`./${locale}/index.ts`]?.();
    i18n.global.setLocaleMessage(locale, (messages?.default ?? {}) as never);
}

export async function setLocale(locale: Locale): Promise<void> {
    await loadLanguage(locale);
    i18n.global.locale.value = locale as never;
    document.documentElement.lang = locale;
    store(STORAGE_KEY, locale);
}

export function useText() {
    const { t, te, locale: active } = useI18n();
    const locale = computed<Locale>(() => (isLocale(active.value) ? active.value : FALLBACK));
    const format = computed(() => createFormat(languageOf(locale.value).format));

    function counted(key: string, amount: number, values: Record<string, unknown> = {}): string {
        return t(key, { n: format.value.number(amount), ...values }, amount);
    }

    function known(key: string, fallback: string): string {
        return te(key) ? t(key) : fallback;
    }

    return { t, te, locale, format, counted, known };
}
