<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ListChecks,
    MessageSquareHeart,
    MessageSquareReply,
    SearchX,
    Star,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    approve as approveRoute,
    bulk as bulkRoute,
    exportMethod as reviewsExport,
    hide as hideRoute,
    index as moderationIndex,
    reject as rejectRoute,
    reply as replyRoute,
} from '@/routes/admin/reviews-moderation';
import type { Paginated } from '@/types/domain';
import type { ModerationReviewRow } from '@/types/engagement';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Review moderation', href: '/admin/reviews-moderation' },
        ],
    },
});

type Filters = {
    status: string;
    rating: string;
    provider: string;
    service: string;
    from: string;
    to: string;
    q: string;
    sort: string;
};

type Option = { value: string; label: string };

const props = defineProps<{
    filters: Filters;
    reviews: Paginated<ModerationReviewRow>;
    counts: Record<string, number>;
    guidelines: { key: string; label: string }[];
    providerOptions: Option[];
    serviceOptions: Option[];
}>();

const { filters, apply, applyDebounced, remove, chips, processing, hrefWith } =
    useQueryFilters(moderationIndex.url(), { ...props.filters });

const { date } = useFormat();

/* "Clear all" keeps the status tab. */
const clearFilters = () =>
    apply({ rating: '', provider: '', service: '', from: '', to: '', q: '' });

const tabDefs = [
    { key: 'pending', label: 'Awaiting moderation' },
    { key: 'approved', label: 'Published' },
    { key: 'rejected', label: 'Rejected' },
    { key: 'hidden', label: 'Hidden' },
    { key: 'all', label: 'All' },
];

const tabs = computed(() =>
    tabDefs.map((tab) => ({
        ...tab,
        href: hrefWith({
            status: tab.key === 'pending' ? null : tab.key,
        }),
        active: props.filters.status === tab.key,
        count:
            tab.key === 'all' || !props.counts[tab.key]
                ? null
                : props.counts[tab.key],
    })),
);

const ratingOptions = [5, 4, 3, 2, 1].map((n) => ({
    value: String(n),
    label: `${n} star${n === 1 ? '' : 's'}`,
}));

const sortOptions = [
    { value: '-submitted', label: 'Newest first' },
    { value: 'submitted', label: 'Oldest first' },
    { value: 'rating', label: 'Lowest rating first' },
    { value: '-rating', label: 'Highest rating first' },
];

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        rating: { label: 'Rating', options: ratingOptions },
        provider: { label: 'Provider', options: props.providerOptions },
        service: { label: 'Service', options: props.serviceOptions },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

/* Bulk selection (this page only). Cleared whenever the list changes. */
const selected = ref<number[]>([]);

watch(
    () => props.reviews.data.map((review) => review.id).join(','),
    () => (selected.value = []),
);

const allOnPageSelected = computed(
    () =>
        props.reviews.data.length > 0 &&
        props.reviews.data.every((review) =>
            selected.value.includes(review.id),
        ),
);

const toggleAllOnPage = () => {
    selected.value = allOnPageSelected.value
        ? []
        : props.reviews.data.map((review) => review.id);
};

const toggleSelected = (id: number) => {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id];
};

const selectedRows = computed(() =>
    props.reviews.data.filter((review) => selected.value.includes(review.id)),
);

/** How many selected reviews each bulk action applies to (others are skipped). */
const bulkEligible = computed(() => ({
    approve: selectedRows.value.filter((r) => r.status !== 'approved').length,
    reject: selectedRows.value.filter((r) => r.status === 'pending').length,
    hide: selectedRows.value.filter(
        (r) => r.status === 'pending' || r.status === 'approved',
    ).length,
}));

const exportFilters = computed(() => ({ ...props.filters }));

type Action = 'approve' | 'reject' | 'hide';

const active = ref<ModerationReviewRow | null>(null);
const action = ref<Action>('approve');
const dialogOpen = ref(false);
const bulkMode = ref(false);

const decision = useForm<{
    reason: string;
    guidelines: Record<string, boolean>;
}>({
    reason: '',
    guidelines: {},
});

const openDecision = (review: ModerationReviewRow, next: Action) => {
    active.value = review;
    bulkMode.value = false;
    action.value = next;
    decision.reset();
    decision.clearErrors();
    decision.guidelines = Object.fromEntries(
        props.guidelines.map((g) => [g.key, false]),
    );
    dialogOpen.value = true;
};

