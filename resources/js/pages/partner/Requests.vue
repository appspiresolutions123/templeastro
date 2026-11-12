<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ClipboardList, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerPagination from '@/components/partner/PartnerPagination.vue';
import PartnerTabs from '@/components/partner/PartnerTabs.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import RequestCard from '@/components/partner/RequestCard.vue';
import { usePartner } from '@/components/partner/usePartner';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type {
    Pagination,
    SubmissionRow,
    SubmissionStatus,
} from '@/types/partner';

type Subject = SubmissionRow['subject_type'];

const props = defineProps<{
    status: SubmissionStatus | null;
    filters: { type: string; from: string; to: string };
    types: Subject[];
    requests: SubmissionRow[];
    counts: Partial<Record<SubmissionStatus, number>>;
    pagination: Pagination;
}>();

const { t } = useTrans();
const { subjectLabel, submissionLabel } = usePartner();
const { filters, apply, clear, activeCount, hrefWith, loading } =
    usePartnerFilters(
        '/partner/requests',
        { status: props.status ?? '', ...props.filters },
        ['status'],
    );

const tabs = computed(() => [
    {
        key: 'all',
        label: t('All'),
        count: Object.values(props.counts).reduce(
            (sum, value) => sum + (value ?? 0),
            0,
        ),
        active: props.status === null,
        href: hrefWith({ status: '' }),
    },
    ...(['pending', 'rejected', 'approved', 'withdrawn'] as const).map(
        (value) => ({
            key: value,
            label: submissionLabel(value),
            count: props.counts[value] ?? 0,
            active: props.status === value,
            urgent: value === 'rejected',
            href: hrefWith({ status: value }),
        }),
    ),
]);

const typeOptions = computed(() =>
    props.types.map((type) => ({ value: type, label: subjectLabel(type) })),
);
</script>

<template>
    <Head :title="t('My requests')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('My requests')"
            :description="
                t(
                    'Changes you sent for approval and what the Temple Astro team decided.',
                )
            "
        />

        <PartnerTabs :label="t('Filter requests')" :tabs="tabs" />

        <PartnerToolbar
            :label="t('Filter requests')"
            :active="activeCount"
            @clear="clear"
        >
            <FilterField id="request-type" :label="t('Type')">
                <NativeSelect
                    id="request-type"
                    v-model="filters.type"
                    :options="typeOptions"
                    :placeholder="t('All types')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="request-from" :label="t('Sent from')">
                <Input
                    id="request-from"
                    v-model="filters.from"
                    type="date"
                    class="h-9 scheme-dark"
                    :max="filters.to || undefined"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="request-to" :label="t('Sent until')">
                <Input
                    id="request-to"
                    v-model="filters.to"
                    type="date"
                    class="h-9 scheme-dark"
                    :min="filters.from || undefined"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" :rows="3" />

        <template v-else>
            <EmptyState
                v-if="!requests.length"
                :icon="activeCount ? SearchX : ClipboardList"
                :title="
                    activeCount ? t('No requests match') : t('No requests here')
                "
                :description="
                    activeCount
                        ? t('Try another search or clear the filters.')
                        : t(
                              'When you change your profile, add a service or propose a price, it appears here.',
                          )
                "
            >
                <Button v-if="activeCount" variant="outline" @click="clear">{{
                    t('Clear filters')
                }}</Button>
            </EmptyState>

            <ul
                v-else
                class="divide-y divide-border/70 overflow-hidden rounded-2xl border border-border bg-card"
            >
                <li v-for="request in requests" :key="request.id">
                    <RequestCard :request="request" />
                </li>
            </ul>

            <PartnerPagination :pagination="pagination" />
        </template>
    </div>
</template>
