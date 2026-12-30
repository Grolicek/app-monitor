<script setup lang="ts">
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import {
    Activity,
    ChevronsUpDown,
    CircleAlert,
    FolderTree,
    Keyboard,
    Languages,
    LogOut,
    Search,
    ServerCog,
    Settings,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { account, workspaceApi } from '@/api/endpoints';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import { useHotkeys } from '@/composables/useHotkeys';
import { pollingInterval, startLive } from '@/composables/useLive';
import { setTabStatus } from '@/composables/usePageTitle';
import { forgetUser, homeWorkspace, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { languageOf } from '@/i18n/languages';
import { waitingCounts } from '@/lib/verdict';
import BrandMark from './BrandMark.vue';
import HealthNotice from './HealthNotice.vue';
import LeaveDialog from './LeaveDialog.vue';
import LiveMark from './LiveMark.vue';
import OwnerOnly from './OwnerOnly.vue';
import SectionMenu from './SectionMenu.vue';
import SideNav, { type Area } from './SideNav.vue';
import StaleBanner from './StaleBanner.vue';

const CommandPalette = defineAsyncComponent(() => import('./CommandPalette.vue'));
const ShortcutHelp = defineAsyncComponent(() => import('./ShortcutHelp.vue'));

const { t, locale, format } = useText();
const route = useRoute();
const router = useRouter();
const queryClient = useQueryClient();
const { user, workspaces, productName } = useSession();
const isPaletteOpen = ref(false);
const isHelpOpen = ref(false);
const hasPaletteOpened = ref(false);
const hasHelpOpened = ref(false);
const main = ref<HTMLElement>();

const workspaceSlug = computed(() => String(route.params.workspace ?? homeWorkspace() ?? ''));
const workspace = computed(() => workspaces.value.find((entry) => entry.slug === workspaceSlug.value) ?? null);
const overview = useQuery({
    queryKey: computed(() => [workspaceSlug.value, 'overview']),
    queryFn: ({ signal }) => workspaceApi(workspaceSlug.value).overview(signal),
    refetchInterval: pollingInterval(30_000),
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

const areas = computed<Area[]>(() => {
    const params = { workspace: workspaceSlug.value };
    const name = String(route.name ?? '');
    const entries = [
        { key: 'overview', icon: Activity, isCurrent: name === 'overview' },
        { key: 'problems', icon: CircleAlert, isCurrent: name.startsWith('problem') },
        { key: 'projects', icon: FolderTree, isCurrent: /^(project|environment|event)/.test(name) },
    ];

    if (workspace.value?.role === 'owner') {
        entries.push({ key: 'users', icon: Users, isCurrent: name.startsWith('user') });
        entries.push({ key: 'settings', icon: Settings, isCurrent: name.startsWith('settings') });
    }

    if (user.value?.isAdministrator === true) {
        entries.push({ key: 'system', icon: ServerCog, isCurrent: name.startsWith('system') });
    }

    return entries.map((entry) => ({
        ...entry,
        label: t(`nav.${entry.key}`),
        to: entry.key === 'system' ? { name: 'system' } : { name: entry.key, params },
    }));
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
    ...(user.value?.isAdministrator === true
        ? [
              {
                  key: 'system',
                  label: t('nav.system'),
                  icon: ServerCog,
                  select: () => void router.push({ name: 'system' }),
              },
          ]
        : []),
    {
        key: 'account',
        label: t('nav.account'),
        note: user.value?.email,
        icon: UserRound,
        select: () => void router.push({ name: 'account' }),
    },
    {
        key: 'language',
        label: t('section.account-language'),
        note: languageOf(locale.value).name,
        icon: Languages,
        select: () => void router.push({ name: 'account-language' }),
    },
    { key: 'shortcuts', label: t('nav.shortcuts'), icon: Keyboard, select: openHelp },
    { key: 'logout', label: t('nav.signOut'), icon: LogOut, select: () => void signOut() },
]);

function openHelp(): void {
    hasHelpOpened.value = true;
    isHelpOpen.value = true;
}

function togglePalette(): void {
    hasPaletteOpened.value = true;
    isPaletteOpen.value = !isPaletteOpen.value;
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
        togglePalette();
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
useHotkeys(() => ({ 'Ctrl+K': { text: 'palette' }, '?': { text: 'help', run: openHelp } }), 'everywhere');
startLive();
</script>

<template>
    <a href="#content" class="btn btn-primary skip-link" @click.prevent="skipToContent">{{ t('nav.skip') }}</a>
    <div class="shell">
        <SideNav
            :areas="areas"
            :environments="overview.data.value?.environments ?? []"
            :workspace-slug="workspace ? workspaceSlug : ''"
            :workspace-name="workspace?.name ?? null"
            :workspace-entries="workspaceEntries"
            :account-entries="accountEntries"
            :user-name="user?.name ?? ''"
            :product-name="productName"
            :urgent="urgent"
            @search="togglePalette"
        />
        <div class="shell-pane">
            <header class="border-b border-line bg-sheet md:hidden">
                <div class="page flex h-14 items-center gap-2">
                    <RouterLink :to="{ name: 'home' }" class="flex min-w-0 items-center gap-2.5 no-underline">
                        <BrandMark />
                        <span class="sr-only">{{ t('nav.home', { name: productName }) }}</span>
                        <span v-if="workspaces.length < 2" class="truncate font-semibold">{{
                            workspace?.name ?? productName
                        }}</span>
                    </RouterLink>
                    <ActionMenu
                        v-if="workspaces.length > 1"
                        :entries="workspaceEntries"
                        :label="t('nav.workspace', { name: workspace?.name ?? '' })"
                        trigger-class="btn btn-quiet min-w-0 px-2"
                    >
                        <span class="truncate">{{ workspace?.name }}</span>
                        <ChevronsUpDown :size="15" aria-hidden="true" class="flex-none text-ink-3" />
                    </ActionMenu>
                    <div class="ml-auto flex items-center gap-1">
                        <LiveMark v-if="workspace" is-compact class="mr-1" />
                        <button
                            v-if="workspace"
                            type="button"
                            class="btn btn-quiet btn-icon"
                            :aria-label="t('nav.search')"
                            @click="togglePalette"
                        >
                            <Search :size="18" aria-hidden="true" />
                        </button>
                        <ActionMenu
                            :entries="accountEntries"
                            align="end"
                            :label="t('nav.accountMenu', { name: user?.name ?? '' })"
                            trigger-class="btn btn-quiet btn-icon"
                        >
                            <UserRound :size="18" aria-hidden="true" />
                        </ActionMenu>
                    </div>
                </div>
            </header>
            <StaleBanner />
            <HealthNotice />
            <SectionMenu />
            <main id="content" ref="main" tabindex="-1" class="flex-1 outline-none">
                <OwnerOnly v-if="route.meta.ownerOnly === true && workspace?.role !== 'owner'" /><RouterView v-else />
            </main>
        </div>
        <nav
            v-if="workspace"
            :aria-label="t('nav.main')"
            class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-sheet md:hidden"
        >
            <ul class="flex">
                <li
                    v-for="area in areas.filter((entry) => entry.key !== 'system')"
                    :key="area.key"
                    class="min-w-0 flex-1"
                >
                    <RouterLink
                        :to="area.to"
                        class="flex h-15 flex-col items-center justify-center gap-1 text-xs no-underline"
                        :class="area.isCurrent ? 'font-semibold text-accent-ink' : 'text-ink-2'"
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
    <CommandPalette v-if="hasPaletteOpened" v-model:open="isPaletteOpen" @help="openHelp" />
    <LeaveDialog />
    <ShortcutHelp v-if="hasHelpOpened" v-model:open="isHelpOpen" />
</template>
