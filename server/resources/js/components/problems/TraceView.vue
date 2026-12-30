<script setup lang="ts">
import { computed, ref } from 'vue';
import type { TraceFrame } from '@/api/types';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import { codeLines, foldTrace, traceAsText } from '@/lib/trace';

const props = defineProps<{ trace: TraceFrame[]; heading: string }>();
const { t, counted } = useText();
const { succeed, fail } = useNotice();
const parts = computed(() => foldTrace(props.trace));
const firstApplication = computed(() => parts.value.findIndex((part) => part.kind === 'application'));
const openLibraries = ref(new Set<number>());

function toggle(index: number): void {
    const next = new Set(openLibraries.value);

    if (!next.delete(index)) {
        next.add(index);
    }

    openLibraries.value = next;
}

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(traceAsText(props.heading, props.trace));
        succeed(t('trace.copied'));
    } catch {
        fail(t('trace.copyFailed'));
    }
}
</script>

<template>
    <section aria-labelledby="trace">
        <div class="flex items-baseline justify-between gap-4">
            <h2 id="trace" class="text-xl font-semibold">{{ t('trace.title') }}</h2>
            <button type="button" class="link" @click="copy">{{ t('trace.copy') }}</button>
        </div>
        <ol class="card-list mt-3">
            <li v-for="(part, position) in parts" :key="part.index" class="border-b border-line">
                <details
                    v-if="part.kind === 'application' && part.frame.code"
                    :open="position === firstApplication"
                    class="group"
                >
                    <summary class="flex list-none items-start gap-2.5 py-3 [&::-webkit-details-marker]:hidden">
                        <svg
                            width="10"
                            height="10"
                            viewBox="0 0 10 10"
                            aria-hidden="true"
                            class="mt-1.5 flex-none transition-transform group-open:rotate-90"
                        >
                            <path d="M3 1l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.75" />
                        </svg>
                        <span class="min-w-0 font-mono text-sm">
                            <span class="block font-semibold break-all">{{ part.frame.file }}</span>
                            <span class="block break-all text-ink-2">{{ part.frame.source }}</span>
                        </span>
                    </summary>
                    <div
                        class="mb-4 overflow-x-auto rounded-md bg-sunken py-3 font-mono text-sm"
                        tabindex="0"
                        role="region"
                        :aria-label="t('trace.codeOf', { file: part.frame.file })"
                    >
                        <table class="min-w-full border-collapse">
                            <tbody>
                                <tr
                                    v-for="line in codeLines(part.frame)"
                                    :key="line.number"
                                    :class="line.isFailing ? 'bg-critical-wash' : undefined"
                                >
                                    <td
                                        class="w-px border-l-3 pr-4 pl-3 text-right align-top tnum select-none"
                                        :class="
                                            line.isFailing
                                                ? 'border-critical font-semibold text-ink'
                                                : 'border-transparent text-ink-3'
                                        "
                                    >
                                        {{ line.number
                                        }}<span v-if="line.isFailing" class="sr-only">
                                            {{ t('trace.failingLine') }}</span
                                        >
                                    </td>
                                    <td class="pr-4 whitespace-pre">{{ line.text }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
                <div v-else-if="part.kind === 'application'" class="py-3 pl-5 font-mono text-sm">
                    <span class="block font-semibold break-all">{{ part.frame.file }}</span>
                    <span class="block break-all text-ink-2">{{ part.frame.source }}</span>
                </div>
                <template v-else>
                    <button
                        type="button"
                        class="flex min-h-10 w-full items-center gap-2.5 py-1.5 text-left text-sm text-ink-2 hover:text-ink"
                        :aria-expanded="openLibraries.has(part.index)"
                        @click="toggle(part.index)"
                    >
                        <svg
                            width="10"
                            height="10"
                            viewBox="0 0 10 10"
                            aria-hidden="true"
                            class="flex-none transition-transform"
                            :class="openLibraries.has(part.index) ? 'rotate-90' : undefined"
                        >
                            <path d="M3 1l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.75" />
                        </svg>
                        {{ counted('trace.library', part.frames.length) }}
                    </button>
                    <Transition name="fold">
                        <div v-if="openLibraries.has(part.index)">
                            <ol class="space-y-2 pb-4 pl-5 font-mono text-sm text-ink-2">
                                <li v-for="(frame, offset) in part.frames" :key="offset">
                                    <span class="block break-all">{{ frame.file }}</span>
                                    <span class="block break-all text-ink-3">{{ frame.source }}</span>
                                </li>
                            </ol>
                        </div>
                    </Transition>
                </template>
            </li>
        </ol>
    </section>
</template>
