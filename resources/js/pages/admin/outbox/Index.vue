<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Inbox,
    KeyRound,
    Mail,
    MessageCircle,
    MessageSquareText,
    RotateCcw,
    SearchX,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref, watch } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import type {
    OutboxChannel,
    OutboxDetail,
    OutboxFilters,
    OutboxRow,
} from '@/components/admin/ops/outbox/types';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    index as outboxIndex,
    retry as retryRoute,
} from '@/routes/admin/outbox';
import { show as userShow } from '@/routes/admin/users';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Message outbox', href: '/admin/outbox' }],
    },
});

const props = defineProps<{
    filters: OutboxFilters;
    messages: Paginated<OutboxRow>;
    selected: OutboxDetail | null;
    counts: { failed: number; retrying: number };
    outboxEmpty: boolean;
    today: string;
    channelOptions: Option[];
    statusOptions: Option[];
    templateOptions: Option[];
    drivers: Record<OutboxChannel, string>;
    revealsCodes: boolean;
    canRetry?: boolean;
}>();

const page = usePage();
const permissions = computed(
    () => (page.props.auth?.user?.permissions ?? []) as string[],
);
const { date } = useFormat();

const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    hrefWith,
    processing,
} = useQueryFilters<OutboxFilters>(outboxIndex.url(), { ...props.filters });

const quickViews = computed(() => {
    const isToday =
        props.filters.from === props.today && props.filters.to === props.today;
    const plain =
        !props.filters.status && !props.filters.from && !props.filters.to;

    return [
        {
            key: 'all',
            label: 'All',
            href: hrefWith({ status: null, from: null, to: null }),
            active: plain,
        },
        {
            key: 'failed',
            label: 'Failed',
            href: hrefWith({ status: 'failed', from: null, to: null }),
            active: props.filters.status === 'failed' && !props.filters.from,
            count: props.counts.failed,
        },
        {
            key: 'retrying',
            label: 'Retrying',
            href: hrefWith({ status: 'retrying', from: null, to: null }),
            active: props.filters.status === 'retrying' && !props.filters.from,
            count: props.counts.retrying,
        },
        {
            key: 'today',
            label: 'Today',
            href: hrefWith({
                status: null,
                from: props.today,
                to: props.today,
            }),
            active: isToday && !props.filters.status,
        },
    ];
});

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        channel: { label: 'Channel', options: props.channelOptions },
        status: { label: 'Status', options: props.statusOptions },
        template: { label: 'Template', options: props.templateOptions },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

const icons: Record<OutboxChannel, Component> = {
    mail: Mail,
    sms: MessageSquareText,
    whatsapp: MessageCircle,
};

const tone: Record<string, string> = {
    sent: 'success',
    queued: 'info',
    retrying: 'action',
    failed: 'danger',
};

const driverSummary = computed(
    () =>
        `Email: ${props.drivers.mail} · SMS: ${props.drivers.sms} · WhatsApp: ${props.drivers.whatsapp}`,
);

/** Current URL with the opened message added or removed (keeps filters and page). */
const withMessage = (id: number | null) => {
    const params = new URLSearchParams(page.url.split('?')[1] ?? '');

    if (id) {
        params.set('message', String(id));
    } else {
        params.delete('message');
    }

    const query = params.toString();

    return query ? `${outboxIndex.url()}?${query}` : outboxIndex.url();
};

const open = (row: OutboxRow) =>
    router.get(
        withMessage(row.id),
        {},
        { preserveState: true, preserveScroll: true, only: ['selected'] },
    );

const close = () =>
    router.get(
        withMessage(null),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['selected'],
        },
    );

/* Retry failed deliveries: selection is offered in the Failed view only. */
const retrySelection = ref<(string | number)[]>([]);
const retrying = ref(false);
const selectable = computed(
    () => !!props.canRetry && props.filters.status === 'failed',
);

watch(
    () => props.messages.data.map((row) => row.id).join(','),
    () => (retrySelection.value = []),
);

const retry = (ids: (string | number)[]) => {
    router.post(
        retryRoute.url(),
        { ids },
        {
            preserveScroll: true,
            onStart: () => (retrying.value = true),
            onFinish: () => (retrying.value = false),
            onSuccess: () => (retrySelection.value = []),
        },
    );
};

