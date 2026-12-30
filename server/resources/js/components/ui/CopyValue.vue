<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { useText } from '@/i18n';

const props = defineProps<{ label: string; value: string }>();
const CONFIRMATION_MS = 2500;
const { t } = useText();
const id = useId();
const field = ref<HTMLInputElement | HTMLTextAreaElement>();
const isMultiline = computed(() => props.value.includes('\n'));
const growsWithContent = globalThis.CSS?.supports?.('field-sizing', 'content') ?? false;
const isCopied = ref(false);

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.value);
    } catch {
        field.value?.select();

        return;
    }

    isCopied.value = true;
    setTimeout(() => {
        isCopied.value = false;
    }, CONFIRMATION_MS);
}
</script>

<template>
    <div>
        <label :for="id" class="font-medium">{{ label }}</label>
        <div class="mt-1.5 flex items-stretch rounded-md bg-sunken">
            <component
                :is="isMultiline ? 'textarea' : 'input'"
                :id="id"
                ref="field"
                :value="value"
                readonly
                :rows="growsWithContent ? undefined : value.split('\n').length"
                class="field-sizing-content min-w-0 flex-1 resize-none rounded-md bg-transparent px-3 py-2.5 font-mono text-sm break-all"
                @focus="field?.select()"
            />
            <button
                type="button"
                class="btn btn-quiet flex-none self-start"
                :aria-label="t('common.copyThing', { thing: label })"
                @click="copy"
            >
                <component :is="isCopied ? Check : Copy" :size="18" aria-hidden="true" />
                <span class="hidden sm:inline">{{ isCopied ? t('common.copied') : t('common.copy') }}</span>
            </button>
        </div>
        <span class="sr-only" role="status">{{ isCopied ? t('common.copied') : '' }}</span>
    </div>
</template>
