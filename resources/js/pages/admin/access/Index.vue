<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    BookOpen,
    KeyRound,
    Lock,
    ShieldAlert,
    ShieldCheck,
    UserMinus,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import NativeSelect from '@/components/admin/editorial/NativeSelect.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import TextArea from '@/components/admin/editorial/TextArea.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import OpsSelect from '@/components/admin/ops/NativeSelect.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useFormat } from '@/composables/useFormat';
import { approve, index, reject, revoke, store } from '@/routes/admin/access';
import { reset as resetTwoFactor } from '@/routes/admin/access/two-factor';
import type {
    GrantSummary,
    Option,
    PaginatedOf,
    RoleOption,
    StaffMember,
} from '@/types/admin-editorial';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Access & roles', href: '/admin/access' }],
    },
});

type AccessFilters = {
    search: string | null;
    role: string | null;
    status: string | null;
    two_factor: string | null;
    sort: string;
};

const props = defineProps<{
    staff: PaginatedOf<StaffMember>;
    pending: (GrantSummary & {
        user: { id: number; name: string; email: string };
    })[];
    filters: AccessFilters;
    roles: RoleOption[];
    staffOptions: Option<number>[];
    viewer: { id: number; is_super_admin: boolean };
}>();

const { date, relative } = useFormat();
const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters<AccessFilters>(index.url(), {
    search: props.filters.search ?? '',
    role: props.filters.role ?? '',
    status: props.filters.status ?? '',
    two_factor: props.filters.two_factor ?? '',
    sort: props.filters.sort,
});

const roleOptions = computed(() =>
    props.roles.map((r) => ({ value: r.value, label: r.label })),
);
const statusOptions = [
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
];
const twoFactorOptions = [
    { value: 'on', label: '2FA enabled' },
    { value: 'off', label: '2FA not set up' },
];

const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        role: { label: 'Role', options: roleOptions.value },
        status: { label: 'Status', options: statusOptions },
        two_factor: { label: 'Two-factor', options: twoFactorOptions },
    }),
);

const hasFilters = computed(() => activeChips.value.length > 0);

const columns = [
    { key: 'name', label: 'Staff member', sortable: 'name' },
    { key: 'roles', label: 'Active roles' },
    { key: 'two_factor', label: 'Two-factor' },
    {
        key: 'last_login',
        label: 'Last sign-in',
        sortable: 'last_login',
        hideOnMobile: true,
    },
    { key: 'actions', label: '', class: 'w-12 text-right' },
];

/* Grant dialog */
const grantOpen = ref(false);
const form = useForm({
    mode: 'existing',
    user_id: null as number | null,
    name: '',
    email: '',
    role: null as string | null,
    reason: '',
    expires_at: '',
});
const errors = computed(() => form.errors as Record<string, string>);
const selectedRole = computed(() =>
    props.roles.find((r) => r.value === form.role),
);
const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);

const openGrant = (userId: number | null = null) => {
    form.reset();
    form.clearErrors();
    form.user_id = userId;
    grantOpen.value = true;
};

const submitGrant = () =>
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => (grantOpen.value = false),
    });

/* Pending approvals */
const approveBlocker = (grant: GrantSummary & { user: { id: number } }) => {
    if (grant.granted_by_id === props.viewer.id) {
        return 'You requested this grant; a different approver must approve it.';
    }

    if (grant.user.id === props.viewer.id) {
        return 'You cannot approve your own access.';
    }

    if (grant.needs_super_admin && !props.viewer.is_super_admin) {
        return 'Admin and super admin grants need a super admin approver.';
    }

    return null;
};

const doApprove = (grant: GrantSummary) =>
    router.post(approve.url(grant.id), {}, { preserveScroll: true });

/* Reason-confirmed actions: revoke, decline, reset two-factor */
const reasonAction = ref<{
    title: string;
    description: string;
    url: string;
    label: string;
} | null>(null);
const reasonOpen = ref(false);

const askRevoke = (grant: GrantSummary, name: string) => {
    reasonAction.value = {
        title: `Revoke ${grant.role_label} from ${name}`,
        description:
            'Access ends immediately and all of their sessions are signed out.',
        url: revoke.url(grant.id),
        label: 'Revoke access',
    };
    reasonOpen.value = true;
};