const columns = [
    { key: 'created_at', label: 'Created (IST)', sortable: 'created' },
    { key: 'message', label: 'Message' },
    {
        key: 'channel',
        label: 'Channel',
        class: 'hidden lg:table-cell',
        hideOnMobile: true,
    },
    { key: 'recipient', label: 'Recipient' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <Head title="Message outbox" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Message outbox"
            description="Every email, SMS and WhatsApp message the platform rendered, with delivery status. Destinations are masked."
        >
            <template #meta>
                <p class="mt-1.5 text-xs text-muted-foreground">
                    {{ driverSummary }}
                    <template v-if="!revealsCodes">
                        · one-time codes redacted</template
                    >
                </p>
            </template>
        </AdminPageHeader>

        <EmptyState
            v-if="outboxEmpty"
            :icon="Inbox"
            title="No messages yet"
            description="Messages appear here as soon as the platform sends a notice or sign-in code."
        />

        <template v-else>
            <FilterChips :options="quickViews" label="Quick views" />

            <ListToolbar
                v-model:search="filters.q"
                search-placeholder="Email, phone or TA- reference"
                search-label="Search by recipient email, phone or booking reference"
                :total="messages.total"
                :noun="['message', 'messages']"
                :chips="activeChips"
                :advanced-open="!!(filters.from || filters.to)"
                label="Outbox filters"
                @search="applyDebounced()"
                @remove="remove"
                @clear="clear()"
            >
                <NativeSelect
                    v-model="filters.channel"
                    aria-label="Channel"
                    :options="channelOptions"
                    placeholder="Any channel"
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
                    v-model="filters.template"
                    aria-label="Template"
                    :options="templateOptions"
                    placeholder="Any template"
                    @change="apply()"
                />
                <template #advanced>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        From (IST)
                        <Input
                            v-model="filters.from"
                            type="date"
                            @change="apply()"
                        />
                    </label>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        To (IST)
                        <Input
                            v-model="filters.to"
                            type="date"
                            :min="filters.from || undefined"
                            @change="apply()"
                        />
                    </label>
                </template>
            </ListToolbar>

            <EmptyState
                v-if="!messages.data.length && !processing"
                :icon="SearchX"
                title="No messages match these filters"
                description="Try another quick view or clear the filters."
            >
                <Button variant="outline" size="sm" @click="clear()"
                    >Clear filters</Button
                >
            </EmptyState>

            <template v-else>
                <div
                    v-if="selectable"
                    class="flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 text-sm"
                    :class="
                        retrySelection.length
                            ? 'border-primary/40 bg-card'
                            : 'border-border/70 bg-card/50 text-muted-foreground'
                    "
                    aria-label="Bulk actions"
                >
                    <span class="font-medium">
                        {{
                            retrySelection.length
                                ? `${retrySelection.length} selected`
                                : 'Select failed messages to queue them again. Messages with one-time codes, or whose recipient changed address, are skipped.'
                        }}
                    </span>
                    <div
                        v-if="retrySelection.length"
                        class="ml-auto flex gap-2"
                    >
                        <Button
                            size="sm"
                            :disabled="retrying"
                            @click="retry(retrySelection)"
                        >
                            <RotateCcw class="size-4" aria-hidden="true" />
                            Retry {{ retrySelection.length }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            aria-label="Clear selection"
                            @click="retrySelection = []"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
                <InfoCallout
                    v-else-if="
                        canRetry && counts.failed && filters.status !== 'failed'
                    "
                    tone="info"
                >
                    {{ counts.failed }} failed
                    {{ counts.failed === 1 ? 'message' : 'messages' }}.
                    <Link
                        :href="
                            hrefWith({ status: 'failed', from: null, to: null })
                        "
                        class="font-medium underline"
                        >Open the Failed view</Link
                    >
                    to retry them in bulk.
                </InfoCallout>
                <DataTable
                    v-model:selected="retrySelection"
                    :selectable="selectable"
                    :columns="columns"
                    :rows="messages.data"
                    row-key="id"
                    :sort="filters.sort"
                    :loading="processing"
                    caption="Messages"
                    @sort="sortBy"
                >
                    <template #cell-created_at="{ row }"
                        ><TimeStamp :value="row.created_at"
                    /></template>
                    <template #cell-channel="{ row }">
                        <span class="inline-flex items-center gap-1.5 text-sm">
                            <component
                                :is="
                                    icons[row.channel as OutboxChannel] ?? Mail
                                "
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ row.channel_label }}
                        </span>
                    </template>
                    <template #cell-message="{ row }">
                        <button
                            type="button"
                            class="max-w-md text-left text-sm font-medium hover:text-gold hover:underline"
                            @click="open(row)"
                        >
                            <KeyRound
                                v-if="row.is_sensitive"
                                class="mr-1 inline size-3.5 text-gold"
                                aria-label="Contains a one-time code"
                            />{{ row.subject ?? row.template_label }}
                        </button>
                        <span class="block text-xs text-muted-foreground"
                            ><span class="lg:hidden"
                                >{{ row.channel_label }} · </span
                            ><span class="font-mono"
                                >{{ row.template }} · v{{
                                    row.template_version
                                }}</span
                            ></span
                        >
                    </template>
                    <template #cell-recipient="{ row }">
                        <span class="block text-sm break-all">{{
                            row.destination
                        }}</span>
                        <span
                            v-if="row.user"
                            class="block text-xs text-muted-foreground"
                            >{{ row.user.name }}</span
                        >
                        <Link
                            v-if="
                                row.booking &&
                                permissions.includes('bookings.view')
                            "
                            :href="bookingShow.url(row.booking.id)"
                            class="font-mono text-xs text-info hover:underline"
                            >{{ row.booking.reference }}</Link
                        >
                        <span
                            v-else-if="row.booking"
                            class="font-mono text-xs text-muted-foreground"
                            >{{ row.booking.reference }}</span
                        >
                    </template>
                    <template #cell-status="{ row }">
                        <StatusBadge
                            :label="row.status"
                            :tone="tone[row.status] ?? 'info'"
                        />
                        <span
                            v-if="row.attempts > 1"
                            class="block text-xs text-muted-foreground"
                            >{{ row.attempts }} attempts</span
                        >
                    </template>
                </DataTable>

                <ListPagination :paginator="messages" />
            </template>
        </template>

        <Sheet :open="!!selected" @update:open="(value) => !value && close()">
            <SheetContent class="w-full overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>{{
                        selected?.subject ?? selected?.template_label
                    }}</SheetTitle>
                    <SheetDescription>
                        {{ selected?.channel_label }} to
                        {{ selected?.destination }} · message #{{
                            selected?.id
                        }}
                    </SheetDescription>
                </SheetHeader>
                <dl
                    v-if="selected"
                    class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-2 px-4 text-sm"
                >
                    <dt class="text-muted-foreground">Status</dt>
                    <dd>
                        <StatusBadge
                            :label="selected.status"
                            :tone="tone[selected.status] ?? 'info'"
                        />
                    </dd>
                    <dt class="text-muted-foreground">Created</dt>
                    <dd><TimeStamp :value="selected.created_at" /></dd>
                    <dt class="text-muted-foreground">Sent</dt>
                    <dd>
                        <TimeStamp
                            v-if="selected.sent_at"
                            :value="selected.sent_at"
                        /><span v-else>—</span>
                    </dd>
                    <dt class="text-muted-foreground">Template</dt>
                    <dd class="font-mono text-xs">
                        {{ selected.template }} v{{ selected.template_version }}
                    </dd>
                    <dt class="text-muted-foreground">Provider</dt>
                    <dd class="text-xs">
                        {{ selected.provider ?? '—' }}
                        <span
                            v-if="selected.provider_message_id"
                            class="block font-mono break-all text-muted-foreground"
                            >{{ selected.provider_message_id }}</span
                        >
                    </dd>
                    <dt class="text-muted-foreground">Recipient</dt>
                    <dd>
                        <Link
                            v-if="
                                selected.user &&
                                permissions.includes('users.view')
                            "
                            :href="userShow.url(selected.user.id)"
                            class="text-info hover:underline"
                            >{{ selected.user.name }}</Link
                        >
                        <span v-else-if="selected.user">{{
                            selected.user.name
                        }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            selected.destination
                        }}</span>
                    </dd>
                    <template v-if="selected.booking">
                        <dt class="text-muted-foreground">Booking</dt>
                        <dd class="font-mono text-xs">
                            {{ selected.booking.reference }}
                        </dd>
                    </template>
                    <template v-if="selected.last_error">
                        <dt class="text-muted-foreground">Last error</dt>
                        <dd class="text-xs text-vermilion">
                            {{ selected.last_error }}
                        </dd>
                    </template>
                </dl>
                <div
                    v-if="selected && canRetry && selected.status === 'failed'"
                    class="px-4"
                >
                    <Button
                        size="sm"
                        :disabled="retrying || selected.is_sensitive"
                        :title="
                            selected.is_sensitive
                                ? 'One-time codes expire, so these messages are not retried.'
                                : undefined
                        "
                        @click="retry([selected.id])"
                    >
                        <RotateCcw class="size-4" aria-hidden="true" />
                        Retry delivery
                    </Button>
                </div>
                <div v-if="selected" class="px-4 pb-6">
                    <p class="mb-1 text-sm text-muted-foreground">
                        Rendered message
                        <span v-if="selected.redacted">
                            (one-time code redacted)</span
                        >
                    </p>
                    <pre
                        class="max-h-[55vh] overflow-auto rounded-xl bg-muted/60 p-3 font-sans text-sm leading-relaxed whitespace-pre-wrap"
                        >{{
                            selected.body ??
                            'Not recorded (sent before message storage was added).'
                        }}</pre>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
