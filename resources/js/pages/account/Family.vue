<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    BellPlus,
    BellRing,
    BookOpen,
    CalendarClock,
    CalendarHeart,
    CalendarPlus,
    Flame,
    Heart,
    Landmark,
    Lock,
    MoonStar,
    SearchX,
    Pencil,
    Plus,
    Sparkles,
    Ticket,
    Trash2,
    UserRound,
    UsersRound,
} from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import { confirmAction } from '@/components/account/confirm';
import FieldError from '@/components/account/FieldError.vue';
import FilterTabs from '@/components/account/FilterTabs.vue';
import { applyFilters } from '@/components/account/filters';
import type { FilterTab, QueryValue } from '@/components/account/filters';
import NativeSelect from '@/components/account/NativeSelect.vue';
import SearchField from '@/components/account/SearchField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { bookUrl, localePath } from '@/lib/links';
import {
    dashboard,
    family as familyRoute,
    participants as participantsRoute,
} from '@/routes/account';
import { bookForDay } from '@/routes/account/family';
import {
    destroy as destroyDate,
    store as storeDate,
    update as updateDate,
} from '@/routes/account/family/dates';
import { store as storeReminder } from '@/routes/account/reminders';
import { destroy as destroySaved } from '@/routes/account/saved';
import type {
    FamilyDateItem,
    FamilyDateKind,
    FamilyDateReminder,
    FamilyMember,
    LunarOptions,
    LunarPaksha,
    QuickService,
    SaveableType,
    SavedItemRow,
    TimelineItem,
    TimelineKind,
} from '@/types/ecosystem';
import type { ReminderConsent } from '@/types/engagement';

type HubTab = 'upcoming' | 'members' | 'dates' | 'saved';
type TimelineFilter = 'booking' | 'family' | 'festival';
type HubFilters = {
    tab: HubTab;
    show: TimelineFilter | null;
    q: string | null;
    kind: FamilyDateKind | null;
    type: SaveableType | null;
};

const props = defineProps<{
    filters: HubFilters;
    counts: {
        upcoming: number;
        members: number;
        dates: number;
        saved: number;
        timeline: Record<TimelineFilter, number>;
        kinds: Partial<Record<FamilyDateKind, number>>;
        types: Partial<Record<SaveableType, number>>;
    };
    allMembers: { id: number; display_name: string }[];
    members: FamilyMember[];
    dates: FamilyDateItem[];
    timeline: TimelineItem[];
    saved: SavedItemRow[];
    quickServices: QuickService[];
    kinds: { value: FamilyDateKind; label: string }[];
    relations: string[];
    lunarOptions: LunarOptions;
    dateReminders: Record<number, FamilyDateReminder>;
    reminderConsent: ReminderConsent;
}>();

const { t, locale } = useTrans();
const { date, clock } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

/* Sections and filters live in the URL; the server validates and applies them. */
const visit = (changes: Partial<Record<keyof HubFilters, QueryValue>>) => {
    const next = { ...props.filters, ...changes };

    applyFilters(familyRoute.url(), {
        tab: next.tab === 'upcoming' ? null : next.tab,
        show: next.show,
        q: next.q,
        kind: next.kind,
        type: next.type,
    });
};

const tabs = computed<FilterTab<HubTab>[]>(() => [
    { value: 'upcoming', label: t('Coming up'), count: props.counts.upcoming },
    { value: 'members', label: t('Members'), count: props.counts.members },
    { value: 'dates', label: t('Family dates'), count: props.counts.dates },
    { value: 'saved', label: t('Saved'), count: props.counts.saved },
]);

const selectTab = (tab: HubTab) => {
    showDateForm.value = false;
    visit({ tab, q: null });
};

const timelineFilters = computed<FilterTab<TimelineFilter | null>[]>(() => [
    { value: null, label: t('All'), count: props.counts.upcoming },
    {
        value: 'booking',
        label: t('Bookings'),
        count: props.counts.timeline.booking ?? 0,
    },
    {
        value: 'family',
        label: t('Family dates'),
        count: props.counts.timeline.family ?? 0,
    },
    {
        value: 'festival',
        label: t('Festivals'),
        count: props.counts.timeline.festival ?? 0,
    },
]);

/** Timeline grouped under month headings. */
const timelineMonths = computed(() => {
    const groups: { key: string; label: string; items: TimelineItem[] }[] = [];

    for (const item of props.timeline) {
        const key = item.date.slice(0, 7);
        let group = groups.find((entry) => entry.key === key);

        if (!group) {
            group = {
                key,
                label: date(item.date, { month: 'long', year: 'numeric' }),
                items: [],
            };
            groups.push(group);
        }

        group.items.push(item);
    }

    return groups;
});

