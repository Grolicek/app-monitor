<script setup lang="ts">
/** Bare shows only the fields, for a dialog that already carries the title. */
defineProps<{ title: string; text?: string; isBare?: boolean }>();
</script>

<template>
    <div v-if="isBare" class="space-y-6"><slot /></div>
    <section v-else class="form-section">
        <div>
            <h2 class="font-semibold">{{ title }}</h2>
            <p v-if="text" class="mt-1 text-sm text-ink-2">{{ text }}</p>
            <slot name="aside" />
        </div>
        <div class="min-w-0 space-y-6"><slot /></div>
    </section>
</template>
