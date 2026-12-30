import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { workspaceApi } from '@/api/endpoints';
import { useSession } from './useSession';

export function useWorkspace() {
    const route = useRoute();
    const { workspaces } = useSession();
    const slug = computed(() => String(route.params.workspace ?? ''));
    const access = computed(() => workspaces.value.find((workspace) => workspace.slug === slug.value) ?? null);

    return {
        slug,
        access,
        api: computed(() => workspaceApi(slug.value)),
        canAct: computed(() => access.value?.role === 'owner' || access.value?.role === 'member'),
        isOwner: computed(() => access.value?.role === 'owner'),
    };
}
