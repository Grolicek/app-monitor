import { computed, ref } from 'vue';
import { account } from '@/api/endpoints';
import type { Session } from '@/api/types';
import { setLocale } from '@/i18n';
import { isLocale } from '@/i18n/languages';
import { readStored } from '@/lib/storage';

const session = ref<Session | null>(null);

function injectedProductName(): string {
    return document.getElementById('app')?.dataset.product ?? '';
}

export async function loadSession(): Promise<Session> {
    const answer = await account.session();
    session.value = answer;

    if (answer.user !== null && isLocale(answer.user.locale)) {
        await setLocale(answer.user.locale);
    }

    return answer;
}

export function forgetUser(): void {
    if (session.value !== null) {
        session.value = { ...session.value, user: null, workspaces: [] };
    }
}

export function currentSession(): Session | null {
    return session.value;
}

export const LAST_WORKSPACE_KEY = 'workspace';

export function homeWorkspace(): string | null {
    const workspaces = session.value?.workspaces ?? [];
    const last = readStored(LAST_WORKSPACE_KEY);
    const remembered = workspaces.find((workspace) => workspace.slug === last);

    return (remembered ?? workspaces[0])?.slug ?? null;
}

export function useSession() {
    return {
        session,
        user: computed(() => session.value?.user ?? null),
        workspaces: computed(() => session.value?.workspaces ?? []),
        mailEnabled: computed(() => session.value?.mailEnabled ?? false),
        productName: computed(() => session.value?.product.name ?? injectedProductName()),
    };
}
