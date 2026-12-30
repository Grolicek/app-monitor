<script setup lang="ts">
import { computed } from 'vue';
import FormField from './FormField.vue';
import { FIELD_WIDTHS, type FieldWidth } from './fieldWidth';

defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        hint?: string;
        error?: string;
        optional?: boolean;
        type?: string;
        width?: FieldWidth;
        unit?: string;
    }>(),
    { type: 'text', width: 'medium' },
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
        :error="error"
        :optional="optional"
    >
        <div class="flex items-center gap-3">
            <input
                v-bind="$attrs"
                :id="id"
                v-model="value"
                :type="type"
                class="control"
                :class="widthClass"
                :aria-describedby="describedBy"
                :aria-invalid="invalid"
            />
            <span v-if="unit" class="text-ink-2">{{ unit }}</span>
        </div>
    </FormField>
</template>
