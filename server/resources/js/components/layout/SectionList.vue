<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';
import { useSections } from '@/composables/useSections';
import { useText } from '@/i18n';

const { t } = useText();
const { area, groups, back } = useSections();
</script>

<template>
    <div v-if="area">
        <RouterLink :to="back" class="side-link">
            <ArrowLeft :size="17" :stroke-width="1.9" aria-hidden="true" />{{ t('section.back') }}
        </RouterLink>
        <nav :aria-label="t(`section.area.${area}`)" class="mt-4 space-y-5">
            <div v-for="group in groups" :key="group.key">
                <h2 class="px-2.5 pb-1.5 text-xs font-medium tracking-normal text-ink-3">{{ group.label }}</h2>
                <ul class="space-y-0.5">
                    <li v-for="entry in group.entries" :key="entry.name">
                        <RouterLink
                            :to="entry.to"
                            class="side-link"
                            :aria-current="entry.isCurrent ? 'page' : undefined"
                        >
                            <component :is="entry.icon" :size="17" :stroke-width="1.9" aria-hidden="true" />{{
                                entry.label
                            }}
                        </RouterLink>
                    </li>
                </ul>
            </div>
        </nav>
    </div>
</template>
