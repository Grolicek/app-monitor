<script setup lang="ts">
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import { Activity, CircleAlert, FolderTree, Search, Settings, UserRound } from '@lucide/vue';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { account, workspaceApi } from '@/api/endpoints';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import { useHotkeys } from '@/composables/useHotkeys';
import { setTabStatus } from '@/composables/usePageTitle';
import { forgetUser, homeWorkspace, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { waitingCounts } from '@/lib/verdict';
import BrandMark from './BrandMark.vue';
import HealthNotice from './HealthNotice.vue';
import StaleBanner from './StaleBanner.vue';

const CommandPalette = defineAsyncComponent(() => import('./CommandPalette.vue'));
const ShortcutHelp = defineAsyncComponent(() => import('./ShortcutHelp.vue'));

const { t, format, counted } = useText();
const route = useRoute();
const router = useRouter();
const queryClient = useQueryClient();
const { user, workspaces, productName } = useSession();
const isPaletteOpen = ref(false);
const isHelpOpen = ref(false);
const main = ref<HTMLElement>();

const workspaceSlug = computed(() => String(route.params.workspace ?? homeWorkspace() ?? ''));
const workspace = computed(() => workspaces.value.find((entry) => entry.slug === workspaceSlug.value) ?? null);
const overview = useQuery({
    queryKey: computed(() => [workspaceSlug.value, 'overview']),
    queryFn: ({ signal }) => workspaceApi(workspaceSlug.value).overview(signal),
    refetchInterval: 30_000,
    enabled: computed(() => workspaceSlug.value !== ''),
});
const urgent = computed(() => {
    const counts = overview.data.value?.counts;

    return counts === undefined ? 0 : counts.critical + counts.warning;
});

watchEffect(() => {
    const data = overview.data.value;

    if (data !== undefined) {
        const waiting = waitingCounts(data);
        const tone = waiting.critical > 0 ? 'critical' : waiting.warning > 0 ? 'warning' : 'ok';
        setTabStatus(tone, waiting.critical);
    }
});

const areas = computed(() => {
    const params = { workspace: workspaceSlug.value };
    const name = String(route.name ?? '');
    const entries = [
        { key: 'overview', icon: Activity, isCurrent: name === 'overview' },
        { key: 'problems', icon: CircleAlert, isCurrent: name.startsWith('problem') },
        { key: 'projects', icon: FolderTree, isCurrent: /^(project|environment|event)/.test(name) },
    ];

    if (workspace.value?.role === 'owner') {
        entries.push({ key: 'settings', icon: Settings, isCurrent: name.startsWith('settings') });
    }

    return entries.map((entry) => ({ ...entry, label: t(`nav.${entry.key}`), to: { name: entry.key, params } }));
});

const workspaceEntries = computed<MenuEntry[]>(() =>
    workspaces.value.map((entry) => ({
        key: entry.slug,
        label: entry.name,
        note: t(`role.${entry.role}`),
        isCurrent: entry.slug === workspaceSlug.value,
        select: () => void router.push({ name: 'overview', params: { workspace: entry.slug } }),
    })),
);
const accountEntries = computed<MenuEntry[]>(() => [
    {
        key: 'account',
        label: t('nav.account'),
        note: user.value?.email,
        select: () => void router.push({ name: 'account' }),
    },
    { key: 'shortcuts', label: t('nav.shortcuts'), select: openHelp },
    { key: 'logout', label: t('nav.signOut'), select: () => void signOut() },
]);

function openHelp(): void {
    isHelpOpen.value = true;
}

async function signOut(): Promise<void> {
    await account.logout();
    forgetUser();
    queryClient.clear();
    await router.push({ name: 'login' });
}

function openPaletteOnShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        isPaletteOpen.value = !isPaletteOpen.value;
    }
}

function skipToContent(): void {
    main.value?.focus();
}

watch(
    () => route.path,
    () => {
        main.value?.focus({ preventScroll: true });
    },
);

onMounted(() => window.addEventListener('keydown', openPaletteOnShortcut));
onBeforeUnmount(() => window.removeEventListener('keydown', openPaletteOnShortcut));
useHotkeys({ '?': openHelp });
</script>

