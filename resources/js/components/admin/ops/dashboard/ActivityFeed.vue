<script setup lang="ts">
/*
 * Dashboard activity feed: the latest audited events in the areas the viewer works in
 * (filtered server-side by App\Services\Reports\ActivityFeed).
 */
import { Link } from '@inertiajs/vue3';
import { Activity, ChevronRight } from '@lucide/vue';
import Panel from '@/components/admin/ops/Panel.vue';
import { useFormat } from '@/composables/useFormat';

export type ActivityItem = {
    id: number;
    action: string;
    summary: string;
    actor: string;
    subject: string | null;
    href: string | null;
    reason: string | null;
    created_at: string | null;
};

defineProps<{
    items: ActivityItem[];
    canViewAudit?: boolean;
}>();

const { dateTime, relative, zoneLabel } = useFormat();
</script>

<template>
    <Panel
        id="activity"
        title="Recent activity"
        description="Latest recorded actions in your areas of work."
    >
        <template v-if="canViewAudit" #actions>
            <Link
                href="/admin/audit"
                class="inline-flex items-center gap-1 text-sm font-medium text-muted-foreground hover:text-foreground"
                >Audit log <ChevronRight class="size-4" aria-hidden="true"
            /></Link>
        </template>
        <p
            v-if="!items.length"
            class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
        >
            No recorded activity in your areas yet.
        </p>
        <ol
            v-else
            class="grid gap-0.5 xl:grid-cols-2 xl:gap-x-4"
            aria-label="Recent activity"
        >
            <li v-for="item in items" :key="item.id">
                <component
                    :is="item.href ? Link : 'div'"
                    :href="item.href ?? undefined"
                    class="flex gap-3 rounded-lg px-2 py-2 text-sm"
                    :class="item.href ? 'hover:bg-muted/40' : ''"
                >
                    <span
                        class="mt-1 grid size-6 shrink-0 place-items-center rounded-full bg-primary/10 text-primary"
                        aria-hidden="true"
                    >
                        <Activity class="size-3.5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block">
                            <span class="font-medium">{{ item.summary }}</span>
                            <span
                                v-if="item.subject"
                                class="text-muted-foreground"
                            >
                                · {{ item.subject }}</span
                            >
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            {{ item.actor }}
                            <template v-if="item.created_at">
                                ·
                                <time
                                    :datetime="item.created_at"
                                    :title="`${dateTime(item.created_at)} ${zoneLabel()}`"
                                    >{{ relative(item.created_at) }}</time
                                >
                            </template>
                        </span>
                        <span
                            v-if="item.reason"
                            class="mt-0.5 block truncate text-xs text-muted-foreground italic"
                            :title="item.reason"
                            >“{{ item.reason }}”</span
                        >
                    </span>
                </component>
            </li>
        </ol>
    </Panel>
</template>
