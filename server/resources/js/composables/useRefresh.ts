import { useQueryClient } from '@tanstack/vue-query';
import { useNotice } from './useNotice';
import { useWorkspace } from './useWorkspace';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';

export function useRefresh() {
    const { slug } = useWorkspace();
    const queryClient = useQueryClient();
    const { fail } = useNotice();
    const { t } = useText();

    async function refresh(...keys: string[]): Promise<void> {
        await Promise.all(keys.map((key) => queryClient.invalidateQueries({ queryKey: [slug.value, key] })));
    }

    async function attempt(action: () => Promise<unknown>): Promise<boolean> {
        try {
            await action();

            return true;
        } catch (error) {
            fail(failureText(error, t('form.failed')));

            return false;
        }
    }

    return { refresh, attempt };
}
