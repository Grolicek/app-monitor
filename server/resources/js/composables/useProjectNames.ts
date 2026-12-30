import { computed } from 'vue';
import { useText } from '@/i18n';
import { usePolling } from './usePolling';

export function useProjectNames() {
    const { t } = useText();
    const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: false });
    const names = computed(
        () => new Map((projects.data.value ?? []).map((project) => [project.id, project.name] as const)),
    );

    /** Null means every project. */
    function projectsIn(ids: number[] | null): string {
        if (ids === null) {
            return t('member.allProjects');
        }

        const found = ids.map((id) => names.value.get(id) ?? '').filter(Boolean);

        return ids.length === 0 ? t('member.noProjects') : found.join(', ');
    }

    return { projectsIn };
}
