<script setup lang="ts">
/*
 * Switches every admin table between comfortable and compact rows.
 */
import { Rows3, Rows4 } from '@lucide/vue';
import { tableDensity } from '@/components/admin/list/density';

const toggle = () =>
    (tableDensity.value =
        tableDensity.value === 'compact' ? 'comfortable' : 'compact');
</script>

<template>
    <button
        type="button"
        class="hidden size-9 shrink-0 place-items-center rounded-lg border border-input bg-input/30 text-muted-foreground transition hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none md:grid"
        :aria-label="
            tableDensity === 'compact'
                ? 'Use comfortable rows'
                : 'Use compact rows'
        "
        :title="
            tableDensity === 'compact' ? 'Comfortable rows' : 'Compact rows'
        "
        @click="toggle"
    >
        <Rows3 v-if="tableDensity === 'compact'" class="size-4" />
        <Rows4 v-else class="size-4" />
    </button>
</template>
