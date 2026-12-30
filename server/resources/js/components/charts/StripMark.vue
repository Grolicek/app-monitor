<script setup lang="ts">
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { computed, onBeforeUnmount, ref } from 'vue';
import type { ProblemSummary, ReleaseMark } from '@/api/types';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { markOf } from '@/lib/problems';
import ReleaseFlag from './ReleaseFlag.vue';

export type StripEvent = { position: number; at: string } & (
    { problem: ProblemSummary; release?: undefined } | { release: ReleaseMark; problem?: undefined }
);

defineOptions({ inheritAttrs: false });
const props = defineProps<{ events: StripEvent[] }>();

const OPEN_AFTER_MS = 90;
const CLOSE_AFTER_MS = 160;
const { t, format, counted } = useText();
const { slug } = useWorkspace();
const isOpen = ref(false);
const isPinned = ref(false);
const takesFocus = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

const problems = computed(() => props.events.flatMap((event) => event.problem ?? []));
const releases = computed(() => props.events.filter((event) => event.release !== undefined).length);
const worst = computed(() => problems.value.find((problem) => problem.severity === 'critical') ?? problems.value[0]);
const period = computed(() => {
    const [from, to] = [props.events[0], props.events.at(-1)].map((event) => format.value.clock(event?.at ?? ''));

    return from === to ? from : t('strip.hour', { from, to });
});
const content = computed(() =>
    [
        problems.value.length > 0 ? counted('strip.problems', problems.value.length) : null,
        releases.value > 0 ? counted('strip.releases', releases.value) : null,
    ]
        .filter((text) => text !== null)
        .join(', '),
);

function wait(milliseconds: number, action: () => void): void {
    clearTimeout(timer);
    timer = setTimeout(action, milliseconds);
}

function point(event: PointerEvent): void {
    if (event.pointerType === 'mouse') {
        wait(OPEN_AFTER_MS, () => {
            takesFocus.value = isPinned.value;
            isOpen.value = true;
        });
    }
}

function leave(event: PointerEvent): void {
    if (event.pointerType === 'mouse' && !isPinned.value) {
        wait(CLOSE_AFTER_MS, () => (isOpen.value = false));
    }
}

function press(): void {
    clearTimeout(timer);
    isPinned.value = !isPinned.value;
    takesFocus.value = true;
    isOpen.value = isPinned.value;
}

function change(value: boolean): void {
    if (!value) {
        clearTimeout(timer);
        isOpen.value = false;
        isPinned.value = false;
    }
}

function keepFocus(event: Event): void {
    if (!takesFocus.value) {
        event.preventDefault();
    }
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <PopoverRoot :open="isOpen" @update:open="change">
        <PopoverTrigger as-child>
            <button
                v-bind="$attrs"
                type="button"
                class="strip-mark tnum"
                :class="events.length > 1 ? 'is-group' : undefined"
                :aria-label="`${content}, ${period}`"
                @click.prevent="press"
                @pointerenter="point"
                @pointerleave="leave"
            >
                <template v-if="worst">
                    <StatusGlyph :status="markOf(worst)" :size="14" />
                    <span
                        v-if="problems.length > 1"
                        :class="worst.severity === 'critical' ? 'text-critical' : 'text-ink'"
                    >
                        {{ format.number(problems.length) }}
                    </span>
                </template>
                <template v-if="releases > 0">
                    <ReleaseFlag :class="events.length === 1 ? 'translate-x-1' : undefined" />
                    <span v-if="releases > 1" class="text-ink-2">{{ format.number(releases) }}</span>
                </template>
            </button>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                side="top"
                :side-offset="4"
                :collision-padding="12"
                class="mark-list z-50 w-[min(22rem,calc(100vw-1.5rem))] rounded-lg bg-sheet p-1.5 text-ink shadow-float outline-none"
                :aria-label="content"
                @pointerenter="point"
                @pointerleave="leave"
                @open-auto-focus="keepFocus"
                @close-auto-focus="keepFocus"
            >
                <p class="flex justify-between gap-4 px-2.5 pt-1.5 pb-2 text-xs text-ink-2">
                    <span>{{ content }}</span>
                    <span class="tnum">{{ period }}</span>
                </p>
                <ul class="max-h-64 overflow-y-auto">
                    <li v-for="event in events" :key="event.problem?.id ?? `${event.release?.version}-${event.at}`">
                        <component
                            :is="event.problem ? 'RouterLink' : 'div'"
                            v-bind="
                                event.problem
                                    ? {
                                          to: {
                                              name: 'problem',
                                              params: { workspace: slug, problem: event.problem.id },
                                          },
                                      }
                                    : {}
                            "
                            class="mark-entry"
                        >
                            <span class="mt-0.5 grid w-4 flex-none justify-items-center">
                                <StatusGlyph v-if="event.problem" :status="markOf(event.problem)" :size="16" />
                                <ReleaseFlag v-else class="mt-0.5" />
                            </span>
                            <span class="line-clamp-2 min-w-0 flex-1 wrap-anywhere">{{
                                event.problem?.title ?? t('strip.release', { version: event.release?.version })
                            }}</span>
                            <span class="flex-none text-xs leading-5 text-ink-2 tnum">{{
                                format.clock(event.at)
                            }}</span>
                        </component>
                    </li>
                </ul>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
