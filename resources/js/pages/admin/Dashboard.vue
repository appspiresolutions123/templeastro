<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlarmClock,
    BadgeIndianRupee,
    BellOff,
    CalendarClock,
    CalendarX2,
    CheckCircle2,
    ChevronRight,
    ClipboardCheck,
    FilePen,
    Inbox,
    LifeBuoy,
    RefreshCw,
    ShieldAlert,
    TriangleAlert,
    UserCheck,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActivityFeed from '@/components/admin/ops/dashboard/ActivityFeed.vue';
import type { ActivityItem } from '@/components/admin/ops/dashboard/ActivityFeed.vue';
import BookingQueueList from '@/components/admin/ops/dashboard/BookingQueueList.vue';
import TrendBars from '@/components/admin/ops/dashboard/TrendBars.vue';
import type {
    DashboardBookings,
    DashboardCases,
    DashboardEditorial,
    DashboardNotifications,
    DashboardPanchangam,
    DashboardPartnerChanges,
    DashboardProviders,
    DashboardRefunds,
} from '@/components/admin/ops/dashboard/types';
import Panel from '@/components/admin/ops/Panel.vue';
import StatTile from '@/components/admin/StatTile.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';

const props = defineProps<{
    greeting: { name: string; roles: string[] };
    generatedAt: string;
    bookings: DashboardBookings | null;
    refunds: DashboardRefunds | null;
    cases: DashboardCases | null;
    notifications: DashboardNotifications | null;
    panchangam: DashboardPanchangam | null;
    providers: DashboardProviders | null;
    editorial: DashboardEditorial | null;
    partnerChanges: DashboardPartnerChanges | null;
    activity?: ActivityItem[];
    canViewAudit?: boolean;
}>();

const { date, dateTime, relative, zoneLabel } = useFormat();

const salutation = computed(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-IN', {
            hour: 'numeric',
            hour12: false,
            timeZone: 'Asia/Kolkata',
        }).format(new Date(props.generatedAt)),
    );

    return hour < 12
        ? 'Good morning'
        : hour < 17
          ? 'Good afternoon'
          : 'Good evening';
});

const firstName = computed(
    () =>
        props.greeting.name
            .split(' ')
            .filter((part) => !part.endsWith('.'))[0] ?? props.greeting.name,
);

const hasAnything = computed(
    () =>
        props.bookings ||
        props.refunds ||
        props.cases ||
        props.notifications ||
        props.panchangam ||
        props.providers ||
        props.editorial ||
        props.partnerChanges,
);

const statusTone = (status: string) =>
    status === 'returned'
        ? 'warning'
        : status === 'scheduled'
          ? 'info'
          : 'muted';

const page = usePage();
const can = (permission: string) =>
    (page.props.auth?.user?.permissions ?? []).includes(permission);

type Tile = {
    key: string;
    label: string;
    value: number;
    hint: string;
    clear: string;
    icon: Component;
    tone: 'blue' | 'gold' | 'red' | 'green';
    href?: string;
};

/**
 * Key numbers. Tiles with work waiting are shown first as cards; queues that are
 * empty collapse into a single "all clear" line so the page leads with what needs action.
 */
