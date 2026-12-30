<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import type { AccountSource, DirectoryPerson, Role } from '@/api/types';
import AccessFields from '@/components/users/AccessFields.vue';
import DirectorySearch from '@/components/users/DirectorySearch.vue';
import NotificationFields from '@/components/users/NotificationFields.vue';
import SourceChoice from '@/components/users/SourceChoice.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { accessOf, NO_NOTIFICATIONS } from '@/lib/access';
import { emailProblem, missing } from '@/lib/rules';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { session, mailEnabled } = useSession();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const invitation = ref<{ id: number; name: string; url: string } | null>(null);
const available = computed<AccountSource[]>(() => {
    const found: AccountSource[] = ['local'];

    if (session.value?.signIn.directory.enabled === true) {
        found.push('directory');
    }

    if (session.value?.oidc.enabled === true) {
        found.push('sso');
    }

    return found;
});
const users = computed(() => ({ name: 'users', params: { workspace: slug.value } }));

const form = useForm({
    values: {
        source: (available.value.includes('directory') ? 'directory' : 'local') as AccountSource,
        person: null as DirectoryPerson | null,
        name: '',
        email: '',
        role: 'member' as Role,
        projectIds: null as number[] | null,
        notifications: NO_NOTIFICATIONS,
    },
    rules: {
        username: (values) => (values.source === 'directory' && values.person === null ? t('directory.missing') : null),
        name: (values) => (values.source === 'directory' ? null : missing(values.name, t('field.missingName'))),
        email: (values) =>
            values.source === 'directory'
                ? null
                : emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
    },
    save: async (values) => {
        const person =
            values.source === 'directory' && values.person !== null
                ? { name: values.person.name, email: values.person.email, username: values.person.username }
                : { name: values.name.trim(), email: values.email.trim() };
        const member = await api.value.createMember({ ...person, source: values.source, ...accessOf(values) });
        await refresh('members');

        if (member.inviteUrl !== null) {
            invitation.value = { id: member.id, name: member.user.name, url: member.inviteUrl };

            return;
        }

        succeed(
            member.isPending !== true
                ? t('member.added', { name: member.user.name })
                : member.isMailed
                  ? t('member.mailed', { email: member.user.email })
                  : t('member.waiting', { name: member.user.name }),
        );
        await router.push({ name: 'user', params: { workspace: slug.value, member: member.id } });
    },
});
const action = computed(() => {
    if (form.values.source === 'directory') {
        return t('member.add');
    }

    return t(mailEnabled.value ? 'member.create' : 'member.createLink');
});
</script>

<template>
    <PageFrame
        :title="invitation ? t('member.linkTitle', { name: invitation.name }) : t('member.add')"
        :crumbs="[{ label: t('nav.users'), to: users }]"
    >
        <section v-if="invitation" class="card p-5 md:p-6">
            <CopyValue :label="t('member.link')" :value="invitation.url" />
            <p class="mt-3 max-w-prose text-ink-2">{{ t('member.linkText') }}</p>
            <div class="mt-6 flex flex-wrap gap-3">
                <RouterLink
                    :to="{ name: 'user', params: { workspace: slug, member: invitation.id } }"
                    class="btn btn-primary"
                    >{{ t('member.openPerson') }}</RouterLink
                >
                <RouterLink :to="users" class="btn">{{ t('member.backToAll') }}</RouterLink>
            </div>
        </section>
        <FormShell v-else :form="form" :action="action" is-page>
            <FormSection v-if="available.length > 1" :title="t('source.title')" :text="t('source.text')">
                <SourceChoice
                    :id="fieldId(form.id, 'source')"
                    v-model="form.values.source"
                    :available="available"
                    :error="form.errors.source"
                />
            </FormSection>
            <FormSection :title="t('member.person')" :text="t('member.newPersonText')">
                <DirectorySearch
                    v-if="form.values.source === 'directory'"
                    :id="fieldId(form.id, 'username')"
                    v-model="form.values.person"
                    :error="form.errors.username"
                />
                <template v-else>
                    <TextField
                        :id="fieldId(form.id, 'name')"
                        v-model="form.values.name"
                        :label="t('field.name')"
                        autocomplete="off"
                        :error="form.errors.name"
                    />
                    <TextField
                        :id="fieldId(form.id, 'email')"
                        v-model="form.values.email"
                        :label="t('field.email')"
                        type="email"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                        :error="form.errors.email"
                    />
                </template>
            </FormSection>
            <AccessFields
                v-model:role="form.values.role"
                v-model:project-ids="form.values.projectIds"
                :form-id="form.id"
                :errors="form.errors"
            />
            <FormSection :title="t('personal.title')" :text="t('personal.forUserText')">
                <NotificationFields
                    v-model="form.values.notifications"
                    :label="t('personal.enabledFor')"
                    :enabled-id="fieldId(form.id, 'notifications.isEnabled')"
                    :severity-id="fieldId(form.id, 'notifications.minimumSeverity')"
                    :projects-id="fieldId(form.id, 'notifications.projectIds')"
                    :projects-error="form.errors['notifications.projectIds']"
                    :only="form.values.role === 'owner' ? null : form.values.projectIds"
                />
            </FormSection>
        </FormShell>
    </PageFrame>
</template>
