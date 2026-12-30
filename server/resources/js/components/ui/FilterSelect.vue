<script setup lang="ts">
import { useId } from 'vue';
import type { SelectOption } from './SelectField.vue';

defineProps<{ label: string; options: SelectOption[]; modelValue: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const id = useId();

function choose(event: Event): void {
    emit('update:modelValue', (event.target as HTMLSelectElement).value);
}
</script>

<template>
    <div class="min-w-0">
        <label :for="id" class="text-sm text-ink-2">{{ label }}</label>
        <select :id="id" :value="modelValue" class="control control-compact" @change="choose">
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
    </div>
</template>
