<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    BadgeCheck,
    BusFront,
    ExternalLink,
    Pencil,
    SearchX,
    ShieldHalf,
    ShieldOff,
    UserPlus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    index,
    revoke,
    update,
    verify,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/OperatorController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import type { Option } from '@/types/admin';
import type { Compliance } from '@/types/pilgrimage';

type OperatorRow = {
    id: number;
    name: string;
    city: string | null;
    verification_label: string;
    bookable: boolean;
    is_published: boolean;
    has_login: boolean;
    portal_enabled: boolean;
    packages_count: number;
    live_packages_count: number;
    compliance: Compliance;
};

type Filters = { compliance: string; portal: string; q: string };

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Packages', href: '/admin/pilgrimages' },
            { title: 'Operators' },
        ],
    },
});

const props = defineProps<{
    operators: OperatorRow[];
    filters: Filters;
    counts: {
        total: number;
        verified: number;
        to_verify: number;
        incomplete: number;
    };
}>();

const { date } = useFormat();
const { filters, apply, applyDebounced, clear, remove, chips, processing } =
    useQueryFilters<Filters>(index.url(), { ...props.filters });

const complianceOptions: Option[] = [
    { value: 'to_verify', label: 'Ready to verify' },
    { value: 'incomplete', label: 'Details incomplete' },
    { value: 'verified', label: 'Verified' },
];
const portalOptions: Option[] = [
    { value: 'yes', label: 'Has portal login' },
    { value: 'no', label: 'No portal login' },
];

const quickViews = computed(() =>
    [
        { key: 'all', value: '', label: 'All', count: props.counts.total },
        {
            key: 'to_verify',
            value: 'to_verify',
            label: 'Ready to verify',
            count: props.counts.to_verify,
        },
        {
            key: 'incomplete',
            value: 'incomplete',
            label: 'Incomplete',
            count: props.counts.incomplete,
        },
        {
            key: 'verified',
            value: 'verified',
            label: 'Verified',
            count: props.counts.verified,
        },
    ].map((preset) => ({
        key: preset.key,
        label: preset.label,
        count: preset.count,
        href: index.url({
            query: preset.value ? { compliance: preset.value } : {},
        }),
        active:
            props.filters.compliance === preset.value &&
            !props.filters.portal &&
            !props.filters.q,
    })),
);

const activeChips = computed(() =>
    chips({
        q: { label: 'Name' },
        compliance: { label: 'Compliance', options: complianceOptions },
        portal: { label: 'Portal', options: portalOptions },
    }),
);

const hasFilters = computed(() =>
    Object.values(props.filters).some((value) => value !== ''),
);

const columns = [
    { key: 'name', label: 'Operator' },
    { key: 'compliance', label: 'Compliance' },
    {
        key: 'details',
        label: 'Licence / GSTIN',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'packages', label: 'Packages' },
    { key: 'actions', label: '', class: 'w-px text-right' },
];

const complianceState = (row: OperatorRow) =>
    row.compliance.verified
        ? { tone: 'success', label: 'Verified' }
        : row.compliance.complete
          ? { tone: 'warning', label: 'Ready to verify' }
          : { tone: 'danger', label: 'Incomplete' };

/* Dialogs */
const current = ref<OperatorRow | null>(null);
const mode = ref<'edit' | 'verify' | 'revoke' | null>(null);
const dialogOpen = computed({
    get: () => mode.value !== null,
    set: (value: boolean) => {
        if (!value) {
            mode.value = null;
        }
    },
});
const details = useForm({
    licence_number: '',
    tax_registration: '',
    insurance_note: '',
});
const decision = useForm({ note: '', reason: '' });
const decisionError = computed(
    () => (decision.errors as Record<string, string | undefined>).domain,
);

