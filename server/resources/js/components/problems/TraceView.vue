<script setup lang="ts">
import { computed } from 'vue';
import type { TraceFrame } from '@/api/types';
import FoldRow from '@/components/ui/FoldRow.vue';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import { codeLines, foldTrace, traceAsText } from '@/lib/trace';

const props = defineProps<{ trace: TraceFrame[]; heading: string }>();
const { t, counted } = useText();
const { succeed, fail } = useNotice();
const parts = computed(() => foldTrace(props.trace));
const firstApplication = computed(() => parts.value.findIndex((part) => part.kind === 'application'));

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
                <FoldRow
                    v-if="part.kind === 'application' && part.frame.code"
                    :starts-open="position === firstApplication"
                >
                    <template #summary>
                        <span class="min-w-0 py-3 font-mono text-sm">
                            <span class="block font-semibold break-all">{{ part.frame.file }}</span>
                            <span class="block break-all text-ink-2">{{ part.frame.source }}</span>
                        </span>
                    </template>
                    <div class="pb-4">
                        <div
                            class="overflow-x-auto rounded-md bg-sunken py-3 font-mono text-sm"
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
                    </div></FoldRow
                >
                <div v-else-if="part.kind === 'application'" class="py-3 pl-5 font-mono text-sm">
                    <span class="block font-semibold break-all">{{ part.frame.file }}</span>
                    <span class="block break-all text-ink-2">{{ part.frame.source }}</span>
                </div>
                <FoldRow v-else>
                    <template #summary>
                        <span class="py-2.5 text-sm text-ink-2">{{
                            counted('trace.library', part.frames.length)
                        }}</span>
                    </template>
                    <ol class="space-y-2 pb-4 pl-5 font-mono text-sm text-ink-2">
                        <li v-for="(frame, offset) in part.frames" :key="offset">
                            <span class="block break-all">{{ frame.file }}</span>
                            <span class="block break-all text-ink-3">{{ frame.source }}</span>
                        </li>
                    </ol>
                </FoldRow>
            </li>
        </ol>
    </section>
</template>