const askResetTwoFactor = (member: StaffMember) => {
    reasonAction.value = {
        title: `Reset two-factor for ${member.name}`,
        description:
            'Clears their authenticator and recovery codes and signs them out everywhere. They must enrol again at next sign-in.',
        url: resetTwoFactor.url(member.id),
        label: 'Reset two-factor',
    };
    reasonOpen.value = true;
};

const askReject = (grant: GrantSummary, name: string) => {
    reasonAction.value = {
        title: `Decline ${grant.role_label} for ${name}`,
        description: 'The request is closed without granting access.',
        url: reject.url(grant.id),
        label: 'Decline request',
    };
    reasonOpen.value = true;
};

/** Why the viewer cannot change this member's access, if they cannot. */
const protectedReason = (member: StaffMember) => {
    if (member.id === props.viewer.id) {
        return 'You cannot change your own access.';
    }

    if (member.high_privilege && !props.viewer.is_super_admin) {
        return 'Only a super admin can change an admin or super admin.';
    }

    return null;
};

const activeRoles = (member: StaffMember) =>
    member.grants.filter((g) => g.state === 'active');
const otherGrants = (member: StaffMember) =>
    member.grants.filter((g) => g.state !== 'active');

/* Member detail sheet */
const selected = ref<StaffMember | null>(null);

const rowActions = (member: StaffMember): ActionMenuItem[] => {
    const items: ActionMenuItem[] = [
        {
            label: 'View grants & history',
            icon: BookOpen,
            onSelect: () => (selected.value = member),
        },
    ];

    if (protectedReason(member)) {
        return items;
    }

    items.push({
        label: 'Grant a role',
        icon: UserPlus,
        onSelect: () => openGrant(member.id),
    });

    activeRoles(member).forEach((grant, i) =>
        items.push({
            label: `Revoke ${grant.role_label}`,
            icon: UserMinus,
            destructive: true,
            separated: i === 0,
            onSelect: () => askRevoke(grant, member.name),
        }),
    );

    if (props.viewer.is_super_admin && member.two_factor) {
        items.push({
            label: 'Reset two-factor',
            icon: KeyRound,
            destructive: true,
            separated: !activeRoles(member).length,
            onSelect: () => askResetTwoFactor(member),
        });
    }

    return items;
};

const roleGuideOpen = ref(false);

