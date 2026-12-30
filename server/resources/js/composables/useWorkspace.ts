import { computed, inject, provide, toValue, type InjectionKey, type MaybeRefOrGetter } from 'vue';
import { useRoute } from 'vue-router';
import { workspaceApi } from '@/api/endpoints';
import { useSession } from './useSession';

const CHOSEN: InjectionKey<MaybeRefOrGetter<string>> = Symbol('workspace');

/** For a page outside the workspace whose parts work inside of one. */
export function provideWorkspace(slug: MaybeRefOrGetter<string>): void {
    provide(CHOSEN, slug);
}

export function useWorkspace() {
    const route = useRoute();
    const { workspaces } = useSession();
    const chosen = inject(CHOSEN, null);
    const slug = computed(() => (chosen === null ? String(route.params.workspace ?? '') : toValue(chosen)));
    const access = computed(() => workspaces.value.find((workspace) => workspace.slug === slug.value) ?? null);

    return {
        slug,
        access,
        api: computed(() => workspaceApi(slug.value)),
        canAct: computed(() => access.value?.role === 'owner' || access.value?.role === 'member'),
        isOwner: computed(() => access.value?.role === 'owner'),
    };
}