const tiles = computed<Tile[]>(() => {
    const list: Tile[] = [];
    const b = props.bookings;

    if (b) {
        list.push(
            {
                key: 'new',
                label: 'New requests to review',
                value: b.new.count,
                hint: b.new.overdue
                    ? `${b.new.overdue} past the 24-hour target`
                    : `${b.new.unassigned} unassigned`,
                clear: 'No new requests',
                icon: Inbox,
                tone: b.new.overdue ? 'red' : 'blue',
                href: '/admin/bookings?group=new',
            },
            {
                key: 'exceptions',
                label: 'Booking exceptions',
                value: b.exceptions.count,
                hint: `${b.exceptions.paid_needs_resolution} paid – needs resolution`,
                clear: 'No exceptions',
                icon: TriangleAlert,
                tone: 'red',
                href: '/admin/bookings?group=exceptions',
            },
            {
                key: 'offers',
                label: 'Offers expiring in 24 h',
                value: b.offers_expiring.count,
                hint: `${b.awaiting_payment} awaiting payment`,
                clear: 'No offers expiring',
                icon: AlarmClock,
                tone: 'gold',
                href: '/admin/bookings?group=offers',
            },
            {
                key: 'upcoming',
                label: 'Appointments in 48 h',
                value: b.upcoming.count,
                hint: 'Confirmed and in progress',
                clear: 'No appointments in 48 h',
                icon: CalendarClock,
                tone: 'green',
                href: '/admin/bookings?group=upcoming',
            },
        );
    }

    if (props.cases) {
        list.push({
            key: 'cases',
            label: 'Open urgent cases',
            value: props.cases.count,
            hint: `${props.cases.rows.filter((c) => c.is_overdue).length} overdue`,
            clear: 'No urgent cases',
            icon: LifeBuoy,
            tone: 'red',
            href: '/admin/support?priority=urgent',
        });
    }

    if (props.refunds) {
        list.push({
            key: 'refunds',
            label: 'Refunds awaiting approval',
            value: props.refunds.count + props.refunds.failed,
            hint: props.refunds.failed
                ? `${props.refunds.failed} failed – retry`
                : `${props.refunds.total} requested`,
            clear: 'No refunds waiting',
            icon: BadgeIndianRupee,
            tone: 'gold',
            href: props.refunds.count
                ? '/admin/refunds?status=requested'
                : '/admin/refunds?status=failed',
        });
    }

    if (props.partnerChanges) {
        list.push({
            key: 'partner',
            label: 'Partner changes to approve',
            value: props.partnerChanges.count,
            hint: waitingLabel(props.partnerChanges.oldest_hours),
            clear: 'No partner changes',
            icon: FilePen,
            tone: 'gold',
            href: '/admin/partner-changes?status=pending',
        });
    }

    if (props.notifications) {
        list.push({
            key: 'notifications',
            label: 'Failed notifications',
            value: props.notifications.count,
            hint: 'Booking state is unaffected',
            clear: 'All notices delivered',
            icon: BellOff,
            tone: 'red',
            href: can('messages.view')
                ? '/admin/outbox?status=failed'
                : undefined,
        });
    }

    if (props.providers) {
        list.push({
            key: 'providers',
            label: 'Verification expiring',
            value: props.providers.count,
            hint: 'Within 30 days or expired',
            clear: 'No verifications expiring',
            icon: UserCheck,
            tone: 'gold',
            href: '/admin/providers?verification=expiring',
        });
    }

    if (props.panchangam) {
        list.push({
            key: 'panchangam',
            label: 'Missing Panchangam days',
            value: props.panchangam.cities.reduce(
                (sum, city) => sum + city.missing,
                0,
            ),
            hint: `Across ${props.panchangam.cities.length} ${props.panchangam.cities.length === 1 ? 'city' : 'cities'}, next 30 days`,
            clear: 'Panchangam complete for 30 days',
            icon: CalendarX2,
            tone: 'gold',
            href:
                can('content.panchangam') || can('content.edit')
                    ? '/admin/panchangam'
                    : undefined,
        });
    }

    return list;
});

const attention = computed(() => tiles.value.filter((tile) => tile.value > 0));
const allClear = computed(() => tiles.value.filter((tile) => !tile.value));

const refreshing = ref(false);
const refresh = () =>
    router.reload({
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });

const waitingLabel = (hours: number | null) =>
    hours === null
        ? 'Nothing waiting'
        : hours < 24
          ? `Oldest waiting ${hours} h`
          : `Oldest waiting ${Math.floor(hours / 24)} d`;
</script>

