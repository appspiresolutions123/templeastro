<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BusFront,
    CalendarClock,
    ExternalLink,
    Pencil,
    Plus,
    SearchX,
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
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import ComplianceCard from '@/components/pilgrimage/ComplianceCard.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { pilgrimageImage } from '@/lib/pilgrimage';
import type { PartnerOption, SubmissionRow } from '@/types/partner';
import type { Compliance, PackageRow } from '@/types/pilgrimage';

const props = defineProps<{
    filters: { q: string; status: string; temple: string };
    total: number;
    temples: PartnerOption<number>[];
    packages: (PackageRow & {
        pending: SubmissionRow | null;
        rejected: SubmissionRow | null;
    })[];
    proposed: SubmissionRow[];
    compliance: Compliance;
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const { filters, apply, clear, activeCount, loading } = usePartnerFilters(
    '/partner/packages',
    { ...props.filters },
);

const statusOptions = computed(() => [
    { value: 'published', label: t('Published') },
    { value: 'draft', label: t('Draft') },
    { value: 'paused', label: t('Paused') },
    { value: 'archived', label: t('Archived') },
    { value: 'pending', label: t('Awaiting approval') },
]);

const statusTone = (pkg: PackageRow) =>
    pkg.visible ? 'success' : pkg.status === 'published' ? 'warning' : 'muted';
</script>

<template>
    <Head :title="t('Packages')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :title="t('Pilgrimage packages')"
            :description="
                t(
                    'New packages and changes go live after approval. Departures and seats change immediately.',
                )
            "
        >
            <template #actions>
                <Button as-child>
                    <Link href="/partner/packages/create"
                        ><Plus aria-hidden="true" />
                        {{ t('Propose a package') }}</Link
                    >
                </Button>
            </template>
        </PartnerPageHeader>

        <div v-if="!compliance.verified" id="compliance" class="scroll-mt-24">
            <ComplianceCard :compliance="compliance" />
        </div>

        <PartnerToolbar
            v-if="total + proposed.length > 0"
            :label="t('Filter packages')"
            :active="activeCount"
            @clear="clear"
        >
            <template #search>
                <PartnerSearch
                    id="package-search"
                    v-model="filters.q"
                    :label="t('Search packages')"
                />
            </template>
            <FilterField id="package-status" :label="t('Status')">
                <NativeSelect
                    id="package-status"
                    v-model="filters.status"
                    :options="statusOptions"
                    :placeholder="t('All statuses')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField
                v-if="temples.length"
                id="package-temple"
                :label="t('Temple')"
                wide
            >
                <NativeSelect
                    id="package-temple"
                    v-model="filters.temple"
                    :options="temples"
                    :placeholder="t('All temples')"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" />

        <Panel
            v-if="!loading && proposed.length"
            :title="t('New packages awaiting review')"
            flush
        >
            <ul class="divide-y divide-border/70">
                <li v-for="request in proposed" :key="request.id">
                    <RequestCard :request="request" :show-subject="false" />
                </li>
            </ul>
        </Panel>

        <Panel v-if="!loading" :title="t('Your packages')" flush>
            <div v-if="!packages.length && activeCount" class="p-5">
                <EmptyState
                    :icon="SearchX"
                    :title="t('No packages match')"
                    :description="t('Try another search or clear the filters.')"
                >
                    <Button variant="outline" @click="clear">{{
                        t('Clear filters')
                    }}</Button>
                </EmptyState>
            </div>
            <div v-else-if="!packages.length" class="p-5">
                <EmptyState
                    :icon="BusFront"
                    :title="t('No packages yet')"
                    :description="
                        t(
                            'Describe a temple trip you run: the route, temples, days, what is included and the price per adult.',
                        )
                    "
                >
                    <Button as-child
                        ><Link href="/partner/packages/create">{{
                            t('Propose a package')
                        }}</Link></Button
                    >
                </EmptyState>
            </div>
            <ul v-else class="divide-y divide-border/70">
                <li
                    v-for="pkg in packages"
                    :key="pkg.id"
                    class="flex flex-col gap-3 px-5 py-4 xl:flex-row xl:items-center"
                >
                    <div class="flex min-w-0 flex-1 gap-4">
                        <img
                            :src="pilgrimageImage(pkg.slug, pkg.image_url)"
                            alt=""
                            class="h-16 w-24 shrink-0 rounded-lg object-cover"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-medium">{{ pkg.title }}</p>
                                <StatusBadge
                                    :tone="statusTone(pkg)"
                                    :label="
                                        pkg.visible
                                            ? t('Live')
                                            : pkg.status_label
                                    "
                                />
                                <SubmissionBadge
                                    v-if="pkg.pending"
                                    status="pending"
                                />
                                <SubmissionBadge
                                    v-else-if="pkg.rejected"
                                    status="rejected"
                                />
                            </div>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                {{ pkg.duration_label }} ·
                                {{
                                    t('From :price', { price: pkg.price_from })
                                }}
                                ·
                                {{
                                    pkg.next_departure
                                        ? t('Next departure :date', {
                                              date: date(pkg.next_departure),
                                          })
                                        : t('No open departures')
                                }}
                            </p>
                            <p
                                v-if="
                                    pkg.status === 'published' && !pkg.visible
                                "
                                class="mt-1 text-xs text-vermilion"
                            >
                                {{
                                    t(
                                        'Hidden from devotees until your operator details are verified.',
                                    )
                                }}
                            </p>
                            <p
                                v-if="!pkg.pending && pkg.rejected?.review_note"
                                class="mt-1 text-sm"
                            >
                                <span class="font-medium"
                                    >{{ t('Admin note') }}:</span
                                >
                                {{ pkg.rejected.review_note }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2 xl:justify-end">
                        <Button variant="ghost" size="sm" as-child>
                            <Link
                                :href="`/partner/departures?package=${pkg.id}`"
                                ><CalendarClock aria-hidden="true" />
                                {{ t('Departures') }}</Link
                            >
                        </Button>
                        <Button
                            v-if="pkg.visible"
                            variant="ghost"
                            size="sm"
                            as-child
                        >
                            <a
                                :href="`/${locale}/pilgrimages/${pkg.slug}`"
                                target="_blank"
                                rel="noopener"
                                ><ExternalLink aria-hidden="true" />
                                {{ t('View page') }}</a
                            >
                        </Button>
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="`/partner/packages/${pkg.id}/edit`"
                                ><Pencil aria-hidden="true" />
                                {{ t('Propose changes') }}</Link
                            >
                        </Button>
                    </div>
                </li>
            </ul>
        </Panel>

        <div v-if="compliance.verified" id="compliance" class="scroll-mt-24">
            <ComplianceCard :compliance="compliance" />
        </div>
    </div>
</template>
