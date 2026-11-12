<script setup lang="ts">
/*
 * Compact list of booking rows for dashboard queues.
 */
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import type { BookingRow } from '@/types/admin';

withDefaults(
    defineProps<{
        rows: BookingRow[];
        empty?: string;
        timeField?:
            | 'due_at'
            | 'scheduled_start'
            | 'submitted_at'
            | 'updated_at';
    }>(),
    {
        empty: 'Nothing waiting.',
        timeField: 'due_at',
    },
);

const { appointment, relative } = useFormat();

const timeLabels: Record<string, string> = {
    due_at: 'Due',
    scheduled_start: 'Starts',
    submitted_at: 'Submitted',
    updated_at: 'Updated',
};
</script>

<template>
    <p
        v-if="!rows.length"
        class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
    >
        {{ empty }}
    </p>
    <ul v-else class="divide-y divide-border/70">
        <li v-for="row in rows" :key="row.id">
            <Link
                :href="`/admin/bookings/${row.id}`"
                class="group flex min-h-14 items-center gap-3 rounded-lg px-2 py-2.5 transition hover:bg-muted/40 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span
                            class="font-mono text-xs font-semibold tracking-wide"
                            >{{ row.reference }}</span
                        >
                        <StatusBadge
                            :tone="row.tone"
                            :label="row.status_label"
                        />
                        <span
                            v-if="row.is_overdue"
                            class="rounded bg-vermilion/15 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-vermilion uppercase"
                            >Overdue</span
                        >
                    </div>
                    <p class="mt-1 truncate text-sm">{{ row.service }}</p>
                    <p class="truncate text-xs text-muted-foreground">
                        {{ row.customer
                        }}<template v-if="row.city"> · {{ row.city }}</template
                        ><template v-if="row.provider">
                            · {{ row.provider }}</template
                        >
                        ·
                        {{
                            row.operator
                                ? `Assigned to ${row.operator}`
                                : 'Unassigned'
                        }}
                    </p>
                </div>
                <div class="hidden shrink-0 text-right text-xs sm:block">
                    <template v-if="row[timeField]">
                        <p class="text-muted-foreground">
                            {{ timeLabels[timeField] }}
                        </p>
                        <p
                            class="font-medium"
                            :class="row.is_overdue ? 'text-vermilion' : ''"
                        >
                            {{ relative(row[timeField]) }}
                        </p>
                        <p class="text-muted-foreground">
                            {{ appointment(row[timeField], row.timezone) }}
                        </p>
                    </template>
                </div>
                <ChevronRight
                    class="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5"
                    aria-hidden="true"
                />
            </Link>
        </li>
    </ul>
</template>