<template>
    <Head title="Dashboard" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
        <AdminPageHeader
            :title="`${salutation}, ${firstName}`"
            description="What needs your attention, most urgent first."
        >
            <template #actions>
                <span class="text-xs text-muted-foreground"
                    >Updated {{ dateTime(generatedAt) }} {{ zoneLabel() }}</span
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-4"
                        :class="refreshing ? 'animate-spin' : ''"
                        aria-hidden="true"
                    />
                    Refresh
                </Button>
            </template>
        </AdminPageHeader>

        <section
            v-if="attention.length"
            aria-label="Needs attention"
            class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
        >
            <StatTile
                v-for="tile in attention"
                :key="tile.key"
                :label="tile.label"
                :value="tile.value"
                :hint="tile.hint"
                :icon="tile.icon"
                :tone="tile.tone"
                :href="tile.href"
            />
        </section>

        <section
            v-if="allClear.length"
            aria-label="All clear"
            class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-success/20 bg-success/5 px-4 py-2.5 text-sm"
        >
            <span class="font-medium text-success">All clear</span>
            <span
                v-for="tile in allClear"
                :key="tile.key"
                class="inline-flex items-center gap-1.5 text-muted-foreground"
            >
                <CheckCircle2
                    class="size-3.5 text-success"
                    aria-hidden="true"
                />{{ tile.clear }}
            </span>
        </section>

        <div v-if="bookings" class="grid gap-6 xl:grid-cols-3">
            <Panel
                id="new-requests"
                class="xl:col-span-2"
                title="New requests awaiting review"
                description="Target: first review within 24 staffed hours of submission."
            >
                <template #actions>
                    <Link
                        href="/admin/bookings?group=new"
                        class="inline-flex min-h-9 items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >
                        Open queue
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                </template>
                <BookingQueueList
                    :rows="bookings.new.rows"
                    time-field="due_at"
                    empty="No new requests are waiting. Nice work."
                />
            </Panel>

            <Panel
                id="trend"
                title="Requests received"
                description="Submitted per day (IST)."
            >
                <TrendBars
                    :points="bookings.trend"
                    label="Booking requests per day"
                />
                <p
                    v-if="bookings.awaiting_clarification"
                    class="mt-3 text-xs text-muted-foreground"
                >
                    {{ bookings.awaiting_clarification }} request(s) are waiting
                    on devotees for clarification.
                </p>
            </Panel>

            <Panel
                v-if="bookings.upcoming.rows.length"
                id="upcoming"
                title="Appointments in the next 48 hours"
                description="Check provider acknowledgement, meeting links and preparation."
            >
                <BookingQueueList
                    :rows="bookings.upcoming.rows"
                    time-field="scheduled_start"
                    empty="No appointments in the next 48 hours."
                />
            </Panel>

            <Panel
                v-if="bookings.offers_expiring.rows.length"
                id="offers"
                title="Offers expiring within 24 hours"
                description="Unpaid offers lapse without any charge."
            >
                <BookingQueueList
                    :rows="bookings.offers_expiring.rows"
                    time-field="due_at"
                    empty="No offers are about to expire."
                />
            </Panel>

            <Panel
                v-if="bookings.exceptions.rows.length"
                id="exceptions"
                title="Payment and fulfilment exceptions"
                description="Paid – needs resolution, no-shows and fulfilment investigations."
            >
                <BookingQueueList
                    :rows="bookings.exceptions.rows"
                    time-field="updated_at"
                    empty="No open exceptions."
                />
            </Panel>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <Panel
                v-if="refunds?.rows.length"
                id="refunds"
                title="Refunds awaiting approval"
                description="Requester and approver must be different people."
            >
                <template #actions>
                    <Link
                        href="/admin/refunds?status=requested"
                        class="inline-flex min-h-9 items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >
                        All refunds
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                </template>
                <p
                    v-if="!refunds.rows.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    Nothing waiting for approval.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li v-for="refund in refunds.rows" :key="refund.id">
                        <Link
                            :href="`/admin/refunds/${refund.id}`"
                            class="flex min-h-14 items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/40"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="text-sm">
                                    <span
                                        class="font-mono text-xs font-semibold"
                                        >{{ refund.reference }}</span
                                    >
                                    <span class="text-muted-foreground">
                                        · {{ refund.booking_reference }}</span
                                    >
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ refund.reason.replaceAll('_', ' ') }} ·
                                    requested by {{ refund.requested_by }}
                                    {{ relative(refund.created_at) }}
                                </p>
                            </div>
                            <span class="font-semibold tabular-nums">{{
                                refund.amount
                            }}</span>
                        </Link>
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="cases?.rows.length"
                id="cases"
                title="Open urgent cases"
                description="Prioritise immediately during published support hours."
            >
                <template #actions>
                    <Link
                        href="/admin/support?priority=urgent"
                        class="inline-flex min-h-9 items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >
                        Support queue
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                </template>
                <p
                    v-if="!cases.rows.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No urgent cases are open.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li v-for="item in cases.rows" :key="item.id">
                        <Link
                            :href="`/admin/support/${item.id}`"
                            class="flex min-h-14 items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/40"
                        >
                            <div class="min-w-0 flex-1">
                                <p
                                    class="flex flex-wrap items-center gap-2 text-sm"
                                >
                                    <span
                                        class="font-mono text-xs font-semibold"
                                        >{{ item.reference }}</span
                                    >
                                    <StatusBadge
                                        :tone="
                                            item.status === 'open'
                                                ? 'danger'
                                                : 'info'
                                        "
                                        :label="item.status_label"
                                    />
                                </p>
                                <p class="mt-0.5 truncate text-sm">
                                    {{ item.subject }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ item.category
                                    }}<template v-if="item.booking_reference">
                                        · {{ item.booking_reference }}</template
                                    >
                                    ·
                                    {{ item.assignee ?? 'Unassigned' }}
                                </p>
                            </div>
                            <span
                                v-if="item.due_at"
                                class="shrink-0 text-right text-xs"
                                :class="
                                    item.is_overdue
                                        ? 'font-semibold text-vermilion'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ item.is_overdue ? 'Overdue' : 'Due'
                                }}<br />{{ relative(item.due_at) }}
                            </span>
                        </Link>
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="notifications?.rows.length"
                id="notifications"
                title="Failed notifications"
                description="Delivery failed after retries. The account remains authoritative; contact the devotee if needed."
            >
                <p
                    v-if="!notifications.rows.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    All recent notices were delivered.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="log in notifications.rows"
                        :key="log.id"
                        class="flex items-start gap-3 px-2 py-2.5"
                    >
                        <ShieldAlert
                            class="mt-0.5 size-4 shrink-0 text-vermilion"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1 text-sm">
                            <p>
                                <span class="font-medium">{{
                                    log.template.replaceAll('_', ' ')
                                }}</span>
                                <span class="text-muted-foreground">
                                    to {{ log.destination }} ·
                                    {{ log.attempts }} attempt(s)</span
                                >
                            </p>
                            <p
                                v-if="log.last_error"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ log.last_error }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ dateTime(log.created_at) }} {{ zoneLabel() }}
                            </p>
                        </div>
                        <Link
                            v-if="log.booking_id"
                            :href="`/admin/bookings/${log.booking_id}#notifications`"
                            class="inline-flex min-h-9 shrink-0 items-center font-mono text-xs font-semibold text-primary hover:underline"
                        >
                            {{ log.booking_reference }}
                        </Link>
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="panchangam?.cities.length"
                id="panchangam"
                title="Missing Panchangam days"
                description="Supported cities without a published, reviewed day in the next 30 days."
            >
                <p
                    v-if="!panchangam.cities.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    Every supported city has reviewed data for the next 30 days.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="city in panchangam.cities"
                        :key="city.id"
                        class="flex items-center gap-3 px-2 py-2.5 text-sm"
                    >
                        <CalendarX2
                            class="size-4 shrink-0 text-warning"
                            aria-hidden="true"
                        />
                        <span
                            class="min-w-0 flex-1 truncate font-medium"
                            :title="city.name"
                            >{{ city.name }}</span
                        >
                        <span
                            class="shrink-0 text-xs whitespace-nowrap text-muted-foreground"
                            >from {{ date(city.first_missing) }}</span
                        >
                        <span
                            class="shrink-0 rounded-full bg-warning/15 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-warning tabular-nums"
                            >{{ city.missing }} day(s)</span
                        >
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="providers?.rows.length"
                id="providers"
                title="Provider verification expiring"
                description="Expired evidence blocks new assignments until re-verified."
            >
                <p
                    v-if="!providers.rows.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No verifications expire in the next 30 days.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li v-for="provider in providers.rows" :key="provider.id">
                        <Link
                            :href="`/admin/providers/${provider.id}`"
                            class="flex min-h-12 items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/40"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ provider.name }}</span
                                >
                                <span class="text-xs text-muted-foreground"
                                    >{{ provider.type_label
                                    }}{{
                                        provider.is_published
                                            ? ' · Published'
                                            : ''
                                    }}</span
                                >
                            </span>
                            <StatusBadge
                                :tone="provider.expired ? 'danger' : 'warning'"
                                :label="
                                    provider.expired
                                        ? 'Expired'
                                        : `Expires ${date(provider.expires_at)}`
                                "
                            />
                        </Link>
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="editorial"
                id="editorial"
                class="lg:col-span-2"
                title="Editorial work"
                description="Your drafts and returned versions, the review queue and temple listings due a fact check."
            >
                <div class="grid gap-3 sm:grid-cols-3">
                    <template v-if="editorial.mine">
                        <StatTile
                            label="Returned to you"
                            :value="editorial.mine.returned"
                            :hint="`${editorial.mine.drafts} draft(s) · ${editorial.mine.scheduled} scheduled`"
                            :icon="FilePen"
                            :tone="editorial.mine.returned ? 'red' : 'blue'"
                            href="/admin/content?mine=1"
                        />
                    </template>
                    <StatTile
                        v-if="editorial.review"
                        label="Waiting for review"
                        :value="editorial.review.count"
                        :hint="waitingLabel(editorial.review.oldest_hours)"
                        :icon="ClipboardCheck"
                        :tone="
                            (editorial.review.oldest_hours ?? 0) > 48
                                ? 'red'
                                : 'gold'
                        "
                        href="/admin/reviews"
                    />
                    <StatTile
                        label="Temple listings not checked in 90 days"
                        :value="editorial.stale_temples"
                        hint="Re-verify timings, contacts and sources"
                        :icon="CalendarX2"
                        :tone="editorial.stale_temples ? 'gold' : 'green'"
                        href="/admin/content?type=temple&review=due"
                    />
                </div>
                <ul
                    v-if="editorial.mine && editorial.mine.rows.length"
                    class="mt-4 divide-y divide-border/70"
                    aria-label="Your content versions"
                >
                    <li v-for="row in editorial.mine.rows" :key="row.id">
                        <component
                            :is="row.edit_type ? Link : 'div'"
                            :href="
                                row.edit_type
                                    ? `/admin/content/${row.edit_type}/${row.edit_id}`
                                    : undefined
                            "
                            class="flex min-h-12 items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/40"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ row.title }}</span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ row.type_label
                                    }}{{
                                        row.status === 'scheduled' &&
                                        row.scheduled_for
                                            ? ` · publishes ${dateTime(row.scheduled_for)}`
                                            : row.review_note
                                              ? ` · ${row.review_note}`
                                              : ` · updated ${relative(row.updated_at)}`
                                    }}</span
                                >
                            </span>
                            <StatusBadge
                                :tone="statusTone(row.status)"
                                :label="row.status_label"
                            />
                        </component>
                    </li>
                </ul>
            </Panel>
        </div>

        <ActivityFeed
            v-if="activity && activity.length"
            :items="activity"
            :can-view-audit="canViewAudit"
        />

        <Panel v-if="!hasAnything" title="Welcome to the console">
            <p class="text-sm text-muted-foreground">
                Your role does not include an operations queue. Use the
                navigation to reach the areas you can work in.
            </p>
        </Panel>
    </div>
</template>
