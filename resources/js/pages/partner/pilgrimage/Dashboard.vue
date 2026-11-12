<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BellRing,
    BusFront,
    CalendarClock,
    CalendarPlus,
    CheckCircle2,
    ClipboardList,
    PartyPopper,
    Plus,
    Send,
    Ticket,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import Panel from '@/components/admin/ops/Panel.vue';
import CompletenessMeter from '@/components/partner/CompletenessMeter.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import RequestCard from '@/components/partner/RequestCard.vue';
import StatTile from '@/components/partner/StatTile.vue';
import { usePartner } from '@/components/partner/usePartner';
import ComplianceCard from '@/components/pilgrimage/ComplianceCard.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { ChecklistItem, SubmissionRow } from '@/types/partner';
import type {
    Compliance,
    DepartureSummary,
    OperatorTripRow,
} from '@/types/pilgrimage';

const props = defineProps<{
    awaiting: OperatorTripRow[];
    toAcknowledge: OperatorTripRow[];
    departures: (DepartureSummary & { package: string | null })[];
    requests: SubmissionRow[];
    checklist: ChecklistItem[];
    compliance: Compliance;
    stats: {
        awaiting_offer: number;
        to_acknowledge: number;
        live_packages: number;
        upcoming_departures: number;
        confirmed_travellers: number;
    };
}>();

const { t } = useTrans();
const { date } = useFormat();
const { partner, typeLabel } = usePartner();

const done = computed(() => props.checklist.filter((item) => item.done).length);
const todo = computed(() => props.checklist.filter((item) => !item.done));
const returned = computed(() =>
    props.requests.filter((request) => request.status === 'rejected'),
);
const pending = computed(() =>
    props.requests.filter((request) => request.status === 'pending'),
);
const attention = computed(() => [
    ...props.awaiting.map((trip) => ({ trip, kind: 'offer' as const })),
    ...props.toAcknowledge.map((trip) => ({ trip, kind: 'ack' as const })),
]);

const tiles = computed(() => [
    {
        label: t('Trip requests waiting for your offer'),
        value: props.stats.awaiting_offer,
        href: '/partner/trips',
        icon: Ticket,
        urgent: true,
    },
    {
        label: t('Confirmed trips to acknowledge'),
        value: props.stats.to_acknowledge,
        href: '/partner/trips?tab=confirmed',
        icon: BellRing,
        urgent: true,
    },
    {
        label: t('Upcoming departures'),
        value: props.stats.upcoming_departures,
        href: '/partner/departures',
        icon: CalendarClock,
    },
    {
        label: t('Confirmed travellers'),
        value: props.stats.confirmed_travellers,
        href: '/partner/trips?tab=confirmed',
        icon: Users,
    },
]);

const seatTone = (departure: DepartureSummary) =>
    departure.seats_left === 0
        ? 'muted'
        : departure.seats_left <= 5
          ? 'warning'
          : 'success';
</script>

