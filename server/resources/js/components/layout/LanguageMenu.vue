<script setup lang="ts">
import { ChevronsUpDown, Languages } from '@lucide/vue';
import { computed } from 'vue';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import { useLanguage } from '@/composables/useLanguage';
import { useText } from '@/i18n';
import { LANGUAGES, languageOf, translatedName } from '@/i18n/languages';

const { t } = useText();
const { locale, pending, choose } = useLanguage();
const name = computed(() => languageOf(locale.value).name);
const entries = computed<MenuEntry[]>(() =>
    LANGUAGES.map((language) => {
        const translated = translatedName(language.code, locale.value);

        return {
            key: language.code,
            label: language.name,
            language: language.code,
            note: translated === language.name ? undefined : translated,
            isCurrent: language.code === locale.value,
            select: () => void choose(language.code),
        };
    }),
);
</script>

<template>
    <ActionMenu
        :entries="entries"
        align="center"
        :label="t('language.menu', { name })"
        :is-busy="pending !== null"
        trigger-class="btn btn-quiet text-sm"
    >
        <Languages :size="16" aria-hidden="true" />
        <span>{{ name }}</span>
        <ChevronsUpDown :size="14" aria-hidden="true" class="text-ink-3" />
    </ActionMenu>
</template>
