<script setup lang="ts">
import FactList from '@/components/ui/FactList.vue';
import FormSection from '@/components/ui/FormSection.vue';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { placeAfter } from '@/lib/setupSteps';

const { t } = useText();
const { user } = useSession();
</script>

<template>
    <section class="card">
        <FormSection :title="t('setup.you')" :text="t('setup.youText')">
            <FactList
                is-bare
                :facts="[
                    { label: t('field.name'), value: user?.name },
                    { label: t('field.email'), value: user?.email },
                    { label: t('source.title'), value: t(`source.${user?.source ?? 'local'}`) },
                ]"
            />
            <RouterLink :to="{ name: 'account-security' }" class="link">{{ t('setup.protect') }}</RouterLink>
        </FormSection>
        <div class="form-actions border-t border-line px-5 py-3.5 md:px-6">
            <RouterLink :to="placeAfter('administrator')" class="btn btn-primary">{{ t('setup.continue') }}</RouterLink>
        </div>
    </section>
</template>