const grantMeta = (grant: GrantSummary) =>
    [
        grant.approved_by
            ? `approved by ${grant.approved_by}`
            : grant.granted_by
              ? `granted by ${grant.granted_by}`
              : 'seeded',
        grant.expires_at ? `expires ${date(grant.expires_at)}` : '',
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <Head title="Access & roles" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Access & roles"
            description="Grant, approve and revoke staff roles. High-privilege roles need a second authorized approver."
        >
            <template #actions>
                <Button variant="outline" @click="roleGuideOpen = true"
                    ><BookOpen class="size-4" /> Role guide</Button
                >
                <Button @click="openGrant()"
                    ><UserPlus class="size-4" /> Grant role</Button
                >
            </template>
        </AdminPageHeader>

        <section
            v-if="pending.length"
            class="flex flex-col gap-3 rounded-2xl border border-gold/40 bg-gold/5 p-4"
            aria-labelledby="pending-title"
        >
            <h2
                id="pending-title"
                class="flex items-center gap-2 text-sm font-semibold"
            >
                <ShieldAlert class="size-4 text-gold" /> Waiting for second
                approval
                <span
                    class="rounded-full bg-gold/15 px-2 text-xs text-gold tabular-nums"
                    >{{ pending.length }}</span
                >
            </h2>
            <ul class="flex flex-col gap-2">
                <li
                    v-for="grant in pending"
                    :key="grant.id"
                    class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 md:flex-row md:items-center md:justify-between"
                >
                    <div class="min-w-0 text-sm">
                        <p>
                            <strong>{{ grant.role_label }}</strong> for
                            {{ grant.user.name }}
                            <span class="break-all text-muted-foreground"
                                >({{ grant.user.email }})</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Requested by {{ grant.granted_by ?? 'unknown' }}
                            {{ relative(grant.created_at)
                            }}<span v-if="grant.expires_at">
                                · expires {{ date(grant.expires_at) }}</span
                            ><span v-if="grant.reason">
                                · “{{ grant.reason }}”</span
                            >
                        </p>
                        <p
                            v-if="approveBlocker(grant)"
                            class="mt-1 text-xs text-warning"
                        >
                            {{ approveBlocker(grant) }}
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            @click="askReject(grant, grant.user.name)"
                            >Decline</Button
                        >
                        <Button
                            size="sm"
                            :disabled="!!approveBlocker(grant)"
                            @click="doApprove(grant)"
                            ><ShieldCheck class="size-4" /> Approve</Button
                        >
                    </div>
                </li>
            </ul>
        </section>

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="Name or email"
            search-label="Search staff by name or email"
            :total="staff.total"
            :noun="['staff member', 'staff members']"
            :chips="activeChips"
            label="Staff filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <OpsSelect
                v-model="filters.role"
                aria-label="Role"
                :options="roleOptions"
                placeholder="Any role"
                @change="apply()"
            />
            <OpsSelect
                v-model="filters.status"
                aria-label="Account status"
                :options="statusOptions"
                placeholder="Any status"
                @change="apply()"
            />
            <OpsSelect
                v-model="filters.two_factor"
                aria-label="Two-factor"
                :options="twoFactorOptions"
                placeholder="Any two-factor"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!staff.data.length && !processing"
            :icon="Users"
            :title="
                hasFilters ? 'No staff match these filters' : 'No staff yet'
            "
            :description="
                hasFilters
                    ? 'Try another name, role or status.'
                    : 'Invite the first staff member.'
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

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="staff.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                caption="Staff members"
                @sort="sortBy"
            >
                <template #cell-name="{ row }">
                    <button
                        type="button"
                        class="block max-w-full text-left"
                        @click="selected = row"
                    >
                        <span
                            class="block truncate font-medium hover:text-gold hover:underline"
                            >{{ row.name
                            }}<span
                                v-if="row.id === viewer.id"
                                class="ml-1 text-xs font-normal text-muted-foreground"
                                >(you)</span
                            ></span
                        >
                        <span
                            class="block truncate text-xs text-muted-foreground"
                            >{{ row.email }}</span
                        >
                    </button>
                    <StatusPill
                        v-if="row.status !== 'active'"
                        :status="row.status"
                        class="mt-1"
                    />
                </template>
                <template #cell-roles="{ row }">
                    <div
                        class="flex flex-wrap justify-end gap-1 md:justify-start"
                    >
                        <span
                            v-for="grant in activeRoles(row)"
                            :key="grant.id"
                            class="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-xs"
                            :title="grantMeta(grant)"
                            >{{ grant.role_label
                            }}<span
                                v-if="grant.expires_at"
                                class="text-warning"
                            >
                                · until {{ date(grant.expires_at) }}</span
                            ></span
                        >
                        <span
                            v-if="!activeRoles(row).length"
                            class="text-xs text-muted-foreground"
                            >No active role</span
                        >
                    </div>
                </template>
                <template #cell-two_factor="{ row }">
                    <span
                        class="inline-flex items-center gap-1 text-xs"
                        :class="
                            row.two_factor ? 'text-success' : 'text-warning'
                        "
                    >
                        <KeyRound class="size-3.5" aria-hidden="true" />
                        {{ row.two_factor ? 'Enabled' : 'Not set up' }}
                    </span>
                </template>
                <template #cell-last_login="{ row }">
                    <span class="text-xs text-muted-foreground">{{
                        row.last_login_at
                            ? relative(row.last_login_at)
                            : 'Never'
                    }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex items-center justify-end gap-1">
                        <span
                            v-if="protectedReason(row)"
                            :title="protectedReason(row) ?? ''"
                            class="text-muted-foreground"
                        >
                            <Lock class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">{{
                                protectedReason(row)
                            }}</span>
                        </span>
                        <ActionMenu
                            :items="rowActions(row)"
                            :label="`Actions for ${row.name}`"
                        />
                    </div>
                </template>
            </DataTable>

            <ListPagination :paginator="staff" />
        </template>

        <!-- Member detail -->
        <Sheet :open="!!selected" @update:open="(v) => !v && (selected = null)">
            <SheetContent class="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader v-if="selected">
                    <SheetTitle>{{ selected.name }}</SheetTitle>
                    <SheetDescription class="break-all">{{
                        selected.email
                    }}</SheetDescription>
                </SheetHeader>
                <div v-if="selected" class="flex flex-col gap-5 px-4 pb-6">
                    <p
                        v-if="protectedReason(selected)"
                        class="flex items-center gap-2 rounded-lg bg-muted/50 px-3 py-2 text-xs text-muted-foreground"
                    >
                        <Lock class="size-3.5 shrink-0" aria-hidden="true" />
                        {{ protectedReason(selected) }}
                    </p>
                    <section>
                        <h3
                            class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Active roles
                        </h3>
                        <p
                            v-if="!activeRoles(selected).length"
                            class="text-sm text-muted-foreground"
                        >
                            No active roles — no console access.
                        </p>
                        <ul class="flex flex-col gap-1.5">
                            <li
                                v-for="grant in activeRoles(selected)"
                                :key="grant.id"
                                class="flex items-center justify-between gap-2 rounded-lg bg-muted/40 px-3 py-2 text-sm"
                            >
                                <span class="min-w-0">
                                    <span class="font-medium">{{
                                        grant.role_label
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ grantMeta(grant) }}</span
                                    >
                                </span>
                                <Button
                                    v-if="!protectedReason(selected)"
                                    size="sm"
                                    variant="ghost"
                                    class="text-vermilion hover:bg-vermilion/10 hover:text-vermilion"
                                    @click="askRevoke(grant, selected.name)"
                                    >Revoke</Button
                                >
                            </li>
                        </ul>
                    </section>
                    <section v-if="otherGrants(selected).length">
                        <h3
                            class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Pending and past grants
                        </h3>
                        <ul class="flex flex-col gap-1.5 text-sm">
                            <li
                                v-for="grant in otherGrants(selected)"
                                :key="grant.id"
                                class="flex items-center justify-between gap-2"
                            >
                                <span
                                    >{{ grant.role_label }}
                                    <span class="text-xs text-muted-foreground"
                                        >·
                                        {{
                                            date(
                                                grant.revoked_at ??
                                                    grant.expires_at ??
                                                    grant.created_at,
                                            )
                                        }}</span
                                    ></span
                                >
                                <StatusPill :status="grant.state" />
                            </li>
                        </ul>
                    </section>
                    <div
                        v-if="!protectedReason(selected)"
                        class="flex flex-wrap gap-2"
                    >
                        <Button
                            size="sm"
                            @click="
                                openGrant(selected.id);
                                selected = null;
                            "
                            ><UserPlus class="size-4" /> Grant a role</Button
                        >
                        <Button
                            v-if="viewer.is_super_admin && selected.two_factor"
                            size="sm"
                            variant="outline"
                            @click="askResetTwoFactor(selected)"
                            ><KeyRound class="size-4" /> Reset
                            two-factor</Button
                        >
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Role guide -->
        <Sheet v-model:open="roleGuideOpen">
            <SheetContent class="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>Role guide</SheetTitle>
                    <SheetDescription
                        >What each role can do. Emergency recovery runs from the
                        server console (php artisan access:recover) and is
                        audited.</SheetDescription
                    >
                </SheetHeader>
                <dl class="flex flex-col gap-2 px-4 pb-6">
                    <div
                        v-for="role in roles"
                        :key="role.value"
                        class="rounded-xl bg-muted/40 p-3"
                    >
                        <dt
                            class="flex flex-wrap items-center gap-2 text-sm font-medium"
                        >
                            {{ role.label }}
                            <span
                                v-if="role.second_approval"
                                class="rounded-full bg-gold/15 px-2 py-0.5 text-[10px] text-gold"
                                >{{
                                    role.super_admin_approval
                                        ? 'super admin approval'
                                        : 'second approval'
                                }}</span
                            >
                        </dt>
                        <dd class="mt-1 text-xs text-muted-foreground">
                            {{ role.description }}
                        </dd>
                    </div>
                </dl>
            </SheetContent>
        </Sheet>

        <Dialog v-model:open="grantOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form class="flex flex-col gap-4" @submit.prevent="submitGrant">
                    <DialogHeader>
                        <DialogTitle>Grant a role</DialogTitle>
                        <DialogDescription
                            >All grants are audited. You cannot grant roles to
                            yourself.</DialogDescription
                        >
                    </DialogHeader>
                    <fieldset
                        class="flex gap-1 rounded-lg border border-border p-1 text-sm"
                    >
                        <legend class="sr-only">Who</legend>
                        <label
                            v-for="m in [
                                { v: 'existing', l: 'Existing staff' },
                                { v: 'invite', l: 'Invite by email' },
                            ]"
                            :key="m.v"
                            class="flex-1 cursor-pointer rounded-md px-3 py-1.5 text-center has-[:checked]:bg-primary has-[:checked]:text-primary-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring/50"
                        >
                            <input
                                v-model="form.mode"
                                type="radio"
                                :value="m.v"
                                class="sr-only"
                            />
                            {{ m.l }}
                        </label>
                    </fieldset>
                    <FormField
                        v-if="form.mode === 'existing'"
                        id="grant-user"
                        label="Staff member"
                        :error="errors.user_id"
                        required
                    >
                        <template #default="{ id, invalid }"
                            ><NativeSelect
                                :id="id"
                                v-model="form.user_id"
                                :options="staffOptions"
                                placeholder="Choose a staff member"
                                :invalid="invalid"
                        /></template>
                    </FormField>
                    <div v-else class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            id="grant-name"
                            label="Name"
                            :error="errors.name"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.name"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="grant-email"
                            label="Work email"
                            :error="errors.email"
                            hint="They receive a password set-up link."
                            required
                        >
                            <template #default="{ id, describedby, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.email"
                                    type="email"
                                    :aria-describedby="describedby"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                    </div>
                    <FormField
                        id="grant-role"
                        label="Role"
                        :error="errors.role"
                        required
                    >
                        <template #default="{ id, invalid }"
                            ><NativeSelect
                                :id="id"
                                v-model="form.role"
                                :options="roleOptions"
                                placeholder="Choose a role"
                                :invalid="invalid"
                        /></template>
                    </FormField>
                    <InfoCallout
                        v-if="selectedRole"
                        :tone="
                            selectedRole.second_approval ? 'warning' : 'info'
                        "
                    >
                        {{ selectedRole.description }}
                        <span
                            v-if="selectedRole.second_approval"
                            class="mt-1 block font-medium"
                        >
                            Stays pending until
                            {{
                                selectedRole.super_admin_approval
                                    ? 'a super admin'
                                    : 'a different authorized approver'
                            }}
                            approves it.
                        </span>
                    </InfoCallout>
                    <FormField
                        id="grant-reason"
                        label="Reason"
                        :error="errors.reason"
                        required
                    >
                        <template #default="{ id, invalid }"
                            ><TextArea
                                :id="id"
                                v-model="form.reason"
                                :rows="2"
                                :invalid="invalid"
                        /></template>
                    </FormField>
                    <FormField
                        id="grant-expiry"
                        label="Expires on (optional)"
                        :error="errors.expires_at"
                        hint="Time-box temporary access."
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                v-model="form.expires_at"
                                type="date"
                                :min="tomorrow"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>
                    <p
                        v-if="errors.domain"
                        class="rounded-lg bg-vermilion/10 p-2.5 text-sm text-vermilion"
                        role="alert"
                    >
                        {{ errors.domain }}
                    </p>
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="grantOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            selectedRole?.second_approval
                                ? 'Request grant'
                                : 'Grant role'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ReasonDialog
            v-if="reasonAction"
            v-model:open="reasonOpen"
            :title="reasonAction.title"
            :description="reasonAction.description"
            :url="reasonAction.url"
            :confirm-label="reasonAction.label"
            destructive
            @done="selected = null"
        />
    </div>
</template>
