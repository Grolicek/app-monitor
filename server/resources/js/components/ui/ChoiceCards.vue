<script setup lang="ts">
import type { Component } from 'vue';
import FieldError from './FieldError.vue';
import FieldOrigin from './FieldOrigin.vue';

export interface ChoiceCard {
    value: string;
    label: string;
    hint: string;
    icon: Component;
    isDisabled?: boolean;
}

defineProps<{
    id: string;
    legend: string;
    hidesLegend?: boolean;
    choices: ChoiceCard[];
    origin?: string;
    error?: string;
}>();
const value = defineModel<string>({ required: true });
</script>

<template>
    <fieldset :aria-invalid="error ? true : undefined" :aria-describedby="origin ? `${id}-origin` : undefined">
        <legend :class="hidesLegend ? 'sr-only' : 'mb-2 font-medium'">{{ legend }}</legend>
        <FieldOrigin v-if="origin" :id="`${id}-origin`" :text="origin" class="mb-2" />
        <FieldError v-if="error" :id="`${id}-error`" :text="error" class="mb-2" />
        <div class="grid max-w-4xl gap-3 sm:grid-cols-[repeat(auto-fit,minmax(11.5rem,1fr))]">
            <div v-for="(choice, index) in choices" :key="choice.value" class="choice-card">
                <div class="flex items-start justify-between">
                    <span class="choice-icon"><component :is="choice.icon" :size="17" aria-hidden="true" /></span>
                    <input
                        :id="index === 0 ? id : `${id}-${choice.value}`"
                        v-model="value"
                        type="radio"
                        class="tick"
                        :name="id"
                        :value="choice.value"
                        :disabled="choice.isDisabled"
                        :aria-describedby="`${id}-${choice.value}-hint`"
                    />
                </div>
                <label :for="index === 0 ? id : `${id}-${choice.value}`" class="mt-3 block font-semibold">{{
                    choice.label
                }}</label>
                <p :id="`${id}-${choice.value}-hint`" class="mt-0.5 text-sm text-ink-2">{{ choice.hint }}</p>
            </div>
        </div>
    </fieldset>
</template>
