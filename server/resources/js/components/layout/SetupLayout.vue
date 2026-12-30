<script setup lang="ts">
import { ArrowLeft, Check, ChevronsUpDown, ListChecks, Minus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import { useSession } from '@/composables/useSession';
import { useSetup } from '@/composables/useSetup';
import { useText } from '@/i18n';
import BrandMark from './BrandMark.vue';
import LanguageMenu from './LanguageMenu.vue';
import LeaveDialog from './LeaveDialog.vue';

const { t } = useText();
const route = useRoute();
const router = useRouter();
const { user, productName } = useSession();
const { steps, doneCount } = useSetup();
const main = ref<HTMLElement>();
const isOverview = computed(() => route.name === 'setup-overview');
const places = computed(() =>
    steps.value.map((step, index) => ({
        ...step,
        number: index + 1,
        label: t(`setup.step.${step.key}`),
        isCurrent: route.name === 'setup' ? index === 0 : route.params.step === step.key,
        to: { name: 'setup-step', params: { step: step.key } },
    })),
);
const current = computed(() => places.value.find(({ isCurrent }) => isCurrent));
const position = computed(() =>
    current.value === undefined
        ? t('setup.overview')
        : t('setup.stepOf', { number: current.value.number, all: places.value.length, step: current.value.label }),
);
const entries = computed<MenuEntry[]>(() => [
    ...places.value.map((place) => ({
        key: place.key,
        label: `${place.number}. ${place.label}`,
        note: place.state === 'open' ? undefined : t(`setup.state.${place.state}`),
        icon: place.icon,
        isCurrent: place.isCurrent,
        select: () => void router.push(place.to),
    })),
    {
        key: 'overview',
        label: t('setup.overview'),
        icon: ListChecks,
        isCurrent: isOverview.value,
        select: () => void router.push({ name: 'setup-overview' }),
    },
]);

watch(
    () => route.path,
    () => {
        main.value?.focus({ preventScroll: true });
    },
);
</script>

<template>
    <a href="#content" class="btn btn-primary skip-link" @click.prevent="main?.focus()">{{ t('nav.skip') }}</a>
    <div class="shell setup-shell">
        <header class="shell-side">
            <p class="flex items-center gap-2.5 px-2.5 pt-1 font-semibold">
                <BrandMark :size="24" /><span class="truncate">{{ productName }}</span>
            </p>
            <nav class="mt-6 flex-1 overflow-y-auto" :aria-label="t('setup.steps')">
                <p class="px-2.5 pb-3 text-sm text-ink-2">
                    {{ t('setup.progress', { done: doneCount, all: places.length }) }}
                </p>
                <ol class="setup-rail">
                    <li v-for="place in places" :key="place.key" :data-state="place.state">
                        <component
                            :is="user ? 'RouterLink' : 'span'"
                            v-bind="user ? { to: place.to } : {}"
                            class="side-link"
                            :aria-current="place.isCurrent ? 'step' : undefined"
                        >
                            <span class="setup-mark">
                                <Check v-if="place.state === 'done'" :size="13" :stroke-width="3" aria-hidden="true" />
                                <Minus
                                    v-else-if="place.state === 'skipped'"
                                    :size="13"
                                    :stroke-width="3"
                                    aria-hidden="true"
                                />
                                <span v-else aria-hidden="true">{{ place.number }}</span>
                            </span>
                            {{ place.label }}
                            <span v-if="place.state !== 'open'" class="sr-only">{{
                                t(`setup.state.${place.state}`)
                            }}</span>
                        </component>
                    </li>
                </ol>
                <RouterLink
                    v-if="user"
                    :to="{ name: 'setup-overview' }"
                    class="side-link mt-3"
                    :aria-current="isOverview ? 'page' : undefined"
                    ><ListChecks :size="17" :stroke-width="1.9" aria-hidden="true" />{{
                        t('setup.overview')
                    }}</RouterLink
                >
            </nav>
            <RouterLink v-if="user" :to="{ name: 'home' }" class="side-link"
                ><ArrowLeft :size="17" :stroke-width="1.9" aria-hidden="true" />{{ t('setup.later') }}</RouterLink
            >
            <LanguageMenu />
        </header>
        <div class="shell-pane">
            <header class="border-b border-line bg-sheet md:hidden">
                <div class="page flex h-14 items-center gap-2.5">
                    <BrandMark /><span class="min-w-0 flex-1 truncate font-semibold">{{ productName }}</span>
                    <LanguageMenu />
                </div>
            </header>
            <nav
                v-if="user"
                :aria-label="t('setup.steps')"
                class="page flex gap-2 border-b border-line bg-sheet py-2 md:hidden"
            >
                <ActionMenu
                    :entries="entries"
                    :label="t('setup.chooseStep', { step: position })"
                    trigger-class="btn min-w-0 flex-1 justify-between"
                >
                    <span class="truncate">{{ position }}</span>
                    <ChevronsUpDown :size="15" aria-hidden="true" class="flex-none text-ink-3" />
                </ActionMenu>
                <RouterLink :to="{ name: 'home' }" class="btn btn-quiet">{{ t('setup.laterShort') }}</RouterLink>
            </nav>
            <main id="content" ref="main" tabindex="-1" class="flex-1 outline-none"><RouterView /></main>
        </div>
    </div>
    <LeaveDialog />
</template>
