<script setup lang="ts">
import { RANGES, useRange } from '@/composables/useEnvironment';
import { useText } from '@/i18n';

const { t } = useText();
const { range, choose } = useRange();
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ t('range.label') }}</legend>
        <div class="inline-flex rounded-md bg-sunken p-[3px]">
            <label
                v-for="entry in RANGES"
                :key="entry"
                class="flex min-h-7 cursor-pointer items-center rounded-[5px] px-3 text-ink-2 transition-colors has-checked:bg-raised has-checked:font-medium has-checked:text-ink has-checked:shadow-control has-focus-visible:outline-2 has-focus-visible:outline-focus"
            >
                <input
                    type="radio"
                    name="range"
                    class="sr-only"
                    :value="entry"
                    :checked="range === entry"
                    @change="choose(entry)"
                />
                <span aria-hidden="true">{{ t(`range.short.${entry}`) }}</span>
                <span class="sr-only">{{ t(`range.${entry}`) }}</span>
            </label>
        </div>
    </fieldset>
</template>
