<script setup lang="ts">
import { useTrans } from '@/composables/useTrans';
import type { QuoteSummary } from '@/types/domain';

defineProps<{ quote: QuoteSummary }>();

const { t } = useTrans();
</script>

<template>
    <dl
        class="divide-y divide-border rounded-xl border border-border bg-background/50 text-sm"
    >
        <div
            v-for="line in quote.lines"
            :key="line.label"
            class="flex items-center justify-between gap-4 px-4 py-2.5"
        >
            <dt class="text-muted-foreground">{{ t(line.label) }}</dt>
            <dd class="font-medium tabular-nums">{{ line.formatted }}</dd>
        </div>
        <div class="flex items-center justify-between gap-4 px-4 py-3">
            <dt class="font-semibold">{{ t('Total') }}</dt>
            <dd class="text-lg font-bold tabular-nums">{{ quote.total }}</dd>
        </div>
    </dl>
</template>