<template>
    <Head :title="t('Partner dashboard')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :eyebrow="typeLabel"
            :title="t('Namaskaram, :name', { name: partner?.name ?? '' })"
        >
            <template #actions>
                <Button as-child>
                    <Link href="/partner/departures"
                        ><CalendarPlus aria-hidden="true" />
                        {{ t('Add departures') }}</Link
                    >
                </Button>
                <Button variant="outline" as-child>
                    <Link href="/partner/packages/create"
                        ><Plus aria-hidden="true" />
                        {{ t('Propose a package') }}</Link
                    >
                </Button>
            </template>
        </PartnerPageHeader>

        <section
            v-if="attention.length || returned.length"
            class="overflow-hidden rounded-2xl border border-gold/35 bg-gradient-to-br from-gold/10 via-card to-card"
            aria-labelledby="attention-title"
        >
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-gold/20 px-5 py-3"
            >
                <h2
                    id="attention-title"
                    class="flex items-center gap-2 text-base font-semibold"
                >
                    <BellRing class="size-4 text-gold" aria-hidden="true" />
                    {{ t('Needs your attention') }}
                </h2>
                <Button variant="ghost" size="sm" as-child>
                    <Link href="/partner/trips"
                        >{{ t('All trip requests') }}
                        <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
            </header>
            <ul class="divide-y divide-border/60">
                <li v-for="{ trip, kind } in attention" :key="trip.id">
                    <Link
                        :href="`/partner/trips/${trip.id}`"
                        class="group flex items-center gap-3 px-5 py-3 transition hover:bg-muted/30"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-xl"
                            :class="
                                kind === 'offer'
                                    ? 'bg-primary/15 text-info'
                                    : 'bg-gold/15 text-gold'
                            "
                            aria-hidden="true"
                        >
                            <Send v-if="kind === 'offer'" class="size-4" />
                            <BellRing v-else class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">
                                {{ trip.package }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ date(trip.departure) }} ·
                                {{ t(':count seat(s)', { count: trip.seats }) }}
                                · {{ trip.reference }}
                            </p>
                        </div>
                        <span
                            class="hidden text-sm font-medium sm:inline"
                            :class="
                                kind === 'offer' ? 'text-info' : 'text-gold'
                            "
                            >{{
                                kind === 'offer'
                                    ? t('Send offer')
                                    : t('Acknowledge')
                            }}</span
                        >
                        <ArrowRight
                            class="size-4 text-muted-foreground transition group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
                <li v-for="request in returned" :key="`r${request.id}`">
                    <RequestCard :request="request" />
                </li>
            </ul>
        </section>
        <p
            v-else
            class="flex items-center gap-2 rounded-2xl border border-success/25 bg-success/8 px-4 py-3 text-sm"
        >
            <PartyPopper class="size-4 text-success" aria-hidden="true" />
            {{
                t('You are all caught up. Nothing needs your action right now.')
            }}
        </p>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatTile v-for="tile in tiles" :key="tile.label" v-bind="tile" />
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <ComplianceCard
                    v-if="!compliance.verified"
                    :compliance="compliance"
                />

                <Panel :title="t('Next departures')" flush>
                    <template #actions>
                        <Button variant="ghost" size="sm" as-child>
                            <Link href="/partner/departures"
                                >{{ t('All departures') }}
                                <ArrowRight aria-hidden="true"
                            /></Link>
                        </Button>
                    </template>
                    <div
                        v-if="!departures.length"
                        class="grid place-items-center gap-3 px-5 py-10 text-center"
                    >
                        <BusFront
                            class="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'No upcoming departures. Add dates so devotees can request your packages.',
                                )
                            }}
                        </p>
                    </div>
                    <ul v-else class="divide-y divide-border/70">
                        <li
                            v-for="departure in departures"
                            :key="departure.id"
                            class="flex items-center gap-3 px-5 py-3"
                        >
                            <div
                                class="grid w-12 shrink-0 place-items-center rounded-xl border border-border bg-background/60 py-1.5 text-center leading-none"
                                aria-hidden="true"
                            >
                                <span
                                    class="text-[10px] font-semibold tracking-wide text-gold uppercase"
                                    >{{
                                        date(departure.starts_on, {
                                            month: 'short',
                                        })
                                    }}</span
                                >
                                <span
                                    class="mt-1 text-lg font-bold tabular-nums"
                                    >{{
                                        date(departure.starts_on, {
                                            day: 'numeric',
                                        })
                                    }}</span
                                >
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium">
                                    {{ departure.package }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ date(departure.starts_on) }}
                                    <template v-if="departure.departure_city">
                                        · {{ departure.departure_city }}
                                    </template>
                                </p>
                            </div>
                            <StatusBadge
                                :tone="seatTone(departure)"
                                :label="
                                    t(':left of :total seats left', {
                                        left: departure.seats_left,
                                        total: departure.seats_total,
                                    })
                                "
                            />
                        </li>
                    </ul>
                </Panel>
            </div>

            <div class="flex flex-col gap-6">
                <Panel
                    v-if="todo.length"
                    :title="t('Get ready for devotees')"
                    :description="
                        t(':done of :total done', {
                            done,
                            total: checklist.length,
                        })
                    "
                >
                    <CompletenessMeter :checklist="checklist" />
                </Panel>
                <p
                    v-else
                    class="flex items-center gap-2 rounded-2xl border border-border bg-card px-4 py-3 text-sm"
                >
                    <CheckCircle2
                        class="size-4 text-success"
                        aria-hidden="true"
                    />
                    {{ t('Your profile is complete.') }}
                </p>

                <Panel :title="t('Awaiting approval')" flush>
                    <template #actions>
                        <Button variant="ghost" size="sm" as-child>
                            <Link href="/partner/requests"
                                >{{ t('See all') }}
                                <ArrowRight aria-hidden="true"
                            /></Link>
                        </Button>
                    </template>
                    <div
                        v-if="!pending.length"
                        class="flex items-center gap-2 px-5 py-6 text-sm text-muted-foreground"
                    >
                        <ClipboardList class="size-4" aria-hidden="true" />
                        {{ t('Nothing waiting for approval.') }}
                    </div>
                    <ul v-else class="divide-y divide-border/70">
                        <li v-for="request in pending" :key="request.id">
                            <RequestCard :request="request" />
                        </li>
                    </ul>
                </Panel>
            </div>
        </div>
    </div>
</template>
