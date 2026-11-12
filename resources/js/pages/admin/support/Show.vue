<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Download,
    Lock,
    MessageSquare,
    Send,
} from '@lucide/vue';
import { ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import OnBehalfRequests from '@/components/admin/ops/support/OnBehalfRequests.vue';
import type {
    CaseAttachment,
    CaseDetail,
    CaseMessageRow,
    OnBehalfState,
} from '@/components/admin/ops/support/types';
import {
    caseStatusTone,
    priorityTone,
} from '@/components/admin/ops/support/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    index as supportIndex,
    note,
    reply,
    update,
} from '@/routes/admin/support';
import { show as userShow } from '@/routes/admin/users';
import type { BookingRow, Option, StaffOption } from '@/types/admin';

const props = defineProps<{
    supportCase: CaseDetail;
    requester: {
        id: number | null;
        name: string | null;
        email: string | null;
        has_account: boolean;
    };
    booking: BookingRow | null;
    publicMessages: CaseMessageRow[];
    internalNotes: CaseMessageRow[];
    history: {
        id: number;
        action: string;
        actor: string;
        reason: string | null;
        created_at: string | null;
    }[];
    assigneeOptions: StaffOption[];
    statusOptions: Option[];
    onBehalf: OnBehalfState | null;
    attachments: CaseAttachment[];
    accessPurposes: Option[];
    can: { viewBookings: boolean; viewUsers: boolean };
}>();

const downloadPurpose = ref('');

/** Signed link plus the chosen purpose (logged in the audit trail). */
const downloadHref = (url: string) =>
    `${url}${url.includes('?') ? '&' : '?'}purpose=${encodeURIComponent(downloadPurpose.value)}`;

setLayoutProps({
    breadcrumbs: [
        { title: 'Support cases', href: supportIndex.url() },
        { title: props.supportCase.reference, href: '' },
    ],
});

const { appointment } = useFormat();

/** IST wall-clock value for <input type="datetime-local">. */
const toLocalInput = (iso: string | null) => {
    if (!iso) {
        return '';
    }

    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kolkata',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(iso));
    const get = (type: string) =>
        parts.find((p) => p.type === type)?.value ?? '00';

    return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
};

const replyForm = useForm({ body: '', await_user: false });
const noteForm = useForm({ body: '' });
const triageForm = useForm({
    assignee_id: (props.supportCase.assignee_id ?? '') as number | string,
    priority: props.supportCase.priority as string,
    status: props.supportCase.status,
    due_at: toLocalInput(props.supportCase.due_at),
    booking_reference: props.booking?.reference ?? '',
});

const sendReply = () =>
    replyForm.post(reply.url(props.supportCase.id), {
        preserveScroll: true,
        onSuccess: () => replyForm.reset(),
    });
const addNote = () =>
    noteForm.post(note.url(props.supportCase.id), {
        preserveScroll: true,
        onSuccess: () => noteForm.reset(),
    });
const saveTriage = () =>
    triageForm
        .transform((data) => ({
            ...data,
            assignee_id: data.assignee_id === '' ? null : data.assignee_id,
        }))
        .patch(update.url(props.supportCase.id), {
            preserveScroll: true,
            onSuccess: () => triageForm.defaults(),
        });

useUnsavedChanges(
    () => replyForm.isDirty || noteForm.isDirty || triageForm.isDirty,
    'You have an unsent reply, note or unsaved triage change. Leave anyway?',
);

const priorityOptions: Option[] = [
    { value: 'urgent', label: 'Urgent' },
    { value: 'high', label: 'High' },
    { value: 'normal', label: 'Normal' },
    { value: 'low', label: 'Low' },
];

const authorStyles: Record<string, string> = {
    user: 'border-border bg-muted/40',
    staff: 'border-primary/30 bg-primary/8',
    system: 'border-dashed border-border bg-transparent',
};
</script>

