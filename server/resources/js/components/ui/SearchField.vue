<script setup lang="ts">
import { ref, useId, watch } from 'vue';
import { useDebounced } from '@/composables/useDebounced';

const props = defineProps<{ label: string; modelValue: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const id = useId();
const input = ref<HTMLInputElement>();
const text = ref(props.modelValue);
const settled = useDebounced(text, 300);

watch(settled, (value) => {
    if (value !== props.modelValue) {
        emit('update:modelValue', value);
    }
});
watch(
    () => props.modelValue,
    (value) => {
        if (value !== text.value.trim()) {
            text.value = value;
        }
    },
);

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="min-w-0">
        <label :for="id" class="text-sm text-ink-2">{{ label }}</label>
        <input
            :id="id"
            ref="input"
            v-model="text"
            type="search"
            class="control control-compact"
            autocomplete="off"
            spellcheck="false"
        />
    </div>
</template>
