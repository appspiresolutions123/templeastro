<script setup lang="ts">
/*
 * Action bar for a booking. Only actions the server says are available are shown;
 * every request carries the booking version and the server re-checks permission and state.
 */
import type { InertiaForm } from '@inertiajs/vue3';
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    BadgeIndianRupee,
    Ban,
    BellRing,
    CalendarClock,
    CheckCircle2,
    Handshake,
    CircleSlash,
    FileSignature,
    HelpCircle,
    LifeBuoy,
    Link2,
    MoreHorizontal,
    Play,
    SearchCheck,
    ThumbsUp,
    UserCheck,
    UserX,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BookingActionController from '@/actions/App/Http/Controllers/Admin/Operations/BookingActionController';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import OfferDialog from '@/components/admin/ops/bookings/OfferDialog.vue';
import RefundDialog from '@/components/admin/ops/bookings/RefundDialog.vue';
import ResolveDialog from '@/components/admin/ops/bookings/ResolveDialog.vue';
import ScheduleFields from '@/components/admin/ops/bookings/ScheduleFields.vue';
import type {
    BookingActions,
    BookingDetail,
    OfferOptions,
} from '@/components/admin/ops/bookings/types';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import type { Option } from '@/types/admin';

const props = defineProps<{
    booking: BookingDetail;
    actions: BookingActions;
    offerOptions: OfferOptions | null;
    operators: Option<number>[];
    refundReasons: Option[];
    notificationTemplates: Option[];
    evidenceMethods: Option[];
    confirmationChannels: Option[];
}>();

type DialogName =
    | 'assign'
    | 'clarify'
    | 'offer'
    | 'reject'
    | 'meeting'
    | 'complete'
    | 'acceptance'
    | 'acknowledgement'
    | 'no_show'
    | 'provider_cancel'
    | 'reschedule'
    | 'resolve'
    | 'refund'
    | 'resend';

const dialog = ref<DialogName | null>(null);
const isOpen = (name: DialogName) =>
    computed({
        get: () => dialog.value === name,
        set: (value: boolean) => {
            dialog.value = value ? name : null;
        },
    });

const open = {
    assign: isOpen('assign'),
    clarify: isOpen('clarify'),
    offer: isOpen('offer'),
    reject: isOpen('reject'),
    meeting: isOpen('meeting'),
    complete: isOpen('complete'),
    acceptance: isOpen('acceptance'),
    acknowledgement: isOpen('acknowledgement'),
    no_show: isOpen('no_show'),
    provider_cancel: isOpen('provider_cancel'),
    reschedule: isOpen('reschedule'),
    resolve: isOpen('resolve'),
    refund: isOpen('refund'),
    resend: isOpen('resend'),
};

const page = usePage();
const me = computed(() => page.props.auth?.user?.id ?? null);
const id = props.booking.id;
const busy = ref(false);