const openBulkDecision = (next: Action) => {
    active.value = null;
    bulkMode.value = true;
    action.value = next;
    decision.reset();
    decision.clearErrors();
    decision.guidelines = Object.fromEntries(
        props.guidelines.map((g) => [g.key, false]),
    );
    dialogOpen.value = true;
};

const allConfirmed = computed(() =>
    props.guidelines.every((g) => decision.guidelines[g.key]),
);

const bulkSuffix = computed(() => {
    if (!bulkMode.value) {
        return '';
    }

    const eligible = bulkEligible.value[action.value];
    const skipped = selected.value.length - eligible;

    return ` Applies to ${eligible} of the ${selected.value.length} selected review${selected.value.length === 1 ? '' : 's'}${skipped ? `; ${skipped} already in another state will be skipped` : ''}. Each decision is audited separately.`;
});

const dialogCopy = computed(() => {
    switch (action.value) {
        case 'approve':
            return {
                title: bulkMode.value
                    ? 'Approve and publish selected reviews'
                    : 'Approve and publish review',
                description:
                    (bulkMode.value
                        ? 'Confirm every guideline holds for every selected review. They then appear on provider and service pages with each author’s first name and initial.'
                        : 'Confirm every guideline. The review then appears on the provider and service pages with the author’s first name and initial.') +
                    bulkSuffix.value,
                submit: bulkMode.value
                    ? `Approve ${bulkEligible.value.approve}`
                    : 'Approve',
            };
        case 'reject':
            return {
                title: bulkMode.value
                    ? 'Reject selected reviews'
                    : 'Reject review',
                description:
                    'Rejected reviews are never published. The reason is kept in the audit log.' +
                    bulkSuffix.value,
                submit: bulkMode.value
                    ? `Reject ${bulkEligible.value.reject}`
                    : 'Reject',
            };
        default:
            return {
                title: bulkMode.value ? 'Hide selected reviews' : 'Hide review',
                description:
                    'Removes reviews from public pages. The reason is kept in the audit log.' +
                    bulkSuffix.value,
                submit: bulkMode.value
                    ? `Hide ${bulkEligible.value.hide}`
                    : 'Hide',
            };
    }
});

const submitDecision = () => {
    if (bulkMode.value) {
        decision
            .transform((data) => ({
                ...data,
                action: action.value,
                ids: selected.value,
            }))
            .post(bulkRoute.url(), {
                preserveScroll: true,
                onSuccess: () => {
                    dialogOpen.value = false;
                    selected.value = [];
                },
            });

        return;
    }

    if (!active.value) {
        return;
    }

    const route = {
        approve: approveRoute,
        reject: rejectRoute,
        hide: hideRoute,
    }[action.value];

    decision
        .transform((data) => data)
        .post(route.url(active.value.id), {
            preserveScroll: true,
            onSuccess: () => (dialogOpen.value = false),
        });
};

const replyOpen = ref(false);
const replyForm = useForm({ reply: '' });

const openReply = (review: ModerationReviewRow) => {
    active.value = review;
    replyForm.clearErrors();
    replyForm.reply = review.provider_reply ?? '';
    replyOpen.value = true;
};

const submitReply = () => {
    if (!active.value) {
        return;
    }

    replyForm.post(replyRoute.url(active.value.id), {
        preserveScroll: true,
        onSuccess: () => (replyOpen.value = false),
    });
};

const guidelineErrors = computed(() =>
    Object.entries(decision.errors)
        .filter(([key]) => key.startsWith('guidelines'))
        .map(([, message]) => message)
        .slice(0, 1),
);
</script>

