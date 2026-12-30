<script setup lang="ts">
import LanguageList from '@/components/settings/LanguageList.vue';
import FormSection from '@/components/ui/FormSection.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import { useLanguage } from '@/composables/useLanguage';
import { useText } from '@/i18n';

const { t } = useText();
const { locale, pending, choose } = useLanguage();
</script>

<template>
    <PageFrame :title="t('section.account-language')" :text="t('language.text')">
        <div class="card">
            <FormSection :title="t('language.title')" :text="t('language.listText')">
                <LanguageList :current="locale" :pending="pending" @choose="choose" />
            </FormSection>
            <FormSection :title="t('language.messages')">
                <p class="max-w-prose text-ink-2">{{ t('language.messagesText') }}</p>
            </FormSection>
        </div>
    </PageFrame>
</template>
