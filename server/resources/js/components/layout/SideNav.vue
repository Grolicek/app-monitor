<script setup lang="ts">
import { ChevronsUpDown, Search, UserRound } from '@lucide/vue';
import { computed, type Component } from 'vue';
import { useRoute, type RouteLocationRaw } from 'vue-router';
import type { EnvironmentSummary } from '@/api/types';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useText } from '@/i18n';
import { SETTINGS_SECTIONS } from '@/lib/navigation';
import BrandMark from './BrandMark.vue';
import LiveMark from './LiveMark.vue';

export interface Area {
    key: string;
    label: string;
    icon: Component;
    isCurrent: boolean;
    to: RouteLocationRaw;
}

const props = defineProps<{
    areas: Area[];
    environments: EnvironmentSummary[];
    workspaceSlug: string;
    workspaceName: string | null;
    workspaceEntries: MenuEntry[];
    accountEntries: MenuEntry[];
    userName: string;
    productName: string;
    urgent: number;
}>();
const emit = defineEmits<{ search: [] }>();

const { t, format, counted } = useText();
const route = useRoute();
const isInSettings = computed(() => String(route.name ?? '').startsWith('settings'));
const places = computed(() =>
    [...props.environments].sort(
        (left, right) =>
            left.projectName.localeCompare(right.projectName) ||
            Number(right.isProduction) - Number(left.isProduction) ||
            left.environmentName.localeCompare(right.environmentName),
    ),
);
const sections = computed(() =>
    SETTINGS_SECTIONS.map((section) => ({
        key: section,
        label: t(`settings.${section}`),
        to: { name: `settings-${section}`, params: { workspace: props.workspaceSlug } },
        isCurrent:
            route.name === `settings-${section}` ||
            (section === 'projects' && ['settings-project', 'settings-environment'].includes(String(route.name))),
    })),
);

function isShownBelow(area: string): boolean {
    return area === 'settings' || String(route.name ?? '').startsWith('environment');
}

function isOpenPlace(environment: EnvironmentSummary): boolean {
    return (
        String(route.name ?? '').startsWith('environment') &&
        String(route.params.environment) === String(environment.environmentId)
    );
}
</script>

<template>
    <header class="shell-side">
        <ActionMenu
            v-if="workspaceEntries.length > 1"
            :entries="workspaceEntries"
            :label="t('nav.workspace', { name: workspaceName ?? '' })"
            trigger-class="side-link w-full text-left text-ink"
        >
            <BrandMark :size="24" />
            <span class="min-w-0 flex-1 truncate font-semibold text-ink">{{ workspaceName }}</span>
            <ChevronsUpDown :size="15" aria-hidden="true" class="flex-none text-ink-3" />
        </ActionMenu>
        <RouterLink v-else :to="{ name: 'home' }" class="side-link">
            <BrandMark :size="24" />
            <span class="sr-only">{{ t('nav.home', { name: productName }) }}</span>
            <span class="min-w-0 flex-1 truncate font-semibold text-ink" aria-hidden="true">{{
                workspaceName ?? productName
            }}</span>
        </RouterLink>

        <button
            v-if="workspaceSlug"
            type="button"
            class="mt-3 flex min-h-9 w-full items-center gap-2.5 rounded-md bg-raised px-2.5 text-ink-2 shadow-card transition-colors hover:text-ink"
            aria-keyshortcuts="Control+K Meta+K"
            @click="emit('search')"
        >
            <Search :size="16" aria-hidden="true" />
            <span class="flex-1 text-left">{{ t('nav.search') }}</span>
            <kbd class="font-sans text-xs text-ink-3">Ctrl K</kbd>
        </button>

        <div class="-mx-2.5 mt-4 min-h-0 flex-1 overflow-y-auto px-2.5 pb-3">
            <nav v-if="workspaceSlug" :aria-label="t('nav.main')">
                <ul class="space-y-0.5">
                    <li v-for="area in areas" :key="area.key">
                        <RouterLink
                            :to="area.to"
                            class="side-link"
                            :aria-current="area.isCurrent && !isShownBelow(area.key) ? 'page' : undefined"
                        >
                            <component :is="area.icon" :size="17" :stroke-width="1.9" aria-hidden="true" />
                            <span class="flex-1">{{ area.label }}</span>
                            <span
                                v-if="area.key === 'problems' && urgent > 0"
                                class="rounded-full bg-critical-wash px-2 text-xs font-semibold text-critical tnum"
                            >
                                <span aria-hidden="true">{{ format.number(urgent) }}</span>
                                <span class="sr-only">{{ counted('count.unresolved', urgent) }}</span>
                            </span>
                        </RouterLink>
                        <ul v-if="area.key === 'settings' && isInSettings" class="mt-0.5 space-y-0.5">
                            <li v-for="section in sections" :key="section.key">
                                <RouterLink
                                    :to="section.to"
                                    class="side-link pl-9.5"
                                    :aria-current="section.isCurrent ? 'page' : undefined"
                                    >{{ section.label }}</RouterLink
                                >
                            </li>
                        </ul>
                    </li>
                </ul>
            </nav>
            <nav v-if="places.length > 0 && !isInSettings" class="mt-6" :aria-labelledby="'side-places'">
                <h2 id="side-places" class="px-2.5 pb-1.5 text-xs font-medium tracking-normal text-ink-3">
                    {{ t('nav.places') }}
                </h2>
                <ul class="space-y-0.5">
                    <li v-for="place in places" :key="place.environmentId">
                        <RouterLink
                            :to="{
                                name: 'environment',
                                params: { workspace: workspaceSlug, environment: place.environmentId },
                            }"
                            class="side-link"
                            :aria-current="isOpenPlace(place) ? 'page' : undefined"
                        >
                            <StatusMark :status="place.status" hide-label :size="14" class="flex-none" />
                            <span class="min-w-0 truncate"
                                >{{ place.projectName }}
                                <span class="font-normal text-ink-3">{{ place.environmentName }}</span></span
                            >
                        </RouterLink>
                    </li>
                </ul>
            </nav>
        </div>

        <LiveMark v-if="workspaceSlug" class="px-2.5 py-2" />
        <ActionMenu
            :entries="accountEntries"
            :label="t('nav.accountMenu', { name: userName })"
            trigger-class="side-link w-full text-left"
        >
            <span class="grid size-6 flex-none place-items-center rounded-full bg-raised shadow-card">
                <UserRound :size="14" aria-hidden="true" />
            </span>
            <span class="min-w-0 flex-1 truncate">{{ userName }}</span>
            <ChevronsUpDown :size="15" aria-hidden="true" class="flex-none text-ink-3" />
        </ActionMenu>
    </header>
</template>
