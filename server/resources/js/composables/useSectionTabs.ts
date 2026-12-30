import { computed } from 'vue';
import { useRoute } from 'vue-router';
import type { SectionLink } from '@/components/ui/SectionNav.vue';

export interface SectionTab {
    key: string;
    label: string;
    count?: string;
}

/** The tabs of a page whose address ends with an optional section. The first tab has no section in its address. */
export function useSectionTabs(entries: () => SectionTab[]) {
    const route = useRoute();
    const section = computed(() => {
        const wanted = String(route.params.section ?? '');
        const keys = entries().map(({ key }) => key);

        return keys.includes(wanted) ? wanted : (keys[0] ?? '');
    });
    const tabs = computed<SectionLink[]>(() =>
        entries().map((entry, index) => ({
            ...entry,
            to: { name: route.name ?? undefined, params: { ...route.params, section: index === 0 ? '' : entry.key } },
            isCurrent: entry.key === section.value,
        })),
    );

    return { section, tabs };
}
