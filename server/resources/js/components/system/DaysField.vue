<script setup lang="ts">
import { computed } from 'vue';
import FieldError from '@/components/ui/FieldError.vue';
import { useText } from '@/i18n';

defineProps<{ id: string; label: string; hint?: string; error?: string }>();
const chosen = defineModel<number[]>({ required: true });
const FIRST_MONDAY = Date.UTC(2024, 0, 1);
const DAY_MS = 86_400_000;
const { locale } = useText();
const days = computed(() => {
    const format = new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' });

    return [1, 2, 3, 4, 5, 6, 7].map((day) => ({
        day,
        label: format.format(new Date(FIRST_MONDAY + (day - 1) * DAY_MS)),
    }));
});
</script>

<template>
    <fieldset :aria-describedby="hint ? `${id}-hint` : undefined">
        <legend class="font-medium">{{ label }}</legend>
        <p v-if="hint" :id="`${id}-hint`" class="text-sm text-ink-2">{{ hint }}</p>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2.5">
            <span v-for="(entry, index) in days" :key="entry.day" class="flex items-start gap-2">
                <input
                    :id="index === 0 ? id : `${id}-${entry.day}`"
                    v-model="chosen"
                    type="checkbox"
                    class="tick"
                    :value="entry.day"
                />
                <label :for="index === 0 ? id : `${id}-${entry.day}`">{{ entry.label }}</label>
            </span>
        </div>
    </fieldset>
</template>
