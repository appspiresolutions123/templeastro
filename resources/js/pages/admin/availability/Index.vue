<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Ban,
    CalendarOff,
    CalendarPlus,
    ChevronLeft,
    ChevronRight,
    Lock,
    Plus,
    Repeat,
    Trash2,
    Unlock,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    block,
    destroy,
    destroyBlackout,
    index,
    store,
    storeBlackout,
    storeRecurring,
    unblock,
    update,
} from '@/actions/App/Http/Controllers/Admin/Operations/AvailabilityController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import type {
    BlackoutRow,
    CalendarProvider,
    CalendarWeek,
    Option,
    SlotRow,
    SlotState,
} from '@/components/admin/ops/availability/types';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Availability', href: '/admin/availability' }],
    },
});

type CalendarFilters = {
    provider: string;
    week: string;
    status: string;
    mode: string;
    past: string;
};

const props = defineProps<{
    providers: Option<number>[];
    provider: CalendarProvider | null;
    week: CalendarWeek;
    slots: SlotRow[];
    filters: CalendarFilters;
    statusCounts: Record<SlotState, number>;
    totalSlots: number;
    modes: Option[];
    blackouts: BlackoutRow[];
}>();

const { filters, apply, remove, chips, hrefWith } =
    useQueryFilters<CalendarFilters>(index.url(), { ...props.filters });

const statusOptions: Option[] = [
    { value: 'open', label: 'Open' },
    { value: 'held', label: 'Held' },
    { value: 'booked', label: 'Booked' },
    { value: 'blocked', label: 'Blocked' },
];

const activeChips = computed(() =>
    chips({
        status: { label: 'Status', options: statusOptions },
        mode: { label: 'Mode', options: props.modes },
        past: { label: 'Past slots', format: () => 'Hidden' },
    }),
);

const clearSlotFilters = () => apply({ status: '', mode: '', past: '' });

const jumpToDate = (event: Event) => {
    const value = (event.target as HTMLInputElement).value;

    if (value) {
        apply({ week: value });
    }
};

const headerMenu = computed(() => [
    {
        label: 'Recurring pattern',
        icon: Repeat,
        onSelect: () => (recurringOpen.value = true),
        disabled: !props.provider,
    },
    {
        label: 'Add blackout',
        icon: CalendarOff,
        onSelect: () => openBlackout(),
        disabled: !props.provider,
    },
]);

const { date, zoneLabel } = useFormat();
const tz = computed(() => props.provider?.timezone ?? 'Asia/Kolkata');

const weekUrl = (week: string) => hrefWith({ week });
const pickProvider = (value: string | number | null) =>
    apply({ provider: value === null ? '' : String(value) });

const byDay = computed(() =>
    props.week.days.map((day) => ({
        day,
        slots: props.slots.filter((slot) => slot.date === day),
    })),
);

const states: Record<
    SlotState,
    { label: string; card: string; badge: string; icon: typeof Lock | null }
> = {
    open: {
        label: 'Open',
        card: 'border-primary/35 bg-primary/8 hover:border-primary/60',
        badge: 'bg-primary/15 text-info',
        icon: null,
    },
    held: {
        label: 'Held',
        card: 'border-gold/45 bg-gold/10 hover:border-gold/70',
        badge: 'bg-gold/20 text-gold-strong',
        icon: Lock,
    },
    booked: {
        label: 'Booked',
        card: 'border-success/40 bg-success/10 hover:border-success/70',
        badge: 'bg-success/15 text-success',
        icon: Lock,
    },
    blocked: {
        label: 'Blocked',
        card: 'border-dashed border-border bg-[repeating-linear-gradient(135deg,transparent,transparent_6px,var(--muted)_6px,var(--muted)_8px)] hover:border-muted-foreground/50',
        badge: 'bg-muted text-muted-foreground',
        icon: Ban,
    },
};

const modeLabel = (mode: string | null) =>
    props.modes.find((m) => m.value === mode)?.label ?? 'Any mode';

const days = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

const nullMode = <T extends { mode: string }>(data: T) => ({
    ...data,
    mode: data.mode === '' ? null : data.mode,
});

