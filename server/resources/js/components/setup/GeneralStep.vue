<script setup lang="ts">
import { workspaceApi } from '@/api/endpoints';
import type { Locale, SystemSection } from '@/api/types';
import { useSession } from '@/composables/useSession';
import SectionStep from './SectionStep.vue';

const { workspaces } = useSession();

/** The first workspace was created before these values were known, so it takes them over. */
async function passOn(section: SystemSection): Promise<void> {
    const [first, second] = workspaces.value;

    if (first !== undefined && second === undefined) {
        await workspaceApi(first.slug).updateSettings({
            locale: section.values.locale as Locale,
            timezone: String(section.values.timezone),
        });
    }
}
</script>

<template>
    <SectionStep step="general" section="general" :after-save="passOn" />
</template>
