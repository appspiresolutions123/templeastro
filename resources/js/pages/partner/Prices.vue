<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { BadgeIndianRupee } from '@lucide/vue';
import { computed, ref } from 'vue';
import { store } from '@/actions/App/Http/Controllers/Partner/PriceController';
import { withdraw } from '@/actions/App/Http/Controllers/Partner/SubmissionController';
import FormField from '@/components/admin/ops/FormField.vue';
import PartnerDialog from '@/components/partner/PartnerDialog.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerSearch from '@/components/partner/PartnerSearch.vue';
import SubmissionBadge from '@/components/partner/SubmissionBadge.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { usePartner } from '@/components/partner/usePartner';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PriceRow } from '@/types/partner';

const props = defineProps<{ rows: PriceRow[] }>();

const { t } = useTrans();
const { money, relative } = useFormat();
const { domainError } = usePartner();

const selected = ref<PriceRow | null>(null);
const open = ref(false);
const form = useForm({ price_rupees: '' as number | string });

const propose = (row: PriceRow) => {
    selected.value = row;
    form.clearErrors();
    form.price_rupees =
        (row.pending_price_minor ??
            row.personal_price_minor ??
            row.catalog_price_minor ??
            0) / 100 || '';
    open.value = true;
};

const submit = () => {
    if (!selected.value) {
        return;
    }

    form.post(store.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
};

const confirm = useConfirm();
const withdrawPending = async (row: PriceRow) => {
    if (
        row.pending_id &&
        (await confirm({
            title: t('Withdraw this pending price?'),
            description: t('Your current price stays as it is.'),
            confirmLabel: t('Withdraw'),
        }))
    ) {
        router.post(withdraw.url(row.pending_id), {}, { preserveScroll: true });
    }
};

const search = ref('');
const visibleRows = computed(() => {
    const term = search.value.trim().toLowerCase();

    return term
        ? props.rows.filter((row) => row.title.toLowerCase().includes(term))
        : props.rows;
});

const catalogLabel = (row: PriceRow) =>
    row.catalog_price_minor !== null
        ? money(row.catalog_price_minor)
        : row.price_note
          ? t(row.price_note)
          : t('Quote after review');
</script>

<template>
    <Head :title="t('Prices')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :title="t('Prices')"
            :description="
                t(
                    'Your fee for each service. A new price applies to new bookings once approved.',
                )
            "
        />

        <EmptyState
            v-if="!rows.length"
            :title="t('No services to price yet')"
            :description="
                t(
                    'Once you offer a service, you can propose your personal price here.',
                )
            "
            :icon="BadgeIndianRupee"
        />

        <template v-else>
            <div v-if="rows.length > 5" class="max-w-md">
                <PartnerSearch
                    id="price-search"
                    v-model="search"
                    :label="t('Search services')"
                />
            </div>
            <p
                v-if="!visibleRows.length"
                class="rounded-2xl border border-dashed border-border px-5 py-8 text-center text-sm text-muted-foreground"
            >
                {{ t('No services match') }}
            </p>
            <!-- Cards on small screens -->
            <ul v-if="visibleRows.length" class="grid gap-3 md:hidden">
                <li
                    v-for="row in visibleRows"
                    :key="row.id"
                    class="grid gap-2 rounded-2xl border border-border bg-card p-4"
                >
                    <p class="font-medium">{{ row.title }}</p>
                    <dl class="grid grid-cols-2 gap-1 text-sm">
                        <dt class="text-muted-foreground">
                            {{ t('Catalog price') }}
                        </dt>
                        <dd>{{ catalogLabel(row) }}</dd>
                        <dt class="text-muted-foreground">
                            {{ t('Your price') }}
                        </dt>
                        <dd>
                            {{
                                row.personal_price_minor !== null
                                    ? money(row.personal_price_minor)
                                    : t('Not set')
                            }}
                        </dd>
                    </dl>
                    <p
                        v-if="row.pending_price_minor !== null"
                        class="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <SubmissionBadge status="pending" />
                        {{ money(row.pending_price_minor) }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button size="sm" @click="propose(row)">{{
                            t('Propose new price')
                        }}</Button>
                        <Button
                            v-if="row.pending_id"
                            size="sm"
                            variant="ghost"
                            @click="withdrawPending(row)"
                            >{{ t('Withdraw') }}</Button
                        >
                    </div>
                </li>
            </ul>

            <!-- Table on larger screens -->
            <div
                v-if="visibleRows.length"
                class="hidden overflow-hidden rounded-2xl border border-border bg-card md:block"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/40 text-left text-xs text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">
                                {{ t('Service') }}
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                {{ t('Catalog price') }}
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                {{ t('Your price') }}
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                {{ t('Awaiting approval') }}
                            </th>
                            <th scope="col" class="px-4 py-3">
                                <span class="sr-only">{{ t('Actions') }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="row in visibleRows" :key="row.id">
                            <td class="px-4 py-3 font-medium">
                                {{ row.title }}
                                <span
                                    v-if="row.owned"
                                    class="ml-1 text-xs font-normal text-muted-foreground"
                                    >({{ t('your service') }})</span
                                >
                            </td>
                            <td class="px-4 py-3">{{ catalogLabel(row) }}</td>
                            <td class="px-4 py-3 tabular-nums">
                                {{
                                    row.personal_price_minor !== null
                                        ? money(row.personal_price_minor)
                                        : t('Not set')
                                }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="row.pending_price_minor !== null"
                                    class="tabular-nums"
                                >
                                    {{ money(row.pending_price_minor) }}
                                    <span class="text-xs text-muted-foreground"
                                        >·
                                        {{ relative(row.pending_since) }}</span
                                    >
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <Button
                                    v-if="row.pending_id"
                                    size="sm"
                                    variant="ghost"
                                    @click="withdrawPending(row)"
                                    >{{ t('Withdraw') }}</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="propose(row)"
                                    >{{ t('Propose new price') }}</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <PartnerDialog
            v-if="selected"
            v-model:open="open"
            :title="t('New price for :service', { service: selected.title })"
            :description="
                t(
                    'Your current price stays in effect until an admin approves the new one.',
                )
            "
            :submit-label="t('Send for approval')"
            :processing="form.processing"
            @submit="submit"
        >
            <p
                v-if="domainError(form.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(form.errors) }}
            </p>
            <FormField
                id="price-rupees"
                :label="t('Price (₹)')"
                required
                :error="form.errors.price_rupees"
            >
                <Input
                    id="price-rupees"
                    v-model="form.price_rupees"
                    type="number"
                    min="1"
                    step="1"
                    inputmode="numeric"
                />
            </FormField>
        </PartnerDialog>
    </div>
</template>
