<script setup lang="ts">
import { computed, ref } from 'vue';
import SearchField from '@/components/ui/SearchField.vue';
import { useNow } from '@/composables/useNow';
import { useText } from '@/i18n';
import { LANGUAGES, translatedName, type Language, type Locale } from '@/i18n/languages';
import { matches } from '@/lib/search';

const props = withDefaults(defineProps<{ current: string; pending: string | null; languages?: Language[] }>(), {
    languages: () => LANGUAGES,
});
const emit = defineEmits<{ choose: [language: Locale] }>();

const LONG_LIST = 8;
const SAMPLE_NUMBER = 12_345.6;
const { t, locale } = useText();
const now = useNow();
const term = ref('');
const rows = computed(() =>
    props.languages
        .map((language) => ({
            ...language,
            translated: translatedName(language.code, locale.value),
            sample: sampleOf(language.format),
            isCurrent: language.code === props.current,
        }))
        .filter((row) => matches(`${row.name} ${row.translated} ${row.code}`, term.value)),
);

function sampleOf(format: string): string {
    const date = new Intl.DateTimeFormat(format, { dateStyle: 'medium', timeStyle: 'short' }).format(now.value);

    return `${date} · ${new Intl.NumberFormat(format).format(SAMPLE_NUMBER)}`;
}
</script>

<template>
    <div class="max-w-3xl space-y-4">
        <p class="sr-only" role="status">{{ pending === null ? '' : t('common.working') }}</p>
        <SearchField
            v-if="languages.length > LONG_LIST"
            v-model="term"
            :label="t('language.search')"
            class="max-w-xs"
        />
        <p v-if="rows.length === 0" class="text-ink-2" role="status">{{ t('language.noMatch') }}</p>
        <ul v-else class="language-list" :aria-label="t('language.title')">
            <li v-for="row in rows" :key="row.code">
                <button
                    type="button"
                    class="language-row"
                    :aria-current="row.isCurrent ? 'true' : undefined"
                    :aria-busy="pending === row.code ? true : undefined"
                    @click="emit('choose', row.code)"
                >
                    <span class="language-code" aria-hidden="true">{{ row.code }}</span>
                    <span class="min-w-0 flex-1">
                        <span :lang="row.code" class="block font-semibold">{{ row.name }}</span>
                        <span class="block text-sm text-ink-2">
                            <template v-if="row.translated !== row.name">{{ row.translated }}</template>
                            <template v-else>{{ t('language.shown') }}</template>
                        </span>
                    </span>
                    <span class="language-sample tnum">{{ row.sample }}</span>
                    <span class="language-mark" aria-hidden="true">
                        <svg v-if="row.isCurrent && pending !== row.code" viewBox="0 0 16 16">
                            <path d="M3 8.5l3.2 3.2L13 4.5" />
                        </svg>
                    </span>
                </button>
            </li>
        </ul>
    </div>
</template>