<template>
    <Head :title="`Case ${supportCase.reference}`" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader :title="supportCase.subject">
            <template #badge>
                <StatusBadge
                    :label="supportCase.status_label"
                    :tone="caseStatusTone[supportCase.status] ?? 'info'"
                />
                <StatusBadge
                    :label="`${supportCase.priority} priority`"
                    :tone="priorityTone[supportCase.priority] ?? 'info'"
                    :dot="false"
                    class="capitalize"
                />
            </template>
            <template #meta>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                >
                    <span class="font-mono font-semibold text-foreground">{{
                        supportCase.reference
                    }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ supportCase.category_label }}</span>
                    <span aria-hidden="true">·</span>
                    <span class="capitalize">{{
                        supportCase.source.replaceAll('_', ' ')
                    }}</span>
                    <span aria-hidden="true">·</span>
                    <span
                        v-if="supportCase.is_overdue"
                        class="inline-flex items-center gap-1 font-semibold text-vermilion"
                    >
                        <AlertTriangle class="size-3.5" aria-hidden="true" />
                        Overdue
                    </span>
                    <span v-if="supportCase.due_at"
                        >Due
                        <TimeStamp
                            :value="supportCase.due_at"
                            :relative="false"
                    /></span>
                    <span v-else>No due date</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ supportCase.assignee ?? 'Unassigned' }}</span>
                </p>
            </template>
        </AdminPageHeader>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 xl:col-span-2">
                <Panel
                    id="conversation"
                    title="Conversation with requester"
                    description="Everything here is visible to the requester in their account."
                    flush
                >
                    <ol
                        v-if="publicMessages.length"
                        class="flex flex-col gap-3 p-5"
                    >
                        <li
                            v-for="message in publicMessages"
                            :key="message.id"
                            class="rounded-xl border p-4"
                            :class="
                                authorStyles[message.author_type] ??
                                authorStyles.user
                            "
                        >
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <p class="text-sm font-semibold">
                                    {{ message.author }}
                                    <span
                                        class="ml-1 text-xs font-normal text-muted-foreground capitalize"
                                        >{{
                                            message.author_type === 'user'
                                                ? 'requester'
                                                : message.author_type
                                        }}</span
                                    >
                                </p>
                                <TimeStamp
                                    :value="message.created_at"
                                    :relative="false"
                                    class="text-xs text-muted-foreground"
                                />
                            </div>
                            <p class="mt-2 text-sm whitespace-pre-line">
                                {{ message.body }}
                            </p>
                        </li>
                    </ol>
                    <p v-else class="p-5 text-sm text-muted-foreground">
                        No public messages yet.
                    </p>

                    <form
                        class="grid gap-3 border-t border-border p-5"
                        @submit.prevent="sendReply"
                    >
                        <FormField
                            id="reply-body"
                            label="Public reply"
                            :error="replyForm.errors.body"
                            hint="Sent to the requester. Never paste internal notes, other users' data or payment credentials."
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <TextArea
                                    :id="id"
                                    v-model="replyForm.body"
                                    :rows="4"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                    required
                                />
                            </template>
                        </FormField>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <label
                                class="inline-flex min-h-9 items-center gap-2 text-sm"
                            >
                                <input
                                    v-model="replyForm.await_user"
                                    type="checkbox"
                                    class="size-4 rounded border-input accent-primary"
                                />
                                Set status to awaiting requester
                            </label>
                            <Button
                                type="submit"
                                :disabled="
                                    replyForm.processing ||
                                    !replyForm.body.trim()
                                "
                            >
                                <Spinner v-if="replyForm.processing" />
                                <Send
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Send reply
                            </Button>
                        </div>
                    </form>
                </Panel>

                <section
                    aria-labelledby="internal-notes-title"
                    class="overflow-hidden rounded-2xl border border-warning/40 bg-warning/5"
                >
                    <header
                        class="flex items-start gap-3 border-b border-warning/30 px-5 py-4"
                    >
                        <Lock
                            class="mt-0.5 size-5 shrink-0 text-warning"
                            aria-hidden="true"
                        />
                        <div>
                            <h2
                                id="internal-notes-title"
                                class="text-base font-semibold"
                            >
                                Internal notes — never shown to the devotee
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Staff-only context, system findings and hand-off
                                notes.
                            </p>
                        </div>
                    </header>
                    <ol
                        v-if="internalNotes.length"
                        class="flex flex-col gap-3 p-5"
                    >
                        <li
                            v-for="message in internalNotes"
                            :key="message.id"
                            class="rounded-xl border border-warning/25 bg-card p-4"
                        >
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <p class="text-sm font-semibold">
                                    {{ message.author }}
                                </p>
                                <TimeStamp
                                    :value="message.created_at"
                                    :relative="false"
                                    class="text-xs text-muted-foreground"
                                />
                            </div>
                            <p class="mt-2 text-sm whitespace-pre-line">
                                {{ message.body }}
                            </p>
                        </li>
                    </ol>
                    <p v-else class="p-5 text-sm text-muted-foreground">
                        No internal notes yet.
                    </p>
                    <form
                        class="grid gap-3 border-t border-warning/30 p-5"
                        @submit.prevent="addNote"
                    >
                        <FormField
                            id="note-body"
                            label="Internal note"
                            :error="noteForm.errors.body"
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <TextArea
                                    :id="id"
                                    v-model="noteForm.body"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                    required
                                />
                            </template>
                        </FormField>
                        <div class="flex justify-end">
                            <Button
                                type="submit"
                                variant="outline"
                                :disabled="
                                    noteForm.processing || !noteForm.body.trim()
                                "
                            >
                                <Spinner v-if="noteForm.processing" />
                                <MessageSquare
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Add internal note
                            </Button>
                        </div>
                    </form>
                </section>
            </div>

            <aside class="flex flex-col gap-6" aria-label="Case actions">
                <Panel id="triage" title="Triage">
                    <form class="grid gap-4" @submit.prevent="saveTriage">
                        <FormField
                            id="triage-assignee"
                            label="Assignee"
                            :error="triageForm.errors.assignee_id"
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <NativeSelect
                                    :id="id"
                                    v-model="triageForm.assignee_id"
                                    :options="
                                        assigneeOptions.map((s) => ({
                                            value: s.id,
                                            label: s.name,
                                        }))
                                    "
                                    placeholder="Unassigned"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </FormField>
                        <div class="grid grid-cols-2 gap-3">
                            <FormField
                                id="triage-priority"
                                label="Priority"
                                :error="triageForm.errors.priority"
                            >
                                <template #default="{ id }"
                                    ><NativeSelect
                                        :id="id"
                                        v-model="triageForm.priority"
                                        :options="priorityOptions"
                                /></template>
                            </FormField>
                            <FormField
                                id="triage-status"
                                label="Status"
                                :error="triageForm.errors.status"
                            >
                                <template #default="{ id }"
                                    ><NativeSelect
                                        :id="id"
                                        v-model="triageForm.status"
                                        :options="statusOptions"
                                /></template>
                            </FormField>
                        </div>
                        <FormField
                            id="triage-due"
                            label="Due (IST)"
                            :error="triageForm.errors.due_at"
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <Input
                                    :id="id"
                                    v-model="triageForm.due_at"
                                    type="datetime-local"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="triage-booking"
                            label="Linked booking reference"
                            :error="triageForm.errors.booking_reference"
                            hint="Leave empty to unlink."
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <Input
                                    :id="id"
                                    v-model="triageForm.booking_reference"
                                    placeholder="TA-XXXXXX"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </FormField>
                        <Button
                            type="submit"
                            :disabled="
                                triageForm.processing || !triageForm.isDirty
                            "
                        >
                            <Spinner v-if="triageForm.processing" />
                            Save triage
                        </Button>
                    </form>
                </Panel>

                <Panel id="requester" title="Requester">
                    <KeyValueList
                        :items="[
                            {
                                key: 'name',
                                label: 'Name',
                                value: requester.name,
                            },
                            {
                                key: 'email',
                                label: 'Email',
                                value: requester.email,
                            },
                            {
                                key: 'account',
                                label: 'Account',
                                value: requester.has_account
                                    ? 'Registered'
                                    : 'Guest (contact form)',
                            },
                            {
                                key: 'permission',
                                label: 'Contact permission',
                                value: supportCase.contact_permission
                                    ? 'Yes'
                                    : 'No',
                            },
                            {
                                key: 'created',
                                label: 'Opened',
                                value: supportCase.created_at,
                            },
                        ]"
                    >
                        <template #value-created="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                    </KeyValueList>
                    <Link
                        v-if="can.viewUsers && requester.id"
                        :href="userShow.url(requester.id)"
                        class="mt-3 inline-block text-sm text-primary hover:underline"
                    >
                        Open account
                    </Link>
                </Panel>

                <Panel id="booking" title="Linked booking">
                    <div v-if="booking" class="flex flex-col gap-2 text-sm">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <Link
                                v-if="can.viewBookings"
                                :href="bookingShow.url(booking.id)"
                                class="font-mono font-semibold text-primary hover:underline"
                                >{{ booking.reference }}</Link
                            >
                            <span v-else class="font-mono font-semibold">{{
                                booking.reference
                            }}</span>
                            <StatusBadge
                                :label="booking.status_label"
                                :tone="booking.tone"
                            />
                        </div>
                        <p>
                            {{ booking.service }} · {{ booking.domain_label }}
                        </p>
                        <p
                            v-if="booking.scheduled_start"
                            class="text-muted-foreground"
                        >
                            {{
                                appointment(
                                    booking.scheduled_start,
                                    booking.timezone,
                                )
                            }}
                        </p>
                        <p
                            v-else-if="booking.preferred_date"
                            class="text-muted-foreground"
                        >
                            Preferred {{ booking.preferred_date }} ({{
                                booking.preferred_window
                            }})
                        </p>
                        <p class="text-muted-foreground">
                            Provider: {{ booking.provider ?? 'not assigned' }}
                        </p>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No booking linked.
                    </p>
                </Panel>

                <OnBehalfRequests
                    v-if="onBehalf"
                    :state="onBehalf"
                    :case-id="supportCase.id"
                />

                <Panel
                    v-if="attachments.length"
                    id="attachments"
                    title="Booking files"
                    description="Sensitive files. Choose why you need access; downloads are logged with that purpose."
                >
                    <div class="flex flex-col gap-3">
                        <FormField id="download-purpose" label="Access purpose">
                            <template #default="{ id }">
                                <NativeSelect
                                    :id="id"
                                    v-model="downloadPurpose"
                                    :options="accessPurposes"
                                    placeholder="Choose a purpose"
                                />
                            </template>
                        </FormField>
                        <ul class="flex flex-col gap-2 text-sm">
                            <li
                                v-for="file in attachments"
                                :key="file.id"
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="min-w-0 truncate">{{
                                    file.name
                                }}</span>
                                <a
                                    v-if="file.download_url && downloadPurpose"
                                    :href="downloadHref(file.download_url)"
                                    class="inline-flex shrink-0 items-center gap-1 text-primary hover:underline focus-visible:underline"
                                >
                                    <Download
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    Download
                                </a>
                                <span
                                    v-else
                                    class="shrink-0 text-xs text-muted-foreground"
                                    >{{
                                        file.download_url
                                            ? 'Choose a purpose'
                                            : 'Unavailable'
                                    }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </Panel>

                <Panel id="history" title="Case history" flush>
                    <ol v-if="history.length" class="divide-y divide-border">
                        <li
                            v-for="entry in history"
                            :key="entry.id"
                            class="px-5 py-3 text-sm"
                        >
                            <p>
                                <span class="font-medium">{{
                                    entry.action
                                        .replace('case.', '')
                                        .replaceAll('_', ' ')
                                }}</span>
                                · {{ entry.actor }}
                            </p>
                            <TimeStamp
                                :value="entry.created_at"
                                :relative="false"
                                class="text-xs text-muted-foreground"
                            />
                        </li>
                    </ol>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No triage changes yet.
                    </p>
                </Panel>
            </aside>
        </div>
    </div>
</template>