const openDialog = (
    operator: OperatorRow,
    next: 'edit' | 'verify' | 'revoke',
) => {
    current.value = operator;
    mode.value = next;
    details.licence_number = operator.compliance.licence_number ?? '';
    details.tax_registration = operator.compliance.tax_registration ?? '';
    details.insurance_note = operator.compliance.insurance_note ?? '';
    decision.reset();
    details.clearErrors();
    decision.clearErrors();
};

const submit = () => {
    if (!current.value) {
        return;
    }

    const options = {
        preserveScroll: true,
        onSuccess: () => (mode.value = null),
    };

    if (mode.value === 'edit') {
        details.put(update.url(current.value.id), options);
    } else if (mode.value === 'verify') {
        decision.post(verify.url(current.value.id), options);
    } else if (mode.value === 'revoke') {
        decision.post(revoke.url(current.value.id), options);
    }
};

const rowMenu = (operator: OperatorRow): ActionMenuItem[] => [
    {
        label: 'Edit compliance details',
        icon: Pencil,
        onSelect: () => openDialog(operator, 'edit'),
    },
    {
        label: 'Provider record',
        icon: ExternalLink,
        href: `/admin/providers/${operator.id}`,
    },
    {
        label: 'Packages',
        icon: BusFront,
        href: `/admin/pilgrimages?operator=${operator.id}`,
    },
    ...(operator.compliance.verified
        ? [
              {
                  label: 'Withdraw verification',
                  icon: ShieldOff,
                  destructive: true,
                  separated: true,
                  onSelect: () => openDialog(operator, 'revoke'),
              },
          ]
        : []),
];

const dialogTitle = computed(() =>
    mode.value === 'edit'
        ? `Compliance details · ${current.value?.name}`
        : mode.value === 'verify'
          ? `Verify ${current.value?.name}`
          : `Withdraw verification · ${current.value?.name}`,
);
</script>

