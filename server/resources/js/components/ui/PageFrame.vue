<script setup lang="ts">
import type { UseQueryReturnType } from '@tanstack/vue-query';
import { setPageTitle } from '@/composables/usePageTitle';
import PageBody from './PageBody.vue';
import PageHead, { type Crumb } from './PageHead.vue';
import SectionNav, { type SectionLink } from './SectionNav.vue';

/** A title of null means it is still on its way. The frame stays in place meanwhile. */
const props = defineProps<{
    title: string | null;
    text?: string;
    documentTitle?: string;
    crumbs?: Crumb[];
    tabs?: SectionLink[];
    tabsLabel?: string;
    /** The query that the title comes from. */
    query?: UseQueryReturnType<unknown, Error>;
}>();

setPageTitle(() => props.documentTitle ?? props.title ?? '');
</script>

<template>
    <PageBody :query="query" :keeps-head="title !== null && (tabs?.length ?? 0) > 1">
        <template #head>
            <PageHead :title="title" :text="text" :crumbs="crumbs">
                <template v-if="$slots.mark" #mark><slot name="mark" /></template>
                <template v-if="$slots.badges" #badges><slot name="badges" /></template>
                <template v-if="$slots.below" #below><slot name="below" /></template>
                <template v-if="$slots.actions" #actions><slot name="actions" /></template>
            </PageHead>
            <SectionNav v-if="tabs && tabs.length > 1" class="mt-6" :links="tabs" :label="tabsLabel ?? ''" />
        </template>
        <slot />
    </PageBody>
</template>
