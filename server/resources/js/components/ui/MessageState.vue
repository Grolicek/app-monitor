<script setup lang="ts">
import StateArt, { type StateKind } from './StateArt.vue';

/** The one look of everything that has nothing to show. A page fills the free height, a block stays inside its card. */
withDefaults(defineProps<{ kind: StateKind; title: string; text?: string; isPage?: boolean; heading?: 'h1' | 'p' }>(), {
    heading: 'p',
});
</script>

<template>
    <div class="message-state" :class="isPage ? 'message-page' : 'card'">
        <StateArt :kind="kind" />
        <component
            :is="heading"
            class="mt-6 font-semibold text-balance"
            :class="isPage ? 'text-2xl tracking-[-0.02em]' : 'text-lg'"
            >{{ title }}</component
        >
        <p v-if="text" class="mt-1.5 max-w-md text-balance text-ink-2">{{ text }}</p>
        <div v-if="$slots.default" class="mt-6 flex flex-wrap justify-center gap-3"><slot /></div>
    </div>
</template>
