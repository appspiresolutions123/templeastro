<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarPlus, CalendarX2, Upload } from '@lucide/vue';
import { computed } from 'vue';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Editorial/PanchangamController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import type { Option } from '@/types/admin';

type DraftRow = {
    id: number;
    city: string | null;
    city_id: number;
    date: string;
    convention: string;
    version: number;
    status: string;
    status_label: string;
    author: string | null;
    is_mine: boolean;
    is_update: boolean;
    tithi: string | null;
    updated_at: string | null;
};

type DayRow = {
    id: number;
    date: string;
    weekday: string;
    convention: string;
    tithi: string | null;
    nakshatra: string | null;
    status: string;
    version: number;
    origin: string;
    source: string;
    reviewed_at: string | null;
    has_open_draft: boolean;
};

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panchangam', href: '/admin/panchangam' }],
    },
});

const props = defineProps<{
    filters: { city: string; from: string; to: string; status: string };
    cities: Option[];
    drafts: DraftRow[];
    days: DayRow[];
    missing: string[];
    missingCount: number;
    can: { edit: boolean; review: boolean; import: boolean };
    counts: { in_review: number; mine: number };
}>();

const { filters, apply, clear, remove, chips, hrefWith, processing } =
    useQueryFilters(index.url(), { ...props.filters });
const { date } = useFormat();

const statuses = [
    { value: 'published', label: 'Published' },
    { value: 'draft', label: 'Draft' },
    { value: 'in_review', label: 'In review' },
    { value: 'returned', label: 'Returned' },
];

const quickViews = computed(() => [
    {
        key: 'all',
        label: 'All',
        href: hrefWith({ status: null }),
        active: !props.filters.status,
    },
    {
        key: 'in_review',
        label: 'Needs review',
        href: hrefWith({ status: 'in_review' }),
        active: props.filters.status === 'in_review',
        count: props.counts.in_review,
    },
    {
        key: 'returned',
        label: 'Returned',
        href: hrefWith({ status: 'returned' }),
        active: props.filters.status === 'returned',
    },
    {
        key: 'draft',
        label: 'Drafts',
        href: hrefWith({ status: 'draft' }),
        active: props.filters.status === 'draft',
    },
    {
        key: 'published',
        label: 'Published',
        href: hrefWith({ status: 'published' }),
        active: props.filters.status === 'published',
    },
]);

