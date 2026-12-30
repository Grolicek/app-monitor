<script setup lang="ts">
import { onMounted, ref } from 'vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FormSection from '@/components/ui/FormSection.vue';
import { useText } from '@/i18n';

/** A token that the server shows once. It stays on the page and takes the focus when it appears. */
defineProps<{ title: string; label: string; token: string }>();
const { t } = useText();
const card = ref<HTMLElement>();

onMounted(() => {
    card.value?.focus({ preventScroll: true });
    card.value?.scrollIntoView({ block: 'center' });
});
</script>

<template>
    <section ref="card" class="card" tabindex="-1" :aria-label="title">
        <FormSection :title="title">
            <p class="max-w-2xl rounded-md bg-accent-wash px-4 py-3 font-medium">{{ t('connect.once') }}</p>
            <CopyValue class="max-w-2xl" :label="label" :value="token" />
            <slot />
        </FormSection>
    </section>
</template>
