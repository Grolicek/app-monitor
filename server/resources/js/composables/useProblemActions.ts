import { useMutation, useQueryClient } from '@tanstack/vue-query';
import type { ProblemAction, WorkspaceApi } from '@/api/endpoints';
import type { ProblemDetail } from '@/api/types';
import { useText } from '@/i18n';
import { useNotice } from './useNotice';
import { useWorkspace } from './useWorkspace';

interface ProblemChange {
    id: number;
    done: string;
    run: (api: WorkspaceApi) => Promise<ProblemDetail>;
}

export function useProblemActions() {
    const { slug, api } = useWorkspace();
    const { t } = useText();
    const { succeed, fail } = useNotice();
    const queryClient = useQueryClient();

    const change = useMutation({
        mutationFn: (request: ProblemChange) => request.run(api.value),
        onSuccess: async (problem, request) => {
            queryClient.setQueryData([slug.value, 'problem', request.id], problem);
            succeed(t(`problem.done.${request.done}`));
            await Promise.all([
                queryClient.invalidateQueries({ queryKey: [slug.value, 'problems'] }),
                queryClient.invalidateQueries({ queryKey: [slug.value, 'overview'] }),
            ]);
        },
        onError: () => fail(t('problem.actionFailed')),
    });

    async function start(request: ProblemChange): Promise<boolean> {
        try {
            await change.mutateAsync(request);

            return true;
        } catch {
            return false;
        }
    }

    return {
        isRunning: change.isPending,
        act: (id: number, action: ProblemAction) =>
            start({ id, done: action, run: (client) => client.act(id, action) }),
        mute: (id: number, minutes: number | null) =>
            start({ id, done: 'mute', run: (client) => client.mute(id, minutes) }),
        assign: (id: number, userId: number | null) =>
            start({ id, done: 'assign', run: (client) => client.assign(id, userId) }),
        comment: (id: number, text: string) =>
            start({ id, done: 'comment', run: (client) => client.comment(id, text) }),
    };
}
