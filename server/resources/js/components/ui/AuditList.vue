<script setup lang="ts">
import type { AuditEntry } from '@/api/types';
import type { usePagedList } from '@/composables/usePagedList';
import { useText } from '@/i18n';
import { groupByDay } from '@/lib/audit';
import { humanize } from '@/lib/words';
import EmptyState from './EmptyState.vue';
import PagedState from './PagedState.vue';
import PersonMark from './PersonMark.vue';

defineProps<{ list: ReturnType<typeof usePagedList<AuditEntry>>; hidesSubject?: boolean }>();
const { t, format, known } = useText();

function actionText(entry: AuditEntry): string {
    const key = entry.action.replaceAll('.', '_');

    return known(`audit.action.${key}`, humanize(key).toLowerCase());
}

function subjectText(entry: AuditEntry): string {
    const name = entry.subject?.name ?? '';

    return known(`section.system-${name}`, name);
}

function valueText(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return t('audit.nothing');
    }

    if (typeof value === 'boolean') {
        return t(value ? 'audit.yes' : 'audit.no');
    }

    if (Array.isArray(value)) {
        return value.map(valueText).join(', ');
    }

    return typeof value === 'object' ? JSON.stringify(value) : known(`audit.value.${String(value)}`, String(value));
}
</script>

<template>
    <PagedState :list="list" skeleton="rows">
        <template #empty><EmptyState :title="t('audit.none')" :text="t('audit.noneText')" /></template>
        <template #default="{ items }">
            <div class="space-y-6">
                <section v-for="group in groupByDay(items, format.weekday)" :key="group.day">
                    <h2 class="mb-2 text-sm font-medium text-ink-2">{{ group.day }}</h2>
                    <ol class="card-list">
                        <li v-for="entry in group.entries" :key="entry.id" class="flex gap-3 border-b border-line py-3">
                            <PersonMark :name="entry.actor?.name ?? t('audit.server')" size="small" class="mt-px" />
                            <div class="min-w-0 flex-1">
                                <p>
                                    <strong class="font-semibold">{{ entry.actor?.name ?? t('audit.server') }}</strong>
                                    {{ actionText(entry)
                                    }}<template v-if="entry.subject && !hidesSubject"
                                        >: <span class="font-medium">{{ subjectText(entry) }}</span></template
                                    >
                                </p>
                                <ul v-if="entry.changes.length > 0" class="mt-1 text-sm text-ink-2">
                                    <li v-for="change in entry.changes" :key="change.field">
                                        {{ known(`audit.field.${change.field}`, humanize(change.field)) }}:
                                        <template v-if="change.before === null && change.after === null">{{
                                            t('audit.changed')
                                        }}</template>
                                        <template v-else>
                                            <s v-if="change.before !== null" class="mr-1.5 decoration-ink-3">{{
                                                valueText(change.before)
                                            }}</s>
                                            <span class="text-ink">{{ valueText(change.after) }}</span>
                                        </template>
                                    </li>
                                </ul>
                            </div>
                            <time
                                :datetime="entry.createdAt"
                                :title="format.complete(entry.createdAt)"
                                class="flex-none text-sm text-ink-2 tnum"
                                >{{ format.clock(entry.createdAt) }}</time
                            >
                        </li>
                    </ol>
                </section>
            </div>
        </template>
    </PagedState>
</template>
