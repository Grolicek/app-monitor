<script setup lang="ts">
import type { Locale } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { setLocale, useText } from '@/i18n';
import GuestTrace from './GuestTrace.vue';
import BrandMark from './BrandMark.vue';

const { t, locale } = useText();
const { productName } = useSession();
const languages: { value: Locale; label: string }[] = [
    { value: 'en', label: 'English' },
    { value: 'sk', label: 'Slovenčina' },
];
</script>

<template>
    <div class="relative flex min-h-dvh flex-col">
        <GuestTrace class="absolute inset-x-0 bottom-0 hidden sm:block" />
        <div class="relative mx-auto flex w-full max-w-md flex-1 flex-col px-5 py-8 sm:pt-14 sm:pb-44">
            <header class="flex items-center gap-3">
                <BrandMark />
                <span class="text-lg font-semibold">{{ productName }}</span>
            </header>
            <main class="flex-1 pt-12 pb-10 sm:pt-20"><RouterView /></main>
            <footer>
                <nav :aria-label="t('account.language')" class="flex gap-5 text-sm">
                    <button
                        v-for="language in languages"
                        :key="language.value"
                        type="button"
                        :lang="language.value"
                        class="min-h-8"
                        :class="locale === language.value ? 'font-semibold' : 'link text-ink-2'"
                        :aria-pressed="locale === language.value"
                        @click="setLocale(language.value)"
                    >
                        {{ language.label }}
                    </button>
                </nav>
            </footer>
        </div>
    </div>
</template>