/* Single slot */
const singleOpen = ref(false);
const single = useForm({
    provider_id: props.provider?.id ?? 0,
    date:
        props.week.today >= props.week.start &&
        props.week.today <= props.week.end
            ? props.week.today
            : props.week.start,
    start_time: '10:00',
    duration_minutes: 60,
    capacity: 1,
    buffer_minutes: 30,
    mode: '',
    note: '',
});
const openSingle = (day?: string) => {
    single.clearErrors();
    single.provider_id = props.provider?.id ?? 0;

    if (day) {
        single.date = day;
    }

    singleOpen.value = true;
};
const saveSingle = () =>
    single.transform(nullMode).post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            singleOpen.value = false;
            single.reset('note');
        },
    });

/* Recurring pattern */
const recurringOpen = ref(false);
const recurring = useForm({
    provider_id: props.provider?.id ?? 0,
    start_date: props.week.today,
    weeks: 2,
    days: [1, 2, 3, 4, 5] as number[],
    times: ['10:00'] as string[],
    duration_minutes: 60,
    capacity: 1,
    buffer_minutes: 30,
    mode: '',
    note: '',
});
const occurrences = computed(
    () =>
        recurring.days.length *
        recurring.times.filter(Boolean).length *
        Number(recurring.weeks || 0),
);
const saveRecurring = () => {
    recurring.provider_id = props.provider?.id ?? 0;
    recurring.transform(nullMode).post(storeRecurring.url(), {
        preserveScroll: true,
        onSuccess: () => (recurringOpen.value = false),
    });
};

/* Edit existing slot */
const selected = ref<SlotRow | null>(null);
const editOpen = ref(false);
const edit = useForm({
    version: 0,
    date: '',
    start_time: '',
    duration_minutes: 60,
    capacity: 1,
    buffer_minutes: 30,
    mode: '',
    note: '',
});
const blockNote = ref('');
const actionBusy = ref(false);

const openSlot = (slot: SlotRow) => {
    selected.value = slot;
    edit.clearErrors();
    edit.defaults({
        version: slot.version,
        date: slot.date,
        start_time: slot.start_time,
        duration_minutes: slot.duration_minutes,
        capacity: slot.capacity,
        buffer_minutes: slot.buffer_minutes,
        mode: slot.mode ?? '',
        note: slot.note ?? '',
    });
    edit.reset();
    blockNote.value = slot.note ?? '';
    editOpen.value = true;
};

const saveEdit = () => {
    if (!selected.value) {
        return;
    }

    edit.transform(nullMode).patch(update.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => (editOpen.value = false),
    });
};

const slotAction = (kind: 'block' | 'unblock' | 'delete') => {
    if (!selected.value) {
        return;
    }

    const id = selected.value.id;
    const options = {
        preserveScroll: true,
        onStart: () => (actionBusy.value = true),
        onFinish: () => (actionBusy.value = false),
        onSuccess: () => (editOpen.value = false),
    };

    if (kind === 'delete') {
        confirmDeleteOpen.value = true;

        return;
    }

    router.post(
        (kind === 'block' ? block : unblock).url(id),
        { note: blockNote.value },
        options,
    );
};

const confirmDeleteOpen = ref(false);
const confirmDelete = () => {
    if (!selected.value) {
        return;
    }

    router.delete(destroy.url(selected.value.id), {
        preserveScroll: true,
        onStart: () => (actionBusy.value = true),
        onFinish: () => (actionBusy.value = false),
        onSuccess: () => {
            confirmDeleteOpen.value = false;
            editOpen.value = false;
        },
    });
};

/* Blackout ranges */
const blackoutOpen = ref(false);
const blackout = useForm({
    provider_id: props.provider?.id ?? 0,
    starts_on: props.week.today,
    starts_time: '00:00',
    ends_on: props.week.today,
    ends_time: '23:59',
    reason: '',
});
const openBlackout = () => {
    blackout.clearErrors();
    blackout.provider_id = props.provider?.id ?? 0;
    blackoutOpen.value = true;
};
const saveBlackout = () =>
    blackout.post(storeBlackout.url(), {
        preserveScroll: true,
        onSuccess: () => {
            blackoutOpen.value = false;
            blackout.reset('reason');
        },
    });
