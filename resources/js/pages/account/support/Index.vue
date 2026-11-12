<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ChevronRight,
    LifeBuoy,
    MessageSquarePlus,
    Phone,
    SearchX,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import FieldError from '@/components/account/FieldError.vue';
import FilterTabs from '@/components/account/FilterTabs.vue';
import { applyFilters } from '@/components/account/filters';
import type { FilterTab } from '@/components/account/filters';
import SearchField from '@/components/account/SearchField.vue';
import { caseTone, newSubmissionKey } from '@/components/account/helpers';
import NativeSelect from '@/components/account/NativeSelect.vue';
import TextArea from '@/components/account/TextArea.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pagination from '@/components/site/Pagination.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, support as supportRoute } from '@/routes/account';
import { show, store } from '@/routes/account/support';
import type { Option, SupportCaseSummary } from '@/types/account';
import type { Paginated } from '@/types/domain';

type StatusFilter = 'open' | 'awaiting' | 'closed' | null;

const props = defineProps<{
    cases: Paginated<SupportCaseSummary>;
    filters: { status: StatusFilter; q: string | null };
    counts: { all: number; open: number; awaiting: number; closed: number };
    hasAnyCase: boolean;
    categories: Option[];
    bookings: {
        id: string;
        reference: string;
        title: string | null;
        status_label: string;
    }[];
    prefillBookingId: string | null;
    openCreate: boolean;
}>();

const { t } = useTrans();
const { relative, date } = useFormat();
const page = usePage();

const showForm = ref(props.openCreate || !props.hasAnyCase);

const form = useForm({
    category: props.prefillBookingId ? 'booking' : '',
    booking_id: props.prefillBookingId ?? '',
    subject: '',
    message: '',
    submission_key: newSubmissionKey(),
});

const supportInfo = computed(
    () =>
        page.props.support as {
            email: string;
            hours: string;
            urgent_phone: string | null;
        },
);

const submit = () => {
    form.transform((data) => ({
        ...data,
        booking_id: data.booking_id || null,
    })).post(store.url(), { preserveScroll: 'errors' });
};

const statusTabs = computed<FilterTab<StatusFilter>[]>(() => [
    { value: null, label: t('All'), count: props.counts.all },
    { value: 'open', label: t('Open'), count: props.counts.open },
    {
        value: 'awaiting',
        label: t('Awaiting your reply'),
        count: props.counts.awaiting,
        attention: true,
    },
    { value: 'closed', label: t('Resolved'), count: props.counts.closed },
]);

const visit = (changes: { status?: StatusFilter; q?: string | null }) =>
    applyFilters(supportRoute.url(), {
        status: 'status' in changes ? changes.status : props.filters.status,
        q: 'q' in changes ? changes.q : props.filters.q,
    });

const isFiltered = computed(() => !!(props.filters.status || props.filters.q));
</script>

