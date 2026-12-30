<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query';
import { Check } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { DirectoryPerson } from '@/api/types';
import FieldError from '@/components/ui/FieldError.vue';
import PersonMark from '@/components/ui/PersonMark.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { useDebounced } from '@/composables/useDebounced';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';

const MINIMUM = 2;
defineProps<{ id: string; error?: string }>();
const chosen = defineModel<DirectoryPerson | null>({ required: true });
const { t } = useText();
const { slug, api } = useWorkspace();
const term = ref('');
const settled = useDebounced(term, 300);
const people = useQuery({
    queryKey: computed(() => [slug.value, 'directory', settled.value]),
    queryFn: ({ signal }) => api.value.directoryPeople(settled.value, signal),
    enabled: computed(() => settled.value.length >= MINIMUM),
    retry: false,
});
</script>

<template>
    <div>
        <label :for="id" class="font-medium">{{ t('directory.find') }}</label>
        <p :id="`${id}-hint`" class="text-sm text-ink-2">{{ t('directory.findHint') }}</p>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <input
            :id="id"
            v-model="term"
            type="search"
            class="control mt-1.5 max-w-md"
            autocomplete="off"
            spellcheck="false"
            :aria-describedby="`${id}-hint`"
            :aria-invalid="error ? true : undefined"
        />
        <div v-if="settled.length >= MINIMUM" class="mt-3 max-w-md" aria-live="polite">
            <p v-if="people.error.value" class="text-critical">
                {{ failureText(people.error.value, t('directory.unreachable')) }}
            </p>
            <SkeletonBlock v-else-if="people.data.value === undefined" shape="text" />
            <p v-else-if="people.data.value.length === 0" class="text-ink-2">
                {{ t('directory.nobody', { term: settled }) }}
            </p>
            <ul v-else class="choices max-h-72">
                <li v-for="person in people.data.value" :key="person.username">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 border-b border-line px-3 py-2.5 text-left hover:bg-sunken disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="person.isMember"
                        :aria-pressed="chosen?.username === person.username"
                        @click="chosen = person"
                    >
                        <PersonMark :name="person.name" size="small" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ person.name }}</span>
                            <span class="block truncate text-sm text-ink-2">{{ person.email || person.username }}</span>
                        </span>
                        <span v-if="person.isMember" class="badge">{{ t('directory.isMember') }}</span>
                        <Check
                            v-else-if="chosen?.username === person.username"
                            :size="17"
                            aria-hidden="true"
                            class="text-accent-ink"
                        />
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
