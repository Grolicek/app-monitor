<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { nextTick } from 'vue';
import FieldError from '@/components/ui/FieldError.vue';
import { useText } from '@/i18n';
import type { GroupRole } from '@/lib/systemSections';

const props = defineProps<{ id: string; label: string; hint?: string; error?: string }>();
const entries = defineModel<GroupRole[]>({ required: true });
const { t } = useText();

async function add(): Promise<void> {
    entries.value = [...entries.value, { group: '', role: 'viewer' }];
    await nextTick();
    document.getElementById(`${props.id}-${entries.value.length - 1}`)?.focus();
}

function remove(index: number): void {
    entries.value = entries.value.filter((_, position) => position !== index);
    document.getElementById(`${props.id}-add`)?.focus();
}
</script>

<template>
    <fieldset :id="id" tabindex="-1">
        <legend class="font-medium">{{ label }}</legend>
        <p v-if="hint" class="max-w-prose text-sm text-ink-2">{{ hint }}</p>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <ul v-if="entries.length > 0" class="mt-2 space-y-2">
            <li v-for="(entry, index) in entries" :key="index" class="flex max-w-2xl flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-72">
                    <label :for="`${id}-${index}`" class="text-sm text-ink-2">{{
                        t('system.groupNumber', { n: index + 1 })
                    }}</label>
                    <input
                        :id="`${id}-${index}`"
                        v-model="entry.group"
                        class="control"
                        autocomplete="off"
                        spellcheck="false"
                    />
                </div>
                <div class="w-36">
                    <label :for="`${id}-${index}-role`" class="text-sm text-ink-2">{{ t('member.roleName') }}</label>
                    <select :id="`${id}-${index}-role`" v-model="entry.role" class="control">
                        <option v-for="role in ['viewer', 'member', 'owner']" :key="role" :value="role">
                            {{ t(`role.${role}`) }}
                        </option>
                    </select>
                </div>
                <button
                    type="button"
                    class="btn btn-quiet btn-icon"
                    :aria-label="t('system.groupRemove', { n: index + 1 })"
                    @click="remove(index)"
                >
                    <X :size="17" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <button :id="`${id}-add`" type="button" class="btn mt-3" @click="add">
            <Plus :size="16" aria-hidden="true" />{{ t('system.groupAdd') }}
        </button>
    </fieldset>
</template>
