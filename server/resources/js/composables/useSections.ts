import { computed } from 'vue';
import { useRoute, type RouteLocationRaw } from 'vue-router';
import { useText } from '@/i18n';
import { areaOf, isCurrentSection, SECTIONS, type SectionArea, type SectionEntry } from '@/lib/navigation';
import { homeWorkspace, useSession } from './useSession';
import { useWorkspace } from './useWorkspace';

export function useSections() {
    const { t } = useText();
    const route = useRoute();
    const { slug } = useWorkspace();
    const { session, workspaces } = useSession();
    const name = computed(() => String(route.name ?? ''));
    const area = computed(() => areaOf(name.value));
    const workspace = computed(() => (slug.value === '' ? (homeWorkspace() ?? '') : slug.value));

    function placeOf(entry: string): RouteLocationRaw {
        return areaOf(entry) === 'settings' ? { name: entry, params: { workspace: workspace.value } } : { name: entry };
    }

    function isOffered(entry: SectionEntry): boolean {
        return entry.isUntilSetupEnds !== true || session.value?.isSetupOpen === true;
    }

    function groupsOf(wanted: SectionArea) {
        return SECTIONS[wanted].map((group) => ({
            key: group.key,
            label: t(`section.group.${group.key}`),
            entries: group.entries.filter(isOffered).map((entry) => ({
                name: entry.name,
                icon: entry.icon,
                label: t(`section.${entry.name}`),
                to: placeOf(entry.name),
                isCurrent: isCurrentSection(entry, name.value),
            })),
        }));
    }

    const groups = computed(() => (area.value === null ? [] : groupsOf(area.value)));
    const back = computed<RouteLocationRaw>(() =>
        workspaces.value.length === 0 ? { name: 'home' } : { name: 'overview', params: { workspace: workspace.value } },
    );

    return { area, groups, groupsOf, back };
}
