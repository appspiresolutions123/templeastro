<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { Ban, Eye, EyeOff, LogOut, RotateCcw, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import PrivacyActions from '@/components/admin/ops/users/PrivacyActions.vue';
import type {
    AccountDetail,
    ConsentRow,
    PrivacyRow,
    UserCaseRow,
} from '@/components/admin/ops/users/types';
import { accountTone, privacyTone } from '@/components/admin/ops/users/types';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import { show as caseShow } from '@/routes/admin/support';
import {
    index as usersIndex,
    reactivate,
    show as userShow,
    suspend,
} from '@/routes/admin/users';
import { revoke as revokeSessions } from '@/routes/admin/users/sessions';
import type { BookingRow, Option } from '@/types/admin';

const props = defineProps<{
    account: AccountDetail;
    bookings: BookingRow[];
    bookingCounts: {
        total: number;
        active: number;
        exceptions: number;
        completed: number;
        closed: number;
    };
    cases: UserCaseRow[];
    privacyRequests: PrivacyRow[];
    consents: ConsentRow[];
    retentionCategories: Option[];
    contactAccess: {
        can_unmask: boolean;
        unmasked: boolean;
        purpose: string | null;
        purpose_label: string | null;
        purposes: Option[];
    };
    can: {
        manageAccess: boolean;
        processPrivacy: boolean;
        viewBookings: boolean;
        manageSupport: boolean;
        isSelf: boolean;
    };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Users', href: usersIndex.url() },
        { title: props.account.name, href: '' },
    ],
});

const { appointment } = useFormat();

const statusOpen = ref(false);
const sessionsOpen = ref(false);
const statusForm = useForm({ reason: '' });
const sessionsForm = useForm({});

const submitStatus = () => {
    const url =
        props.account.status === 'suspended'
            ? reactivate.url(props.account.id)
            : suspend.url(props.account.id);

    statusForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            statusOpen.value = false;
            statusForm.reset();
        },
    });
};

const submitSessions = () =>
    sessionsForm.post(revokeSessions.url(props.account.id), {
        preserveScroll: true,
        onSuccess: () => (sessionsOpen.value = false),
    });

const accessPurpose = ref(props.contactAccess.purpose ?? '');
const accessError = ref('');

