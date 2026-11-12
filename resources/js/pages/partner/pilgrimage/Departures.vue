<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarPlus, CalendarX2, MapPin, Pencil, SearchX } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Partner/Pilgrimage/DepartureController';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerTabs from '@/components/partner/PartnerTabs.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import DepartureDialog from '@/components/pilgrimage/DepartureDialog.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { ManagedDeparture, PilgrimageOption } from '@/types/pilgrimage';

const props = defineProps<{
    tab: 'upcoming' | 'past';
    filters: { package: string; month: string; status: string };
    counts: { upcoming: number; past: number };
    departures: ManagedDeparture[];
    packages: (PilgrimageOption<number> & {
        city_ids: number[];
        status: string;
    })[];
    cities: PilgrimageOption<number>[];
    statuses: PilgrimageOption[];
}>();

const { t } = useTrans();
const { date } = useFormat();
const { filters, apply, clear, activeCount, hrefWith, loading } =
    usePartnerFilters(
        '/partner/departures',
        { tab: props.tab === 'past' ? 'past' : '', ...props.filters },
        ['tab'],
    );

const tabs = computed(() => [
    {
        key: 'upcoming',
        label: t('Upcoming'),
        count: props.counts.upcoming,
        active: props.tab === 'upcoming',
        href: hrefWith({ tab: '' }),
    },
    {
        key: 'past',
        label: t('Past'),
        count: props.counts.past,
        active: props.tab === 'past',
        href: hrefWith({ tab: 'past' }),
    },
]);

const open = ref(false);
const editing = ref<ManagedDeparture | null>(null);

const add = () => {
    editing.value = null;
    open.value = true;
};
const edit = (departure: ManagedDeparture) => {
    editing.value = departure;
    open.value = true;
};

const departureUpdateUrl = (id: number) => update.url(id);

const tone = (departure: ManagedDeparture) =>
    departure.status === 'cancelled'
        ? 'danger'
        : departure.status !== 'open' || departure.seats_left === 0
          ? 'muted'
          : departure.seats_left <= 5
            ? 'warning'
            : 'success';

const statusLabel = (departure: ManagedDeparture) =>
    departure.seats_left === 0 && departure.status === 'open'
        ? t('Full')
        : departure.status_label;

const filled = (departure: ManagedDeparture) =>
    departure.seats_total
        ? Math.round(
              ((departure.seats_total - departure.seats_left) /
                  departure.seats_total) *
                  100,
          )
        : 0;
</script>

