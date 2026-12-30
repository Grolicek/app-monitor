<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { SETTINGS_SECTIONS } from '@/lib/navigation';

const { t } = useText();
const route = useRoute();
const { slug, isOwner } = useWorkspace();
const sections = computed(() =>
    SETTINGS_SECTIONS.map((section) => ({
        key: section,
        label: t(`settings.${section}`),
        to: { name: `settings-${section}`, params: { workspace: slug.value } },
        isCurrent:
            route.name === `settings-${section}` ||
            (section === 'projects' && ['settings-project', 'settings-environment'].includes(String(route.name))),
    })),
);
</script>

<template>
    <div v-if="isOwner" class="page space-y-6 pt-6 pb-14 md:pt-8">
        <nav :aria-label="t('nav.settings')" class="md:hidden">
            <ul class="flex flex-wrap gap-x-5 border-b border-line">
                <li v-for="section in sections" :key="section.key">
                    <RouterLink
                        :to="section.to"
                        class="flex min-h-11 items-center border-b-2 no-underline"
                        :class="
                            section.isCurrent
                                ? 'border-accent font-semibold'
                                : 'border-transparent text-ink-2 hover:text-ink'
                        "
                        :aria-current="section.isCurrent ? 'page' : undefined"
                        >{{ section.label }}</RouterLink
                    >
                </li>
            </ul>
        </nav>
        <div class="min-w-0"><RouterView /></div>
    </div>
    <div v-else class="page py-16">
        <h1 class="text-3xl font-semibold">{{ t('settings.ownerOnly') }}</h1>
        <p class="mt-2 max-w-prose text-ink-2">{{ t('settings.ownerOnlyText') }}</p>
    </div>
</template>
