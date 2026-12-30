<script setup lang="ts">
import { computed } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { Status, SystemStatus } from '@/api/types';
import FactList from '@/components/ui/FactList.vue';
import FormSection from '@/components/ui/FormSection.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { POLL } from '@/composables/usePolling';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import { bytesText } from '@/lib/bytes';
import { humanize } from '@/lib/words';

const { t, te, known, format } = useText();
const status = useServerQuery({
    key: ['status'],
    load: (signal) => systemApi.status(signal),
    every: POLL.normal,
});
const ORDER: Status[] = ['critical', 'silent', 'warning', 'unknown', 'ok'];
const PLACES: Record<string, string> = {
    updates: 'system-updates',
    mail: 'system-mail',
    directory: 'system-directory',
};
const worst = computed(() => {
    const found = status.data.value?.startedChecks.map((check) => check.status) ?? [];

    return ORDER.find((entry) => entry !== 'unknown' && found.includes(entry)) ?? 'ok';
});

function noteOf(check: SystemStatus['startedChecks'][number]): string {
    if (check.value !== null) {
        const key = `system.checkText.${check.key}`;

        const value = known(`system.option.driver.${check.value}`, check.value);

        return te(key) ? t(key, { value }) : value;
    }

    return check.status === 'ok' ? '' : known(`system.checkNone.${check.key}`, '');
}

function factsOf(data: SystemStatus) {
    return [{ key: 'version', value: data.version }, ...data.facts].map((fact) => ({
        label: known(`system.fact.${fact.key}`, humanize(fact.key)),
        value:
            fact.key === 'databaseBytes' && typeof fact.value === 'number'
                ? bytesText(fact.value)
                : typeof fact.value === 'number'
                  ? format.value.number(fact.value)
                  : fact.value,
    }));
}
</script>

<template>
    <PageFrame :title="t('section.system-status')" :text="t('system.text.status')">
        <QueryState :query="status" skeleton="rows" :count="8">
            <template #default="{ data }">
                <div class="space-y-6">
                    <p class="card px-5 py-4 text-lg font-semibold">
                        <StatusMark :status="worst" :size="22" :label="t(`system.verdict.${worst}`)" />
                    </p>
                    <ul class="card-list">
                        <li
                            v-for="check in data.startedChecks"
                            :key="check.key"
                            class="flex items-center gap-4 border-b border-line py-3"
                        >
                            <StatusGlyph :status="check.status" :size="18" />
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ known(`system.check.${check.key}`, humanize(check.key)) }}
                                    <span class="sr-only">{{ t(`status.${check.status}`) }}</span>
                                </p>
                                <p v-if="noteOf(check)" class="text-sm text-ink-2">{{ noteOf(check) }}</p>
                            </div>
                            <Moment v-if="check.at" :at="check.at" class="text-sm text-ink-2" />
                            <RouterLink v-if="PLACES[check.key]" :to="{ name: PLACES[check.key]! }" class="btn">{{
                                t('system.configure')
                            }}</RouterLink>
                        </li>
                    </ul>
                    <section class="card">
                        <FormSection :title="t('system.facts')" :text="t('system.factsText')">
                            <FactList :facts="factsOf(data)" is-bare />
                        </FormSection>
                    </section>
                </div>
            </template>
        </QueryState>
    </PageFrame>
</template>
