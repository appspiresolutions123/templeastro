<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Archive,
    Database,
    Download,
    FileJson,
    LogOut,
    ShieldCheck,
    Trash2,
    UserX,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import { confirmAction } from '@/components/account/confirm';
import FieldError from '@/components/account/FieldError.vue';
import TextArea from '@/components/account/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, security } from '@/routes/account';
import {
    deletion,
    exportMethod,
    sessions,
    withdraw,
} from '@/routes/account/privacy';
import type { PrivacyRequestItem } from '@/types/account';
import type { Tone } from '@/types/domain';

const props = defineProps<{
    held: {
        bookings: number;
        participants: number;
        cases: number;
        consents: number;
    };
    marketingOptIn: boolean;
    otherSessions: number | null;
    requests: PrivacyRequestItem[];
    hasOpenDeletion: boolean;
    retainedCategories: { key: string; reason: string }[];
    exportHours: number;
}>();

const { t } = useTrans();
const { dateTime, relative } = useFormat();

const exporting = ref(false);
const deleteForm = useForm({ confirm: false, revoke_sessions: true, note: '' });

const startExport = () => {
    exporting.value = true;
    router.post(
        exportMethod.url(),
        {},
        { preserveScroll: true, onFinish: () => (exporting.value = false) },
    );
};

const showDeletion = ref(false);

const requestDeletion = async () => {
    const confirmed = await confirmAction({
        title: t('Send your account deletion request?'),
        description: t(
            'Our privacy team verifies it before anything is deleted. Records we must keep are listed above.',
        ),
        confirmLabel: t('Request account deletion'),
    });

    if (!confirmed) {
        return;
    }

    deleteForm.post(deletion.url(), {
        preserveScroll: true,
        onSuccess: () => {
            deleteForm.reset();
            showDeletion.value = false;
        },
    });
};

const withdrawConsent = async (
    purpose: 'participant_profiles' | 'marketing',
) => {
    const confirmed = await confirmAction(
        purpose === 'participant_profiles'
            ? {
                  title: t(
                      'Delete all :count saved participant profiles? This cannot be undone.',
                      { count: props.held.participants },
                  ),
                  confirmLabel: t('Withdraw and delete'),
              }
            : {
                  title: t('Turn off optional marketing messages?'),
                  confirmLabel: t('Turn off'),
                  destructive: false,
              },
    );

    if (confirmed) {
        router.post(withdraw.url(), { purpose }, { preserveScroll: true });
    }
};

const revoke = async () => {
    const confirmed = await confirmAction({
        title: t('Sign out of all other devices?'),
        description: t('You stay signed in here.'),
        confirmLabel: t('Sign out other devices'),
        destructive: false,
    });

    if (confirmed) {
        router.post(sessions.url(), {}, { preserveScroll: true });
    }
};

const typeLabel = (type: PrivacyRequestItem['type']) =>
    ({
        export: t('Data export'),
        deletion: t('Deletion request'),
        consent_withdrawal: t('Consent withdrawal'),
    })[type];

const statusMeta = (
    status: PrivacyRequestItem['status'],
): { label: string; tone: Tone } =>
    ({
        requested: { label: t('Received'), tone: 'info' as Tone },
        verifying: { label: t('Verifying'), tone: 'action' as Tone },
        processing: { label: t('Processing'), tone: 'info' as Tone },
        completed: { label: t('Completed'), tone: 'success' as Tone },
        rejected: { label: t('Not completed'), tone: 'muted' as Tone },
    })[status];

const retention = computed(() => [
    {
        title: t('Unsubmitted booking drafts'),
        body: t(
            'Deleted after 24 hours of inactivity. Never stored on your device.',
        ),
    },
    {
        title: t('Booking details and files'),
        body: t(
            'Reviewed for deletion 90 days after the service is completed or a case is closed, unless a dispute is open.',
        ),
    },
    {
        title: t('Saved participant profiles'),
        body: t('Kept only while you consent. Delete them any time.'),
    },
    {
        title: t('Payments, refunds and audit records'),
        body: t(
            'Kept for accounting, dispute and security obligations, even after deletion.',
        ),
    },
    {
        title: t('Exports and backups'),
        body: t(
            'Export links expire after 24 hours. Backups are purged on a regular cycle.',
        ),
    },
]);
</script>

