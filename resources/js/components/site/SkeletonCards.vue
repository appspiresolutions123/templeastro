<script setup lang="ts">
withDefaults(defineProps<{ count?: number; label?: string }>(), {
    count: 6,
    label: 'Loading',
});
</script>

<template>
    <div
        class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"
        role="status"
        :aria-label="label"
        aria-busy="true"
    >
        <div
            v-for="n in count"
            :key="n"
            class="animate-pulse rounded-2xl border border-border bg-card p-5"
        >
            <div class="mb-4 h-32 rounded-xl bg-muted" />
            <div class="mb-2 h-4 w-3/4 rounded bg-muted" />
            <div class="mb-4 h-3 w-1/2 rounded bg-muted" />
            <div class="h-9 w-full rounded-lg bg-muted" />
        </div>
    </div>
</template>
