<script setup lang="ts">
/*
 * Placeholder rows shown while a partner list reloads after a filter change.
 */
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/composables/useTrans';

withDefaults(defineProps<{ rows?: number }>(), { rows: 4 });

const { t } = useTrans();
</script>

<template>
    <div
        class="grid gap-3"
        role="status"
        aria-live="polite"
        :aria-label="t('Loading')"
    >
        <div
            v-for="row in rows"
            :key="row"
            class="flex items-center gap-4 rounded-2xl border border-border bg-card p-4"
        >
            <Skeleton class="size-12 shrink-0 rounded-xl" />
            <div class="grid flex-1 gap-2">
                <Skeleton class="h-4 w-1/2" />
                <Skeleton class="h-3 w-1/3" />
            </div>
            <Skeleton class="hidden h-6 w-20 rounded-full sm:block" />
        </div>
    </div>
</template>
