<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Service } from '@/api/types';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import ServiceForm from './ServiceForm.vue';

const props = defineProps<{ services: Service[] }>();
const { t } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const edited = ref<Service | null>(null);
const isEditing = ref(false);
const isDeleting = ref(false);
const nameOf = computed(() => new Map(props.services.map((service) => [service.id, service.name])));

function edit(service: Service): void {
    edited.value = service;
    isEditing.value = true;
}

function askToDelete(): void {
    isEditing.value = false;
    isDeleting.value = true;
}

async function remove(): Promise<void> {
    if (edited.value === null) {
        return;
    }

    await api.value.deleteService(edited.value.id);
    await refresh('environment', 'overview');
    succeed(t('service.deleted'));
}

function needsOf(service: Service): string {
    return service.dependsOn
        .map((id) => nameOf.value.get(id) ?? '')
        .filter(Boolean)
        .join(', ');
}
</script>

<template>
    <div>
        <p v-if="services.length === 0" class="max-w-prose text-ink-2">{{ t('service.noneText') }}</p>
        <ul v-else>
            <li
                v-for="service in services"
                :key="service.id"
                class="flex items-center justify-between gap-6 border-b border-line py-2.5 first:pt-0"
            >
                <span class="flex min-w-0 gap-2.5">
                    <StatusMark :status="service.status" hide-label class="mt-1 self-start" />
                    <span class="min-w-0"
                        ><strong class="font-semibold">{{ service.name }}</strong
                        ><span v-if="service.dependsOn.length > 0" class="block text-sm text-ink-2">{{
                            t('service.needsList', { names: needsOf(service) })
                        }}</span></span
                    >
                </span>
                <button
                    type="button"
                    class="btn"
                    :aria-label="t('common.editThing', { thing: service.name })"
                    @click="edit(service)"
                >
                    {{ t('common.edit') }}
                </button>
            </li>
        </ul>
        <template v-if="edited">
            <AppDialog v-model:open="isEditing" :title="edited.name"
                ><ServiceForm
                    :key="edited.id"
                    :service="edited"
                    :others="services.filter((entry) => entry.id !== edited?.id)"
                    @saved="isEditing = false"
                    @remove="askToDelete"
            /></AppDialog>
            <ConfirmDialog
                v-model:open="isDeleting"
                :title="t('service.deleteQuestion', { name: edited.name })"
                :text="t('service.deleteText')"
                :action="t('service.delete')"
                :run="remove"
            />
        </template>
    </div>
</template>