const kindFilters = computed<FilterTab<FamilyDateKind | null>[]>(() => [
    { value: null, label: t('All'), count: props.counts.dates },
    ...props.kinds
        .map((kind) => ({
            value: kind.value,
            label: kind.label,
            count: props.counts.kinds[kind.value] ?? 0,
        }))
        .filter((item) => item.count > 0),
]);

/* Timeline */
const timelineIcons: Record<TimelineKind, unknown> = {
    booking: Ticket,
    festival: CalendarHeart,
    reminder: CalendarClock,
    family: Heart,
};
const timelineLabels = computed<Record<TimelineKind, string>>(() => ({
    booking: t('Booking'),
    festival: t('Festival'),
    reminder: t('Festival reminder'),
    family: t('Family date'),
}));

/* Members */
const editMemberUrl = (id: number) =>
    participantsRoute.url({}, { query: { edit: String(id) } });
const newMemberUrl = participantsRoute.url({}, { query: { new: '1' } });
const bookFor = (service: QuickService, member: FamilyMember) =>
    bookUrl(locale.value, service.id, `?for=${member.id}`);

/* "Book a pooja for this day" on family dates and festivals within the booking window. */
const poojaServices = computed(() =>
    props.quickServices.filter((service) => service.domain === 'pooja'),
);
const BOOKING_WINDOW_DAYS = 20;
const canBookOn = (item: TimelineItem) => {
    if (!item.bookable || !poojaServices.value.length) {
        return false;
    }

    const days =
        (new Date(`${item.date}T00:00:00`).getTime() -
            new Date().setHours(0, 0, 0, 0)) /
        86_400_000;

    return days >= 0 && days <= BOOKING_WINDOW_DAYS;
};
const bookingDay = ref<string | null>(null);
const bookOnDay = (service: QuickService, item: TimelineItem) => {
    bookingDay.value = item.date;
    router.post(
        bookForDay.url(),
        {
            service_id: service.id,
            date: item.date,
            participant_id: item.participant_id ?? null,
        },
        { onFinish: () => (bookingDay.value = null) },
    );
};

/* Family dates */
const months = computed(() =>
    Array.from({ length: 12 }, (_, index) => ({
        value: index + 1,
        label: new Intl.DateTimeFormat(locale.value, { month: 'long' }).format(
            new Date(2024, index, 1),
        ),
    })),
);
const editingDate = ref<number | null>(null);
const showDateForm = ref(false);
const blankDate = () => ({
    kind: 'birthday' as FamilyDateKind,
    label: '',
    participant_id: '' as number | string,
    month: (new Date().getMonth() + 1) as number | string,
    day: '' as number | string,
    year: '' as number | string,
    tithi_note: '',
    follows_tithi: false,
    lunar_masa: '' as number | string,
    lunar_paksha: 'krishna' as LunarPaksha,
    lunar_tithi: '' as number | string,
});
const dateForm = useForm(blankDate());

async function openDateForm(item?: FamilyDateItem) {
    editingDate.value = item?.id ?? null;
    dateForm.defaults(
        item
            ? {
                  kind: item.kind,
                  label: item.label,
                  participant_id: item.participant_id ?? '',
                  month: item.month,
                  day: item.day,
                  year: item.year ?? '',
                  tithi_note: item.tithi_note ?? '',
                  follows_tithi: item.follows_tithi,
                  lunar_masa: item.lunar_masa ?? '',
                  lunar_paksha: item.lunar_paksha ?? 'krishna',
                  lunar_tithi: item.lunar_tithi ?? '',
              }
            : blankDate(),
    );
    dateForm.reset();
    dateForm.clearErrors();
    showDateForm.value = true;
    await nextTick();
    document
        .getElementById('family-date-form')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById('date-label')?.focus();
}

function closeDateForm() {
    showDateForm.value = false;
    editingDate.value = null;
}

function submitDate() {
    const payload = (data: ReturnType<typeof blankDate>) => ({
        ...data,
        participant_id: data.participant_id || null,
        year: data.year || null,
        tithi_note: data.tithi_note || null,
        month: data.follows_tithi ? null : data.month,
        day: data.follows_tithi ? null : data.day,
        lunar_masa: data.follows_tithi ? data.lunar_masa || null : null,
        lunar_paksha: data.follows_tithi ? data.lunar_paksha : null,
        lunar_tithi: data.follows_tithi ? data.lunar_tithi || null : null,
    });
    const options = {
        preserveScroll: true,
        onSuccess: async () => {
            closeDateForm();
            await nextTick();
            document
                .getElementById('dates-heading')
                ?.closest('section')
                ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },
    };

    if (editingDate.value) {
        dateForm
            .transform(payload)
            .put(updateDate.url({ familyDate: editingDate.value }), options);
    } else {
        dateForm.transform(payload).post(storeDate.url(), options);
    }
}

