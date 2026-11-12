<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Check, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    approve,
    reject,
    show,
} from '@/actions/App/Http/Controllers/Admin/Operations/PartnerChangeController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DiffView from '@/components/admin/editorial/DiffView.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import type { DiffRow } from '@/types/admin-editorial';

type Change = {
    id: number;
    subject_type: 'service' | 'price' | 'profile' | 'package';
    type_label: string;
    action: string;
    subject: string;
    provider: { id: number; name: string };
    provider_type: string;
    provider_published: boolean;
    submitter: string | null;
    status: string;
    status_label: string;
    status_tone: string;
    reviewer: string | null;
    reviewed_at: string | null;
    created_at: string | null;
    summary: string | null;
    review_note: string | null;
    is_new: boolean;
};

const props = defineProps<{
    change: Change;
    diff: DiffRow[];
    can: { decide: boolean; is_own: boolean };
    history: {
        id: number;
        subject: string;
        status: string;
        status_label: string;
        created_at: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Partner changes', href: '/admin/partner-changes' },
            { title: 'Review' },
        ],
    },
});

const { dateTime, relative } = useFormat();

const approveOpen = ref(false);
const rejectOpen = ref(false);
const approveForm = useForm({ note: '' });
const rejectForm = useForm({ note: '' });

const runApprove = () =>
    approveForm.post(approve.url(props.change.id), {
        preserveScroll: true,
        onSuccess: () => (approveOpen.value = false),
    });
const runReject = () =>
    rejectForm.post(reject.url(props.change.id), {
        preserveScroll: true,
        onSuccess: () => (rejectOpen.value = false),
    });

const facts = computed(() => [
    {
        key: 'partner',
        label: 'Partner',
        value: `${props.change.provider.name} (${props.change.provider_type})`,
    },
    { key: 'submitter', label: 'Submitted by', value: props.change.submitter },
    {
        key: 'submitted',
        label: 'Submitted',
        value: props.change.created_at
            ? dateTime(props.change.created_at)
            : null,
    },
    {
        key: 'kind',
        label: 'Type',
        value: `${props.change.type_label} · ${props.change.is_new ? 'new' : 'update'}`,
    },
]);

const domainError = (form: { errors: Record<string, string> }) =>
    form.errors.domain;
</script>

<template>
    <Head :title="change.subject" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="change.subject"
            :description="change.summary ? `“${change.summary}”` : undefined"
        >
            <template #badge>
                <StatusBadge
                    :tone="change.status_tone"
                    :label="change.status_label"
                />
                <StatusBadge
                    v-if="!change.provider_published"
                    tone="muted"
                    label="Partner profile not published"
                />
            </template>
            <template #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ change.type_label }} ·
                    {{ change.is_new ? 'new' : 'update' }} from
                    <Link
                        :href="`/admin/providers/${change.provider.id}`"
                        class="text-foreground hover:underline"
                        >{{ change.provider.name }}</Link
                    >
                    <template v-if="change.created_at">
                        · submitted {{ relative(change.created_at) }}</template
                    >
                </p>
            </template>
            <template v-if="change.status === 'pending' && can.decide" #actions>
                <Button variant="outline" @click="rejectOpen = true"
                    ><X aria-hidden="true" /> Reject</Button
                >
                <Button @click="approveOpen = true"
                    ><Check aria-hidden="true" /> Approve</Button
                >
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="
                change.subject_type === 'package' && change.status === 'pending'
            "
            tone="info"
            :title="
                change.is_new
                    ? 'New pilgrimage package'
                    : 'Pilgrimage package change'
            "
        >
            Approval saves the package for this operator. It goes live only once
            the operator is approved, published and compliance-verified; until
            then it waits as a draft.
        </InfoCallout>

        <InfoCallout
            v-else-if="change.is_new && change.status === 'pending'"
            tone="info"
            title="New service"
        >
            Approval publishes the service for this partner. Devotees can book
            it only while the partner's profile is approved and published.
        </InfoCallout>

        <div class="grid gap-6 xl:grid-cols-3">
            <Panel
                id="diff"
                class="xl:col-span-2"
                title="Changes"
                :description="
                    change.status === 'pending'
                        ? 'Live values on the left, the partner\'s proposal on the right.'
                        : 'Compared with the current live record.'
                "
            >
                <DiffView
                    :rows="diff"
                    :before-label="
                        change.is_new
                            ? change.subject_type === 'package'
                                ? 'Live (new package)'
                                : 'Live (new service)'
                            : 'Live'
                    "
                    after-label="Proposed"
                />
            </Panel>

            <aside
                class="flex min-w-0 flex-col gap-6 xl:sticky xl:top-20 xl:self-start"
            >
                <Panel id="decision" title="Decision">
                    <div class="grid gap-4 text-sm">
                        <KeyValueList :items="facts" />

                        <template v-if="change.status === 'pending'">
                            <p v-if="can.is_own" class="text-warning">
                                You submitted this change, so another admin must
                                review it.
                            </p>
                        </template>
                        <div v-else class="rounded-xl border border-border p-3">
                            <p class="font-medium">
                                {{ change.status_label }}
                                <template v-if="change.reviewer">
                                    by {{ change.reviewer }}</template
                                >
                            </p>
                            <p
                                v-if="change.reviewed_at"
                                class="text-xs text-muted-foreground"
                            >
                                <TimeStamp
                                    :value="change.reviewed_at"
                                    :relative="false"
                                />
                            </p>
                            <p
                                v-if="change.review_note"
                                class="mt-2 text-muted-foreground"
                            >
                                {{ change.review_note }}
                            </p>
                        </div>
                    </div>
                </Panel>

                <Panel
                    id="partner-history"
                    title="Other changes from this partner"
                    flush
                >
                    <ul v-if="history.length" class="divide-y divide-border">
                        <li
                            v-for="entry in history"
                            :key="entry.id"
                            class="flex items-start justify-between gap-3 px-5 py-3 text-sm"
                        >
                            <Link
                                :href="show.url(entry.id)"
                                class="min-w-0 hover:underline"
                                >{{ entry.subject }}</Link
                            >
                            <span
                                class="shrink-0 text-xs text-muted-foreground"
                                >{{ entry.status_label }}</span
                            >
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No other changes yet.
                    </p>
                </Panel>
            </aside>
        </div>

        <ActionDialog
            v-model:open="approveOpen"
            title="Approve change"
            description="The change goes live for devotees immediately and the partner sees the decision in My requests."
            submit-label="Approve"
            :processing="approveForm.processing"
            @submit="runApprove"
        >
            <FormField
                id="approve_note"
                label="Note to the partner (optional)"
                :error="approveForm.errors.note"
            >
                <TextArea id="approve_note" v-model="approveForm.note" />
            </FormField>
            <p
                v-if="domainError(approveForm)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(approveForm) }}
            </p>
        </ActionDialog>

        <ActionDialog
            v-model:open="rejectOpen"
            title="Reject change"
            description="Nothing changes on the live record. The partner sees your note and can submit a corrected proposal."
            submit-label="Reject"
            destructive
            :processing="rejectForm.processing"
            @submit="runReject"
        >
            <FormField
                id="reject_note"
                label="Reason the partner will read"
                required
                :error="rejectForm.errors.note"
            >
                <TextArea id="reject_note" v-model="rejectForm.note" />
            </FormField>
            <p
                v-if="domainError(rejectForm)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(rejectForm) }}
            </p>
        </ActionDialog>
    </div>
</template>
