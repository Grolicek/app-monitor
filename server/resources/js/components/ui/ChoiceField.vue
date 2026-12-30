<script setup lang="ts">
import FieldError from './FieldError.vue';

export interface Choice {
    value: string;
    label: string;
    hint?: string;
}

defineProps<{ id: string; legend: string; choices: Choice[]; hint?: string; error?: string }>();
const value = defineModel<string>({ required: true });
</script>

<template>
    <fieldset :aria-invalid="error ? true : undefined" :aria-describedby="hint ? `${id}-hint` : undefined">
        <legend class="font-medium">{{ legend }}</legend>
        <p v-if="hint" :id="`${id}-hint`" class="max-w-prose text-sm text-ink-2">{{ hint }}</p>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <div class="mt-2 space-y-2.5">
            <div v-for="(choice, index) in choices" :key="choice.value" class="flex gap-3">
                <input
                    :id="index === 0 ? id : `${id}-${choice.value}`"
                    v-model="value"
                    type="radio"
                    :name="id"
                    :value="choice.value"
                    class="mt-0.5 size-5 flex-none accent-ink"
                    :aria-describedby="choice.hint ? `${id}-${choice.value}-hint` : undefined"
                />
                <div>
                    <label :for="index === 0 ? id : `${id}-${choice.value}`">{{ choice.label }}</label>
                    <p v-if="choice.hint" :id="`${id}-${choice.value}-hint`" class="text-sm text-ink-2">
                        {{ choice.hint }}
                    </p>
                </div>
            </div>
        </div>
    </fieldset>
</template>
