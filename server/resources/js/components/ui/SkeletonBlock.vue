<script lang="ts">
export type SkeletonShape = 'rows' | 'table' | 'form' | 'cards' | 'chart' | 'summary' | 'text';
</script>

<script setup lang="ts">
import { computed } from 'vue';
import { useText } from '@/i18n';

const props = withDefaults(defineProps<{ shape?: SkeletonShape; count?: number; columns?: number }>(), {
    shape: 'rows',
    columns: 4,
});

const COUNTS: Record<SkeletonShape, number> = {
    rows: 6,
    table: 6,
    form: 4,
    cards: 3,
    chart: 1,
    summary: 4,
    text: 3,
};
const WIDTHS = ['w-2/5', 'w-1/2', 'w-1/3', 'w-3/5'];
const { t } = useText();
const amount = computed(() => props.count ?? COUNTS[props.shape]);

function widthOf(index: number): string {
    return WIDTHS[index % WIDTHS.length] ?? 'w-1/2';
}
</script>

<template>
    <div class="skeleton" role="status">
        <span class="sr-only">{{ t('common.loading') }}</span>
        <div aria-hidden="true">
            <div v-if="shape === 'table'" class="card overflow-clip">
                <div class="flex h-9 items-center gap-6 bg-sunken/55 px-5">
                    <span v-for="column in columns" :key="column" class="flex-1"><i class="bone w-14" /></span>
                </div>
                <div v-for="line in amount" :key="line" class="flex h-16 items-center gap-6 border-t border-line px-5">
                    <span v-for="column in columns" :key="column" class="flex-1">
                        <i class="bone" :class="widthOf(line + column)" />
                    </span>
                </div>
            </div>
            <div v-else-if="shape === 'rows'" class="card overflow-clip">
                <div
                    v-for="line in amount"
                    :key="line"
                    class="flex h-16 items-center gap-4 border-b border-line px-5 last:border-0"
                >
                    <i class="bone size-4.5 flex-none rounded-full" />
                    <span class="grid flex-1 gap-2">
                        <i class="bone" :class="widthOf(line)" />
                        <i class="bone h-2.5 w-1/4" />
                    </span>
                    <i class="bone w-14" />
                </div>
            </div>
            <div v-else-if="shape === 'form'" class="card space-y-7 p-6">
                <div v-for="line in amount" :key="line" class="grid gap-2.5">
                    <i class="bone w-28" />
                    <i class="bone h-9.5 max-w-md rounded-md" />
                </div>
                <i class="bone h-9 w-32 rounded-md" />
            </div>
            <div v-else-if="shape === 'cards'" class="grid gap-4 md:grid-cols-3">
                <div v-for="line in amount" :key="line" class="card grid gap-3 p-5">
                    <i class="bone w-1/2" />
                    <i class="bone h-2.5 w-4/5" />
                    <i class="bone h-2.5 w-3/5" />
                </div>
            </div>
            <div v-else-if="shape === 'summary'" class="card overflow-clip">
                <div class="grid gap-3 p-6">
                    <i class="bone h-8 w-64" />
                    <i class="bone w-2/5" />
                </div>
                <div class="grid grid-cols-2 border-t border-line md:grid-cols-4">
                    <div v-for="line in amount" :key="line" class="grid gap-3 p-6">
                        <i class="bone w-24" />
                        <i class="bone h-7 w-20" />
                        <i class="bone h-8" />
                    </div>
                </div>
            </div>
            <div v-else-if="shape === 'chart'" class="card grid gap-5 p-6">
                <i class="bone w-40" />
                <i class="bone h-52 rounded-md" />
            </div>
            <div v-else class="grid gap-3">
                <i v-for="line in amount" :key="line" class="bone" :class="widthOf(line)" />
            </div>
        </div>
    </div>
</template>
