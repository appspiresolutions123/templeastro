<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { SearchX, ShieldCheck, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import PrivacyActions from '@/components/admin/ops/users/PrivacyActions.vue';
import type { PrivacyRow, UserRow } from '@/components/admin/ops/users/types';
import { accountTone, privacyTone } from '@/components/admin/ops/users/types';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    exportMethod as usersExport,
    index as usersIndex,
    show as userShow,
} from '@/routes/admin/users';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Users', href: '/admin/users' }] },
});

type Filters = {
    tab: 'accounts' | 'privacy';
    q: string;
    type: string;
    status: string;
    last_login: string;
    sort: string;
    privacy_status: string;
    privacy_type: string;
};

const props = defineProps<{
    filters: Filters;
    users: Paginated<UserRow>;
    lookupMatched: boolean | null;
    privacyRequests: Paginated<PrivacyRow> | null;
    openPrivacyCount: number;
    retentionCategories: Option[];
    can: { processPrivacy: boolean };
}>();

const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters(usersIndex.url(), { ...props.filters });

const isAccounts = computed(() => props.filters.tab === 'accounts');

const page = usePage();
const canExport = computed(() =>
    (page.props.auth?.user?.permissions ?? []).includes('access.manage'),
);

const exportFilters = computed(() => ({
    q: props.filters.q,
    type: props.filters.type,
    status: props.filters.status,
    last_login: props.filters.last_login,
    sort: props.filters.sort,
}));

const views = computed(() => [
    {
        key: 'devotees',
        label: 'Devotees',
        href: usersIndex.url(),
        active: isAccounts.value && props.filters.type === 'devotee',
    },
    {
        key: 'staff',
        label: 'Staff',
        href: usersIndex.url({ query: { type: 'staff' } }),
        active: isAccounts.value && props.filters.type === 'staff',
    },
    {
        key: 'suspended',
        label: 'Suspended',
        href: usersIndex.url({ query: { status: 'suspended' } }),
        active:
            isAccounts.value &&
            props.filters.type === 'devotee' &&
            props.filters.status === 'suspended',
    },
    {
        key: 'privacy',
        label: 'Privacy requests',
        href: usersIndex.url({ query: { tab: 'privacy' } }),
        active: !isAccounts.value,
        count: props.openPrivacyCount || null,
    },
]);

const typeOptions: Option[] = [
    { value: 'devotee', label: 'Devotees' },
    { value: 'staff', label: 'Staff' },
];
const statusOptions: Option[] = [
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'deleted', label: 'Deleted (anonymised)' },
];
const lastLoginOptions: Option[] = [
    { value: '7d', label: 'Signed in within 7 days' },
    { value: '30d', label: 'Signed in within 30 days' },
    { value: 'dormant', label: 'Dormant (90+ days)' },
    { value: 'never', label: 'Never signed in' },
];
const privacyStatusOptions: Option[] = [
    { value: 'requested', label: 'Requested' },
    { value: 'verifying', label: 'Verifying' },
    { value: 'processing', label: 'Processing' },
    { value: 'completed', label: 'Completed' },
    { value: 'rejected', label: 'Rejected' },
];
const privacyTypeOptions: Option[] = [
    { value: 'export', label: 'Data export' },
    { value: 'deletion', label: 'Deletion' },
    { value: 'consent_withdrawal', label: 'Consent withdrawal' },
];

const accountChips = computed(() =>
    chips({
        q: { label: 'Lookup' },
        type: { label: 'Type', options: typeOptions },
        status: { label: 'Status', options: statusOptions },
        last_login: { label: 'Sign-in', options: lastLoginOptions },
    }),
);

const privacyChips = computed(() =>
    chips({
        privacy_status: { label: 'Status', options: privacyStatusOptions },
        privacy_type: { label: 'Type', options: privacyTypeOptions },
    }),
);

/* Clearing keeps the tab; the server falls back to devotee accounts. */
const clearAccounts = () =>
    apply({ q: '', type: 'devotee', status: '', last_login: '' });
const clearPrivacy = () => apply({ privacy_status: '', privacy_type: '' });

const columns = [
    { key: 'name', label: 'Account', sortable: 'name' },
    { key: 'status', label: 'Status' },
    {
        key: 'activity',
        label: 'Bookings / cases',
        class: 'hidden xl:table-cell',
    },
    {
        key: 'created_at',
        label: 'Joined',
        sortable: 'joined',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'last_login_at', label: 'Last sign-in', sortable: 'last_login' },
];

const privacyColumns = [
    { key: 'reference', label: 'Request' },
    { key: 'user', label: 'Account' },
    { key: 'status', label: 'Status' },
    { key: 'created_at', label: 'Received', class: 'hidden xl:table-cell' },
    { key: 'handler', label: 'Handler', class: 'hidden xl:table-cell' },
    { key: 'actions', label: 'Action' },
];

const rowHref = (row: UserRow) => userShow.url(row.id);
</script>

