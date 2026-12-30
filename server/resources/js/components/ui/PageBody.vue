<script setup lang="ts">
import type { UseQueryReturnType } from '@tanstack/vue-query';
import { computed } from 'vue';
import { useFailure } from '@/composables/useFailure';
import { providePageFailure } from '@/composables/usePageFailure';
import ErrorState from './ErrorState.vue';

/** Holds the content of a page. When its main content fails, the message takes the place of all of it. */
const props = defineProps<{ keepsHead?: boolean; query?: UseQueryReturnType<unknown, Error> }>();
const own = useFailure(() => props.query);
const failure = providePageFailure(() => own.value);
const hidesHead = computed(() => failure.value !== null && !props.keepsHead);
</script>

<template>
    <div class="page pt-6 pb-16 md:pt-8">
        <div v-if="$slots.head && !hidesHead"><slot name="head" /></div>
        <ErrorState v-if="failure" :error="failure.error" :retry="failure.retry" is-page />
        <div v-show="!failure" :class="$slots.head ? 'mt-6' : undefined"><slot /></div>
    </div>
</template>