/** Post a version-checked action without extra input. */
const quickPost = (url: string, data: Record<string, unknown> = {}) => {
    router.post(
        url,
        { version: props.booking.version, ...data },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
};

/** Submit a dialog form with the current booking version, closing the dialog on success. */
const submitDialog = (form: InertiaForm<any>, url: string, name: DialogName) =>
    form
        .transform((data: Record<string, unknown>) => ({
            ...data,
            version: props.booking.version,
        }))
        .post(url, {
            preserveScroll: true,
            onSuccess: () => {
                if (dialog.value === name) {
                    dialog.value = null;
                }

                form.reset();
            },
        });

const assignForm = useForm({ operator_id: '' as number | string });
const clarifyForm = useForm({ message: '' });
const rejectForm = useForm({ reason: '', alternatives: '' });
const meetingForm = useForm({
    meeting_url: props.booking.meeting_url ?? '',
    meeting_instructions: props.booking.meeting_instructions ?? '',
});
const completeForm = useForm({ evidence_method: '', note: '' });
const acceptanceForm = useForm({
    provider_id: (props.booking.requested_provider?.id ?? '') as
        | number
        | string,
    channel: 'phone',
    note: '',
});
const acknowledgementForm = useForm({ channel: 'phone', note: '' });
const noShowForm = useForm({ party: 'user', note: '' });
const providerCancelForm = useForm({ reason: '' });
const rescheduleForm = useForm({
    slot_id: '' as number | string | null,
    starts_on: '',
    starts_time: '',
    notes: '',
});
const resendForm = useForm({ template: '' });

const assign = {
    form: assignForm,
    submit: () =>
        submitDialog(
            assignForm,
            BookingActionController.assign.url(id),
            'assign',
        ),
};
const clarify = {
    form: clarifyForm,
    submit: () =>
        submitDialog(
            clarifyForm,
            BookingActionController.requestClarification.url(id),
            'clarify',
        ),
};
const reject = {
    form: rejectForm,
    submit: () =>
        submitDialog(
            rejectForm,
            BookingActionController.reject.url(id),
            'reject',
        ),
};
const meeting = {
    form: meetingForm,
    submit: () =>
        submitDialog(
            meetingForm,
            BookingActionController.setMeeting.url(id),
            'meeting',
        ),
};
const complete = {
    form: completeForm,
    submit: () =>
        submitDialog(
            completeForm,
            BookingActionController.complete.url(id),
            'complete',
        ),
};
const acceptance = {
    form: acceptanceForm,
    submit: () =>
        submitDialog(
            acceptanceForm,
            BookingActionController.recordProviderAcceptance.url(id),
            'acceptance',
        ),
};
const acknowledgement = {
    form: acknowledgementForm,
    submit: () =>
        submitDialog(
            acknowledgementForm,
            BookingActionController.recordProviderAcknowledgement.url(id),
            'acknowledgement',
        ),
};
const acceptanceProviders = computed(() =>
    (props.offerOptions?.providers ?? []).map((provider) => ({
        value: provider.id,
        label: provider.requested
            ? `${provider.name} (requested)`
            : provider.name,
    })),
);
const noShow = {
    form: noShowForm,
    submit: () =>
        submitDialog(
            noShowForm,
            BookingActionController.recordNoShow.url(id),
            'no_show',
        ),
};
const providerCancel = {
    form: providerCancelForm,
    submit: () =>
        submitDialog(
            providerCancelForm,
            BookingActionController.providerCancel.url(id),
            'provider_cancel',
        ),
};
const reschedule = {
    form: rescheduleForm,
    submit: () =>
        submitDialog(
            rescheduleForm,
            BookingActionController.proposeReschedule.url(id),
            'reschedule',
        ),
};
const resend = {
    form: resendForm,
    submit: () =>
        submitDialog(
            resendForm,
            BookingActionController.resendNotification.url(id),
            'resend',
        ),
};

const assignedProviderSlots = computed(
    () =>
        props.offerOptions?.providers.find(
            (p) => p.id === props.booking.assigned_provider?.id,
        )?.slots ?? [],
);

const isMine = computed(
    () =>
        props.booking.operator_id !== null &&
        props.booking.operator_id === me.value,
);
const hasMore = computed(
    () =>
        props.actions.reject ||
        props.actions.no_show ||
        props.actions.provider_cancel ||
        props.actions.resend ||
        props.actions.refund ||
        props.actions.assign,
);
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <Button
            v-if="actions.assign && !isMine"
            size="sm"
            variant="outline"
            :disabled="busy"
            @click="quickPost(BookingActionController.assign.url(id))"
        >
            <UserCheck /> Assign to me
        </Button>
        <Button
            v-if="actions.start_review"
            size="sm"
            variant="outline"
            :disabled="busy"
            @click="quickPost(BookingActionController.startReview.url(id))"
        >
            <SearchCheck /> Start review
        </Button>
        <Button
            v-if="actions.clarify"
            size="sm"
            variant="outline"
            @click="dialog = 'clarify'"
            ><HelpCircle /> Request details</Button
        >
        <Button
            v-if="actions.provider_acceptance"
            size="sm"
            variant="outline"
            @click="dialog = 'acceptance'"
            ><Handshake />
            {{
                booking.provider_acceptance
                    ? 'Update provider acceptance'
                    : 'Record provider acceptance'
            }}</Button
        >
        <Button v-if="actions.offer" size="sm" @click="dialog = 'offer'"
            ><FileSignature /> Issue offer</Button
        >
        <Button
            v-if="actions.provider_acknowledgement"
            size="sm"
            variant="outline"
            @click="dialog = 'acknowledgement'"
            ><ThumbsUp /> Record provider acknowledgement</Button
        >
        <Button v-if="actions.resolve" size="sm" @click="dialog = 'resolve'"
            ><LifeBuoy /> Resolve payment</Button
        >
        <Button
            v-if="actions.reschedule"
            size="sm"
            @click="dialog = 'reschedule'"
            ><CalendarClock /> Propose new time</Button
        >
        <Button
            v-if="actions.meeting"
            size="sm"
            variant="outline"
            @click="dialog = 'meeting'"
            ><Link2 /> Meeting details</Button
        >
        <Button
            v-if="actions.start"
            size="sm"
            variant="outline"
            :disabled="busy"
            @click="quickPost(BookingActionController.start.url(id))"
            ><Play /> Mark in progress</Button
        >
        <Button v-if="actions.complete" size="sm" @click="dialog = 'complete'"
            ><CheckCircle2 /> Mark completed</Button
        >

        <DropdownMenu v-if="hasMore">
            <DropdownMenuTrigger as-child>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label="More booking actions"
                    ><MoreHorizontal /> More</Button
                >
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
                <DropdownMenuItem
                    v-if="actions.assign"
                    @select="dialog = 'assign'"
                    ><UserCheck /> Assign operator…</DropdownMenuItem
                >
                <DropdownMenuItem
                    v-if="actions.resend"
                    @select="dialog = 'resend'"
                    ><BellRing /> Resend notification…</DropdownMenuItem
                >
                <DropdownMenuItem
                    v-if="actions.refund"
                    @select="dialog = 'refund'"
                    ><BadgeIndianRupee /> Request refund…</DropdownMenuItem
                >
                <DropdownMenuSeparator
                    v-if="
                        actions.no_show ||
                        actions.provider_cancel ||
                        actions.reject
                    "
                />
                <DropdownMenuItem
                    v-if="actions.no_show"
                    @select="dialog = 'no_show'"
                    ><UserX /> Record no-show…</DropdownMenuItem
                >
                <DropdownMenuItem
                    v-if="actions.provider_cancel"
                    class="text-vermilion"
                    @select="dialog = 'provider_cancel'"
                >
                    <Ban /> Provider cancellation…
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="actions.reject"
                    class="text-vermilion"
                    @select="dialog = 'reject'"
                    ><XCircle /> Reject request…</DropdownMenuItem
                >
            </DropdownMenuContent>
        </DropdownMenu>
    </div>

    <OfferDialog
        v-if="actions.offer"
        v-model:open="open.offer.value"
        :booking="booking"
        :options="offerOptions"
    />
    <ResolveDialog
        v-if="actions.resolve"
        v-model:open="open.resolve.value"
        :booking="booking"
        :options="offerOptions"
    />
    <RefundDialog
        v-if="actions.refund"
        v-model:open="open.refund.value"
        :booking="booking"
        :reasons="refundReasons"
    />

    <ActionDialog
        v-model:open="open.assign.value"
        title="Assign operator"
        description="The assignee owns review, provider coordination and fulfilment."
        submit-label="Assign"
        :processing="assign.form.processing"
        @submit="assign.submit"
    >
        <FormField
            id="assign-operator"
            label="Operator"
            :error="assign.form.errors.operator_id"
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="assign.form.operator_id"
                    :options="operators"
                    placeholder="Me"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.clarify.value"
        title="Request details from the devotee"
        description="The devotee sees this message in their account and gets a notice. The request waits until they reply."
        submit-label="Send request"
        :processing="clarify.form.processing"
        @submit="clarify.submit"
    >
        <FormField
            id="clarify-message"
            label="What do you need?"
            :error="clarify.form.errors.message"
            required
            hint="Be specific: e.g. the main door facing direction or the participant's birth place."
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="clarify.form.message"
                    :rows="4"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.reject.value"
        destructive
        title="Reject request"
        description="Closes the request. The devotee has not been charged and sees your reason and alternatives."
        submit-label="Reject request"
        :processing="reject.form.processing"
        @submit="reject.submit"
    >
        <FormField
            id="reject-reason"
            label="Reason shown to the devotee"
            :error="reject.form.errors.reason"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="reject.form.reason"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="reject-alternatives"
            label="Alternatives"
            :error="reject.form.errors.alternatives"
            hint="Other dates, an online mode or a related service."
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="reject.form.alternatives"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.meeting.value"
        title="Meeting details"
        description="Shown to the devotee only after confirmation. Links must be https."
        submit-label="Save details"
        :processing="meeting.form.processing"
        @submit="meeting.submit"
    >
        <FormField
            id="meeting-url"
            label="Meeting link"
            :error="meeting.form.errors.meeting_url"
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <Input
                    :id="fieldId"
                    v-model="meeting.form.meeting_url"
                    type="url"
                    inputmode="url"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="meeting-instructions"
            label="Joining instructions"
            :error="meeting.form.errors.meeting_instructions"
            hint="For phone sessions: who calls whom and when."
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="meeting.form.meeting_instructions"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.complete.value"
        title="Mark completed"
        description="Completion is never automatic. Record how fulfilment was confirmed; the devotee can still open a support case."
        submit-label="Mark completed"
        :processing="complete.form.processing"
        @submit="complete.submit"
    >
        <FormField
            id="complete-method"
            label="Evidence method"
            :error="complete.form.errors.evidence_method"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="complete.form.evidence_method"
                    :options="evidenceMethods"
                    placeholder="Choose how it was confirmed"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="complete-note"
            label="Evidence note"
            :error="complete.form.errors.note"
            required
            hint="Internal: who confirmed, when and anything notable."
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="complete.form.note"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.acceptance.value"
        title="Record provider acceptance"
        description="Confirm the provider agreed to take this request before you issue the offer. Internal only."
        submit-label="Record acceptance"
        :processing="acceptance.form.processing"
        @submit="acceptance.submit"
    >
        <FormField
            id="acceptance-provider"
            label="Provider"
            :error="acceptance.form.errors.provider_id"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="acceptance.form.provider_id"
                    :options="acceptanceProviders"
                    placeholder="Choose a provider"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="acceptance-channel"
            label="How they confirmed"
            :error="acceptance.form.errors.channel"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="acceptance.form.channel"
                    :options="confirmationChannels"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="acceptance-note"
            label="Note"
            :error="acceptance.form.errors.note"
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="acceptance.form.note"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.acknowledgement.value"
        title="Record provider acknowledgement"
        :description="`Confirm ${booking.assigned_provider?.name ?? 'the provider'} acknowledged the confirmed appointment. Unacknowledged appointments within 24 hours are escalated.`"
        submit-label="Record acknowledgement"
        :processing="acknowledgement.form.processing"
        @submit="acknowledgement.submit"
    >
        <FormField
            id="acknowledgement-channel"
            label="How they confirmed"
            :error="acknowledgement.form.errors.channel"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="acknowledgement.form.channel"
                    :options="confirmationChannels"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="acknowledgement-note"
            label="Note"
            :error="acknowledgement.form.errors.note"
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="acknowledgement.form.note"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.no_show.value"
        title="Record no-show"
        description="A no-show opens an exception; the booking is never silently completed."
        submit-label="Record no-show"
        :processing="noShow.form.processing"
        @submit="noShow.submit"
    >
        <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">
                Who did not attend?
            </legend>
            <label
                class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 has-[:checked]:border-primary/60 has-[:checked]:bg-primary/10"
            >
                <input
                    v-model="noShow.form.party"
                    type="radio"
                    name="party"
                    value="user"
                    class="size-4 accent-[var(--primary)]"
                />
                Devotee (user no-show)
            </label>
            <label
                class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 has-[:checked]:border-primary/60 has-[:checked]:bg-primary/10"
            >
                <input
                    v-model="noShow.form.party"
                    type="radio"
                    name="party"
                    value="provider"
                    class="size-4 accent-[var(--primary)]"
                />
                Provider (opens a fulfilment exception)
            </label>
            <p
                v-if="noShow.form.errors.party"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ noShow.form.errors.party }}
            </p>
        </fieldset>
        <FormField
            id="no-show-note"
            label="What happened"
            :error="noShow.form.errors.note"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="noShow.form.note"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.provider_cancel.value"
        destructive
        title="Provider cancellation"
        description="Cancels the booking, releases the slot and requests a full refund of the refundable balance for finance approval. Never substitute a provider without the devotee's consent."
        submit-label="Cancel booking"
        :processing="providerCancel.form.processing"
        @submit="providerCancel.submit"
    >
        <InfoCallout tone="warning"
            >Refundable balance: {{ booking.refundable_balance }}</InfoCallout
        >
        <FormField
            id="provider-cancel-reason"
            label="Reason (shown to the devotee)"
            :error="providerCancel.form.errors.reason"
            required
            hint="E.g. illness, travel disruption. Keep it short."
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <Input
                    :id="fieldId"
                    v-model="providerCancel.form.reason"
                    maxlength="240"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.reschedule.value"
        wide
        title="Propose a new time"
        description="Same accepted price. The original appointment stays reserved until the devotee accepts the new time."
        submit-label="Send proposal"
        :processing="reschedule.form.processing"
        @submit="reschedule.submit"
    >
        <ScheduleFields
            id-prefix="reschedule"
            v-model:slot-id="reschedule.form.slot_id"
            v-model:starts-on="reschedule.form.starts_on"
            v-model:starts-time="reschedule.form.starts_time"
            :slots="assignedProviderSlots"
            :duration-minutes="booking.duration_minutes"
            :errors="reschedule.form.errors"
        />
        <FormField
            id="reschedule-notes"
            label="Note for the devotee"
            :error="reschedule.form.errors.notes"
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <TextArea
                    :id="fieldId"
                    v-model="reschedule.form.notes"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>

    <ActionDialog
        v-model:open="open.resend.value"
        title="Resend notification"
        description="Sends the current template version again. Failures are logged and never change the booking."
        submit-label="Send"
        :processing="resend.form.processing"
        @submit="resend.submit"
    >
        <FormField
            id="resend-template"
            label="Template"
            :error="resend.form.errors.template"
            required
        >
            <template #default="{ id: fieldId, describedBy, invalid }">
                <NativeSelect
                    :id="fieldId"
                    v-model="resend.form.template"
                    :options="notificationTemplates"
                    placeholder="Choose a template"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <p class="flex items-center gap-2 text-xs text-muted-foreground">
            <CircleSlash class="size-3.5" /> Marketing messages cannot be sent
            from here.
        </p>
    </ActionDialog>
</template>