<template>
    <a href="#content" class="btn btn-primary skip-link" @click.prevent="skipToContent">{{ t('nav.skip') }}</a>
    <div class="flex min-h-dvh flex-col pb-16 md:pb-0">
        <header class="border-b border-line bg-paper">
            <div class="page flex h-15 items-center gap-2 md:gap-6">
                <RouterLink :to="{ name: 'home' }" class="flex items-center gap-2.5 no-underline">
                    <BrandMark />
                    <span class="sr-only">{{ t('nav.home', { name: productName }) }}</span>
                    <span v-if="workspaces.length < 2" class="font-semibold">{{ workspace?.name ?? productName }}</span>
                </RouterLink>
                <ActionMenu
                    v-if="workspaces.length > 1"
                    :entries="workspaceEntries"
                    :label="t('nav.workspace', { name: workspace?.name ?? '' })"
                    trigger-class="btn btn-quiet -ml-2 min-w-0 px-2 md:-ml-5"
                >
                    <span class="truncate">{{ workspace?.name }}</span>
                    <svg width="10" height="6" viewBox="0 0 10 6" aria-hidden="true" class="flex-none">
                        <path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" />
                    </svg>
                </ActionMenu>
                <nav v-if="workspace" :aria-label="t('nav.main')" class="hidden h-full md:block">
                    <ul class="flex h-full gap-6">
                        <li v-for="area in areas" :key="area.key">
                            <RouterLink
                                :to="area.to"
                                class="flex h-full items-center gap-2 border-y-2 border-t-transparent no-underline"
                                :class="
                                    area.isCurrent
                                        ? 'border-b-ink font-semibold'
                                        : 'border-b-transparent text-ink-2 hover:text-ink'
                                "
                                :aria-current="area.isCurrent ? 'page' : undefined"
                            >
                                {{ area.label }}
                                <span v-if="area.key === 'problems' && urgent > 0">
                                    <span aria-hidden="true">{{ format.number(urgent) }}</span>
                                    <span class="sr-only">{{ counted('count.unresolved', urgent) }}</span>
                                </span>
                            </RouterLink>
                        </li>
                    </ul>
                </nav>
                <div class="ml-auto flex items-center gap-1">
                    <button
                        v-if="workspace"
                        type="button"
                        class="btn btn-quiet text-ink-2"
                        aria-keyshortcuts="Control+K Meta+K"
                        @click="isPaletteOpen = true"
                    >
                        <Search :size="18" aria-hidden="true" />
                        <span class="sr-only lg:not-sr-only">{{ t('nav.search') }}</span>
                        <kbd class="hidden font-sans text-sm font-normal lg:inline">Ctrl K</kbd>
                    </button>
                    <ActionMenu
                        :entries="accountEntries"
                        align="end"
                        :label="t('nav.accountMenu', { name: user?.name ?? '' })"
                        trigger-class="btn btn-quiet px-2.5"
                    >
                        <UserRound :size="18" aria-hidden="true" />
                        <span class="hidden max-w-40 truncate lg:inline">{{ user?.name }}</span>
                    </ActionMenu>
                </div>
            </div>
        </header>
        <StaleBanner />
        <HealthNotice />
        <main id="content" ref="main" tabindex="-1" class="flex-1 outline-none"><RouterView /></main>
        <nav
            v-if="workspace"
            :aria-label="t('nav.main')"
            class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-sheet md:hidden"
        >
            <ul class="flex">
                <li v-for="area in areas" :key="area.key" class="min-w-0 flex-1">
                    <RouterLink
                        :to="area.to"
                        class="flex h-15 flex-col items-center justify-center gap-0.5 text-xs no-underline"
                        :class="area.isCurrent ? 'font-semibold' : 'text-ink-2'"
                        :aria-current="area.isCurrent ? 'page' : undefined"
                    >
                        <component
                            :is="area.icon"
                            :size="20"
                            :stroke-width="area.isCurrent ? 2.25 : 1.75"
                            aria-hidden="true"
                        />
                        <span>{{
                            area.key === 'problems' && urgent > 0
                                ? `${area.label} ${format.number(urgent)}`
                                : area.label
                        }}</span>
                    </RouterLink>
                </li>
            </ul>
        </nav>
    </div>
    <CommandPalette v-if="isPaletteOpen" v-model:open="isPaletteOpen" @help="openHelp" />
    <ShortcutHelp v-if="isHelpOpen" v-model:open="isHelpOpen" />
</template>