<template>
    <Head :title="t('Privacy & data')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Privacy & data')"
        :description="
            t(
                'See what we hold, download a copy, withdraw optional consents or ask us to delete your account.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Privacy & data') },
        ]"
    />

    <div class="space-y-6">
        <section
            aria-labelledby="held-heading"
            class="rounded-2xl border border-border bg-card p-5 sm:p-6"
        >
            <div class="mb-4 flex items-center gap-2">
                <Database class="size-5 text-primary" aria-hidden="true" />
                <h2 id="held-heading" class="text-lg font-semibold">
                    {{ t('What we hold about you') }}
                </h2>
            </div>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Bookings') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ held.bookings }}</dd>
                </div>
                <div
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Saved participants') }}
                    </dt>
                    <dd class="text-xl font-semibold">
                        {{ held.participants }}
                    </dd>
                </div>
                <div
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Support cases') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ held.cases }}</dd>
                </div>
                <div
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Consent records') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ held.consents }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-sm text-muted-foreground">
                {{
                    t(
                        'Also: your name, email, optional phone and city, language and notice preferences. Birth details, gotra, addresses and floor plans are encrypted and treated as sensitive.',
                    )
                }}
            </p>
            <details class="mt-4 rounded-xl border border-border p-4 text-sm">
                <summary class="cursor-pointer font-medium">
                    {{ t('How long we keep it') }}
                </summary>
                <dl class="mt-3 space-y-3">
                    <div v-for="item in retention" :key="item.title">
                        <dt class="font-medium">{{ item.title }}</dt>
                        <dd class="text-muted-foreground">{{ item.body }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{
                        t(
                            'Retention periods are proposals pending legal review and may be updated in the privacy policy.',
                        )
                    }}
                </p>
            </details>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section
                aria-labelledby="export-heading"
                class="flex flex-col rounded-2xl border border-border bg-card p-5 sm:p-6"
            >
                <div class="mb-2 flex items-center gap-2">
                    <FileJson class="size-5 text-gold" aria-hidden="true" />
                    <h2 id="export-heading" class="text-lg font-semibold">
                        {{ t('Download your data') }}
                    </h2>
                </div>
                <p class="flex-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'A JSON file with your profile, bookings (including private request details), saved participants, support cases and consent history. The private link works for :hours hours.',
                            { hours: exportHours },
                        )
                    }}
                </p>
                <Button
                    class="mt-4 h-11 self-start rounded-xl"
                    :disabled="exporting"
                    @click="startExport"
                >
                    <Spinner v-if="exporting" />
                    <Download v-else class="size-4" aria-hidden="true" />
                    {{ t('Prepare my export') }}
                </Button>
            </section>

            <section
                aria-labelledby="consent-heading"
                class="rounded-2xl border border-border bg-card p-5 sm:p-6"
            >
                <div class="mb-2 flex items-center gap-2">
                    <ShieldCheck
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 id="consent-heading" class="text-lg font-semibold">
                        {{ t('Optional consents') }}
                    </h2>
                </div>
                <ul class="space-y-3 text-sm">
                    <li
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-3"
                    >
                        <span>
                            <span class="block font-medium">{{
                                t('Saved participant profiles')
                            }}</span>
                            <span class="text-muted-foreground">{{
                                t(':count saved', { count: held.participants })
                            }}</span>
                        </span>
                        <Button
                            variant="outline"
                            class="h-11 rounded-xl"
                            :disabled="held.participants === 0"
                            @click="withdrawConsent('participant_profiles')"
                        >
                            {{ t('Withdraw and delete') }}
                        </Button>
                    </li>
                    <li
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-3"
                    >
                        <span>
                            <span class="block font-medium">{{
                                t('Marketing messages')
                            }}</span>
                            <span class="text-muted-foreground">{{
                                marketingOptIn ? t('On') : t('Off')
                            }}</span>
                        </span>
                        <Button
                            variant="outline"
                            class="h-11 rounded-xl"
                            :disabled="!marketingOptIn"
                            @click="withdrawConsent('marketing')"
                            >{{ t('Withdraw') }}</Button
                        >
                    </li>
                </ul>
            </section>
        </div>

        <section
            aria-labelledby="sessions-heading"
            class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6"
        >
            <div class="flex gap-3">
                <LogOut
                    class="mt-0.5 size-5 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <div>
                    <h2 id="sessions-heading" class="font-semibold">
                        {{ t('Signed-in devices') }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="otherSessions === null">{{
                            t(
                                'Sign out everywhere else if you used a shared or lost device.',
                            )
                        }}</template>
                        <template v-else>{{
                            t(
                                'You are signed in on :count other devices or browsers.',
                                { count: otherSessions },
                            )
                        }}</template>
                        <Link
                            :href="security.url()"
                            class="ml-1 font-medium text-foreground underline underline-offset-4"
                            >{{ t('See each device') }}</Link
                        >
                    </p>
                </div>
            </div>
            <Button
                variant="outline"
                class="h-11 shrink-0 rounded-xl"
                :disabled="otherSessions === 0"
                @click="revoke"
                >{{ t('Sign out other devices') }}</Button
            >
        </section>

        <section
            aria-labelledby="delete-heading"
            class="rounded-2xl border border-vermilion/30 bg-card p-5 sm:p-6"
        >
            <div class="mb-2 flex items-center gap-2">
                <UserX class="size-5 text-vermilion" aria-hidden="true" />
                <h2 id="delete-heading" class="text-lg font-semibold">
                    {{ t('Delete my account') }}
                </h2>
            </div>
            <InfoCallout v-if="hasOpenDeletion" tone="info">
                {{
                    t(
                        'Your deletion request is in progress. Our privacy team verifies it and updates the status below.',
                    )
                }}
            </InfoCallout>
            <template v-else>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'We verify the request, then delete your profile, saved participants and eligible booking details. Optional processing such as marketing stops immediately.',
                        )
                    }}
                </p>
                <div
                    class="mt-4 rounded-xl border border-border bg-background/50 p-4 text-sm"
                >
                    <p class="mb-2 flex items-center gap-2 font-medium">
                        <Archive class="size-4 text-gold" aria-hidden="true" />
                        {{ t('What we must keep') }}
                    </p>
                    <ul class="list-disc space-y-1 pl-5 text-muted-foreground">
                        <li
                            v-for="category in retainedCategories"
                            :key="category.key"
                        >
                            {{ category.reason }}
                        </li>
                    </ul>
                </div>
                <Button
                    v-if="!showDeletion"
                    variant="outline"
                    class="mt-4 h-11 rounded-xl border-vermilion/40 text-vermilion hover:bg-vermilion/10"
                    @click="showDeletion = true"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ t('Start a deletion request') }}
                </Button>
                <form
                    v-else
                    class="mt-4 space-y-4"
                    novalidate
                    @submit.prevent="requestDeletion"
                >
                    <div>
                        <Label for="deletion-note" class="mb-1.5">{{
                            t('Anything we should know? (optional)')
                        }}</Label>
                        <TextArea
                            id="deletion-note"
                            v-model="deleteForm.note"
                            rows="2"
                            maxlength="1000"
                        />
                    </div>
                    <label class="flex items-start gap-3 text-sm">
                        <input
                            v-model="deleteForm.revoke_sessions"
                            type="checkbox"
                            class="mt-0.5 size-5 shrink-0 accent-primary"
                        />
                        <span>{{
                            t('Also sign me out on all other devices now')
                        }}</span>
                    </label>
                    <label class="flex items-start gap-3 text-sm">
                        <input
                            v-model="deleteForm.confirm"
                            type="checkbox"
                            class="mt-0.5 size-5 shrink-0 accent-primary"
                            :aria-invalid="
                                !!deleteForm.errors.confirm || undefined
                            "
                            aria-describedby="delete-confirm-error"
                        />
                        <span>{{
                            t(
                                'I understand what will be deleted and what must be kept.',
                            )
                        }}</span>
                    </label>
                    <FieldError
                        id="delete-confirm-error"
                        :message="deleteForm.errors.confirm"
                    />
                    <Button
                        type="submit"
                        variant="destructive"
                        class="h-11 rounded-xl"
                        :disabled="deleteForm.processing || !deleteForm.confirm"
                    >
                        <Spinner v-if="deleteForm.processing" />
                        <Trash2 v-else class="size-4" aria-hidden="true" />
                        {{ t('Request account deletion') }}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        class="ml-2 h-11 rounded-xl"
                        @click="showDeletion = false"
                        >{{ t('Cancel') }}</Button
                    >
                </form>
            </template>
        </section>

        <section
            aria-labelledby="history-heading"
            class="rounded-2xl border border-border bg-card p-5 sm:p-6"
        >
            <h2 id="history-heading" class="mb-4 text-lg font-semibold">
                {{ t('Request history') }}
            </h2>
            <ul v-if="requests.length" class="divide-y divide-border">
                <li
                    v-for="item in requests"
                    :key="item.id"
                    class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{
                                typeLabel(item.type)
                            }}</span>
                            <StatusBadge
                                :tone="statusMeta(item.status).tone"
                                :label="statusMeta(item.status).label"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ item.reference }} ·
                            {{ dateTime(item.created_at) }}
                            <template
                                v-if="item.scope_note && item.type !== 'export'"
                            >
                                · {{ item.scope_note }}</template
                            >
                        </p>
                    </div>
                    <template
                        v-if="
                            item.type === 'export' &&
                            item.status === 'completed'
                        "
                    >
                        <a
                            v-if="item.download_url"
                            :href="item.download_url"
                            class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border px-3 text-sm font-medium hover:bg-muted"
                        >
                            <Download class="size-4" aria-hidden="true" />
                            {{ t('Download') }}
                            <span class="text-xs text-muted-foreground"
                                >({{
                                    t('expires :relative', {
                                        relative: relative(
                                            item.export_expires_at,
                                        ),
                                    })
                                }})</span
                            >
                        </a>
                        <span v-else class="text-xs text-muted-foreground">{{
                            t('Link expired — prepare a new export.')
                        }}</span>
                    </template>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                {{ t('No privacy requests yet.') }}
            </p>
        </section>
    </div>
</template>
