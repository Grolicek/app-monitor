<script setup lang="ts">
import { computed } from 'vue';
import type { ProblemActivity } from '@/api/types';
import Moment from '@/components/ui/Moment.vue';
import { useText } from '@/i18n';
import { describeActivity, issueLinkOf, noteOf } from '@/lib/activity';

const props = defineProps<{ activities: ProblemActivity[] }>();
const newestFirst = computed(() => [...props.activities].sort((left, right) => right.id - left.id));
const { t, format } = useText();

function textOf(activity: ProblemActivity): string {
    const { key, values, until } = describeActivity(activity);
    const time = until === undefined ? '' : format.value.moment(until);

    return t(`activity.${key}`, { ...values, time });
}
</script>

<template>
    <ol class="border-t border-line-strong">
        <li
            v-for="activity in newestFirst"
            :key="activity.id"
            class="grid gap-x-6 border-b border-line py-3 sm:grid-cols-[minmax(0,1fr)_auto]"
        >
            <p>
                {{ textOf(activity)
                }}<template v-if="issueLinkOf(activity)"
                    >,
                    <a :href="issueLinkOf(activity)?.url" class="link" target="_blank" rel="noreferrer">{{
                        t('problem.issueNumber', { id: issueLinkOf(activity)?.id ?? '' })
                    }}</a></template
                >
            </p>
            <p class="text-sm text-ink-2 tnum"><Moment :at="activity.createdAt" /></p>
            <p v-if="noteOf(activity)" class="mt-1 max-w-prose whitespace-pre-line text-ink-2 sm:col-span-2">
                {{ noteOf(activity) }}
            </p>
        </li>
    </ol>
</template>
