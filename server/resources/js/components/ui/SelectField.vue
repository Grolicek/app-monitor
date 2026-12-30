<script setup lang="ts">
import { computed } from 'vue';
import FormField from './FormField.vue';
import { FIELD_WIDTHS, type FieldWidth } from './fieldWidth';

export interface SelectOption {
    value: string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        options: SelectOption[];
        hint?: string;
        origin?: string;
        error?: string;
        optional?: boolean;
        width?: FieldWidth;
    }>(),
    { width: 'medium' },
);
const value = defineModel<string>({ required: true });
const widthClass = computed(() => FIELD_WIDTHS[props.width]);
</script>

<template>
    <FormField
        :id="id"
        v-slot="{ describedBy, invalid }"
        :label="label"
        :hint="hint"
        :origin="origin"
        :error="error"
        :optional="optional"
    >
        <select
            :id="id"
            v-model="value"
            class="control"
            :class="widthClass"
            :aria-describedby="describedBy"
            :aria-invalid="invalid"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
    </FormField>
</template>