const activeChips = computed(() =>
    chips({
        status: { label: 'Status', options: statuses },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

const statusLabel = (status: string) =>
    status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');

const draftTone = (status: string) =>
    status === 'in_review'
        ? 'info'
        : status === 'returned'
          ? 'warning'
          : 'muted';

const newDayUrl = (day?: string, convention?: string) =>
    create.url({
        query: {
            city: props.filters.city || undefined,
            date: day,
            convention,
        },
    });

const columns = [
    { key: 'date', label: 'Date', class: 'whitespace-nowrap' },
    { key: 'limbs', label: 'Tithi · Nakshatra' },
    { key: 'status', label: 'Status' },
    { key: 'origin', label: 'Origin', class: 'hidden xl:table-cell' },
    { key: 'actions', label: '', class: 'text-right' },
];
</script>

<template>
    <Head title="Panchangam" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Panchangam"
            description="Daily Panchangam by city — every manual entry or correction is a draft until a different reviewer publishes it."
        >
            <template #actions>
                <Button v-if="can.edit" as-child>
                    <Link :href="newDayUrl()"
                        ><CalendarPlus aria-hidden="true" /> New day</Link
                    >
                </Button>
                <Button v-if="can.import" variant="outline" as-child>
                    <Link href="/admin/imports"
                        ><Upload aria-hidden="true" /> CSV import</Link
                    >
                </Button>
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            :searchable="false"
            :total="days.length"
            :noun="['day', 'days']"
            :chips="activeChips"
            label="Panchangam filters"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.city"
                aria-label="City"
                :options="cities"
                @change="apply()"
            />
            <label
                class="flex items-center gap-2 text-xs text-muted-foreground"
            >
                <span class="shrink-0">From</span>
                <Input
                    v-model="filters.from"
                    type="date"
                    aria-label="From date"
                    @change="apply()"
                />
            </label>
            <label
                class="flex items-center gap-2 text-xs text-muted-foreground"
            >
                <span class="shrink-0">To</span>
                <Input
                    v-model="filters.to"
                    type="date"
                    aria-label="To date"
                    :min="filters.from || undefined"
                    @change="apply()"
                />
            </label>
            <NativeSelect
                v-model="filters.status"
                aria-label="Status"
                :options="statuses"
                placeholder="Any status"
                @change="apply()"
            />
        </ListToolbar>

        <p
            v-if="missingCount"
            class="flex items-center gap-2 text-sm text-warning"
        >
            <CalendarX2 class="size-4 shrink-0" aria-hidden="true" />
            {{ missingCount }} date{{ missingCount === 1 ? '' : 's' }} in this
            range have no published day.
            <a v-if="can.edit" href="#missing" class="font-semibold underline"
                >Fill them</a
            >
        </p>

        <Panel
            v-if="drafts.length"
            id="drafts"
            title="Drafts and reviews"
            description="Manual entries that are not public yet."
            flush
        >
            <ul class="divide-y divide-border">
                <li
                    v-for="draft in drafts"
                    :key="draft.id"
                    class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm"
                >
                    <div class="min-w-0">
                        <Link
                            :href="show.url(draft.id)"
                            class="font-medium hover:underline"
                            >{{ date(draft.date) }} · {{ draft.city }}</Link
                        >
                        <p class="text-xs text-muted-foreground">
                            v{{ draft.version }} ·
                            {{ draft.is_update ? 'Correction' : 'New day' }} ·
                            {{ draft.convention }}
                            <template v-if="draft.tithi">
                                · {{ draft.tithi }}</template
                            >
                            · {{ draft.is_mine ? 'You' : draft.author }}
                        </p>
                    </div>
                    <StatusBadge
                        :tone="draftTone(draft.status)"
                        :label="draft.status_label"
                    />
                </li>
            </ul>
        </Panel>

        <Panel
            v-if="can.edit && missing.length"
            id="missing"
            title="Missing dates"
            description="Choose a date to start a draft for the selected city."
        >
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="day in missing"
                    :key="day"
                    :href="newDayUrl(day)"
                    class="rounded-full border border-border px-3 py-1 text-xs hover:border-primary/50 hover:bg-primary/5"
                    >{{ date(day) }}</Link
                >
            </div>
        </Panel>

        <DataTable
            :columns="columns"
            :rows="days"
            row-key="id"
            :loading="processing"
            caption="Panchangam days"
            empty="No Panchangam days recorded for this city and range."
        >
            <template #cell-date="{ row }">
                <span class="font-medium">{{ date(row.date) }}</span>
                <span class="block text-xs text-muted-foreground"
                    >{{ row.weekday }} · {{ row.convention }}</span
                >
            </template>
            <template #cell-limbs="{ row }">
                {{ row.tithi ?? '—' }}
                <span class="block text-xs text-muted-foreground">{{
                    row.nakshatra ?? '—'
                }}</span>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge
                    :tone="row.status === 'published' ? 'success' : 'muted'"
                    :label="`${statusLabel(row.status)} · v${row.version}`"
                />
            </template>
            <template #cell-origin="{ row }">
                {{ row.origin }}
                <span
                    class="block max-w-56 truncate text-xs text-muted-foreground"
                    :title="row.source"
                    >{{ row.source }}</span
                >
            </template>
            <template #cell-actions="{ row }">
                <span
                    v-if="row.has_open_draft"
                    class="text-xs text-muted-foreground"
                    >Draft open</span
                >
                <Button
                    v-else-if="can.edit"
                    size="sm"
                    variant="outline"
                    as-child
                >
                    <Link :href="newDayUrl(row.date, row.convention)"
                        >Correct</Link
                    >
                </Button>
            </template>
        </DataTable>
    </div>
</template>
