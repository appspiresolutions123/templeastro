<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BadgeIndianRupee,
    Clock,
    ImageOff,
    Pencil,
    Plus,
    SearchX,
    Sparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerSearch from '@/components/partner/PartnerSearch.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import RequestCard from '@/components/partner/RequestCard.vue';
import SubmissionBadge from '@/components/partner/SubmissionBadge.vue';
import { usePartner } from '@/components/partner/usePartner';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type {
    PartnerOption,
    PartnerServiceRow,
    SubmissionRow,
} from '@/types/partner';

const props = defineProps<{
    filters: { q: string; status: string; category: string };
    categories: PartnerOption<number>[];
    totals: { owned: number; offered: number };
    owned: PartnerServiceRow[];
    offered: PartnerServiceRow[];
    proposed: SubmissionRow[];
}>();

const { t } = useTrans();
const { money, duration } = useFormat();
const { serviceStatusLabel } = usePartner();
const { filters, apply, clear, activeCount, loading } = usePartnerFilters(
    '/partner/services',
    { ...props.filters },
);

const statusOptions = computed(() => [
    { value: 'published', label: t('Live') },
    { value: 'paused', label: t('Paused') },
    { value: 'draft', label: t('Draft') },
    { value: 'archived', label: t('Archived') },
    { value: 'pending', label: t('Awaiting approval') },
]);

const statusTone = (status: string) =>
    status === 'published'
        ? 'success'
        : status === 'paused'
          ? 'warning'
          : 'muted';

const nothingMatches = computed(
    () =>
        activeCount.value > 0 &&
        !props.owned.length &&
        !props.offered.length &&
        !props.proposed.length,
);
</script>

