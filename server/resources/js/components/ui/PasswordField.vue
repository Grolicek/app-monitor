<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import { ref } from 'vue';
import { useText } from '@/i18n';
import FormField from './FormField.vue';

defineProps<{ id: string; label: string; hint?: string; error?: string; optional?: boolean; autocomplete: string }>();
const value = defineModel<string>({ required: true });
const { t } = useText();
const isShown = ref(false);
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
        <div class="control control-shell max-w-md">
            <input
                :id="id"
                v-model="value"
                :type="isShown ? 'text' : 'password'"
                class="control-input"
                :autocomplete="autocomplete"
                autocapitalize="none"
                spellcheck="false"
                :aria-describedby="describedBy"
                :aria-invalid="invalid"
            />
            <button
                type="button"
                class="control-action"
                :aria-label="isShown ? t('form.hideThing', { thing: label }) : t('form.showThing', { thing: label })"
                @click="isShown = !isShown"
            >
                <component :is="isShown ? EyeOff : Eye" :size="17" aria-hidden="true" />
            </button>
        </div>
    </FormField>
</template>