async function removeDate(item: FamilyDateItem) {
    const confirmed = await confirmAction({
        title: t('Delete “:label”?', { label: item.label }),
        description: t(
            'The date and any reminder for it are removed. This cannot be undone.',
        ),
        confirmLabel: t('Delete date'),
    });

    if (!confirmed) {
        return;
    }

    router.delete(destroyDate.url({ familyDate: item.id }), {
        preserveScroll: true,
    });
}

/* Family date reminders (consent-based, sent with the daily reminders job) */
const reminderFor = ref<number | null>(null);
const reminderLead = ref<'day_before' | 'morning_of'>('day_before');
const reminderAgree = ref(props.reminderConsent.granted);
const reminderBusy = ref(false);
const reminderError = ref<string | null>(null);

function openReminder(item: FamilyDateItem) {
    reminderFor.value = reminderFor.value === item.id ? null : item.id;
    reminderLead.value = 'day_before';
    reminderAgree.value = props.reminderConsent.granted;
    reminderError.value = null;
}

function saveReminder(item: FamilyDateItem) {
    reminderBusy.value = true;
    reminderError.value = null;
    router.post(
        storeReminder.url(),
        {
            kind: 'family_date',
            family_date: item.id,
            lead: reminderLead.value,
            consent: reminderAgree.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => (reminderFor.value = null),
            onError: (errors) =>
                (reminderError.value =
                    errors.consent ??
                    errors.lead ??
                    errors.family_date ??
                    t('Could not set the reminder.')),
            onFinish: () => (reminderBusy.value = false),
        },
    );
}

const kindTone: Record<FamilyDateKind, string> = {
    birthday: 'bg-gold/15 text-gold ring-gold/30',
    wedding_anniversary: 'bg-vermilion/12 text-vermilion ring-vermilion/30',
    death_anniversary: 'bg-muted text-muted-foreground ring-border',
    other: 'bg-primary/12 text-info ring-primary/25',
};

/* Saved items */
const savedIcons: Record<SaveableType, unknown> = {
    temple: Landmark,
    provider: UserRound,
    service: Flame,
    article: BookOpen,
    festival: CalendarHeart,
};
const savedTabs = computed<FilterTab<SaveableType | null>[]>(() => {
    const labels: Record<SaveableType, string> = {
        temple: t('Temples'),
        provider: t('Priests & experts'),
        service: t('Services'),
        article: t('Library'),
        festival: t('Festivals'),
    };

    return [
        { value: null, label: t('All'), count: props.counts.saved },
        ...(Object.keys(labels) as SaveableType[])
            .map((type) => ({
                value: type,
                label: labels[type],
                count: props.counts.types[type] ?? 0,
            }))
            .filter((tab) => tab.count > 0 || props.filters.type === tab.value),
    ];
});

