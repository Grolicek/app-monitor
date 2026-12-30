<script setup lang="ts">
import { ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import { useSections } from '@/composables/useSections';
import { useText } from '@/i18n';

const { t } = useText();
const router = useRouter();
const { area, groups } = useSections();
const all = computed(() => groups.value.flatMap((group) => group.entries));
const current = computed(() => all.value.find((entry) => entry.isCurrent));
const entries = computed<MenuEntry[]>(() =>
    all.value.map((entry) => ({
        key: entry.name,
        label: entry.label,
        icon: entry.icon,
        isCurrent: entry.isCurrent,
        select: () => void router.push(entry.to),
    })),
);
</script>

<template>
    <div v-if="area" class="page border-b border-line bg-sheet py-2 md:hidden">
        <ActionMenu
            :entries="entries"
            :label="t('section.choose', { section: current?.label ?? t(`section.area.${area}`) })"
            trigger-class="btn w-full justify-between"
        >
            <span class="flex items-center gap-2.5">
                <component :is="current.icon" v-if="current" :size="17" aria-hidden="true" />{{
                    current?.label ?? t(`section.area.${area}`)
                }}
            </span>
            <ChevronsUpDown :size="15" aria-hidden="true" class="text-ink-3" />
        </ActionMenu>
    </div>
</template>