<template>
    <Head :title="t('Departures')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('Departures and seats')"
            :description="
                t(
                    'Dates, seats and fares change immediately. Seats of confirmed travellers are protected.',
                )
            "
        >
            <template #actions>
                <Button :disabled="!packages.length" @click="add"
                    ><CalendarPlus aria-hidden="true" />
                    {{ t('Add a departure') }}</Button
                >
            </template>
        </PartnerPageHeader>

        <PartnerTabs :label="t('Departure tabs')" :tabs="tabs" />

        <PartnerToolbar
            v-if="packages.length"
            :label="t('Filter departures')"
            :active="activeCount"
            @clear="clear"
        >
            <FilterField id="departure-package" :label="t('Package')" wide>
                <NativeSelect
                    id="departure-package"
                    v-model="filters.package"
                    :options="packages"
                    :placeholder="t('All packages')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="departure-month" :label="t('Month')">
                <Input
                    id="departure-month"
                    v-model="filters.month"
                    type="month"
                    class="h-9 scheme-dark"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="departure-status" :label="t('Status')">
                <NativeSelect
                    id="departure-status"
                    v-model="filters.status"
                    :options="statuses"
                    :placeholder="t('All statuses')"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" />

        <EmptyState
            v-else-if="!departures.length"
            :icon="activeCount ? SearchX : CalendarX2"
            :title="
                activeCount ? t('No departures match') : t('No departures here')
            "
            :description="
                activeCount
                    ? t('Try another search or clear the filters.')
                    : packages.length
                      ? t(
                            'Add the dates you run each package, with the seats you can offer.',
                        )
                      : t(
                            'Propose a package first; you can add departures while it is being reviewed.',
                        )
            "
        >
            <Button v-if="activeCount" variant="outline" @click="clear">{{
                t('Clear filters')
            }}</Button>
            <Button
                v-else-if="packages.length && tab === 'upcoming'"
                @click="add"
                ><CalendarPlus aria-hidden="true" />
                {{ t('Add a departure') }}</Button
            >
        </EmptyState>

        <ul
            v-else
            class="divide-y divide-border/70 overflow-hidden rounded-2xl border border-border bg-card"
        >
            <li
                v-for="departure in departures"
                :key="departure.id"
                class="grid gap-3 px-4 py-4 sm:px-5 xl:grid-cols-[3.5rem_minmax(0,1fr)_11rem_9rem_auto] xl:items-center xl:gap-5"
            >
                <div
                    class="hidden w-14 place-items-center rounded-xl border border-border bg-background/60 py-1.5 text-center leading-none xl:grid"
                    aria-hidden="true"
                >
                    <span
                        class="text-[10px] font-semibold tracking-wide text-gold uppercase"
                        >{{
                            date(departure.starts_on, { month: 'short' })
                        }}</span
                    >
                    <span class="mt-1 text-lg font-bold tabular-nums">{{
                        date(departure.starts_on, { day: 'numeric' })
                    }}</span>
                    <span class="mt-0.5 text-[10px] text-muted-foreground">{{
                        date(departure.starts_on, { weekday: 'short' })
                    }}</span>
                </div>

                <div class="min-w-0">
                    <p class="text-xs font-medium text-gold xl:hidden">
                        {{
                            date(departure.starts_on, {
                                weekday: 'short',
                                day: 'numeric',
                                month: 'short',
                                year: 'numeric',
                            })
                        }}
                    </p>
                    <p class="truncate font-medium">{{ departure.package }}</p>
                    <p
                        class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1"
                            ><MapPin class="size-3.5" aria-hidden="true" />{{
                                departure.departure_city ?? '—'
                            }}</span
                        >
                        <span v-if="departure.reporting_time"
                            >· {{ departure.reporting_time }}</span
                        >
                        <span v-if="departure.boarding_point" class="truncate"
                            >· {{ departure.boarding_point }}</span
                        >
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center gap-x-6 gap-y-3 xl:contents"
                >
                    <div class="grid min-w-44 flex-1 gap-1.5 xl:flex-none">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-sm font-medium tabular-nums">{{
                                t(':left of :total left', {
                                    left: departure.seats_left,
                                    total: departure.seats_total,
                                })
                            }}</span>
                        </div>
                        <div
                            class="h-1.5 overflow-hidden rounded-full bg-muted"
                            aria-hidden="true"
                        >
                            <div
                                class="h-full rounded-full bg-gradient-to-r from-primary to-gold"
                                :style="{ width: `${filled(departure)}%` }"
                            />
                        </div>
                        <span class="text-xs text-muted-foreground">{{
                            t(
                                ':taken seat(s) confirmed · :requests trip request(s)',
                                {
                                    taken: departure.taken,
                                    requests: departure.requests_count,
                                },
                            )
                        }}</span>
                    </div>

                    <div class="text-sm tabular-nums">
                        <span
                            >{{ departure.price_adult }}
                            <span class="text-xs text-muted-foreground">{{
                                t('adult')
                            }}</span></span
                        >
                        <span class="text-muted-foreground">
                            · {{ departure.price_child }}
                            <span class="text-xs">{{ t('child') }}</span></span
                        >
                        <span
                            v-if="departure.has_override"
                            class="block text-xs text-gold"
                            >{{ t('Date fare') }}</span
                        >
                    </div>

                    <div class="ml-auto flex items-center gap-2 xl:justify-end">
                        <StatusBadge
                            :tone="tone(departure)"
                            :label="statusLabel(departure)"
                        />
                        <Button
                            v-if="!departure.is_past"
                            variant="outline"
                            size="sm"
                            @click="edit(departure)"
                            ><Pencil aria-hidden="true" />
                            {{ t('Edit') }}</Button
                        >
                    </div>
                </div>
            </li>
        </ul>

        <DepartureDialog
            v-model:open="open"
            :departure="editing"
            :packages="packages"
            :package-id="
                editing?.package_id ??
                (filters.package ? Number(filters.package) : null)
            "
            :cities="cities"
            :statuses="statuses"
            :store-url="store.url()"
            :update-url="departureUpdateUrl"
        />
    </div>
</template>
