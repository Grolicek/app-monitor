<script setup lang="ts">
import type { Member } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { stateOf } from '@/lib/people';

defineProps<{ member: Member }>();
const { t } = useText();
const { user } = useSession();
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1.5">
        <span v-if="member.user.id === user?.id" class="badge">{{ t('member.you') }}</span>
        <span v-if="member.isAdministrator" class="badge">{{ t('member.administrator') }}</span>
        <span v-if="stateOf(member) === 'blocked'" class="badge" data-tone="critical">{{ t('member.blocked') }}</span>
        <span v-else-if="stateOf(member) === 'invited'" class="badge" data-tone="accent">{{
            t('member.invited')
        }}</span>
    </span>
</template>
