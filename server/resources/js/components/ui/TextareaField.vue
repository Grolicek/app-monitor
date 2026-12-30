<script setup lang="ts">
import FormField from './FormField.vue';

withDefaults(
    defineProps<{
        id: string;
        label: string;
        hint?: string;
        origin?: string;
        error?: string;
        optional?: boolean;
        rows?: number;
    }>(),
    { rows: 4 },
);
const value = defineModel<string>({ required: true });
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
        <textarea
            :id="id"
            v-model="value"
            :rows="rows"
            class="control max-w-2xl"
            :aria-describedby="describedBy"
            :aria-invalid="invalid"
        />
    </FormField>
</template>
