<script setup lang="ts">
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import { workspaceApi } from '@/api/endpoints';
import QueryState from '@/components/ui/QueryState.vue';
import OwnNotificationsForm from './OwnNotificationsForm.vue';

const props = defineProps<{ workspace: { slug: string; name: string }; isNamed: boolean }>();
const queryClient = useQueryClient();
const queryKey = [props.workspace.slug, 'notifications-mine'];
const query = useQuery({
    queryKey,
    queryFn: ({ signal }) => workspaceApi(props.workspace.slug).ownNotifications(signal),
});
</script>

<template>
    <div>
        <h3 v-if="isNamed" class="mb-3 text-lg font-semibold">{{ workspace.name }}</h3>
        <QueryState :query="query">
            <template #default="{ data }">
                <OwnNotificationsForm
                    :settings="data"
                    :slug="workspace.slug"
                    @saved="queryClient.invalidateQueries({ queryKey: [workspace.slug] })"
                />
            </template>
        </QueryState>
    </div>
</template>
