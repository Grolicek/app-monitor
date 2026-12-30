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
    <div class="relative flex min-h-dvh flex-col bg-frame">
        <GuestTrace class="absolute inset-x-0 bottom-0 hidden sm:block" />
        <div
            class="relative mx-auto flex w-full max-w-md flex-1 flex-col px-5 py-8 sm:justify-center sm:pt-10 sm:pb-40"
        >
            <header class="flex items-center justify-center gap-2.5">
                <BrandMark />
                <span class="text-lg font-semibold">{{ productName }}</span>
            </header>
            <main class="mt-7 rounded-xl bg-sheet p-5 shadow-card sm:p-8"><RouterView /></main>
            <footer class="mt-6 flex justify-center">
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
