<script setup lang="ts">
import { computed } from 'vue';
import type { AccountSource } from '@/api/types';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import { useText } from '@/i18n';
import { SOURCE_ICONS, SOURCES } from '@/lib/people';

const props = defineProps<{ id: string; available: AccountSource[]; error?: string }>();
const source = defineModel<AccountSource>({ required: true });
const { t } = useText();
const choices = computed(() =>
    SOURCES.map((value) => {
        const isDisabled = !props.available.includes(value) && value !== source.value;

        return {
            value,
            label: t(`source.${value}`),
            hint: t(isDisabled ? `source.${value}Off` : `source.${value}Hint`),
            icon: SOURCE_ICONS[value],
            isDisabled,
        };
    }),
);
</script>

<template>
    <ChoiceCards
        :id="id"
        :model-value="source"
        :legend="t('source.question')"
        hides-legend
        :choices="choices"
        :error="error"
        @update:model-value="source = $event as AccountSource"
    />
</template>