const removingBlackout = ref<number | null>(null);
const blackoutToRemove = ref<BlackoutRow | null>(null);
const removeBlackoutOpen = ref(false);
const removeBlackout = (row: BlackoutRow) => {
    blackoutToRemove.value = row;
    removeBlackoutOpen.value = true;
};
const confirmRemoveBlackout = () => {
    const row = blackoutToRemove.value;

    if (!row) {
        return;
    }

    router.delete(destroyBlackout.url(row.id), {
        preserveScroll: true,
        onStart: () => (removingBlackout.value = row.id),
        onFinish: () => (removingBlackout.value = null),
        onSuccess: () => (removeBlackoutOpen.value = false),
    });
};

const domainError = (errors: Record<string, string | undefined>) =>
    errors.domain;
</script>

<template>
    <Head title="Availability" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            title="Availability"
            description="Provider calendars in the provider's timezone. Overlaps are refused and reserved capacity is never edited."
        >
            <template #actions>
                <Button :disabled="!provider" @click="openSingle()"
                    ><Plus aria-hidden="true" /> Add slot</Button
                >
                <ActionMenu :items="headerMenu" />
            </template>
        </AdminPageHeader>

        <EmptyState
            v-if="!provider"
            title="No providers yet"
            description="Create a provider record before adding availability."
            :icon="CalendarPlus"
        >
            <Button as-child
                ><Link href="/admin/providers/create"
                    >New provider</Link
                ></Button
            >
        </EmptyState>

        <template v-else>
            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <NativeSelect
                    :model-value="provider.id"
                    aria-label="Provider"
                    :options="providers"
                    class="h-10 font-medium lg:max-w-md lg:flex-1"
                    @update:model-value="pickProvider"
                />
                <div
                    class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-nowrap"
                >
                    <Button variant="outline" size="icon" as-child>
                        <Link
                            :href="weekUrl(week.previous)"
                            preserve-scroll
                            aria-label="Previous week"
                            ><ChevronLeft aria-hidden="true"
                        /></Link>
                    </Button>
                    <p
                        class="min-w-40 text-center text-sm font-medium whitespace-nowrap tabular-nums"
                        aria-live="polite"
                    >
                        {{
                            date(week.start, { day: 'numeric', month: 'short' })
                        }}
                        –
                        {{
                            date(week.end, {
                                day: 'numeric',
                                month: 'short',
                                year: 'numeric',
                            })
                        }}
                    </p>
                    <Button variant="outline" size="icon" as-child>
                        <Link
                            :href="weekUrl(week.next)"
                            preserve-scroll
                            aria-label="Next week"
                            ><ChevronRight aria-hidden="true"
                        /></Link>
                    </Button>
                    <Button
                        v-if="week.today < week.start || week.today > week.end"
                        variant="ghost"
                        size="sm"
                        as-child
                    >
                        <Link :href="weekUrl(week.today)" preserve-scroll
                            >This week</Link
                        >
                    </Button>
                    <Input
                        type="date"
                        class="w-40"
                        aria-label="Jump to the week of a date"
                        :model-value="week.start"
                        @change="jumpToDate"
                    />
                </div>
            </div>

            <ListToolbar
                :searchable="false"
                :density="false"
                :total="slots.length"
                :noun="['slot', 'slots']"
                :chips="activeChips"
                label="Slot filters"
                @remove="remove"
                @clear="clearSlotFilters"
            >
                <NativeSelect
                    v-model="filters.status"
                    aria-label="Slot status"
                    :options="
                        statusOptions.map((option) => ({
                            ...option,
                            label: `${option.label} (${statusCounts[option.value as SlotState] ?? 0})`,
                        }))
                    "
                    :placeholder="`All statuses (${totalSlots})`"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.mode"
                    aria-label="Delivery mode"
                    :options="modes"
                    placeholder="Any mode"
                    @change="apply()"
                />
                <label
                    class="flex h-9 items-center gap-2 text-sm text-foreground"
                >
                    <input
                        type="checkbox"
                        class="size-4 rounded accent-primary"
                        :checked="filters.past === 'hide'"
                        @change="
                            apply({
                                past: ($event.target as HTMLInputElement)
                                    .checked
                                    ? 'hide'
                                    : '',
                            })
                        "
                    />
                    Hide past slots
                </label>
            </ListToolbar>

            <InfoCallout
                v-if="!provider.bookable"
                tone="warning"
                title="This provider cannot take new assignments"
            >
                Status: {{ provider.verification_label
                }}{{ provider.is_published ? '' : ', unpublished' }}. Slots can
                be maintained, but offers cannot be issued until the provider is
                approved and published.
            </InfoCallout>

            <div
                class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted-foreground"
            >
                <span
                    >Times in
                    <strong class="text-foreground"
                        >{{ tz }} ({{ zoneLabel(tz) }})</strong
                    ></span
                >
                <span class="sr-only">Legend:</span>
                <span
                    v-for="(state, key) in states"
                    :key="key"
                    class="inline-flex items-center gap-1.5"
                >
                    <span
                        class="inline-block h-3 w-5 rounded border"
                        :class="state.card"
                        aria-hidden="true"
                    />
                    {{ state.label }}
                </span>
            </div>

            <div
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7"
            >
                <section
                    v-for="{ day, slots: daySlots } in byDay"
                    :key="day"
                    class="flex min-w-0 flex-col gap-2 rounded-2xl border p-2"
                    :class="
                        day === week.today
                            ? 'border-primary/50 bg-primary/5'
                            : 'border-border bg-card/40'
                    "
                    :aria-label="
                        date(day, {
                            weekday: 'long',
                            day: 'numeric',
                            month: 'long',
                        })
                    "
                >
                    <header
                        class="flex items-center justify-between gap-2 px-1 pt-1"
                    >
                        <h2 class="text-sm font-semibold">
                            {{ date(day, { weekday: 'short' }) }}
                            <span class="font-normal text-muted-foreground">{{
                                date(day, { day: 'numeric', month: 'short' })
                            }}</span>
                            <span
                                v-if="day === week.today"
                                class="ml-1 rounded bg-primary/20 px-1.5 text-[10px] font-semibold uppercase"
                                >Today</span
                            >
                        </h2>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Add slot on ${date(day)}`"
                            @click="openSingle(day)"
                            ><Plus aria-hidden="true"
                        /></Button>
                    </header>
                    <p
                        v-if="!daySlots.length"
                        class="px-1 pb-2 text-xs text-muted-foreground"
                    >
                        No slots
                    </p>
                    <button
                        v-for="slot in daySlots"
                        :key="slot.id"
                        type="button"
                        class="group grid min-h-11 gap-1 rounded-xl border p-2.5 text-left text-xs transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        :class="[
                            states[slot.status].card,
                            slot.is_past ? 'opacity-60' : '',
                        ]"
                        @click="openSlot(slot)"
                    >
                        <span
                            class="flex flex-wrap items-center justify-between gap-1"
                        >
                            <span
                                class="text-sm font-semibold whitespace-nowrap tabular-nums"
                                >{{ slot.start_time }}–{{ slot.end_time }}</span
                            >
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[10px] font-semibold uppercase"
                                :class="states[slot.status].badge"
                            >
                                <component
                                    :is="states[slot.status].icon"
                                    v-if="states[slot.status].icon"
                                    class="size-3"
                                    aria-hidden="true"
                                />
                                {{ states[slot.status].label }}
                            </span>
                        </span>
                        <span class="text-muted-foreground"
                            >{{ slot.used }}/{{ slot.capacity }} used · buffer
                            {{ slot.buffer_minutes }}m</span
                        >
                        <span class="text-muted-foreground">{{
                            modeLabel(slot.mode)
                        }}</span>
                        <span
                            v-if="slot.note"
                            class="line-clamp-2 text-muted-foreground italic"
                            >{{ slot.note }}</span
                        >
                    </button>
                </section>
            </div>

            <Panel
                id="blackouts"
                title="Blackouts"
                :description="`Ranges in ${tz} when the provider takes no work. Open slots inside are blocked and new slots are refused.`"
            >
                <p
                    v-if="!blackouts.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No current or upcoming blackouts.
                </p>
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="row in blackouts"
                        :key="row.id"
                        class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:gap-4"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">
                                {{ row.starts_label }} → {{ row.ends_label }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ row.reason }} ·
                                {{ row.blocked_slots }} slot(s) blocked{{
                                    row.author
                                        ? ` · added by ${row.author}${row.by_partner ? ' (partner)' : ''}`
                                        : ''
                                }}
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="removingBlackout === row.id"
                            :aria-label="`Remove blackout ${row.reason}`"
                            @click="removeBlackout(row)"
                            ><Trash2 aria-hidden="true" /> Remove</Button
                        >
                    </li>
                </ul>
            </Panel>
        </template>

        <!-- Blackout -->
        <ActionDialog
            v-model:open="blackoutOpen"
            title="Add a blackout"
            :description="`Entered in ${tz}. Unreserved open slots in the range are blocked; reserved ones are reported for reassignment.`"
            submit-label="Add blackout"
            :processing="blackout.processing"
            @submit="saveBlackout"
        >
            <p
                v-if="domainError(blackout.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(blackout.errors) }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="blackout-starts-on"
                    label="From date"
                    required
                    :error="blackout.errors.starts_on"
                >
                    <Input
                        id="blackout-starts-on"
                        v-model="blackout.starts_on"
                        type="date"
                    />
                </FormField>
                <FormField
                    id="blackout-starts-time"
                    label="From time"
                    required
                    :error="blackout.errors.starts_time"
                >
                    <Input
                        id="blackout-starts-time"
                        v-model="blackout.starts_time"
                        type="time"
                    />
                </FormField>
                <FormField
                    id="blackout-ends-on"
                    label="To date"
                    required
                    :error="blackout.errors.ends_on"
                >
                    <Input
                        id="blackout-ends-on"
                        v-model="blackout.ends_on"
                        type="date"
                        :min="blackout.starts_on"
                    />
                </FormField>
                <FormField
                    id="blackout-ends-time"
                    label="To time"
                    required
                    :error="blackout.errors.ends_time"
                >
                    <Input
                        id="blackout-ends-time"
                        v-model="blackout.ends_time"
                        type="time"
                    />
                </FormField>
                <FormField
                    id="blackout-reason"
                    label="Reason"
                    required
                    hint="Internal only — e.g. family function, festival duty, travel."
                    class="sm:col-span-2"
                    :error="blackout.errors.reason"
                >
                    <Input
                        id="blackout-reason"
                        v-model="blackout.reason"
                        maxlength="300"
                    />
                </FormField>
            </div>
        </ActionDialog>

        <!-- Single slot -->
        <ActionDialog
            v-model:open="singleOpen"
            title="Add a slot"
            :description="`Entered in ${tz}. Overlaps (including buffer) are refused.`"
            submit-label="Add slot"
            :processing="single.processing"
            @submit="saveSingle"
        >
            <p
                v-if="domainError(single.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(single.errors) }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="single-date"
                    label="Date"
                    required
                    :error="single.errors.date"
                >
                    <Input
                        id="single-date"
                        v-model="single.date"
                        type="date"
                        :min="week.today"
                    />
                </FormField>
                <FormField
                    id="single-start"
                    label="Start time"
                    required
                    :error="single.errors.start_time"
                >
                    <Input
                        id="single-start"
                        v-model="single.start_time"
                        type="time"
                        step="300"
                    />
                </FormField>
                <FormField
                    id="single-duration"
                    label="Duration (minutes)"
                    required
                    :error="single.errors.duration_minutes"
                >
                    <Input
                        id="single-duration"
                        v-model="single.duration_minutes"
                        type="number"
                        min="15"
                        max="600"
                        step="15"
                    />
                </FormField>
                <FormField
                    id="single-capacity"
                    label="Capacity"
                    required
                    :error="single.errors.capacity"
                >
                    <Input
                        id="single-capacity"
                        v-model="single.capacity"
                        type="number"
                        min="1"
                        max="20"
                    />
                </FormField>
                <FormField
                    id="single-buffer"
                    label="Buffer after (minutes)"
                    required
                    :error="single.errors.buffer_minutes"
                >
                    <Input
                        id="single-buffer"
                        v-model="single.buffer_minutes"
                        type="number"
                        min="0"
                        max="240"
                        step="5"
                    />
                </FormField>
                <FormField
                    id="single-mode"
                    label="Mode"
                    :error="single.errors.mode"
                >
                    <NativeSelect
                        id="single-mode"
                        v-model="single.mode"
                        :options="modes"
                        placeholder="Any mode"
                    />
                </FormField>
                <FormField
                    id="single-note"
                    label="Note"
                    class="sm:col-span-2"
                    :error="single.errors.note"
                >
                    <Input id="single-note" v-model="single.note" />
                </FormField>
            </div>
        </ActionDialog>

        <!-- Recurring pattern -->
        <ActionDialog
            v-model:open="recurringOpen"
            title="Add a recurring pattern"
            :description="`Creates up to ${occurrences} slot(s) in ${tz}. Past and overlapping occurrences are skipped and reported.`"
            submit-label="Create slots"
            wide
            :processing="recurring.processing"
            @submit="saveRecurring"
        >
            <p
                v-if="domainError(recurring.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(recurring.errors) }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="rec-start"
                    label="Starting"
                    required
                    :error="recurring.errors.start_date"
                >
                    <Input
                        id="rec-start"
                        v-model="recurring.start_date"
                        type="date"
                        :min="week.today"
                    />
                </FormField>
                <FormField
                    id="rec-weeks"
                    label="Number of weeks"
                    required
                    :error="recurring.errors.weeks"
                >
                    <Input
                        id="rec-weeks"
                        v-model="recurring.weeks"
                        type="number"
                        min="1"
                        max="8"
                    />
                </FormField>
            </div>
            <CheckboxGroup
                v-model="recurring.days"
                legend="Days of week"
                name="days"
                :options="days"
                :error="recurring.errors.days"
            />
            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">Start times</legend>
                <div class="flex flex-wrap gap-2">
                    <div
                        v-for="(_, i) in recurring.times"
                        :key="i"
                        class="flex items-center gap-1"
                    >
                        <label :for="`rec-time-${i}`" class="sr-only"
                            >Start time {{ i + 1 }}</label
                        >
                        <Input
                            :id="`rec-time-${i}`"
                            v-model="recurring.times[i]"
                            type="time"
                            step="300"
                            class="w-32"
                        />
                        <Button
                            v-if="recurring.times.length > 1"
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Remove start time ${i + 1}`"
                            @click="recurring.times.splice(i, 1)"
                        >
                            <X aria-hidden="true" />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="recurring.times.length >= 12"
                        @click="recurring.times.push('')"
                        ><Plus aria-hidden="true" /> Time</Button
                    >
                </div>
                <p
                    v-if="recurring.errors.times"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ recurring.errors.times }}
                </p>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-4">
                <FormField
                    id="rec-duration"
                    label="Duration (min)"
                    required
                    :error="recurring.errors.duration_minutes"
                >
                    <Input
                        id="rec-duration"
                        v-model="recurring.duration_minutes"
                        type="number"
                        min="15"
                        max="600"
                        step="15"
                    />
                </FormField>
                <FormField
                    id="rec-capacity"
                    label="Capacity"
                    required
                    :error="recurring.errors.capacity"
                >
                    <Input
                        id="rec-capacity"
                        v-model="recurring.capacity"
                        type="number"
                        min="1"
                        max="20"
                    />
                </FormField>
                <FormField
                    id="rec-buffer"
                    label="Buffer (min)"
                    required
                    :error="recurring.errors.buffer_minutes"
                >
                    <Input
                        id="rec-buffer"
                        v-model="recurring.buffer_minutes"
                        type="number"
                        min="0"
                        max="240"
                        step="5"
                    />
                </FormField>
                <FormField
                    id="rec-mode"
                    label="Mode"
                    :error="recurring.errors.mode"
                >
                    <NativeSelect
                        id="rec-mode"
                        v-model="recurring.mode"
                        :options="modes"
                        placeholder="Any"
                    />
                </FormField>
            </div>
            <FormField
                id="rec-note"
                label="Note"
                :error="recurring.errors.note"
            >
                <Input id="rec-note" v-model="recurring.note" />
            </FormField>
        </ActionDialog>

        <!-- Edit slot -->
        <ActionDialog
            v-if="selected"
            v-model:open="editOpen"
            :title="`${states[selected.status].label} slot · ${date(selected.date, { weekday: 'short', day: 'numeric', month: 'short' })}, ${selected.start_time}–${selected.end_time}`"
            :description="
                selected.editable
                    ? `Times in ${tz}. Saving checks the version so concurrent edits cannot overwrite each other.`
                    : 'This slot has an active or committed reservation, so its time and capacity are locked.'
            "
            submit-label="Save changes"
            wide
            :processing="edit.processing"
            :disabled="!selected.editable || selected.is_past"
            @submit="saveEdit"
        >
            <p
                v-if="domainError(edit.errors)"
                class="rounded-lg border border-vermilion/40 bg-vermilion/8 p-3 text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(edit.errors) }}
                <button
                    type="button"
                    class="ml-1 font-semibold underline"
                    @click="router.reload({ only: ['slots'] })"
                >
                    Reload calendar
                </button>
            </p>
            <fieldset
                :disabled="!selected.editable || selected.is_past"
                class="grid gap-4 sm:grid-cols-3"
            >
                <FormField
                    id="edit-date"
                    label="Date"
                    required
                    :error="edit.errors.date"
                >
                    <Input id="edit-date" v-model="edit.date" type="date" />
                </FormField>
                <FormField
                    id="edit-start"
                    label="Start time"
                    required
                    :error="edit.errors.start_time"
                >
                    <Input
                        id="edit-start"
                        v-model="edit.start_time"
                        type="time"
                        step="300"
                    />
                </FormField>
                <FormField
                    id="edit-duration"
                    label="Duration (min)"
                    required
                    :error="edit.errors.duration_minutes"
                >
                    <Input
                        id="edit-duration"
                        v-model="edit.duration_minutes"
                        type="number"
                        min="15"
                        max="600"
                        step="15"
                    />
                </FormField>
                <FormField
                    id="edit-capacity"
                    label="Capacity"
                    required
                    :error="edit.errors.capacity"
                >
                    <Input
                        id="edit-capacity"
                        v-model="edit.capacity"
                        type="number"
                        min="1"
                        max="20"
                    />
                </FormField>
                <FormField
                    id="edit-buffer"
                    label="Buffer (min)"
                    required
                    :error="edit.errors.buffer_minutes"
                >
                    <Input
                        id="edit-buffer"
                        v-model="edit.buffer_minutes"
                        type="number"
                        min="0"
                        max="240"
                        step="5"
                    />
                </FormField>
                <FormField
                    id="edit-mode"
                    label="Mode"
                    :error="edit.errors.mode"
                >
                    <NativeSelect
                        id="edit-mode"
                        v-model="edit.mode"
                        :options="modes"
                        placeholder="Any"
                    />
                </FormField>
                <FormField
                    id="edit-note"
                    label="Note"
                    class="sm:col-span-3"
                    :error="edit.errors.note"
                >
                    <Input id="edit-note" v-model="edit.note" />
                </FormField>
            </fieldset>
            <p class="text-xs text-muted-foreground">
                Capacity used: {{ selected.used }}/{{ selected.capacity }} ·
                version {{ selected.version }}
            </p>

            <div class="grid gap-3 rounded-xl border border-border p-3">
                <p class="text-sm font-medium">Blackout and removal</p>
                <FormField
                    id="block-note"
                    label="Block / unblock note"
                    :hint="
                        selected.status === 'blocked'
                            ? undefined
                            : 'Required to block.'
                    "
                >
                    <Input id="block-note" v-model="blockNote" />
                </FormField>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="selected.status === 'blocked'"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="actionBusy"
                        @click="slotAction('unblock')"
                        ><Unlock aria-hidden="true" /> Unblock</Button
                    >
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="
                            actionBusy ||
                            !selected.editable ||
                            !blockNote.trim()
                        "
                        @click="slotAction('block')"
                        ><Ban aria-hidden="true" /> Block slot</Button
                    >
                    <Button
                        v-if="selected.can_delete"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="text-vermilion"
                        :disabled="actionBusy"
                        @click="slotAction('delete')"
                        ><Trash2 aria-hidden="true" /> Delete</Button
                    >
                </div>
                <p
                    v-if="!selected.editable"
                    class="text-xs text-muted-foreground"
                >
                    Reassign or cancel the booking on this slot before blocking
                    it.
                </p>
            </div>
        </ActionDialog>
        <!-- Confirm slot deletion -->
        <ActionDialog
            v-model:open="confirmDeleteOpen"
            title="Delete this open slot?"
            :description="
                selected
                    ? `${date(selected.date)} ${selected.start_time}–${selected.end_time}. This cannot be undone.`
                    : ''
            "
            submit-label="Delete slot"
            :processing="actionBusy"
            destructive
            @submit="confirmDelete"
        />

        <!-- Confirm blackout removal -->
        <ActionDialog
            v-model:open="removeBlackoutOpen"
            title="Remove this blackout?"
            :description="
                blackoutToRemove
                    ? `${blackoutToRemove.reason} (${blackoutToRemove.starts_label} → ${blackoutToRemove.ends_label}). Future slots it blocked will re-open.`
                    : ''
            "
            submit-label="Remove blackout"
            :processing="removingBlackout !== null"
            destructive
            @submit="confirmRemoveBlackout"
        />
    </div>
</template>
