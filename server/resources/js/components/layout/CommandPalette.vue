<script setup lang="ts">
import { DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, nextTick, ref, watch } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import type { Status } from '@/api/types';
import StatusMark from '@/components/ui/StatusMark.vue';
import { usePolling } from '@/composables/usePolling';
import { useSections } from '@/composables/useSections';
import { homeWorkspace, useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useDebounced } from '@/composables/useDebounced';
import { useText } from '@/i18n';
import { markOf } from '@/lib/problems';
import { matches } from '@/lib/search';

interface Command {
    id: string;
    group: 'problems' | 'places' | 'pages';
    label: string;
    note?: string;
    status?: Status;
    to?: RouteLocationRaw;
    run?: () => void;
}

const isOpen = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ help: [] }>();
const MAXIMUM_PER_GROUP = 6;
const { t, counted } = useText();
const router = useRouter();
const { slug, isOwner } = useWorkspace();
const { user } = useSession();
const { groupsOf } = useSections();
const term = ref('');
const search = useDebounced(term, 200);
const active = ref(0);
const list = ref<HTMLElement>();

const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: false });
const problems = usePolling({
    key: () => ['palette-problems', search.value],
    load: (api, signal) =>
        api.problems({ state: search.value === '' ? undefined : 'all', search: search.value }, null, signal),
    every: false,
    keepPrevious: true,
});

const params = computed(() => ({ workspace: slug.value === '' ? homeWorkspace() : slug.value }));
const pages = computed<Command[]>(() => {
    const names = isOwner.value ? ['overview', 'problems', 'projects', 'users'] : ['overview', 'problems', 'projects'];
    const targets = names.map<Command>((name) => ({
        id: name,
        group: 'pages',
        label: t(`nav.${name}`),
        to: { name, params: params.value } as RouteLocationRaw,
    }));
    const areas = (['settings', 'system', 'account'] as const).filter(
        (area) =>
            area === 'account' ||
            (area === 'settings' && isOwner.value) ||
            (area === 'system' && user.value?.isAdministrator === true),
    );
    const sections = areas.flatMap((area) =>
        groupsOf(area).flatMap((group) =>
            group.entries.map<Command>((entry) => ({
                id: entry.name,
                group: 'pages',
                label: `${t(`section.area.${area}`)}, ${entry.label}`,
                to: entry.to,
            })),
        ),
    );

    return [
        ...targets,
        ...sections,
        { id: 'help', group: 'pages', label: t('nav.shortcuts'), run: () => emit('help') },
    ];
});
const places = computed<Command[]>(() =>
    (projects.data.value ?? []).flatMap((project) => [
        ...project.environments.map<Command>((environment) => ({
            id: `environment-${environment.environmentId}`,
            group: 'places',
            label: `${project.name} ${environment.environmentName}`,
            status: environment.status,
            to: {
                name: 'environment',
                params: { ...params.value, environment: environment.environmentId },
            } as RouteLocationRaw,
        })),
    ]),
);
const problemCommands = computed<Command[]>(() =>
    (problems.data.value?.data ?? []).map((problem) => ({
        id: `problem-${problem.id}`,
        group: 'problems',
        label: problem.title,
        note: `${problem.place.projectName} ${problem.place.environmentName}`,
        status: markOf(problem),
        to: { name: 'problem', params: { ...params.value, problem: problem.id } } as RouteLocationRaw,
    })),
);

const commands = computed(() => {
    const local = [...places.value, ...pages.value].filter((command) => matches(command.label, term.value));

    return [...problemCommands.value.slice(0, MAXIMUM_PER_GROUP), ...local];
});
const groups = computed(() =>
    (['problems', 'places', 'pages'] as const)
        .map((group) => ({
            group,
            entries: commands.value.flatMap((command, index) => (command.group === group ? [{ command, index }] : [])),
        }))
        .filter((entry) => entry.entries.length > 0),
);

watch(commands, () => {
    active.value = Math.min(active.value, Math.max(commands.value.length - 1, 0));
});
watch(term, () => {
    active.value = 0;
});
watch(isOpen, (opens) => {
    if (opens) {
        term.value = '';
    }
});

function choose(command: Command | undefined): void {
    if (command === undefined) {
        return;
    }

    isOpen.value = false;

    if (command.to !== undefined) {
        void router.push(command.to);
    } else {
        command.run?.();
    }
}

function navigate(event: KeyboardEvent): void {
    const count = commands.value.length;

    if (event.key === 'Enter') {
        event.preventDefault();
        choose(commands.value[active.value]);

        return;
    }

    if ((event.key !== 'ArrowDown' && event.key !== 'ArrowUp') || count === 0) {
        return;
    }

    event.preventDefault();
    active.value = (active.value + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
    void nextTick(() => list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }));
}
</script>

<template>
    <DialogRoot v-model:open="isOpen">
        <DialogPortal>
            <DialogOverlay class="veil fixed inset-0 z-40 bg-(--veil)" />
            <DialogContent
                class="panel fixed inset-x-3 top-3 z-50 mx-auto flex max-h-[min(34rem,85dvh)] max-w-xl flex-col overflow-hidden rounded-xl bg-sheet shadow-float sm:top-[12dvh]"
                :aria-describedby="undefined"
            >
                <DialogTitle class="sr-only">{{ t('nav.search') }}</DialogTitle>
                <input
                    v-model="term"
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="palette-list"
                    aria-autocomplete="list"
                    :aria-activedescendant="commands.length > 0 ? `palette-${active}` : undefined"
                    :aria-label="t('palette.label')"
                    :placeholder="t('palette.placeholder')"
                    autocomplete="off"
                    spellcheck="false"
                    class="w-full flex-none border-b border-line bg-transparent px-5 py-3.5 text-lg outline-none placeholder:text-ink-3"
                    @keydown="navigate"
                />
                <div
                    id="palette-list"
                    ref="list"
                    role="listbox"
                    :aria-label="t('palette.results')"
                    class="min-h-0 overflow-y-auto p-2"
                >
                    <div
                        v-for="{ group, entries } in groups"
                        :key="group"
                        role="group"
                        :aria-labelledby="`palette-group-${group}`"
                    >
                        <p :id="`palette-group-${group}`" class="px-3 pt-3 pb-1 text-xs text-ink-2">
                            {{ t(`palette.group.${group}`) }}
                        </p>
                        <div
                            v-for="{ command, index } in entries"
                            :id="`palette-${index}`"
                            :key="command.id"
                            role="option"
                            :aria-selected="index === active"
                            class="flex min-h-10 cursor-pointer items-center gap-3 rounded-sm px-3 py-1.5"
                            :class="index === active ? 'bg-sunken' : undefined"
                            @pointermove="active = index"
                            @click="choose(command)"
                        >
                            <StatusMark v-if="command.status" :status="command.status" hide-label />
                            <span class="min-w-0 flex-1 truncate">{{ command.label }}</span>
                            <span
                                v-if="command.note"
                                class="hidden max-w-48 flex-none truncate text-sm text-ink-2 sm:block"
                                >{{ command.note }}</span
                            >
                        </div>
                    </div>
                </div>
                <p v-if="commands.length === 0" class="px-5 pb-6 text-ink-2">{{ t('palette.nothing', { term }) }}</p>
                <span class="sr-only" role="status">{{ counted('count.results', commands.length) }}</span>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