<template>
    <Head :title="t('Support')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Support')"
        :description="
            t('Ask about a booking, payment or your data. We reply here.')
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Support') },
        ]"
    >
        <template #actions>
            <Button
                v-if="!showForm"
                class="h-11 rounded-xl"
                @click="showForm = true"
            >
                <MessageSquarePlus class="size-4" aria-hidden="true" />
                {{ t('New case') }}
            </Button>
        </template>
    </AccountHeader>

    <div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
        <div class="min-w-0 space-y-6">
            <section
                v-if="showForm"
                aria-labelledby="new-case-heading"
                class="rounded-2xl border border-border bg-card p-5 sm:p-6"
            >
                <h2 id="new-case-heading" class="mb-4 text-lg font-semibold">
                    {{ t('Open a support case') }}
                </h2>
                <form class="space-y-5" novalidate @submit.prevent="submit">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <Label for="category" class="mb-1.5">{{
                                t('Topic')
                            }}</Label>
                            <NativeSelect
                                id="category"
                                v-model="form.category"
                                :invalid="!!form.errors.category"
                                aria-describedby="category-error"
                            >
                                <option value="" disabled>
                                    {{ t('Choose a topic') }}
                                </option>
                                <option
                                    v-for="category in categories"
                                    :key="category.value"
                                    :value="category.value"
                                >
                                    {{ category.label }}
                                </option>
                            </NativeSelect>
                            <FieldError
                                id="category-error"
                                :message="form.errors.category"
                            />
                        </div>
                        <div>
                            <Label for="booking_id" class="mb-1.5">{{
                                t('Related booking (optional)')
                            }}</Label>
                            <NativeSelect
                                id="booking_id"
                                v-model="form.booking_id"
                                :invalid="!!form.errors.booking_id"
                                aria-describedby="booking-error"
                            >
                                <option value="">
                                    {{ t('Not about a specific booking') }}
                                </option>
                                <option
                                    v-for="booking in bookings"
                                    :key="booking.id"
                                    :value="booking.id"
                                >
                                    {{ booking.reference }} ·
                                    {{ booking.title }} ({{
                                        booking.status_label
                                    }})
                                </option>
                            </NativeSelect>
                            <FieldError
                                id="booking-error"
                                :message="form.errors.booking_id"
                            />
                        </div>
                    </div>
                    <div>
                        <Label for="subject" class="mb-1.5">{{
                            t('Subject')
                        }}</Label>
                        <Input
                            id="subject"
                            v-model="form.subject"
                            maxlength="160"
                            class="h-11 rounded-xl"
                            :aria-invalid="!!form.errors.subject || undefined"
                            aria-describedby="subject-error"
                        />
                        <FieldError
                            id="subject-error"
                            :message="form.errors.subject"
                        />
                    </div>
                    <div>
                        <Label for="message" class="mb-1.5">{{
                            t('How can we help?')
                        }}</Label>
                        <TextArea
                            id="message"
                            v-model="form.message"
                            rows="5"
                            maxlength="5000"
                            :invalid="!!form.errors.message"
                            aria-describedby="message-help message-error"
                        />
                        <p
                            id="message-help"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'Never share card numbers, UPI PINs or one-time codes. We will never ask for them.',
                                )
                            }}
                        </p>
                        <FieldError
                            id="message-error"
                            :message="form.errors.message"
                        />
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            class="h-11 rounded-xl"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            {{ t('Submit case') }}
                        </Button>
                        <Button
                            v-if="hasAnyCase"
                            type="button"
                            variant="ghost"
                            class="h-11 rounded-xl"
                            @click="showForm = false"
                            >{{ t('Cancel') }}</Button
                        >
                    </div>
                </form>
            </section>

            <section aria-labelledby="cases-heading">
                <h2 id="cases-heading" class="sr-only">
                    {{ t('Your cases') }}
                </h2>
                <div v-if="hasAnyCase" class="mb-4 space-y-3">
                    <FilterTabs
                        :items="statusTabs"
                        :model-value="filters.status"
                        :label="t('Filter cases')"
                        @select="(status) => visit({ status })"
                    />
                    <SearchField
                        id="case-search"
                        :model-value="filters.q"
                        :label="t('Search cases')"
                        :placeholder="t('Search by subject or reference')"
                        @search="(value) => visit({ q: value || null })"
                    />
                </div>
                <ul v-if="cases.data.length" class="space-y-3">
                    <li v-for="item in cases.data" :key="item.id">
                        <Link
                            :href="show.url({ case: item.id })"
                            class="group flex items-center gap-4 rounded-2xl border border-border bg-card p-4 transition hover:border-primary/40"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <StatusBadge
                                        :tone="caseTone(item.status)"
                                        :label="item.status_label"
                                    />
                                    <span class="text-xs text-muted-foreground"
                                        >{{ item.reference }} ·
                                        {{ item.category_label }}</span
                                    >
                                </div>
                                <p class="mt-1.5 truncate font-medium">
                                    {{ item.subject }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        t('Opened :date', {
                                            date: date(item.created_at),
                                        })
                                    }}
                                    ·
                                    {{
                                        t('Updated :relative', {
                                            relative: relative(item.updated_at),
                                        })
                                    }}
                                    <template v-if="item.booking_reference">
                                        · {{ item.booking_reference }}</template
                                    >
                                </p>
                            </div>
                            <ChevronRight
                                class="size-5 text-muted-foreground transition group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
                <EmptyState
                    v-else
                    :icon="isFiltered ? SearchX : LifeBuoy"
                    :title="
                        isFiltered
                            ? t('No cases match these filters')
                            : t('No support cases yet')
                    "
                    :description="
                        isFiltered
                            ? t('Try another status or search.')
                            : t(
                                  'When you open a case, its reference and replies appear here.',
                              )
                    "
                >
                    <Button
                        v-if="isFiltered"
                        variant="outline"
                        class="h-11 rounded-xl"
                        @click="visit({ status: null, q: null })"
                        >{{ t('Clear filters') }}</Button
                    >
                </EmptyState>
                <div v-if="cases.data.length" class="pt-4">
                    <Pagination
                        :links="cases.links"
                        :from="cases.from"
                        :to="cases.to"
                        :total="cases.total"
                    />
                </div>
            </section>
        </div>

        <aside class="space-y-4">
            <section
                class="rounded-2xl border border-border bg-card p-5 text-sm"
            >
                <h2 class="mb-2 font-semibold">{{ t('Response times') }}</h2>
                <p class="text-muted-foreground">
                    {{
                        t(
                            'We reply within one staffed day, and within 2 hours for appointments happening today.',
                        )
                    }}
                </p>
                <p class="mt-2 text-muted-foreground">
                    {{ supportInfo.hours }}
                </p>
                <p class="mt-2">
                    <a
                        :href="`mailto:${supportInfo.email}`"
                        class="font-medium text-primary hover:underline"
                        >{{ supportInfo.email }}</a
                    >
                </p>
            </section>
            <section
                v-if="supportInfo.urgent_phone"
                class="rounded-2xl border border-gold/40 bg-gold/8 p-5 text-sm"
            >
                <div class="mb-1 flex items-center gap-2 font-semibold">
                    <Phone class="size-4 text-gold" aria-hidden="true" />
                    {{ t('Appointment starting soon?') }}
                </div>
                <a
                    :href="`tel:${supportInfo.urgent_phone}`"
                    class="font-medium underline"
                    >{{ supportInfo.urgent_phone }}</a
                >
            </section>
        </aside>
    </div>
</template>
