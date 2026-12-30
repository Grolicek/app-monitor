<script setup lang="ts">
import { computed } from 'vue';
import type { HealthFinding } from '@/api/types';
import StatusMark from '@/components/ui/StatusMark.vue';
import { POLL, usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, te, format } = useText();
const { slug, isOwner } = useWorkspace();
const health = usePolling({
    key: ['health'],
    load: (api, signal) => api.health(signal),
    every: POLL.slow,
    enabled: isOwner,
});
const findings = computed(() =>
    isOwner.value ? (health.data.value?.findings ?? []).filter((finding) => te(`health.${finding.key}.title`)) : [],
);

function textOf(finding: HealthFinding): string {
    const since = finding.since === null ? '' : format.value.moment(finding.since);
    const key = since === '' ? 'text' : 'since';

    return t(`health.${finding.key}.${key}`, { time: since });
}
</script>

<template>
    <section v-if="findings.length > 0" :aria-label="t('health.label')" class="border-b border-line bg-warning-wash">
        <ul class="page space-y-2 py-3">
            <li v-for="finding in findings" :key="finding.key" class="flex items-start gap-2.5">
                <StatusMark status="warning" hide-label class="mt-1 flex-none" />
                <p class="min-w-0">
                    <strong class="font-semibold">{{ t(`health.${finding.key}.title`) }}</strong>
                    {{ textOf(finding) }}
                    <RouterLink
                        v-if="finding.key === 'channel'"
                        :to="{ name: 'settings-channels', params: { workspace: slug } }"
                        class="link font-semibold"
                        >{{ t('channel.create') }}</RouterLink
                    >
                </p>
            </li>
        </ul>
    </section>
</template>
