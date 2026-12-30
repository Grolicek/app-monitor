<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import MemberBadges from '@/components/users/MemberBadges.vue';
import UserAccess from '@/components/users/UserAccess.vue';
import UserNotifications from '@/components/users/UserNotifications.vue';
import UserProfile from '@/components/users/UserProfile.vue';
import UserSecurity from '@/components/users/UserSecurity.vue';
import AuditList from '@/components/ui/AuditList.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import PersonMark from '@/components/ui/PersonMark.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { usePagedList } from '@/composables/usePagedList';
import { usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const route = useRoute();
const { slug } = useWorkspace();
const id = computed(() => Number(route.params.member));
const section = computed(() => String(route.params.section ?? '') || 'profile');
const member = usePolling({
    key: () => ['members', id.value],
    load: (api, signal) => api.member(id.value, signal),
    every: false,
});
const audit = usePagedList({
    key: () => ['audit', id.value],
    load: (api, cursor, signal) => api.audit(id.value, cursor, signal),
    every: false,
});
const tabs = computed(() =>
    ['profile', 'access', 'notifications', 'security', 'activity'].map((key) => ({
        key,
        label: t(`member.tab.${key}`),
        to: {
            name: 'user',
            params: { workspace: slug.value, member: id.value, section: key === 'profile' ? '' : key },
        },
        isCurrent: section.value === key,
    })),
);
</script>

<template>
    <PageFrame
        :query="member"
        :title="member.data.value?.user.name ?? null"
        :crumbs="[{ label: t('nav.users'), to: { name: 'users', params: { workspace: slug } } }]"
        :tabs="tabs"
        :tabs-label="t('member.tabs')"
    >
        <template #mark><PersonMark :name="member.data.value?.user.name ?? ''" size="large" /></template>
        <template v-if="member.data.value" #badges><MemberBadges :member="member.data.value" /></template>
        <template #below>
            <p class="text-ink-2">{{ member.data.value?.user.email ?? '\u00a0' }}</p>
        </template>
        <AuditList v-if="section === 'activity'" :list="audit" hides-subject />
        <QueryState v-else :query="member" skeleton="form">
            <template #default="{ data }">
                <UserProfile v-if="section === 'profile'" :key="data.id" :member="data" />
                <UserAccess v-else-if="section === 'access'" :key="`a${data.id}`" :member="data" />
                <UserNotifications v-else-if="section === 'notifications'" :key="`n${data.id}`" :member="data" />
                <UserSecurity v-else :key="`s${data.id}`" :member="data" />
            </template>
        </QueryState>
    </PageFrame>
</template>
