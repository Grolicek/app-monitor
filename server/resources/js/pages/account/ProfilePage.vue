<script setup lang="ts">
import EmailStatus from '@/components/settings/EmailStatus.vue';
import ProfileForm from '@/components/settings/ProfileForm.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import { useText } from '@/i18n';

const { t } = useText();
</script>

<template>
    <PageFrame :title="t('section.account')" :text="t('account.profileText')">
        <EmailStatus />
        <ProfileForm />
    </PageFrame>
</template>
