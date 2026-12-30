<script setup lang="ts">
import { MonitorSmartphone } from '@lucide/vue';
import type { AccountSession } from '@/api/types';
import ActionButton from '@/components/ui/ActionButton.vue';
import Moment from '@/components/ui/Moment.vue';
import { useText } from '@/i18n';

defineProps<{ sessions: AccountSession[]; end: (id: string) => Promise<unknown> }>();
const { t } = useText();

function nameOf(session: AccountSession): string {
    const known = [session.browser, session.system].filter((part) => part !== null);

    return known.length === 0 ? t('session.unknown') : known.join(', ');
}
</script>

<template>
    <p v-if="sessions.length === 0" class="text-ink-2">{{ t('session.none') }}</p>
    <ul v-else class="divide-y divide-line">
        <li
            v-for="session in sessions"
            :key="session.id"
            class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
        >
            <MonitorSmartphone :size="20" aria-hidden="true" class="flex-none text-ink-3" />
            <div class="min-w-0 flex-1">
                <p class="flex flex-wrap items-center gap-2 font-medium">
                    {{ nameOf(session) }}
                    <span v-if="session.isCurrent" class="badge" data-tone="accent">{{ t('session.current') }}</span>
                </p>
                <p class="text-sm text-ink-2">
                    <Moment :at="session.lastActiveAt" /><template v-if="session.ip">, {{ session.ip }}</template>
                </p>
            </div>
            <ActionButton
                v-if="!session.isCurrent"
                class="btn"
                :aria-label="t('session.endThing', { name: nameOf(session) })"
                :run="() => end(session.id)"
            >
                {{ t('session.end') }}
            </ActionButton>
        </li>
    </ul>
</template>
