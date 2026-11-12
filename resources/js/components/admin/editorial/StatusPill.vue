<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '@/components/site/StatusBadge.vue';

const props = defineProps<{ status: string; label?: string }>();

const tones: Record<string, string> = {
    draft: 'muted',
    in_review: 'action',
    returned: 'warning',
    approved: 'info',
    scheduled: 'info',
    published: 'success',
    archived: 'muted',
    superseded: 'muted',
    staged: 'info',
    rejected: 'danger',
    discarded: 'muted',
    pending: 'action',
    active: 'success',
    expired: 'warning',
    revoked: 'danger',
    clean: 'success',
};

const text = computed(
    () =>
        props.label ??
        props.status.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()),
);
</script>

<template>
    <StatusBadge :tone="tones[status] ?? 'info'" :label="text" />
</template>
