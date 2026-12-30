<script setup lang="ts">
import { computed, ref } from 'vue';
import OwnNotifications from '@/components/settings/OwnNotifications.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import SegmentFilter from '@/components/ui/SegmentFilter.vue';
import { homeWorkspace, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';

const { t } = useText();
const { workspaces } = useSession();
const slug = ref(homeWorkspace() ?? '');
const workspace = computed(() => workspaces.value.find((entry) => entry.slug === slug.value) ?? null);
</script>

<template>
    <PageFrame :title="t('section.account-notifications')" :text="t('personal.text')">
        <SegmentFilter
            v-if="workspaces.length > 1"
            v-model="slug"
            class="mb-4"
            :label="t('setup.workspace')"
            :segments="workspaces.map((entry) => ({ value: entry.slug, label: entry.name }))"
        />
        <OwnNotifications v-if="workspace" :key="workspace.slug" :workspace="workspace" />
        <p v-else class="text-ink-2">{{ t('account.noWorkspace') }}</p>
    </PageFrame>
</template>