<template>
    <Head title="Review moderation" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Review moderation"
            description="Reviews from devotees with a completed booking. Nothing is public until approved; every decision is audited."
        >
            <template #actions>
                <ExportDialog
                    :url="reviewsExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                    description="Downloads the current filtered list: rating, title, status, provider, service, booking reference, author as first name and initial, and decision dates. Review text and contact details are not included. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: monthly provider quality review."
                />
            </template>
        </AdminPageHeader>

        <FilterChips label="Review status" :options="tabs" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Title, text or TA- reference"
            search-label="Search review title, text or booking reference"
            :total="reviews.total"
            :noun="['review', 'reviews']"
            :chips="activeChips"
            :density="false"
            :advanced-open="!!(filters.from || filters.to)"
            label="Review filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clearFilters"
        >
            <NativeSelect
                v-model="filters.rating"
                aria-label="Rating"
                :options="ratingOptions"
                placeholder="Any rating"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.provider"
                aria-label="Provider"
                :options="providerOptions"
                placeholder="Any provider"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.service"
                aria-label="Service"
                :options="serviceOptions"
                placeholder="Any service"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.sort"
                aria-label="Sort"
                :options="sortOptions"
                placeholder="Pending first"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Submitted from
                    <Input
                        v-model="filters.from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Submitted to
                    <Input
                        v-model="filters.to"
                        type="date"
                        :min="filters.from || undefined"
                        @change="apply()"
                    />
                </label>
            </template>
        </ListToolbar>

        <details
            class="group rounded-xl border border-border/70 bg-card/50 px-4 py-3 text-sm"
        >
            <summary
                class="flex cursor-pointer list-none items-center gap-2 font-medium text-muted-foreground hover:text-foreground"
            >
                <ListChecks class="size-4 text-gold" aria-hidden="true" />
                Moderation guidelines
            </summary>
            <ul class="mt-3 grid gap-1.5 text-muted-foreground sm:grid-cols-2">
                <li
                    v-for="guideline in guidelines"
                    :key="guideline.key"
                    class="flex gap-2"
                >
                    <span
                        class="mt-2 size-1.5 shrink-0 rounded-full bg-gold"
                        aria-hidden="true"
                    />
                    {{ guideline.label }}
                </li>
            </ul>
            <p class="mt-3 text-xs text-muted-foreground">
                Reject or hide a review rather than editing it.
            </p>
        </details>

        <div
            v-if="reviews.data.length"
            class="sticky top-16 z-10 flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 text-sm transition-colors"
            :class="
                selected.length
                    ? 'border-primary/40 bg-card/95 shadow-lg backdrop-blur'
                    : 'border-border/70 bg-card/50'
            "
            aria-label="Bulk actions"
        >
            <label class="inline-flex min-h-8 items-center gap-2 font-medium">
                <input
                    type="checkbox"
                    class="size-4 rounded border-input accent-primary"
                    :checked="allOnPageSelected"
                    :indeterminate="selected.length > 0 && !allOnPageSelected"
                    @change="toggleAllOnPage"
                />
                {{
                    selected.length
                        ? `${selected.length} selected`
                        : 'Select all on this page'
                }}
            </label>
            <template v-if="selected.length">
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button
                        v-if="bulkEligible.approve"
                        type="button"
                        size="sm"
                        @click="openBulkDecision('approve')"
                        >Approve ({{ bulkEligible.approve }})</Button
                    >
                    <Button
                        v-if="bulkEligible.reject"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openBulkDecision('reject')"
                        >Reject ({{ bulkEligible.reject }})</Button
                    >
                    <Button
                        v-if="bulkEligible.hide"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openBulkDecision('hide')"
                        >Hide ({{ bulkEligible.hide }})</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        aria-label="Clear selection"
                        @click="selected = []"
                    >
                        <X class="size-4" aria-hidden="true" />
                        <span class="hidden sm:inline">Clear</span>
                    </Button>
                </div>
            </template>
        </div>

        <ul
            v-if="reviews.data.length"
            class="grid gap-4 transition-opacity"
            :class="processing ? 'pointer-events-none opacity-60' : ''"
        >
            <li
                v-for="review in reviews.data"
                :key="review.id"
                class="rounded-2xl border bg-card p-5 transition-colors"
                :class="
                    selected.includes(review.id)
                        ? 'border-primary/50 ring-1 ring-primary/30'
                        : 'border-border'
                "
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <input
                                type="checkbox"
                                class="size-4 rounded border-input accent-primary"
                                :checked="selected.includes(review.id)"
                                :aria-label="`Select review: ${review.title}`"
                                @change="toggleSelected(review.id)"
                            />
                            <StatusBadge
                                :tone="review.tone"
                                :label="review.status_label"
                            />
                            <span
                                class="inline-flex items-center gap-0.5"
                                role="img"
                                :aria-label="`${review.rating} out of 5`"
                            >
                                <Star
                                    v-for="n in 5"
                                    :key="n"
                                    class="size-3.5"
                                    :class="
                                        n <= review.rating
                                            ? 'fill-gold text-gold'
                                            : 'text-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs uppercase"
                                >{{ review.language }}</span
                            >
                        </div>
                        <p class="mt-2 font-semibold">{{ review.title }}</p>
                    </div>
                    <div class="text-right text-xs text-muted-foreground">
                        <TimeStamp :value="review.created_at" />
                        <Link
                            v-if="review.booking_reference"
                            :href="bookingShow.url(review.booking_id)"
                            class="block font-mono hover:text-foreground hover:underline"
                            >{{ review.booking_reference }}</Link
                        >
                    </div>
                </div>

                <p class="mt-2 text-sm whitespace-pre-line">
                    {{ review.body }}
                </p>

                <dl
                    class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground"
                >
                    <div>
                        <dt class="inline">Author:</dt>
                        <dd class="ml-1 inline">{{ review.author }}</dd>
                    </div>
                    <div>
                        <dt class="inline">Provider:</dt>
                        <dd class="ml-1 inline">
                            {{ review.provider ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="inline">Service:</dt>
                        <dd class="ml-1 inline">{{ review.service ?? '—' }}</dd>
                    </div>
                    <div v-if="review.moderator">
                        <dt class="inline">Decided by:</dt>
                        <dd class="ml-1 inline">
                            {{ review.moderator }}
                            <template v-if="review.moderated_at">
                                · <TimeStamp :value="review.moderated_at"
                            /></template>
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="review.moderation_note"
                    class="mt-2 rounded-xl bg-muted/60 px-3 py-2 text-xs"
                >
                    Note: {{ review.moderation_note }}
                </p>
                <div
                    v-if="review.provider_reply"
                    class="mt-3 border-l-2 border-gold/50 pl-3 text-sm"
                >
                    <p class="text-xs font-semibold text-muted-foreground">
                        Provider reply
                    </p>
                    <p class="mt-1 whitespace-pre-line">
                        {{ review.provider_reply }}
                    </p>
                </div>

                <div
                    class="mt-4 flex flex-wrap gap-2 border-t border-border pt-4"
                >
                    <Button
                        v-if="review.status !== 'approved'"
                        type="button"
                        size="sm"
                        @click="openDecision(review, 'approve')"
                        >Approve</Button
                    >
                    <Button
                        v-if="review.status === 'pending'"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openDecision(review, 'reject')"
                        >Reject</Button
                    >
                    <Button
                        v-if="
                            review.status === 'pending' ||
                            review.status === 'approved'
                        "
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openDecision(review, 'hide')"
                        >Hide</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        @click="openReply(review)"
                    >
                        <MessageSquareReply class="size-4" aria-hidden="true" />
                        {{
                            review.provider_reply
                                ? 'Edit provider reply'
                                : 'Add provider reply'
                        }}
                    </Button>
                </div>
            </li>
        </ul>
        <EmptyState
            v-else-if="activeChips.length"
            :icon="SearchX"
            title="No reviews match these filters"
        >
            <Button variant="outline" size="sm" @click="clearFilters"
                >Clear filters</Button
            >
        </EmptyState>
        <EmptyState
            v-else
            :icon="MessageSquareHeart"
            :title="
                filters.status === 'pending'
                    ? 'Nothing awaiting moderation'
                    : 'No reviews in this view'
            "
            description="New reviews appear here after a devotee's booking is completed."
        />

        <ListPagination
            v-if="reviews.data.length"
            :paginator="reviews"
            :per-page-options="[10, 25, 50]"
        />

        <ActionDialog
            v-model:open="dialogOpen"
            :title="dialogCopy.title"
            :description="dialogCopy.description"
            :submit-label="dialogCopy.submit"
            :processing="decision.processing"
            :destructive="action !== 'approve'"
            :disabled="action === 'approve' && !allConfirmed"
            @submit="submitDecision"
        >
            <fieldset v-if="action === 'approve'" class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">
                    Guidelines checklist
                </legend>
                <label
                    v-for="guideline in guidelines"
                    :key="guideline.key"
                    class="flex items-start gap-2 text-sm"
                >
                    <input
                        v-model="decision.guidelines[guideline.key]"
                        type="checkbox"
                        class="mt-0.5 size-4 rounded border-input accent-primary"
                    />
                    <span>{{ guideline.label }}</span>
                </label>
                <p
                    v-for="message in guidelineErrors"
                    :key="message"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ message }}
                </p>
            </fieldset>
            <FormField
                id="decision-reason"
                :label="action === 'approve' ? 'Note (optional)' : 'Reason'"
                :required="action !== 'approve'"
                :error="decision.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="decision.reason"
                        :rows="3"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid || undefined"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="replyOpen"
            title="Provider reply"
            description="Paste the provider’s reply as they wrote it. It is shown under the published review. Leave empty to remove it."
            submit-label="Save reply"
            :processing="replyForm.processing"
            @submit="submitReply"
        >
            <FormField
                id="provider-reply"
                label="Reply"
                :error="replyForm.errors.reply"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="replyForm.reply"
                        :rows="5"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid || undefined"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
