<script setup lang="ts">
import { computed } from 'vue';
import { useText } from '@/i18n';
import FieldError from './FieldError.vue';
import FieldOrigin from './FieldOrigin.vue';

const props = defineProps<{
    id: string;
    label: string;
    hint?: string;
    /** Says where a filled in value was found. */
    origin?: string;
    error?: string;
    optional?: boolean;
}>();
const { t } = useText();
const describedBy = computed(() => {
    const ids = [
        props.hint ? `${props.id}-hint` : '',
        props.origin ? `${props.id}-origin` : '',
        props.error ? `${props.id}-error` : '',
    ].filter(Boolean);

    return ids.length === 0 ? undefined : ids.join(' ');
});
</script>

<template>
    <div class="form-field">
        <label :for="id" class="font-medium">
            {{ label }}<span v-if="optional" class="font-normal text-ink-2"> ({{ t('form.optional') }})</span>
        </label>
        <p v-if="hint" :id="`${id}-hint`" class="max-w-prose text-sm text-ink-2">{{ hint }}</p>
        <FieldOrigin v-if="origin" :id="`${id}-origin`" :text="origin" />
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <div class="mt-1.5">
            <slot :described-by="describedBy" :invalid="error ? true : undefined" />
        </div>
    </div>
</template>
