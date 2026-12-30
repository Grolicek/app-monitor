<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const route = useRoute();
const { slug, isOwner } = useWorkspace();
const sections = computed(() =>
    ['projects', 'channels', 'exports', 'members', 'workspace'].map((section) => ({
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
    <div v-if="isOwner" class="page grid gap-x-12 gap-y-6 pt-9 pb-16 md:pt-12 lg:grid-cols-[12rem_minmax(0,1fr)]">
        <nav :aria-label="t('nav.settings')">
            <ul class="flex flex-wrap gap-x-5 border-b border-line lg:sticky lg:top-6 lg:block lg:border-0">
                <li v-for="section in sections" :key="section.key">
                    <RouterLink
                        :to="section.to"
                        class="flex min-h-11 items-center border-b-2 no-underline lg:min-h-10 lg:border-b-0 lg:border-l-3 lg:pl-4"
                        :class="
                            section.isCurrent
                                ? 'border-ink font-semibold'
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
