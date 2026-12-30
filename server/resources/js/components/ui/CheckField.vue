<script setup lang="ts">
defineProps<{ id: string; label: string; hint?: string }>();
const value = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="flex gap-3">
        <input
            :id="id"
            v-model="value"
            type="checkbox"
            class="mt-0.5 size-5 flex-none accent-ink"
            :aria-describedby="hint ? `${id}-hint` : undefined"
        />
        <div>
            <label :for="id" class="font-medium">{{ label }}</label>
            <p v-if="hint" :id="`${id}-hint`" class="max-w-prose text-sm text-ink-2">{{ hint }}</p>
        </div>
    </div>
</template>
