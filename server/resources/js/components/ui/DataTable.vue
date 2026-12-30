<script lang="ts">
export interface Column<T> {
    key: string;
    label: string;
    /** The value to sort by. A column without it is not sortable. */
    sortBy?: (row: T) => string | number;
    isNumber?: boolean;
    isHiddenLabel?: boolean;
    width?: string;
}
</script>

<script setup lang="ts" generic="T extends { id: number | string }">
import { ArrowDown, ArrowUp, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';

const props = defineProps<{
    label: string;
    columns: Column<T>[];
    rows: T[];
    /** Where a row leads. The first cell holds the link and the whole row reacts to a press. */
    to?: (row: T) => RouteLocationRaw;
    /** What a press on a row does when the row leads to no page. The first cell holds a button for the keyboard. */
    pick?: (row: T) => void;
    isMuted?: (row: T) => boolean;
}>();
const router = useRouter();
const isOpenable = computed(() => props.to !== undefined || props.pick !== undefined);
const sorting = ref<{ key: string; isDown: boolean } | null>(null);
const sorted = computed(() => {
    const active = sorting.value;
    const sortBy = props.columns.find((column) => column.key === active?.key)?.sortBy;

    if (active === null || sortBy === undefined) {
        return props.rows;
    }

    const direction = active.isDown ? -1 : 1;

    return [...props.rows].sort((left, right) => {
        const one = sortBy(left);
        const two = sortBy(right);
        const order =
            typeof one === 'number' && typeof two === 'number' ? one - two : String(one).localeCompare(String(two));

        return order * direction;
    });
});

function sort(key: string): void {
    sorting.value = { key, isDown: sorting.value?.key === key ? !sorting.value.isDown : false };
}

function orderOf(column: Column<T>): 'ascending' | 'descending' | undefined {
    if (sorting.value?.key !== column.key) {
        return undefined;
    }

    return sorting.value.isDown ? 'descending' : 'ascending';
}

function open(event: MouseEvent, row: T): void {
    const isControl = (event.target as HTMLElement).closest('a, button, input, select, label') !== null;

    if (isControl || String(window.getSelection() ?? '') !== '') {
        return;
    }

    if (props.to === undefined) {
        props.pick?.(row);

        return;
    }

    const place = props.to(row);

    if (event.ctrlKey || event.metaKey) {
        window.open(router.resolve(place).href, '_blank', 'noopener');
    } else {
        void router.push(place);
    }
}
</script>

<template>
    <div class="data-table-stack">
        <table class="data-table data-table-middle" :aria-label="label">
            <thead>
                <tr>
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        :class="column.isNumber ? 'num' : undefined"
                        :style="column.width ? { width: column.width } : undefined"
                        :aria-sort="orderOf(column)"
                    >
                        <button v-if="column.sortBy" type="button" class="sort" @click="sort(column.key)">
                            {{ column.label }}
                            <component
                                :is="orderOf(column) === 'descending' ? ArrowDown : ArrowUp"
                                :size="13"
                                aria-hidden="true"
                                :class="orderOf(column) === undefined ? 'opacity-0' : undefined"
                            />
                        </button>
                        <span v-else :class="column.isHiddenLabel ? 'sr-only' : undefined">{{ column.label }}</span>
                    </th>
                    <th v-if="isOpenable" class="w-10" aria-hidden="true" />
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in sorted"
                    :key="row.id"
                    :class="[isOpenable ? 'cursor-pointer' : undefined, isMuted?.(row) ? 'text-ink-2' : undefined]"
                    @click="open($event, row)"
                >
                    <td
                        v-for="(column, index) in columns"
                        :key="column.key"
                        :class="column.isNumber ? 'num' : undefined"
                        :data-label="index === 0 || column.isHiddenLabel ? undefined : column.label"
                    >
                        <slot :name="column.key" :row="row" />
                    </td>
                    <td v-if="isOpenable" class="row-arrow" aria-hidden="true">
                        <ChevronRight :size="16" class="text-ink-3" />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
