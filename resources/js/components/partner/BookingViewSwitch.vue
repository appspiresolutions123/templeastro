<script setup lang="ts">
/*
 * Switch between the bookings list and the booking calendar. Both are plain links, so the choice
 * is shareable and the browser back button works.
 */
import { Link } from '@inertiajs/vue3';
import { CalendarDays, List } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

defineProps<{ active: 'list' | 'calendar' }>();

const { t } = useTrans();
</script>

<template>
    <nav
        :aria-label="t('Bookings view')"
        class="inline-flex rounded-xl border border-border bg-card/70 p-1"
    >
        <Link
            href="/partner/bookings"
            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :class="
                active === 'list'
                    ? 'bg-primary/20 text-foreground ring-1 ring-primary/40'
                    : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
            "
            :aria-current="active === 'list' ? 'page' : undefined"
        >
            <List class="size-4" aria-hidden="true" />
            {{ t('List') }}
        </Link>
        <Link
            href="/partner/calendar"
            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :class="
                active === 'calendar'
                    ? 'bg-primary/20 text-foreground ring-1 ring-primary/40'
                    : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
            "
            :aria-current="active === 'calendar' ? 'page' : undefined"
        >
            <CalendarDays class="size-4" aria-hidden="true" />
            {{ t('Calendar') }}
        </Link>
    </nav>
</template>
