<script setup lang="ts">
import { usePartner } from '@/components/partner/usePartner';
import StatusBadge from '@/components/site/StatusBadge.vue';
import type { SubmissionStatus } from '@/types/partner';

defineProps<{ status: SubmissionStatus }>();

const { submissionLabel, submissionTone } = usePartner();
</script>

<template>
    <StatusBadge
        :tone="submissionTone(status)"
        :label="submissionLabel(status)"
    />
</template>
