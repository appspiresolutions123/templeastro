<script setup lang="ts">
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import {
    AlertTriangle,
    Download,
    Eye,
    EyeOff,
    FileWarning,
    Lock,
    RefreshCw,
    ShieldCheck,
} from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed } from 'vue';
import {
    addNote,
    revealIntake,
} from '@/actions/App/Http/Controllers/Admin/Operations/BookingActionController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import BookingActions from '@/components/admin/ops/bookings/BookingActions.vue';
import type { BookingShowProps } from '@/components/admin/ops/bookings/types';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import Timeline from '@/components/site/Timeline.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import {
    index as bookingsIndex,
    show as bookingShow,
} from '@/routes/admin/bookings';

const props = defineProps<BookingShowProps>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Bookings', href: bookingsIndex.url() },
        {
            title: props.booking.reference,
            href: bookingShow.url(props.booking.id),
        },
    ],
});

const page = usePage();
const { appointment, date, fileSize, duration } = useFormat();

/* Actions live in the sticky section bar on wide screens and in the header otherwise. */
const isWide = useMediaQuery('(min-width: 1536px)');

const domainError = computed(
    () =>
        (page.props.errors as Record<string, string> | undefined)?.domain ??
        null,
);
const showConflict = computed(
    () =>
        props.conflict ||
        (domainError.value?.includes('changed while you were working') ??
            false),
);

const sections = computed(
    () =>
        [
            { id: 'summary', label: 'Summary' },
            { id: 'intake', label: 'Intake' },
            { id: 'providers', label: 'Providers' },
            { id: 'offers', label: 'Offers', count: props.quotes.length },
            {
                id: 'money',
                label: 'Payments',
                count: props.payments.length + props.refunds.length,
            },
            { id: 'timeline', label: 'Timeline', count: props.timeline.length },
            { id: 'cases', label: 'Cases', count: props.cases.length },
            {
                id: 'notifications',
                label: 'Notices',
                count: props.notifications.length,
            },
        ] as { id: string; label: string; count?: number }[],
);

const summaryItems = computed(() => [
    { key: 'service', label: 'Service', value: props.booking.service },
    { key: 'domain', label: 'Domain', value: props.booking.domain_label },
    {
        key: 'pricing',
        label: 'Pricing',
        value:
            props.booking.pricing_type === 'quote'
                ? 'Quote after review'
                : (props.booking.service_price ?? '—'),
    },
    {
        key: 'duration',
        label: 'Duration',
        value: props.booking.duration_minutes
            ? duration(props.booking.duration_minutes)
            : null,
    },
    { key: 'mode', label: 'Mode', value: props.booking.mode_label },
    {
        key: 'city',
        label: 'City / postcode',
        value:
            [props.booking.city, props.booking.postcode]
                .filter(Boolean)
                .join(' · ') || null,
    },
    { key: 'language', label: 'Language', value: props.booking.language },
    {
        key: 'preferred',
        label: 'Preferred window',
        value: props.booking.preferred_date
            ? `${date(props.booking.preferred_date)} · ${props.booking.preferred_window ?? 'any time'}`
            : null,
    },
    {
        key: 'scheduled',
        label: 'Scheduled',
        value: props.booking.scheduled_start
            ? appointment(props.booking.scheduled_start, props.booking.timezone)
            : 'Not scheduled',
    },
    {
        key: 'customer',
        label: 'Devotee account',
        value: `${props.booking.customer ?? '—'} · ${props.booking.customer_email ?? ''}`,
    },
    {
        key: 'contact',
        label: 'Contact',
        value:
            [props.booking.contact_name, props.booking.contact_phone]
                .filter(Boolean)
                .join(' · ') || null,
    },
    {
        key: 'policy',
        label: 'Accepted policy',
        value: props.booking.policy
            ? `${props.booking.policy.title} v${props.booking.policy.version}`
            : null,
    },
    {
        key: 'consent',
        label: 'Participant permission',
        value: props.booking.participant_consent_at
            ? date(props.booking.participant_consent_at)
            : 'Not recorded',
    },
    {
        key: 'operator',
        label: 'Assignee',
        value: props.booking.operator ?? 'Unassigned',
    },
]);

const revealForm = useForm({ purpose: '' });
const submitReveal = () =>
    revealForm.post(revealIntake.url(props.booking.id), {
        preserveScroll: true,
        onSuccess: () => revealForm.reset(),
    });