<template>
    <Head title="Users" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Users"
            description="Masked account lookup by exact email or TA-, SC- or PR- reference. Every account you open is logged."
        >
            <template v-if="isAccounts && canExport" #actions>
                <ExportDialog
                    :url="usersExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                    description="Downloads the current filtered account list: account ID, type, first name and initial, masked email, status, booking and case counts and dates. Contact details are always masked. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: dormant account review for Q4."
                />
            </template>
        </AdminPageHeader>

        <FilterChips label="User views" :options="views" />

        <template v-if="isAccounts">
            <ListToolbar
                v-model:search="filters.q"
                search-placeholder="Exact email or reference"
                search-label="Look up by exact email, or a TA-, SC- or PR- reference"
                :total="users.total"
                :noun="['account', 'accounts']"
                :chips="accountChips"
                label="Account lookup"
                @search="applyDebounced(600)"
                @remove="remove"
                @clear="clearAccounts"
            >
                <NativeSelect
                    v-model="filters.type"
                    aria-label="Account type"
                    :options="typeOptions"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.status"
                    aria-label="Status"
                    :options="statusOptions"
                    placeholder="Any status"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.last_login"
                    aria-label="Last sign-in"
                    :options="lastLoginOptions"
                    placeholder="Any sign-in"
                    @change="apply()"
                />
            </ListToolbar>

            <InfoCallout
                v-if="lookupMatched === false"
                tone="info"
                title="No account found"
            >
                Lookups only match an exact email address or a TA-/SC-/PR-
                reference. Partial names are not searchable by design.
            </InfoCallout>

            <EmptyState
                v-else-if="!users.data.length && !processing"
                :icon="accountChips.length ? SearchX : UserRound"
                :title="
                    accountChips.length
                        ? 'No accounts match these filters'
                        : 'No accounts yet'
                "
            >
                <Button
                    v-if="accountChips.length"
                    variant="outline"
                    size="sm"
                    @click="clearAccounts"
                    >Clear filters</Button
                >
            </EmptyState>

            <template v-if="users.data.length || processing">
                <DataTable
                    :columns="columns"
                    :rows="users.data"
                    row-key="id"
                    :sort="filters.sort"
                    :loading="processing"
                    :row-href="rowHref"
                    caption="Accounts"
                    @sort="sortBy"
                >
                    <template #cell-name="{ row }">
                        <Link
                            :href="userShow.url(row.id)"
                            class="font-medium hover:text-gold hover:underline"
                            >{{ row.name }}</Link
                        >
                        <span
                            v-if="row.is_staff"
                            class="ml-1.5 inline-flex items-center gap-1 align-middle text-xs text-gold"
                            ><ShieldCheck class="size-3" aria-hidden="true" />
                            Staff</span
                        >
                        <span
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ row.email }}</span
                        >
                    </template>
                    <template #cell-status="{ row }"
                        ><StatusBadge
                            :label="row.status"
                            :tone="accountTone[row.status] ?? 'info'"
                            class="capitalize"
                    /></template>
                    <template #cell-activity="{ row }"
                        ><span class="tabular-nums"
                            >{{ row.bookings_count ?? 0 }} /
                            {{ row.cases_count ?? 0 }}</span
                        ></template
                    >
                    <template #cell-created_at="{ row }"
                        ><TimeStamp :value="row.created_at" :relative="false"
                    /></template>
                    <template #cell-last_login_at="{ row }"
                        ><TimeStamp :value="row.last_login_at"
                    /></template>
                </DataTable>

                <ListPagination :paginator="users" />
            </template>
        </template>

        <template v-else-if="privacyRequests">
            <ListToolbar
                :searchable="false"
                :total="privacyRequests.total"
                :noun="['request', 'requests']"
                :chips="privacyChips"
                :density="false"
                label="Privacy filters"
                @remove="remove"
                @clear="clearPrivacy"
            >
                <NativeSelect
                    v-model="filters.privacy_status"
                    aria-label="Status"
                    :options="privacyStatusOptions"
                    placeholder="Any status"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.privacy_type"
                    aria-label="Request type"
                    :options="privacyTypeOptions"
                    placeholder="Any type"
                    @change="apply()"
                />
            </ListToolbar>

            <p class="text-sm text-muted-foreground">
                Verify identity before disclosing or changing records. Deletion
                keeps booking and financial records required for accounting and
                disputes.
            </p>

            <DataTable
                :columns="privacyColumns"
                :rows="privacyRequests.data"
                row-key="id"
                :loading="processing"
                empty="No privacy requests in this view."
            >
                <template #cell-reference="{ row }">
                    <span class="font-mono text-sm font-semibold">{{
                        row.reference
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        row.type_label
                    }}</span>
                </template>
                <template #cell-user="{ row }">
                    <Link
                        v-if="row.user_id"
                        :href="userShow.url(row.user_id)"
                        class="text-sm hover:text-gold hover:underline"
                        >{{ row.user_name }}</Link
                    >
                    <span
                        class="block font-mono text-xs text-muted-foreground"
                        >{{ row.user_email ?? '—' }}</span
                    >
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :label="row.status_label"
                        :tone="privacyTone[row.status] ?? 'info'"
                    />
                    <span
                        v-if="row.retained_categories.length"
                        class="mt-1 block text-xs text-muted-foreground"
                        >Retained:
                        {{
                            row.retained_categories
                                .join(', ')
                                .replaceAll('_', ' ')
                        }}</span
                    >
                </template>
                <template #cell-created_at="{ row }"
                    ><TimeStamp :value="row.created_at"
                /></template>
                <template #cell-handler="{ row }"
                    ><span
                        :class="row.handler ? '' : 'text-muted-foreground'"
                        >{{ row.handler ?? 'Unassigned' }}</span
                    ></template
                >
                <template #cell-actions="{ row }">
                    <PrivacyActions
                        v-if="can.processPrivacy"
                        :request="row"
                        :categories="retentionCategories"
                    />
                    <span v-else class="text-xs text-muted-foreground"
                        >Privacy owner only</span
                    >
                </template>
            </DataTable>

            <ListPagination :paginator="privacyRequests" />
        </template>
    </div>
</template>