async function removeSaved(item: SavedItemRow) {
    const confirmed = await confirmAction({
        title: t('Remove :name from saved?', { name: item.title }),
        confirmLabel: t('Remove'),
    });

    if (!confirmed) {
        return;
    }

    router.delete(destroySaved.url({ savedItem: item.id }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="t('My family')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('My family')"
        :description="
            t('Members, family dates, what is coming up and what you saved.')
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My family') },
        ]"
    >
        <template #meta>
            <p
                class="mt-2 inline-flex items-center gap-1.5 text-xs text-muted-foreground"
            >
                <Lock class="size-3.5 text-gold" aria-hidden="true" />
                {{
                    t('Private to you. Birth details and dates are encrypted.')
                }}
            </p>
        </template>
    </AccountHeader>

    <FilterTabs
        class="mb-6"
        :items="tabs"
        :model-value="filters.tab"
        :label="t('Family sections')"
        @select="selectTab"
    />

    <div class="space-y-8">
        <!-- Timeline -->
        <section
            v-if="filters.tab === 'upcoming'"
            aria-labelledby="timeline-heading"
        >
            <div
                class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <h2
                    id="timeline-heading"
                    class="flex items-center gap-2 text-base font-semibold"
                >
                    <CalendarClock
                        class="size-5 text-gold"
                        aria-hidden="true"
                    />
                    {{ t('Next 60 days') }}
                </h2>
                <FilterTabs
                    size="sm"
                    :items="timelineFilters"
                    :model-value="filters.show"
                    :label="t('Show')"
                    @select="(show) => visit({ show })"
                />
            </div>
            <div v-if="timeline.length" class="space-y-5">
                <div v-for="month in timelineMonths" :key="month.key">
                    <h3
                        class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        {{ month.label }}
                    </h3>
                    <ol class="grid grid-cols-[minmax(0,1fr)] gap-2">
                        <li
                            v-for="(item, index) in month.items"
                            :key="`${item.kind}-${item.date}-${index}`"
                            class="flex items-stretch rounded-xl border border-border bg-card transition"
                            :class="
                                item.href
                                    ? 'hover:border-primary/40 hover:bg-muted/40'
                                    : ''
                            "
                        >
                            <component
                                :is="item.href ? Link : 'div'"
                                :href="item.href ?? undefined"
                                class="flex min-w-0 flex-1 items-center gap-4 rounded-xl px-4 py-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span
                                    class="grid w-12 shrink-0 place-items-center rounded-lg bg-muted/70 py-1.5 text-center"
                                >
                                    <span
                                        class="text-lg leading-none font-bold"
                                        >{{
                                            date(item.date, { day: 'numeric' })
                                        }}</span
                                    >
                                    <span
                                        class="text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
                                        >{{
                                            date(item.date, {
                                                weekday: 'short',
                                            })
                                        }}</span
                                    >
                                </span>
                                <component
                                    :is="timelineIcons[item.kind]"
                                    class="size-4 shrink-0 text-gold"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium">{{
                                        item.title
                                    }}</span>
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{ timelineLabels[item.kind]
                                        }}<template v-if="item.meta">
                                            · {{ item.meta }}</template
                                        ></span
                                    >
                                </span>
                            </component>
                            <div
                                v-if="canBookOn(item)"
                                class="flex shrink-0 items-center pr-2 sm:pr-3"
                            >
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <button
                                            type="button"
                                            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-gold/40 bg-gold/10 px-2.5 text-sm font-medium text-gold transition hover:bg-gold/20 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:px-3"
                                            :aria-label="
                                                t(
                                                    'Book a pooja for :title on :date',
                                                    {
                                                        title: item.title,
                                                        date: date(item.date),
                                                    },
                                                )
                                            "
                                        >
                                            <Flame
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="hidden sm:inline">{{
                                                t('Book a pooja')
                                            }}</span>
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-72"
                                    >
                                        <DropdownMenuLabel class="font-normal">
                                            <p class="text-sm font-semibold">
                                                {{
                                                    t(
                                                        'Book a pooja for this day',
                                                    )
                                                }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{
                                                    t(
                                                        ':date is picked for you. You add the details and send the request.',
                                                        {
                                                            date: date(
                                                                item.date,
                                                            ),
                                                        },
                                                    )
                                                }}
                                            </p>
                                        </DropdownMenuLabel>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            v-for="service in poojaServices"
                                            :key="service.id"
                                            :disabled="bookingDay !== null"
                                            @select="bookOnDay(service, item)"
                                        >
                                            <Flame class="size-4 text-gold" />
                                            <span class="truncate">{{
                                                service.title
                                            }}</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem as-child>
                                            <Link :href="lp('/poojas')"
                                                ><Sparkles class="size-4" />
                                                {{
                                                    t('Browse all poojas')
                                                }}</Link
                                            >
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </li>
                    </ol>
                </div>
            </div>
            <EmptyState
                v-else
                :icon="CalendarClock"
                :title="
                    filters.show
                        ? t('Nothing of this kind in the next 60 days')
                        : t('Nothing in the next 60 days yet')
                "
                :description="
                    t(
                        'Add family dates, set festival reminders or book a service.',
                    )
                "
            >
                <Button
                    variant="outline"
                    class="h-11 rounded-xl"
                    @click="visit({ tab: 'dates', show: null })"
                    >{{ t('Add a family date') }}</Button
                >
                <Button as-child variant="outline" class="h-11 rounded-xl">
                    <Link :href="lp('/festivals')">{{
                        t('Browse festivals')
                    }}</Link>
                </Button>
            </EmptyState>
        </section>

        <!-- Members -->
        <section
            v-if="filters.tab === 'members'"
            aria-labelledby="members-heading"
        >
            <h2 id="members-heading" class="sr-only">
                {{ t('Family members') }}
            </h2>
            <div
                v-if="counts.members"
                class="mb-4 flex flex-col gap-2 sm:flex-row"
            >
                <SearchField
                    id="member-search"
                    class="flex-1"
                    :model-value="filters.q"
                    :label="t('Search members')"
                    :placeholder="t('Search by name, relation or place')"
                    @search="(value) => visit({ q: value || null })"
                />
                <Link
                    :href="newMemberUrl"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('Add family member') }}
                </Link>
            </div>
            <ul v-if="members.length" class="grid gap-4 md:grid-cols-2">
                <li
                    v-for="member in members"
                    :key="member.id"
                    class="flex flex-col rounded-2xl border border-border bg-card p-5"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/12 ring-1 ring-primary/25"
                        >
                            <UserRound
                                class="size-5 text-primary"
                                aria-hidden="true"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate font-semibold">
                                {{ member.display_name }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    member.relation
                                        ? t(member.relation)
                                        : t('Relation not specified')
                                }}
                            </p>
                        </div>
                        <Link
                            :href="editMemberUrl(member.id)"
                            class="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="
                                t('Edit :name', { name: member.display_name })
                            "
                        >
                            <Pencil class="size-4" aria-hidden="true" />
                        </Link>
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Birth') }}
                            </dt>
                            <dd>
                                <template v-if="member.birth_date">
                                    {{ date(member.birth_date) }}
                                    <template
                                        v-if="
                                            member.birth_time &&
                                            member.birth_time_certainty !==
                                                'unknown'
                                        "
                                        >·
                                        {{ clock(member.birth_time) }}</template
                                    >
                                </template>
                                <template v-else>—</template>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Birth place') }}
                            </dt>
                            <dd class="truncate">
                                {{ member.birth_place || '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Nakshatra · Rashi') }}
                            </dt>
                            <dd>
                                {{
                                    member.nakshatra ? t(member.nakshatra) : '—'
                                }}
                                ·
                                {{ member.rashi ? t(member.rashi) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Gotra') }}
                            </dt>
                            <dd>
                                {{
                                    member.gotra === 'Unknown'
                                        ? t('Unknown')
                                        : member.gotra || '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="quickServices.length"
                        class="mt-4 border-t border-border pt-4"
                    >
                        <p
                            class="mb-2 text-xs font-medium text-muted-foreground"
                        >
                            {{
                                t(
                                    'Book for :name — details filled in for you',
                                    {
                                        name: member.display_name,
                                    },
                                )
                            }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Link
                                v-for="service in quickServices"
                                :key="service.id"
                                :href="bookFor(service, member)"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-border px-3 text-xs font-medium transition hover:border-primary/50 hover:bg-primary/10"
                                :title="
                                    service.requires_birth_details &&
                                    !member.has_birth_details
                                        ? t(
                                              'Add a birth date to this profile first for astrology.',
                                          )
                                        : undefined
                                "
                            >
                                <Sparkles
                                    v-if="service.domain === 'astrology'"
                                    class="size-3.5 text-gold"
                                    aria-hidden="true"
                                />
                                <Flame
                                    v-else
                                    class="size-3.5 text-gold"
                                    aria-hidden="true"
                                />
                                {{ service.title }}
                            </Link>
                        </div>
                    </div>
                </li>
            </ul>
            <EmptyState
                v-else-if="filters.q"
                :icon="SearchX"
                :title="t('No members match “:term”', { term: filters.q })"
            >
                <Button
                    variant="outline"
                    class="h-11 rounded-xl"
                    @click="visit({ q: null })"
                    >{{ t('Clear search') }}</Button
                >
            </EmptyState>
            <EmptyState
                v-else
                :icon="UsersRound"
                :title="t('Add your family')"
                :description="
                    t(
                        'Save adults you book for often — with their permission — so poojas and astrology bookings fill in their details in one tap.',
                    )
                "
            >
                <Link
                    :href="newMemberUrl"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                    ><Plus class="size-4" aria-hidden="true" />
                    {{ t('Add family member') }}</Link
                >
            </EmptyState>
        </section>

        <!-- Family dates -->
        <section
            v-if="filters.tab === 'dates'"
            aria-labelledby="dates-heading"
            class="scroll-mt-32 lg:scroll-mt-36"
        >
            <h2 id="dates-heading" class="sr-only">
                {{ t('Family dates') }}
            </h2>
            <div class="mb-4 space-y-3">
                <div class="flex flex-col gap-2 sm:flex-row">
                    <SearchField
                        v-if="counts.dates"
                        id="date-search"
                        class="flex-1"
                        :model-value="filters.q"
                        :label="t('Search family dates')"
                        :placeholder="t('Search by name or member')"
                        @search="(value) => visit({ q: value || null })"
                    />
                    <Button
                        v-if="!showDateForm && counts.dates"
                        class="h-11 shrink-0 rounded-xl"
                        @click="openDateForm()"
                    >
                        <CalendarPlus class="size-4" aria-hidden="true" />
                        {{ t('Add a date') }}
                    </Button>
                </div>
                <FilterTabs
                    v-if="kindFilters.length > 2"
                    size="sm"
                    :items="kindFilters"
                    :model-value="filters.kind"
                    :label="t('Type')"
                    @select="(kind) => visit({ kind })"
                />
            </div>

            <form
                v-if="showDateForm"
                id="family-date-form"
                class="mb-4 scroll-mt-24 space-y-5 rounded-2xl border border-primary/30 bg-card p-5 sm:p-6 lg:scroll-mt-32"
                novalidate
                @submit.prevent="submitDate"
            >
                <h3 class="font-semibold">
                    {{
                        editingDate
                            ? t('Edit family date')
                            : t('New family date')
                    }}
                </h3>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <Label for="date-kind" class="mb-1.5">{{
                            t('Type')
                        }}</Label>
                        <NativeSelect id="date-kind" v-model="dateForm.kind">
                            <option
                                v-for="kind in kinds"
                                :key="kind.value"
                                :value="kind.value"
                            >
                                {{ kind.label }}
                            </option>
                        </NativeSelect>
                        <FieldError
                            id="date-kind-error"
                            :message="dateForm.errors.kind"
                        />
                    </div>
                    <div>
                        <Label for="date-label" class="mb-1.5">{{
                            t('Name')
                        }}</Label>
                        <Input
                            id="date-label"
                            v-model="dateForm.label"
                            maxlength="120"
                            class="h-11 rounded-xl"
                            :placeholder="t('e.g. Amma’s birthday')"
                            :aria-invalid="!!dateForm.errors.label || undefined"
                            aria-describedby="date-label-error"
                        />
                        <FieldError
                            id="date-label-error"
                            :message="dateForm.errors.label"
                        />
                    </div>
                    <div>
                        <Label for="date-member" class="mb-1.5">{{
                            t('Family member (optional)')
                        }}</Label>
                        <NativeSelect
                            id="date-member"
                            v-model="dateForm.participant_id"
                            :invalid="!!dateForm.errors.participant_id"
                        >
                            <option value="">{{ t('Not linked') }}</option>
                            <option
                                v-for="member in allMembers"
                                :key="member.id"
                                :value="member.id"
                            >
                                {{ member.display_name }}
                            </option>
                        </NativeSelect>
                        <FieldError
                            id="date-member-error"
                            :message="dateForm.errors.participant_id"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label
                            class="flex items-start gap-2 rounded-xl border border-border bg-muted/30 p-3 text-sm"
                        >
                            <input
                                v-model="dateForm.follows_tithi"
                                type="checkbox"
                                class="mt-0.5 size-4 rounded border-input accent-primary"
                                aria-describedby="date-lunar-help"
                            />
                            <span>
                                <span
                                    class="flex items-center gap-1.5 font-medium"
                                    ><MoonStar
                                        class="size-4 text-gold"
                                        aria-hidden="true"
                                    />{{
                                        t('Follows a tithi (lunar date)')
                                    }}</span
                                >
                                <span
                                    id="date-lunar-help"
                                    class="mt-0.5 block text-xs text-muted-foreground"
                                    >{{
                                        t(
                                            'For shraddhams and other tithi-based dates. Pick the masa, paksha and tithi and we calculate the next civil date each year.',
                                        )
                                    }}</span
                                >
                            </span>
                        </label>
                    </div>
                    <fieldset
                        v-if="dateForm.follows_tithi"
                        class="sm:col-span-2"
                    >
                        <legend class="mb-1.5 text-sm font-medium">
                            {{ t('Lunar date (amanta)') }}
                        </legend>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <NativeSelect
                                id="date-lunar-masa"
                                v-model="dateForm.lunar_masa"
                                :aria-label="t('Masa')"
                                :invalid="!!dateForm.errors.lunar_masa"
                            >
                                <option value="" disabled>
                                    {{ t('Masa') }}
                                </option>
                                <option
                                    v-for="masa in lunarOptions.masas"
                                    :key="masa.value"
                                    :value="masa.value"
                                >
                                    {{ masa.label }}
                                </option>
                            </NativeSelect>
                            <NativeSelect
                                id="date-lunar-paksha"
                                v-model="dateForm.lunar_paksha"
                                :aria-label="t('Paksha')"
                                :invalid="!!dateForm.errors.lunar_paksha"
                            >
                                <option
                                    v-for="paksha in lunarOptions.pakshas"
                                    :key="paksha.value"
                                    :value="paksha.value"
                                >
                                    {{ paksha.label }}
                                </option>
                            </NativeSelect>
                            <NativeSelect
                                id="date-lunar-tithi"
                                v-model="dateForm.lunar_tithi"
                                :aria-label="t('Tithi')"
                                :invalid="!!dateForm.errors.lunar_tithi"
                            >
                                <option value="" disabled>
                                    {{ t('Tithi') }}
                                </option>
                                <option
                                    v-for="tithi in lunarOptions.tithis[
                                        dateForm.lunar_paksha
                                    ]"
                                    :key="tithi.value"
                                    :value="tithi.value"
                                >
                                    {{ tithi.label }}
                                </option>
                            </NativeSelect>
                        </div>
                        <FieldError
                            id="date-lunar-error"
                            :message="
                                dateForm.errors.lunar_masa ??
                                dateForm.errors.lunar_paksha ??
                                dateForm.errors.lunar_tithi
                            "
                        />
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                t(
                                    'Calculated from demo Panchangam data for your city (tithi at sunrise, leap months skipped). Please confirm the date with your family priest.',
                                )
                            }}
                        </p>
                    </fieldset>
                    <fieldset v-else>
                        <legend class="mb-1.5 text-sm font-medium">
                            {{ t('Date') }}
                        </legend>
                        <div class="grid grid-cols-[1fr_5rem_6rem] gap-2">
                            <NativeSelect
                                id="date-month"
                                v-model="dateForm.month"
                                :aria-label="t('Month')"
                            >
                                <option
                                    v-for="month in months"
                                    :key="month.value"
                                    :value="month.value"
                                >
                                    {{ month.label }}
                                </option>
                            </NativeSelect>
                            <Input
                                id="date-day"
                                v-model="dateForm.day"
                                type="number"
                                min="1"
                                max="31"
                                inputmode="numeric"
                                class="h-11 rounded-xl"
                                :placeholder="t('Day')"
                                :aria-label="t('Day')"
                                :aria-invalid="
                                    !!dateForm.errors.day || undefined
                                "
                            />
                            <Input
                                id="date-year"
                                v-model="dateForm.year"
                                type="number"
                                min="1900"
                                inputmode="numeric"
                                class="h-11 rounded-xl"
                                :placeholder="t('Year')"
                                :aria-label="t('Year (optional)')"
                            />
                        </div>
                        <FieldError
                            id="date-day-error"
                            :message="
                                dateForm.errors.day ??
                                dateForm.errors.month ??
                                dateForm.errors.year
                            "
                        />
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ t('The year is optional.') }}
                        </p>
                    </fieldset>
                    <div class="sm:col-span-2">
                        <Label for="date-tithi" class="mb-1.5">{{
                            t('Tithi note (optional)')
                        }}</Label>
                        <Input
                            id="date-tithi"
                            v-model="dateForm.tithi_note"
                            maxlength="160"
                            class="h-11 rounded-xl"
                            :placeholder="t('e.g. Bhadrapada Krishna Ashtami')"
                            aria-describedby="date-tithi-help"
                        />
                        <p
                            id="date-tithi-help"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'Shraddhams usually follow the tithi, which moves each year. Note it here and check the Panchangam or ask a priest for this year’s date.',
                                )
                            }}
                        </p>
                        <FieldError
                            id="date-tithi-error"
                            :message="dateForm.errors.tithi_note"
                        />
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <Button
                        type="submit"
                        class="h-11 rounded-xl"
                        :disabled="dateForm.processing"
                    >
                        <Spinner v-if="dateForm.processing" />
                        {{ editingDate ? t('Save changes') : t('Save date') }}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        class="h-11 rounded-xl"
                        @click="closeDateForm"
                        >{{ t('Cancel') }}</Button
                    >
                </div>
            </form>

            <ul
                v-if="dates.length"
                class="grid grid-cols-[minmax(0,1fr)] gap-2"
            >
                <li
                    v-for="item in dates"
                    :key="item.id"
                    class="flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-card px-4 py-3"
                >
                    <span
                        class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1"
                        :class="kindTone[item.kind]"
                        >{{ item.kind_label }}</span
                    >
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">{{ item.label }}</span>
                        <span class="block text-xs text-muted-foreground">
                            {{
                                date(item.next_on, {
                                    day: 'numeric',
                                    month: 'long',
                                })
                            }}<template v-if="item.year">
                                · {{ item.year }}</template
                            ><template v-if="item.member">
                                · {{ item.member }}</template
                            ><template v-if="item.tithi_note">
                                · {{ t('Tithi') }}:
                                {{ item.tithi_note }}</template
                            >
                        </span>
                        <span
                            v-if="item.lunar_label"
                            class="mt-0.5 flex items-center gap-1 text-xs text-gold"
                        >
                            <MoonStar class="size-3.5" aria-hidden="true" />
                            {{ item.lunar_label }} ·
                            {{ t('next date calculated') }}
                        </span>
                        <span
                            v-if="dateReminders[item.id]"
                            class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <BellRing class="size-3.5" aria-hidden="true" />
                            {{
                                dateReminders[item.id].active
                                    ? dateReminders[item.id].lead ===
                                      'day_before'
                                        ? t('Reminder on · the day before')
                                        : t('Reminder on · on the morning')
                                    : t('Reminder paused')
                            }}
                            ·
                            <Link
                                :href="lp('/account/preferences#reminders')"
                                class="text-info underline"
                                >{{ t('Manage') }}</Link
                            >
                        </span>
                    </span>
                    <span class="flex gap-1">
                        <button
                            v-if="!dateReminders[item.id]"
                            type="button"
                            class="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="
                                t('Remind me about :name', {
                                    name: item.label,
                                })
                            "
                            :aria-expanded="reminderFor === item.id"
                            @click="openReminder(item)"
                        >
                            <BellPlus class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="t('Edit :name', { name: item.label })"
                            @click="openDateForm(item)"
                        >
                            <Pencil class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-vermilion"
                            :aria-label="
                                t('Delete :name', { name: item.label })
                            "
                            @click="removeDate(item)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                        </button>
                    </span>
                    <form
                        v-if="reminderFor === item.id"
                        class="w-full space-y-3 border-t border-border pt-3"
                        @submit.prevent="saveReminder(item)"
                    >
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-48">
                                <Label
                                    :for="`date-reminder-lead-${item.id}`"
                                    class="mb-1.5"
                                    >{{ t('Remind me') }}</Label
                                >
                                <NativeSelect
                                    :id="`date-reminder-lead-${item.id}`"
                                    v-model="reminderLead"
                                >
                                    <option value="day_before">
                                        {{ t('The day before') }}
                                    </option>
                                    <option value="morning_of">
                                        {{ t('On the morning') }}
                                    </option>
                                </NativeSelect>
                            </div>
                            <Button
                                type="submit"
                                class="h-11 rounded-xl"
                                :disabled="reminderBusy || !reminderAgree"
                            >
                                <Spinner v-if="reminderBusy" />
                                {{ t('Turn on reminder') }}
                            </Button>
                        </div>
                        <label class="flex items-start gap-2 text-sm">
                            <input
                                v-model="reminderAgree"
                                type="checkbox"
                                class="mt-0.5 size-4 rounded border-input accent-primary"
                            />
                            <span>{{
                                t(
                                    'I agree to receive reminders I set up, by email and on any SMS or WhatsApp channel I turned on. The reminder shows only the name of this date.',
                                )
                            }}</span>
                        </label>
                        <FieldError
                            :id="`date-reminder-error-${item.id}`"
                            :message="reminderError ?? undefined"
                        />
                    </form>
                </li>
            </ul>
            <EmptyState
                v-else-if="!showDateForm && (filters.q || filters.kind)"
                :icon="SearchX"
                :title="t('No family dates match these filters')"
            >
                <Button
                    variant="outline"
                    class="h-11 rounded-xl"
                    @click="visit({ q: null, kind: null })"
                    >{{ t('Clear filters') }}</Button
                >
            </EmptyState>
            <EmptyState
                v-else-if="!showDateForm"
                :icon="CalendarHeart"
                :title="t('No family dates yet')"
                :description="
                    t(
                        'Add birthdays, wedding anniversaries and shraddhams. Members’ birthdays from their birth dates appear in your timeline automatically.',
                    )
                "
            >
                <Button class="h-11 rounded-xl" @click="openDateForm()">
                    <CalendarPlus class="size-4" aria-hidden="true" />
                    {{ t('Add a date') }}
                </Button>
            </EmptyState>
        </section>

        <!-- Saved -->
        <section v-if="filters.tab === 'saved'" aria-labelledby="saved-heading">
            <h2 id="saved-heading" class="sr-only">{{ t('Saved') }}</h2>
            <template v-if="counts.saved">
                <div class="mb-4 space-y-3">
                    <SearchField
                        id="saved-search"
                        :model-value="filters.q"
                        :label="t('Search saved items')"
                        @search="(value) => visit({ q: value || null })"
                    />
                    <FilterTabs
                        size="sm"
                        :items="savedTabs"
                        :model-value="filters.type"
                        :label="t('Filter saved items')"
                        @select="(type) => visit({ type })"
                    />
                </div>
                <ul
                    v-if="saved.length"
                    class="grid grid-cols-[minmax(0,1fr)] gap-2 md:grid-cols-2"
                >
                    <li
                        v-for="item in saved"
                        :key="item.id"
                        class="flex items-center gap-3 rounded-2xl border border-border bg-card px-4 py-3"
                    >
                        <component
                            :is="savedIcons[item.type]"
                            class="size-5 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <Link
                                v-if="item.url"
                                :href="item.url"
                                class="block truncate font-medium hover:underline"
                                >{{ item.title }}</Link
                            >
                            <span
                                v-else
                                class="block truncate font-medium text-muted-foreground"
                                >{{ item.title }}</span
                            >
                            <span
                                v-if="item.meta"
                                class="block truncate text-xs text-muted-foreground"
                                >{{ item.meta }}</span
                            >
                        </span>
                        <button
                            type="button"
                            class="grid size-9 shrink-0 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-vermilion"
                            :aria-label="
                                t('Remove :name from saved', {
                                    name: item.title,
                                })
                            "
                            @click="removeSaved(item)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
                <EmptyState
                    v-else
                    :icon="SearchX"
                    :title="t('No saved items match these filters')"
                >
                    <Button
                        variant="outline"
                        class="h-11 rounded-xl"
                        @click="visit({ q: null, type: null })"
                        >{{ t('Clear filters') }}</Button
                    >
                </EmptyState>
            </template>
            <EmptyState
                v-else
                :icon="Heart"
                :title="t('Nothing saved yet')"
                :description="
                    t(
                        'Tap the heart on temples, priests, astrologers, Vastu experts, services and library articles to keep them here.',
                    )
                "
            >
                <Link
                    :href="lp('/temples')"
                    class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                    >{{ t('Temples') }}</Link
                >
                <Link
                    :href="lp('/priests')"
                    class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                    >{{ t('Priests') }}</Link
                >
                <Link
                    :href="lp('/dharma')"
                    class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                    >{{ t('Dharma Library') }}</Link
                >
            </EmptyState>
        </section>
    </div>
</template>