const revealContact = () => {
    if (!accessPurpose.value) {
        accessError.value = 'Choose why you need the contact details.';

        return;
    }

    accessError.value = '';
    router.get(
        userShow.url(props.account.id),
        { purpose: accessPurpose.value },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};

const hideContact = () => {
    accessPurpose.value = '';
    router.get(
        userShow.url(props.account.id),
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
};

const bookingColumns = [
    { key: 'reference', label: 'Booking' },
    { key: 'service', label: 'Service' },
    { key: 'status', label: 'Status' },
    { key: 'when', label: 'When', class: 'hidden 2xl:table-cell' },
];

const caseColumns = [
    { key: 'reference', label: 'Case' },
    { key: 'status', label: 'Status' },
    { key: 'assignee', label: 'Assignee', class: 'hidden 2xl:table-cell' },
    { key: 'updated_at', label: 'Updated' },
];

const bookingHref = (row: BookingRow) =>
    props.can.viewBookings ? bookingShow.url(row.id) : null;
const caseHref = (row: { id: string | number }) =>
    props.can.manageSupport ? caseShow.url(String(row.id)) : null;

const canChange = computed(
    () =>
        props.can.manageAccess &&
        props.account.status !== 'deleted' &&
        !props.can.isSelf,
);

const accountActions = computed<ActionMenuItem[]>(() =>
    canChange.value
        ? [
              {
                  label: 'End all sessions',
                  icon: LogOut,
                  disabled: props.account.sessions_count === 0,
                  onSelect: () => (sessionsOpen.value = true),
              },
              ...(props.account.status === 'suspended'
                  ? []
                  : [
                        {
                            label: 'Suspend account',
                            icon: Ban,
                            destructive: true,
                            separated: true,
                            onSelect: () => (statusOpen.value = true),
                        },
                    ]),
          ]
        : [],
);

const bookingStats = computed(() => [
    { label: 'Active', value: props.bookingCounts.active, tone: 'text-info' },
    {
        label: 'Exceptions',
        value: props.bookingCounts.exceptions,
        tone: props.bookingCounts.exceptions ? 'text-vermilion' : '',
    },
    {
        label: 'Completed',
        value: props.bookingCounts.completed,
        tone: 'text-success',
    },
    { label: 'Closed', value: props.bookingCounts.closed, tone: '' },
]);
</script>

<template>
    <Head :title="`User ${account.name}`" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader :title="account.name">
            <template #badge>
                <StatusBadge
                    :label="account.status"
                    :tone="accountTone[account.status] ?? 'info'"
                    class="capitalize"
                />
                <span
                    v-if="account.is_staff"
                    class="inline-flex items-center gap-1 text-xs font-medium text-gold"
                    ><ShieldCheck class="size-3.5" aria-hidden="true" />
                    Staff</span
                >
            </template>
            <template #meta>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                >
                    <span class="font-mono">{{ account.email }}</span>
                    <template v-if="account.is_staff">
                        <span aria-hidden="true">·</span>
                        <span>{{
                            account.two_factor_enabled
                                ? 'Two-factor on'
                                : 'Two-factor off'
                        }}</span>
                    </template>
                    <span aria-hidden="true">·</span>
                    <span
                        >{{ account.sessions_count }} active
                        {{
                            account.sessions_count === 1
                                ? 'session'
                                : 'sessions'
                        }}</span
                    >
                </p>
            </template>
            <template v-if="canChange" #actions>
                <Button
                    v-if="account.status === 'suspended'"
                    @click="statusOpen = true"
                >
                    <RotateCcw class="size-4" aria-hidden="true" />
                    Reactivate
                </Button>
                <ActionMenu
                    :items="accountActions"
                    label="Account actions"
                    show-label
                />
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="account.status === 'deleted'"
            tone="info"
            title="Anonymised account"
        >
            Personal data was removed after a verified deletion request. Booking
            and financial records remain for accounting and dispute obligations.
        </InfoCallout>
        <InfoCallout
            v-else-if="account.status === 'suspended'"
            tone="warning"
            title="Suspended"
        >
            This account cannot sign in or act until it is reactivated.
        </InfoCallout>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 xl:col-span-2">
                <section aria-labelledby="bookings-title" class="grid gap-3">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2
                                id="bookings-title"
                                class="text-base font-semibold"
                            >
                                Bookings
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ bookingCounts.total }} submitted · latest 10
                                shown
                            </p>
                        </div>
                        <dl class="flex gap-4 text-sm">
                            <div
                                v-for="stat in bookingStats"
                                :key="stat.label"
                                class="text-right"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ stat.label }}
                                </dt>
                                <dd
                                    class="font-semibold tabular-nums"
                                    :class="stat.tone"
                                >
                                    {{ stat.value }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <DataTable
                        :columns="bookingColumns"
                        :rows="bookings"
                        row-key="id"
                        :row-href="bookingHref"
                        empty="No submitted bookings."
                    >
                        <template #cell-reference="{ row }">
                            <Link
                                v-if="can.viewBookings"
                                :href="bookingShow.url(row.id)"
                                class="font-mono text-sm font-semibold whitespace-nowrap hover:text-gold hover:underline"
                                >{{ row.reference }}</Link
                            >
                            <span v-else class="font-mono text-sm">{{
                                row.reference
                            }}</span>
                        </template>
                        <template #cell-service="{ row }">
                            <span class="text-sm">{{ row.service }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                row.domain_label
                            }}</span>
                        </template>
                        <template #cell-status="{ row }"
                            ><StatusBadge
                                :label="row.status_label"
                                :tone="row.tone"
                        /></template>
                        <template #cell-when="{ row }">
                            <span class="text-sm">{{
                                row.scheduled_start
                                    ? appointment(
                                          row.scheduled_start,
                                          row.timezone,
                                      )
                                    : `Preferred ${row.preferred_date ?? '—'}`
                            }}</span>
                        </template>
                    </DataTable>
                </section>

                <section aria-labelledby="cases-title" class="grid gap-3">
                    <h2 id="cases-title" class="text-base font-semibold">
                        Support cases
                    </h2>
                    <DataTable
                        :columns="caseColumns"
                        :rows="cases"
                        row-key="id"
                        :row-href="caseHref"
                        empty="No support cases."
                    >
                        <template #cell-reference="{ row }">
                            <Link
                                v-if="can.manageSupport"
                                :href="caseShow.url(row.id)"
                                class="font-mono text-sm font-semibold whitespace-nowrap hover:text-gold hover:underline"
                                >{{ row.reference }}</Link
                            >
                            <span v-else class="font-mono text-sm">{{
                                row.reference
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                row.subject
                            }}</span>
                        </template>
                        <template #cell-status="{ row }"
                            ><StatusBadge
                                :label="row.status_label"
                                tone="info"
                                :dot="false"
                        /></template>
                        <template #cell-assignee="{ row }">{{
                            row.assignee ?? 'Unassigned'
                        }}</template>
                        <template #cell-updated_at="{ row }"
                            ><TimeStamp :value="row.updated_at"
                        /></template>
                    </DataTable>
                </section>

                <Panel id="privacy" title="Privacy requests" flush>
                    <ul
                        v-if="privacyRequests.length"
                        class="divide-y divide-border"
                    >
                        <li
                            v-for="request in privacyRequests"
                            :key="request.id"
                            class="flex flex-col gap-2 px-5 py-4"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <p class="text-sm">
                                    <span class="font-mono font-semibold">{{
                                        request.reference
                                    }}</span>
                                    <span class="text-muted-foreground">
                                        · {{ request.type_label }}</span
                                    >
                                </p>
                                <StatusBadge
                                    :label="request.status_label"
                                    :tone="
                                        privacyTone[request.status] ?? 'info'
                                    "
                                />
                            </div>
                            <p
                                v-if="request.scope_note"
                                class="text-sm text-muted-foreground"
                            >
                                {{ request.scope_note }}
                            </p>
                            <p
                                v-if="request.notes"
                                class="text-xs whitespace-pre-line text-muted-foreground"
                            >
                                {{ request.notes }}
                            </p>
                            <p
                                v-if="request.retained_categories.length"
                                class="text-xs text-muted-foreground"
                            >
                                Retained:
                                {{
                                    request.retained_categories
                                        .join(', ')
                                        .replaceAll('_', ' ')
                                }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Received
                                <TimeStamp
                                    :value="request.created_at"
                                    :relative="false"
                                />
                                <template v-if="request.handler">
                                    · handled by {{ request.handler }}</template
                                >
                                <template v-if="request.export_ready">
                                    · export expires
                                    <TimeStamp
                                        :value="request.export_expires_at"
                                        :relative="false"
                                /></template>
                            </p>
                            <PrivacyActions
                                v-if="can.processPrivacy"
                                :request="request"
                                :categories="retentionCategories"
                            />
                        </li>
                    </ul>
                    <p v-else class="px-5 py-6 text-sm text-muted-foreground">
                        No privacy requests.
                    </p>
                </Panel>
            </div>

            <aside class="flex flex-col gap-6" aria-label="Profile">
                <Panel id="profile" title="Profile">
                    <div
                        v-if="contactAccess.can_unmask"
                        class="mb-4 flex flex-col gap-3 rounded-xl border border-border bg-muted/30 p-3"
                    >
                        <template v-if="contactAccess.unmasked">
                            <p class="text-sm">
                                Contact details shown for:
                                <span class="font-medium">{{
                                    contactAccess.purpose_label
                                }}</span>
                                (logged).
                            </p>
                            <Button
                                variant="ghost"
                                size="sm"
                                class="min-h-9 self-start"
                                @click="hideContact"
                            >
                                <EyeOff class="size-4" aria-hidden="true" />
                                Mask again
                            </Button>
                        </template>
                        <form
                            v-else
                            class="flex flex-col gap-2"
                            @submit.prevent="revealContact"
                        >
                            <FormField
                                id="access-purpose"
                                label="Purpose for viewing contact details"
                                :error="accessError"
                            >
                                <template
                                    #default="{ id, describedBy, invalid }"
                                >
                                    <NativeSelect
                                        :id="id"
                                        v-model="accessPurpose"
                                        :options="contactAccess.purposes"
                                        placeholder="Choose a purpose"
                                        :aria-describedby="describedBy"
                                        :aria-invalid="invalid"
                                    />
                                </template>
                            </FormField>
                            <Button
                                type="submit"
                                size="sm"
                                variant="outline"
                                class="min-h-9 self-start"
                            >
                                <Eye class="size-4" aria-hidden="true" />
                                Show contact details
                            </Button>
                        </form>
                    </div>
                    <KeyValueList
                        :items="[
                            {
                                key: 'email',
                                label: 'Email',
                                value: account.email,
                            },
                            {
                                key: 'phone',
                                label: 'Phone',
                                value: account.phone,
                            },
                            {
                                key: 'locale',
                                label: 'Language',
                                value:
                                    account.locale === 'te'
                                        ? 'Telugu'
                                        : 'English',
                            },
                            { key: 'city', label: 'City', value: account.city },
                            {
                                key: 'created',
                                label: 'Joined',
                                value: account.created_at,
                            },
                            {
                                key: 'login',
                                label: 'Last sign-in',
                                value: account.last_login_at,
                            },
                            {
                                key: 'terms',
                                label: 'Terms accepted',
                                value: account.terms_accepted_at,
                            },
                            {
                                key: 'notices',
                                label: 'Service notices',
                                value: account.service_notices ? 'On' : 'Off',
                            },
                            {
                                key: 'marketing',
                                label: 'Marketing',
                                value: account.marketing_opt_in
                                    ? 'Opted in'
                                    : 'Not opted in',
                            },
                        ]"
                    >
                        <template #value-email="{ item }"
                            ><span class="font-mono text-xs">{{
                                item.value
                            }}</span></template
                        >
                        <template #value-created="{ item }"
                            ><TimeStamp
                                :value="item.value as string | null"
                                :relative="false"
                        /></template>
                        <template #value-login="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-terms="{ item }"
                            ><TimeStamp
                                :value="item.value as string | null"
                                :relative="false"
                        /></template>
                    </KeyValueList>
                </Panel>

                <Panel
                    v-if="account.is_staff"
                    id="roles"
                    title="Effective roles"
                >
                    <ul
                        v-if="account.roles.length"
                        class="flex flex-col gap-2 text-sm"
                    >
                        <li
                            v-for="role in account.roles"
                            :key="role.role"
                            class="flex items-center justify-between gap-2"
                        >
                            <span>{{ role.label }}</span>
                            <span class="text-xs text-muted-foreground"
                                >{{ role.expires_at ? 'expires' : 'no expiry' }}
                                <TimeStamp
                                    v-if="role.expires_at"
                                    :value="role.expires_at"
                                    :relative="false"
                            /></span>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No effective roles — this account cannot open the
                        console.
                    </p>
                </Panel>

                <Panel id="consents" title="Consent records" flush>
                    <ul v-if="consents.length" class="divide-y divide-border">
                        <li
                            v-for="consent in consents"
                            :key="consent.id"
                            class="flex items-center justify-between gap-2 px-5 py-3 text-sm"
                        >
                            <span>{{ consent.purpose }}</span>
                            <span
                                class="text-right text-xs text-muted-foreground"
                            >
                                {{ consent.granted ? 'Granted' : 'Withdrawn' }}
                                <TimeStamp
                                    :value="consent.created_at"
                                    :relative="false"
                                    class="block"
                                />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No consent records.
                    </p>
                </Panel>
            </aside>
        </div>

        <ActionDialog
            v-model:open="statusOpen"
            :title="
                account.status === 'suspended'
                    ? 'Reactivate account'
                    : 'Suspend account'
            "
            :description="
                account.status === 'suspended'
                    ? 'The account can sign in again. Staff roles are unchanged.'
                    : 'Suspension blocks sign-in and immediately ends every session. Existing bookings are not changed.'
            "
            :submit-label="
                account.status === 'suspended'
                    ? 'Reactivate'
                    : 'Suspend account'
            "
            :destructive="account.status !== 'suspended'"
            :processing="statusForm.processing"
            @submit="submitStatus"
        >
            <FormField
                id="status-reason"
                label="Reason"
                required
                :error="statusForm.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="statusForm.reason"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        required
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="sessionsOpen"
            title="End all sessions"
            :description="`Signs ${account.name} out on every device (${account.sessions_count} session(s)).`"
            submit-label="End sessions"
            destructive
            :processing="sessionsForm.processing"
            @submit="submitSessions"
        />
    </div>
</template>