const note = useForm({ body: '' });
const submitNote = () =>
    note.post(addNote.url(props.booking.id), {
        preserveScroll: true,
        onSuccess: () => note.reset(),
    });

const scanTone: Record<string, string> = {
    clean: 'success',
    pending: 'info',
    rejected: 'danger',
};
const paymentTone: Record<string, string> = {
    captured: 'success',
    pending: 'info',
    created: 'muted',
    failed: 'danger',
    expired: 'muted',
};
const refundTone: Record<string, string> = {
    requested: 'action',
    approved: 'info',
    processing: 'info',
    succeeded: 'success',
    failed: 'danger',
    rejected: 'muted',
};
const quoteTone: Record<string, string> = {
    issued: 'action',
    accepted: 'success',
    superseded: 'muted',
    expired: 'muted',
    declined: 'muted',
};
const noticeTone: Record<string, string> = {
    sent: 'success',
    delivered: 'success',
    queued: 'info',
    retrying: 'warning',
    failed: 'danger',
};

const failedNotices = computed(
    () => props.notifications.filter((n) => n.status === 'failed').length,
);
</script>

<template>
    <Head :title="`Booking ${booking.reference}`" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="booking.reference"
            :description="
                [booking.service, booking.domain_label]
                    .filter(Boolean)
                    .join(' · ')
            "
        >
            <template #badge>
                <StatusBadge
                    :tone="booking.tone"
                    :label="booking.status_label"
                />
            </template>
            <template #meta>
                <div
                    class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span
                        v-if="booking.due_at"
                        class="inline-flex items-center gap-1"
                        :class="
                            booking.is_overdue
                                ? 'font-semibold text-vermilion'
                                : ''
                        "
                    >
                        <AlertTriangle
                            v-if="booking.is_overdue"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        {{ booking.is_overdue ? 'Overdue since' : 'Next due' }}
                        {{ appointment(booking.due_at, booking.timezone) }}
                    </span>
                    <span v-if="booking.submitted_at"
                        >Submitted
                        {{
                            appointment(booking.submitted_at, booking.timezone)
                        }}</span
                    >
                    <span
                        >Assignee: {{ booking.operator ?? 'unassigned' }}</span
                    >
                    <span class="tabular-nums">v{{ booking.version }}</span>
                </div>
            </template>
            <template v-if="!isWide" #actions>
                <BookingActions
                    :booking="booking"
                    :actions="actions"
                    :offer-options="offerOptions"
                    :operators="operators"
                    :refund-reasons="refundReasons"
                    :notification-templates="notificationTemplates"
                    :evidence-methods="evidenceMethods"
                    :confirmation-channels="confirmationChannels"
                />
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="showConflict"
            tone="danger"
            title="This booking changed while you were working"
        >
            <p>
                Someone else updated it, so your action was not applied. The
                page now shows the latest state (version {{ booking.version }}).
                Review it before trying again.
            </p>
            <Button
                size="sm"
                variant="outline"
                class="mt-2"
                @click="router.reload()"
                ><RefreshCw /> Reload again</Button
            >
        </InfoCallout>
        <InfoCallout v-else-if="domainError" tone="danger">{{
            domainError
        }}</InfoCallout>

        <InfoCallout
            v-if="booking.status === 'paid_needs_resolution'"
            tone="danger"
            title="Paid – needs resolution"
        >
            Payment was captured but the reserved time was lost. Rebook with the
            devotee's consent or cancel and refund; do not ask them to pay
            again.
        </InfoCallout>
        <InfoCallout
            v-else-if="
                booking.status === 'fulfilment_exception' ||
                booking.status === 'no_show'
            "
            tone="warning"
            title="Fulfilment exception"
        >
            {{
                booking.exception_reason === 'provider_no_show'
                    ? 'The provider did not attend.'
                    : booking.exception_reason === 'user_no_show'
                      ? 'The devotee did not attend.'
                      : 'This booking needs review.'
            }}
            Automatic completion is frozen until an operator resolves it.
        </InfoCallout>
        <InfoCallout
            v-if="
                booking.clarification_request &&
                booking.status === 'awaiting_clarification'
            "
            tone="gold"
            title="Waiting for the devotee"
        >
            {{ booking.clarification_request }}
        </InfoCallout>
        <InfoCallout
            v-if="linkedTrip"
            tone="info"
            :title="
                linkedTrip.role === 'pooja'
                    ? 'Part of a pilgrimage trip'
                    : 'This trip includes a pooja'
            "
        >
            <template v-if="linkedTrip.role === 'pooja'">
                Requested with trip
                <Link
                    :href="linkedTrip.href"
                    class="font-medium underline-offset-4 hover:underline"
                    >{{ linkedTrip.reference }}</Link
                >
                ({{ linkedTrip.status_label.toLowerCase() }}) —
                {{ linkedTrip.package }}, {{ linkedTrip.group }}, departing
                {{ linkedTrip.departure ? date(linkedTrip.departure) : '—' }}.
                Assign a priest who serves {{ linkedTrip.temple }} for the day
                the group is there.
            </template>
            <template v-else>
                Pooja
                <Link
                    :href="linkedTrip.href"
                    class="font-medium underline-offset-4 hover:underline"
                    >{{ linkedTrip.reference }}</Link
                >
                at {{ linkedTrip.temple }} ({{
                    linkedTrip.status_label.toLowerCase()
                }}) has its own priest offer.
            </template>
        </InfoCallout>
        <InfoCallout
            v-if="failedNotices"
            tone="warning"
            title="Notification delivery failed"
        >
            {{ failedNotices }} notice{{ failedNotices === 1 ? '' : 's' }} could
            not be delivered. The booking state is unaffected; resend from More
            → Resend notification.
        </InfoCallout>

        <div
            class="sticky top-14 z-10 -mx-4 flex items-center gap-3 border-b border-border/70 bg-background/90 px-4 py-2 backdrop-blur md:-mx-6 md:px-6"
        >
            <nav aria-label="Booking sections" class="min-w-0 flex-1">
                <ul class="scrollbar-none flex gap-1 overflow-x-auto">
                    <li v-for="section in sections" :key="section.id">
                        <a
                            :href="`#${section.id}`"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 text-sm whitespace-nowrap text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            {{ section.label }}
                            <span
                                v-if="section.count"
                                class="rounded-full bg-muted px-1.5 text-xs tabular-nums"
                                >{{ section.count }}</span
                            >
                        </a>
                    </li>
                </ul>
            </nav>
            <div
                v-if="isWide"
                class="flex shrink-0 flex-wrap justify-end gap-2"
            >
                <BookingActions
                    :booking="booking"
                    :actions="actions"
                    :offer-options="offerOptions"
                    :operators="operators"
                    :refund-reasons="refundReasons"
                    :notification-templates="notificationTemplates"
                    :evidence-methods="evidenceMethods"
                    :confirmation-channels="confirmationChannels"
                />
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <Panel id="summary" title="Summary">
                    <KeyValueList :items="summaryItems" :columns="2">
                        <template #value-customer="{ item }">
                            <Link
                                v-if="links.users"
                                :href="`/admin/users/${booking.customer_id}`"
                                class="underline-offset-4 hover:underline"
                                >{{ item.value }}</Link
                            >
                            <span v-else>{{ item.value }}</span>
                        </template>
                    </KeyValueList>
                    <div
                        v-if="
                            booking.cancelled_at ||
                            booking.completed_at ||
                            booking.meeting_set
                        "
                        class="mt-5 grid gap-3 border-t border-border/70 pt-4 text-sm"
                    >
                        <p v-if="booking.cancelled_at">
                            <span class="text-muted-foreground">Cancelled</span>
                            {{
                                appointment(
                                    booking.cancelled_at,
                                    booking.timezone,
                                )
                            }}
                            by {{ booking.cancelled_by ?? '—' }} —
                            {{ booking.cancellation_reason }}
                        </p>
                        <p v-if="booking.completed_at">
                            <span class="text-muted-foreground">Completed</span>
                            {{
                                appointment(
                                    booking.completed_at,
                                    booking.timezone,
                                )
                            }}
                            <template v-if="booking.completion_evidence">
                                — {{ booking.completion_evidence.method_label
                                }}{{
                                    booking.completion_evidence.recorded_by
                                        ? ` (recorded by ${booking.completion_evidence.recorded_by})`
                                        : ''
                                }}
                            </template>
                        </p>
                        <p
                            v-if="booking.completion_evidence?.note"
                            class="whitespace-pre-line text-muted-foreground"
                        >
                            {{ booking.completion_evidence.note }}
                        </p>
                        <div v-if="booking.meeting_set">
                            <p class="text-muted-foreground">Meeting details</p>
                            <p v-if="booking.meeting_url" class="break-all">
                                {{ booking.meeting_url }}
                            </p>
                            <p
                                v-else-if="!sensitive"
                                class="inline-flex items-center gap-1 text-muted-foreground"
                            >
                                <Lock class="size-3.5" /> Link hidden for your
                                role
                            </p>
                            <p
                                v-if="booking.meeting_instructions"
                                class="whitespace-pre-line"
                            >
                                {{ booking.meeting_instructions }}
                            </p>
                        </div>
                    </div>
                </Panel>

                <Panel
                    id="intake"
                    title="Intake"
                    :description="
                        sensitive
                            ? `Shown for: ${reveal?.label ?? 'stated purpose'}. Your access was logged and expires ${reveal ? appointment(reveal.expires_at, booking.timezone) : 'soon'}.`
                            : canReveal
                              ? 'Sensitive intake is masked. Choose a purpose to view it; the purpose is logged.'
                              : 'Sensitive intake is masked for your role.'
                    "
                >
                    <template #actions>
                        <span
                            v-if="sensitive"
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                            ><ShieldCheck class="size-3.5" /> Access
                            logged</span
                        >
                        <span
                            v-else
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                            ><EyeOff class="size-3.5" /> Masked</span
                        >
                    </template>
                    <div class="grid gap-6">
                        <form
                            v-if="canReveal"
                            class="flex flex-col gap-3 rounded-xl border border-gold/30 bg-gold/5 p-4 sm:flex-row sm:items-end"
                            @submit.prevent="submitReveal"
                        >
                            <FormField
                                id="reveal-purpose"
                                label="Why do you need the sensitive details?"
                                required
                                :error="revealForm.errors.purpose"
                                class="sm:flex-1"
                            >
                                <template
                                    #default="{ id, describedBy, invalid }"
                                >
                                    <NativeSelect
                                        :id="id"
                                        v-model="revealForm.purpose"
                                        :options="accessPurposes"
                                        placeholder="Choose a purpose"
                                        :aria-describedby="describedBy"
                                        :aria-invalid="invalid || undefined"
                                    />
                                </template>
                            </FormField>
                            <Button
                                type="submit"
                                size="sm"
                                class="min-h-9"
                                :disabled="
                                    revealForm.processing || !revealForm.purpose
                                "
                                ><Eye aria-hidden="true" /> Show details</Button
                            >
                        </form>

                        <div v-if="answers.length" class="grid gap-2">
                            <h3 class="text-sm font-semibold">
                                Service questions
                            </h3>
                            <KeyValueList :items="answers" :columns="2">
                                <template
                                    v-for="row in answers"
                                    :key="row.key"
                                    #[`value-${row.key}`]
                                >
                                    <span
                                        :class="
                                            row.masked
                                                ? 'tracking-widest text-muted-foreground'
                                                : 'whitespace-pre-line'
                                        "
                                        >{{ row.value ?? '—' }}</span
                                    >
                                </template>
                            </KeyValueList>
                        </div>

                        <KeyValueList
                            v-if="intake.length"
                            :items="intake"
                            :columns="2"
                        >
                            <template
                                v-for="row in intake"
                                :key="row.key"
                                #[`value-${row.key}`]
                            >
                                <span
                                    :class="
                                        row.masked
                                            ? 'tracking-widest text-muted-foreground'
                                            : 'whitespace-pre-line'
                                    "
                                    >{{ row.value ?? '—' }}</span
                                >
                            </template>
                        </KeyValueList>
                        <p v-else class="text-sm text-muted-foreground">
                            No intake answers were recorded.
                        </p>

                        <div v-if="participants.length" class="grid gap-3">
                            <h3 class="text-sm font-semibold">Participants</h3>
                            <div
                                v-for="(participant, index) in participants"
                                :key="index"
                                class="rounded-xl border border-border/70 p-4"
                            >
                                <KeyValueList :items="participant" :columns="3">
                                    <template
                                        v-for="row in participant"
                                        :key="row.key"
                                        #[`value-${row.key}`]
                                    >
                                        <span
                                            :class="
                                                row.masked
                                                    ? 'tracking-widest text-muted-foreground'
                                                    : ''
                                            "
                                            >{{ row.value ?? '—' }}</span
                                        >
                                    </template>
                                </KeyValueList>
                            </div>
                        </div>

                        <div v-if="addressOnFile" class="grid gap-1 text-sm">
                            <h3 class="font-semibold">Address</h3>
                            <p v-if="address" class="whitespace-pre-line">
                                {{ address }}
                            </p>
                            <p
                                v-else
                                class="inline-flex items-center gap-1 text-muted-foreground"
                            >
                                <Lock class="size-3.5" /> On file — hidden for
                                your role
                            </p>
                        </div>

                        <div v-if="attachments.length" class="grid gap-2">
                            <h3 class="text-sm font-semibold">Attachments</h3>
                            <ul
                                class="divide-y divide-border rounded-xl border border-border/70"
                            >
                                <li
                                    v-for="file in attachments"
                                    :key="file.id"
                                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate font-medium"
                                            :class="
                                                file.removed
                                                    ? 'line-through opacity-60'
                                                    : ''
                                            "
                                        >
                                            {{ file.name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ file.kind.replace('_', ' ') }} ·
                                            {{ fileSize(file.size) }} · uploaded
                                            {{ date(file.created_at) }}
                                        </p>
                                        <p
                                            v-if="file.rejected_reason"
                                            class="text-xs text-vermilion"
                                        >
                                            {{ file.rejected_reason }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <StatusBadge
                                            :tone="
                                                file.removed
                                                    ? 'muted'
                                                    : (scanTone[
                                                          file.scan_status
                                                      ] ?? 'info')
                                            "
                                            :label="
                                                file.removed
                                                    ? 'Removed'
                                                    : file.scan_status ===
                                                        'clean'
                                                      ? 'Scan clean'
                                                      : file.scan_status ===
                                                          'pending'
                                                        ? 'Scanning'
                                                        : 'Quarantined'
                                            "
                                        />
                                        <Button
                                            v-if="file.url"
                                            as-child
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a :href="file.url" rel="noopener"
                                                ><Download /> Open (10 min
                                                link)</a
                                            >
                                        </Button>
                                        <span
                                            v-else-if="
                                                file.scan_status !== 'clean'
                                            "
                                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                            ><FileWarning class="size-3.5" />
                                            Not downloadable</span
                                        >
                                        <span
                                            v-else-if="!sensitive"
                                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                            ><Lock class="size-3.5" />
                                            Restricted</span
                                        >
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </Panel>

                <Panel
                    id="offers"
                    title="Offers"
                    :description="
                        booking.pricing_type === 'quote'
                            ? 'Quote-required service: payment opens only after the devotee accepts an exact offer.'
                            : 'Exact offers issued for this request.'
                    "
                >
                    <p
                        v-if="!quotes.length"
                        class="text-sm text-muted-foreground"
                    >
                        No offer has been issued yet.
                    </p>
                    <ol v-else class="grid gap-3">
                        <li
                            v-for="quote in quotes"
                            :key="quote.id"
                            class="rounded-xl border p-4"
                            :class="
                                quote.status === 'issued' ||
                                quote.is_accepted_quote
                                    ? 'border-gold/40 bg-gold/5'
                                    : 'border-border/70'
                            "
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <p class="font-semibold">
                                    Offer v{{ quote.version }} ·
                                    {{ quote.total }}
                                </p>
                                <StatusBadge
                                    :tone="quoteTone[quote.status] ?? 'info'"
                                    :label="
                                        quote.is_accepted_quote &&
                                        quote.status === 'accepted'
                                            ? 'Accepted (current)'
                                            : quote.status
                                    "
                                    class="capitalize"
                                />
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ quote.provider?.name ?? 'Provider —' }} ·
                                {{
                                    appointment(
                                        quote.starts_at,
                                        booking.timezone,
                                    )
                                }}
                                · {{ quote.mode?.replace('_', ' ') }}
                            </p>
                            <dl class="mt-3 grid gap-1 text-sm sm:max-w-sm">
                                <div
                                    v-for="line in quote.lines"
                                    :key="line.label"
                                    class="flex justify-between gap-4"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ line.label }}
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ line.formatted }}
                                    </dd>
                                </div>
                            </dl>
                            <p
                                v-if="quote.notes"
                                class="mt-2 text-sm whitespace-pre-line"
                            >
                                {{ quote.notes }}
                            </p>
                            <p class="mt-2 text-xs text-muted-foreground">
                                Issued by {{ quote.issued_by ?? 'system' }}
                                {{
                                    quote.created_at
                                        ? `on ${appointment(quote.created_at)}`
                                        : ''
                                }}
                                ·
                                {{
                                    quote.accepted_at
                                        ? `accepted ${appointment(quote.accepted_at)}`
                                        : `${quote.is_expired ? 'expired' : 'expires'} ${appointment(quote.expires_at)}`
                                }}
                            </p>
                        </li>
                    </ol>
                </Panel>

                <Panel
                    id="money"
                    title="Payments & refunds"
                    :description="`Refundable balance ${booking.refundable_balance}. Captured amounts are read-only.`"
                >
                    <p
                        v-if="!payments.length && !refunds.length"
                        class="text-sm text-muted-foreground"
                    >
                        No payment attempts yet.
                    </p>
                    <div class="grid gap-4">
                        <ul
                            v-if="payments.length"
                            class="divide-y divide-border rounded-xl border border-border/70"
                        >
                            <li
                                v-for="payment in payments"
                                :key="payment.id"
                                class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        <Link
                                            v-if="links.payments"
                                            :href="`/admin/payments/${payment.id}`"
                                            class="underline-offset-4 hover:underline"
                                            >{{ payment.amount }} ·
                                            {{ payment.gateway }}</Link
                                        >
                                        <span v-else
                                            >{{ payment.amount }} ·
                                            {{ payment.gateway }}</span
                                        >
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            payment.gateway_order_id ??
                                            'no order'
                                        }}
                                        · created
                                        {{ appointment(payment.created_at) }}
                                        <template v-if="payment.captured_at">
                                            · captured
                                            {{
                                                appointment(payment.captured_at)
                                            }}</template
                                        >
                                    </p>
                                    <p
                                        v-if="payment.failure_reason"
                                        class="text-xs text-vermilion"
                                    >
                                        {{ payment.failure_reason }}
                                    </p>
                                </div>
                                <StatusBadge
                                    :tone="
                                        paymentTone[payment.status] ?? 'info'
                                    "
                                    :label="payment.status_label"
                                />
                            </li>
                        </ul>
                        <ul
                            v-if="refunds.length"
                            class="divide-y divide-border rounded-xl border border-border/70"
                        >
                            <li
                                v-for="refund in refunds"
                                :key="refund.id"
                                class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        <Link
                                            v-if="links.refunds"
                                            :href="`/admin/refunds/${refund.id}`"
                                            class="underline-offset-4 hover:underline"
                                            >{{ refund.reference }} ·
                                            {{ refund.amount }}</Link
                                        >
                                        <span v-else
                                            >{{ refund.reference }} ·
                                            {{ refund.amount }}</span
                                        >
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ refund.reason.replaceAll('_', ' ') }}
                                        · requested by
                                        {{ refund.requested_by ?? 'system' }}
                                        {{ appointment(refund.created_at) }}
                                        <template v-if="refund.approved_by">
                                            · decided by
                                            {{ refund.approved_by }}</template
                                        >
                                    </p>
                                    <p
                                        v-if="refund.failure_reason"
                                        class="text-xs text-vermilion"
                                    >
                                        {{ refund.failure_reason }}
                                    </p>
                                </div>
                                <StatusBadge
                                    :tone="refundTone[refund.status] ?? 'info'"
                                    :label="refund.status_label"
                                />
                            </li>
                        </ul>
                    </div>
                </Panel>

                <Panel
                    id="timeline"
                    title="Timeline"
                    description="Public updates and internal notes. Internal notes are never shown to the devotee."
                >
                    <form
                        v-if="actions.note"
                        class="mb-6 grid gap-2"
                        @submit.prevent="submitNote"
                    >
                        <FormField
                            id="note-body"
                            label="Add an internal note"
                            :error="note.errors.body"
                        >
                            <template #default="{ id, describedBy, invalid }">
                                <TextArea
                                    :id="id"
                                    v-model="note.body"
                                    :rows="2"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </FormField>
                        <div>
                            <Button
                                type="submit"
                                size="sm"
                                variant="outline"
                                :disabled="note.processing || !note.body.trim()"
                                >Add note</Button
                            >
                        </div>
                    </form>
                    <Timeline :events="timeline" show-internal />
                </Panel>
            </div>

            <aside class="flex min-w-0 flex-col gap-6">
                <Panel id="providers" title="Providers">
                    <div class="grid gap-4 text-sm">
                        <div>
                            <p
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                Assigned
                            </p>
                            <template v-if="booking.assigned_provider">
                                <p class="font-medium">
                                    {{ booking.assigned_provider.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ booking.assigned_provider.type_label }} ·
                                    {{
                                        booking.assigned_provider.city ??
                                        'Online'
                                    }}
                                </p>
                                <p
                                    v-if="!booking.assigned_provider.bookable"
                                    class="mt-1 text-xs font-medium text-vermilion"
                                >
                                    {{ booking.assigned_provider.verification }}
                                    — not available for new assignments
                                </p>
                            </template>
                            <p v-else class="text-muted-foreground">
                                Assigned when the devotee accepts an offer.
                            </p>
                        </div>
                        <div>
                            <p
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                Requested by devotee
                            </p>
                            <template v-if="booking.requested_provider">
                                <p class="font-medium">
                                    {{ booking.requested_provider.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        booking.requested_provider.verification
                                    }}
                                </p>
                            </template>
                            <p v-else class="text-muted-foreground">
                                No preference
                            </p>
                        </div>
                        <div>
                            <p
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                Provider acceptance
                            </p>
                            <p v-if="booking.provider_acceptance">
                                {{
                                    booking.provider_acceptance.provider ??
                                    'Provider'
                                }}
                                accepted ·
                                {{
                                    appointment(
                                        booking.provider_acceptance.at,
                                        booking.timezone,
                                    )
                                }}
                                <span
                                    v-if="
                                        booking.provider_acceptance.recorded_by
                                    "
                                    class="block text-xs text-muted-foreground"
                                    >Recorded by
                                    {{
                                        booking.provider_acceptance.recorded_by
                                    }}</span
                                >
                            </p>
                            <p v-else class="text-muted-foreground">
                                Not recorded yet
                            </p>
                        </div>
                        <div v-if="booking.assigned_provider">
                            <p
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                Appointment acknowledged
                            </p>
                            <p v-if="booking.provider_acknowledged_at">
                                {{
                                    appointment(
                                        booking.provider_acknowledged_at,
                                        booking.timezone,
                                    )
                                }}
                            </p>
                            <p v-else class="font-medium text-warning">
                                Not acknowledged — escalated within 24 h of the
                                appointment
                            </p>
                        </div>
                    </div>
                </Panel>

                <Panel id="cases" title="Support cases">
                    <p
                        v-if="!cases.length"
                        class="text-sm text-muted-foreground"
                    >
                        No linked cases.
                    </p>
                    <ul v-else class="grid gap-3 text-sm">
                        <li
                            v-for="item in cases"
                            :key="item.id"
                            class="rounded-xl border border-border/70 p-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <Link
                                    v-if="links.support"
                                    :href="`/admin/support/${item.id}`"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ item.reference }}</Link
                                >
                                <span v-else class="font-medium">{{
                                    item.reference
                                }}</span>
                                <StatusBadge
                                    :tone="
                                        item.priority === 'urgent'
                                            ? 'danger'
                                            : 'info'
                                    "
                                    :label="item.status_label"
                                />
                            </div>
                            <p class="mt-1">{{ item.subject }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.category }} · {{ item.priority }} ·
                                {{ item.assignee ?? 'unassigned' }}
                            </p>
                        </li>
                    </ul>
                </Panel>

                <Panel id="notifications" title="Notification log">
                    <p
                        v-if="!notifications.length"
                        class="text-sm text-muted-foreground"
                    >
                        No notices sent yet.
                    </p>
                    <ul v-else class="grid gap-3 text-sm">
                        <li
                            v-for="entry in notifications"
                            :key="entry.id"
                            class="grid gap-1"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="font-medium"
                                    >{{ entry.template.replaceAll('_', ' ') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v{{ entry.template_version }}</span
                                    ></span
                                >
                                <StatusBadge
                                    :tone="noticeTone[entry.status] ?? 'info'"
                                    :label="entry.status"
                                    class="capitalize"
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                {{ entry.channel }} → {{ entry.destination }} ·
                                {{ entry.attempts }} attempt{{
                                    entry.attempts === 1 ? '' : 's'
                                }}
                            </p>
                            <TimeStamp
                                class="text-xs text-muted-foreground"
                                :value="entry.sent_at ?? entry.created_at"
                                :relative="false"
                            />
                            <p
                                v-if="entry.last_error"
                                class="text-xs break-words text-vermilion"
                            >
                                {{ entry.last_error }}
                            </p>
                        </li>
                    </ul>
                </Panel>
            </aside>
        </div>
    </div>
</template>
