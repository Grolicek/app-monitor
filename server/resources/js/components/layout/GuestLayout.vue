<script setup lang="ts">
import { useSession } from '@/composables/useSession';
import GuestTrace from './GuestTrace.vue';
import BrandMark from './BrandMark.vue';
import LanguageMenu from './LanguageMenu.vue';

const { productName } = useSession();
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
            <footer class="mt-6 flex justify-center"><LanguageMenu /></footer>
        </div>
    </div>
</template>