<template>
    <Head title="Tour operators" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Tour operators"
            description="Packages go live only when the operator is approved, published and their licence, tax registration and insurance are verified."
        >
            <template #actions>
                <Button variant="outline" as-child
                    ><Link href="/admin/providers?type=tour_operator"
                        ><UserPlus aria-hidden="true" /> Add operator</Link
                    ></Button
                >
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Search by name"
            search-label="Search operators by name"
            :total="operators.length"
            :noun="['operator', 'operators']"
            :chips="activeChips"
            label="Operator filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.compliance"
                aria-label="Compliance"
                :options="complianceOptions"
                placeholder="Any compliance"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.portal"
                aria-label="Portal login"
                :options="portalOptions"
                placeholder="Any portal state"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!operators.length && !processing"
            :icon="hasFilters ? SearchX : ShieldHalf"
            :title="
                hasFilters
                    ? 'No operators match these filters'
                    : 'No tour operators yet'
            "
            :description="
                hasFilters
                    ? 'Try another quick view or clear the filters.'
                    : 'Use “Add partner” on the Providers page and choose Tour operator.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>

        <DataTable
            v-else
            :columns="columns"
            :rows="operators"
            row-key="id"
            :loading="processing"
            caption="Tour operators"
        >
            <template #cell-name="{ row }">
                <Link
                    :href="`/admin/providers/${row.id}`"
                    class="font-medium hover:text-gold hover:underline"
                    >{{ row.name }}</Link
                >
                <span class="block text-xs text-muted-foreground"
                    >{{ row.city ?? '—' }} · {{ row.verification_label
                    }}{{ row.is_published ? ', published' : '' }} ·
                    {{
                        row.has_login
                            ? row.portal_enabled
                                ? 'portal active'
                                : 'portal off'
                            : 'no portal login'
                    }}</span
                >
            </template>
            <template #cell-compliance="{ row }">
                <StatusBadge
                    :tone="complianceState(row).tone"
                    :label="complianceState(row).label"
                />
                <span
                    v-if="row.compliance.verified_at"
                    class="mt-1 block text-xs text-muted-foreground"
                    >{{ date(row.compliance.verified_at)
                    }}{{
                        row.compliance.verifier
                            ? ` · ${row.compliance.verifier}`
                            : ''
                    }}</span
                >
                <span
                    v-else-if="row.compliance.verification_note"
                    class="mt-1 block max-w-56 text-xs text-vermilion"
                    >{{ row.compliance.verification_note }}</span
                >
            </template>
            <template #cell-details="{ row }">
                <dl class="grid gap-0.5 text-xs">
                    <div class="flex gap-1.5">
                        <dt class="text-muted-foreground">Licence</dt>
                        <dd>{{ row.compliance.licence_number || '—' }}</dd>
                    </div>
                    <div class="flex gap-1.5">
                        <dt class="text-muted-foreground">GSTIN</dt>
                        <dd>{{ row.compliance.tax_registration || '—' }}</dd>
                    </div>
                    <div class="flex gap-1.5">
                        <dt class="text-muted-foreground">Insurance</dt>
                        <dd class="max-w-56 truncate">
                            {{ row.compliance.insurance_note || '—' }}
                        </dd>
                    </div>
                </dl>
            </template>
            <template #cell-packages="{ row }">
                <span class="tabular-nums"
                    >{{ row.live_packages_count }} live /
                    {{ row.packages_count }}</span
                >
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-2">
                    <Button
                        v-if="!row.compliance.verified"
                        size="sm"
                        :disabled="!row.compliance.complete"
                        :title="
                            row.compliance.complete
                                ? undefined
                                : 'Record licence, GSTIN and insurance first'
                        "
                        @click="openDialog(row, 'verify')"
                        ><BadgeCheck aria-hidden="true" /> Verify</Button
                    >
                    <ActionMenu
                        :items="rowMenu(row)"
                        :label="`Actions for ${row.name}`"
                    />
                </div>
            </template>
        </DataTable>

        <ActionDialog
            v-model:open="dialogOpen"
            :title="dialogTitle"
            :description="
                mode === 'verify'
                    ? 'Confirm you checked the documents. Their packages can then be published.'
                    : mode === 'revoke'
                      ? 'Their packages are hidden from devotees immediately.'
                      : 'Changing a verified detail clears the verification.'
            "
            :submit-label="
                mode === 'edit'
                    ? 'Save details'
                    : mode === 'verify'
                      ? 'Verify operator'
                      : 'Withdraw verification'
            "
            :destructive="mode === 'revoke'"
            :processing="details.processing || decision.processing"
            @submit="submit"
        >
            <template v-if="mode === 'edit'">
                <FormField
                    id="licence"
                    label="Licence or registration number"
                    :error="details.errors.licence_number"
                    ><Input
                        id="licence"
                        v-model="details.licence_number"
                        maxlength="80"
                /></FormField>
                <FormField
                    id="gstin"
                    label="Tax registration (GSTIN)"
                    :error="details.errors.tax_registration"
                    ><Input
                        id="gstin"
                        v-model="details.tax_registration"
                        maxlength="40"
                /></FormField>
                <FormField
                    id="insurance"
                    label="Insurance or permit note"
                    :error="details.errors.insurance_note"
                    ><TextArea
                        id="insurance"
                        v-model="details.insurance_note"
                        :rows="3"
                        maxlength="1000"
                /></FormField>
            </template>
            <FormField
                v-else-if="mode === 'verify'"
                id="note"
                label="Verification note (optional)"
                :error="decision.errors.note"
                ><TextArea
                    id="note"
                    v-model="decision.note"
                    :rows="2"
                    maxlength="500"
            /></FormField>
            <FormField
                v-else
                id="reason"
                label="Reason"
                required
                :error="decision.errors.reason"
                ><TextArea
                    id="reason"
                    v-model="decision.reason"
                    :rows="2"
                    maxlength="500"
            /></FormField>
            <p v-if="decisionError" class="text-sm text-vermilion" role="alert">
                {{ decisionError }}
            </p>
        </ActionDialog>
    </div>
</template>