<template>
    <Head :title="t('My services')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('My services')"
            :description="
                t(
                    'New services and changes go live after the Temple Astro team approves them.',
                )
            "
        >
            <template #actions>
                <Button as-child>
                    <Link href="/partner/services/create"
                        ><Plus aria-hidden="true" />
                        {{ t('Add a service') }}</Link
                    >
                </Button>
            </template>
        </PartnerPageHeader>

        <PartnerToolbar
            v-if="totals.owned + totals.offered + proposed.length > 0"
            :label="t('Filter services')"
            :active="activeCount"
            @clear="clear"
        >
            <template #search>
                <PartnerSearch
                    id="service-search"
                    v-model="filters.q"
                    :label="t('Search services')"
                />
            </template>
            <FilterField id="service-status" :label="t('Status')">
                <NativeSelect
                    id="service-status"
                    v-model="filters.status"
                    :options="statusOptions"
                    :placeholder="t('All statuses')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField
                v-if="categories.length"
                id="service-category"
                :label="t('Category')"
                wide
            >
                <NativeSelect
                    id="service-category"
                    v-model="filters.category"
                    :options="categories"
                    :placeholder="t('All categories')"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" />

        <EmptyState
            v-else-if="nothingMatches"
            :icon="SearchX"
            :title="t('No services match')"
            :description="t('Try another search or clear the filters.')"
        >
            <Button variant="outline" @click="clear">{{
                t('Clear filters')
            }}</Button>
        </EmptyState>

        <template v-else>
            <Panel
                v-if="proposed.length"
                :title="t('New services awaiting review')"
                flush
            >
                <ul class="divide-y divide-border/70">
                    <li v-for="request in proposed" :key="request.id">
                        <RequestCard :request="request" :show-subject="false" />
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="owned.length || !activeCount"
                :title="t('Services you own')"
                :description="t('You can propose changes to these services.')"
                flush
            >
                <div v-if="!owned.length" class="p-5">
                    <EmptyState
                        :title="t('No services of your own yet')"
                        :description="
                            t(
                                'Describe a pooja, consultation or visit you offer. The Temple Astro team reviews it before devotees can book it.',
                            )
                        "
                        :icon="Sparkles"
                    >
                        <Button as-child>
                            <Link href="/partner/services/create"
                                ><Plus aria-hidden="true" />
                                {{ t('Add a service') }}</Link
                            >
                        </Button>
                    </EmptyState>
                </div>
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="service in owned"
                        :key="service.id"
                        class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center"
                    >
                        <img
                            v-if="service.image_url"
                            :src="service.image_url"
                            alt=""
                            class="h-14 w-20 shrink-0 rounded-lg object-cover"
                        />
                        <span
                            v-else
                            class="hidden h-14 w-20 shrink-0 place-items-center rounded-lg bg-muted/40 sm:grid"
                            aria-hidden="true"
                            ><ImageOff class="size-4 text-muted-foreground"
                        /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-medium">{{ service.title }}</p>
                                <StatusBadge
                                    :tone="statusTone(service.status)"
                                    :label="serviceStatusLabel(service.status)"
                                />
                                <SubmissionBadge
                                    v-if="service.pending"
                                    status="pending"
                                />
                                <SubmissionBadge
                                    v-else-if="service.rejected"
                                    status="rejected"
                                />
                            </div>
                            <p
                                class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm text-muted-foreground"
                            >
                                <span v-if="service.category">{{
                                    service.category
                                }}</span>
                                <span class="tabular-nums">{{
                                    service.price_label
                                }}</span>
                                <span class="inline-flex items-center gap-1"
                                    ><Clock
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{
                                        duration(service.duration_minutes)
                                    }}</span
                                >
                            </p>
                            <p
                                v-if="
                                    !service.pending &&
                                    service.rejected?.review_note
                                "
                                class="mt-2 rounded-lg bg-vermilion/10 px-3 py-1.5 text-sm"
                            >
                                <span class="font-medium"
                                    >{{ t('Admin note') }}:</span
                                >
                                {{ service.rejected.review_note }}
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            class="self-start sm:self-center"
                            as-child
                        >
                            <Link :href="`/partner/services/${service.id}/edit`"
                                ><Pencil aria-hidden="true" />
                                {{ t('Propose changes') }}</Link
                            >
                        </Button>
                    </li>
                </ul>
            </Panel>

            <Panel
                v-if="offered.length || !activeCount"
                :title="t('Catalog services you offer')"
                :description="
                    t(
                        'Managed by Temple Astro. You can propose your own price.',
                    )
                "
                flush
            >
                <p
                    v-if="!offered.length"
                    class="px-5 py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        t(
                            'You are not assigned to any catalog services yet. The Temple Astro team links you to services after verification.',
                        )
                    }}
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="service in offered"
                        :key="service.id"
                        class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-medium">{{ service.title }}</p>
                                <StatusBadge
                                    :tone="statusTone(service.status)"
                                    :label="serviceStatusLabel(service.status)"
                                />
                                <SubmissionBadge
                                    v-if="service.pending"
                                    status="pending"
                                />
                            </div>
                            <p
                                class="mt-1 flex flex-wrap gap-x-3 text-sm text-muted-foreground"
                            >
                                <span v-if="service.category">{{
                                    service.category
                                }}</span>
                                <span
                                    >{{ t('Catalog price') }}:
                                    <span class="tabular-nums">{{
                                        service.price_label
                                    }}</span></span
                                >
                                <span
                                    v-if="
                                        service.personal_price_minor !== null &&
                                        service.personal_price_minor !==
                                            undefined
                                    "
                                    class="text-foreground"
                                    >{{ t('Your price') }}:
                                    <span class="tabular-nums">{{
                                        money(service.personal_price_minor)
                                    }}</span></span
                                >
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="self-start sm:self-center"
                            as-child
                        >
                            <Link href="/partner/prices"
                                ><BadgeIndianRupee aria-hidden="true" />
                                {{ t('Set my price') }}</Link
                            >
                        </Button>
                    </li>
                </ul>
            </Panel>
        </template>
    </div>
</template>
