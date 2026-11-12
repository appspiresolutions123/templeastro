<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Ban,
    CalendarOff,
    ChevronLeft,
    ChevronRight,
    CopyPlus,
    Lock,
    Pencil,
    Plus,
    Repeat,
    Trash2,
    Unlock,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import {
    block,
    copyWeek,
    destroy,
    destroyBlackout,
    index,
    store,
    storeBlackout,
    storeRecurring,
    unblock,
    update,
} from '@/actions/App/Http/Controllers/Partner/AvailabilityController';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import PartnerDialog from '@/components/partner/PartnerDialog.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { usePartner } from '@/components/partner/usePartner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type {
    PartnerBlackout,
    PartnerOption,
    PartnerSlot,
    PartnerSlotState,
    PartnerWeek,
} from '@/types/partner';

const props = defineProps<{
    timezone: string;
    week: PartnerWeek;
    slots: PartnerSlot[];
    blackouts: PartnerBlackout[];
    modes: PartnerOption[];
    status: PartnerSlotState | '';
    counts: Record<PartnerSlotState, number>;
}>();

const { t } = useTrans();
const { date, appointment, zoneLabel } = useFormat();
const { domainError } = usePartner();

const weekUrl = (week: string, status: string = props.status) =>
    index.url({ query: status ? { week, status } : { week } });

const jumpTo = (event: Event) => {
    const value = (event.target as HTMLInputElement).value;

    if (value) {
        router.get(weekUrl(value), {}, { preserveScroll: true });
    }
};

const confirm = useConfirm();

const byDay = computed(() =>
    props.week.days.map((day) => ({
        day,
        slots: props.slots.filter((slot) => slot.date === day),
    })),
);

const states = computed<
    Record<
        PartnerSlotState,
        { label: string; card: string; badge: string; icon: Component | null }
    >
>(() => ({
    open: {
        label: t('Open'),
        card: 'border-primary/35 bg-primary/8 hover:border-primary/60',
        badge: 'bg-primary/15 text-info',
        icon: null,
    },
    held: {
        label: t('Being booked'),
        card: 'border-gold/45 bg-gold/10 hover:border-gold/70',
        badge: 'bg-gold/20 text-gold-strong',
        icon: Lock,
    },
    booked: {
        label: t('Booked'),
        card: 'border-success/40 bg-success/10 hover:border-success/70',
        badge: 'bg-success/15 text-success',
        icon: Lock,
    },
    blocked: {
        label: t('Blocked'),
        card: 'border-dashed border-border bg-[repeating-linear-gradient(135deg,transparent,transparent_6px,var(--muted)_6px,var(--muted)_8px)] hover:border-muted-foreground/50',
        badge: 'bg-muted text-muted-foreground',
        icon: Ban,
    },
}));

const modeLabel = (mode: string | null) =>
    props.modes.find((m) => m.value === mode)?.label ?? t('Any mode');

const dayOptions = computed(() =>
    [1, 2, 3, 4, 5, 6, 7].map((value) => ({
        value,
        label: date(
            // 2026-11-09 is a Monday.
            `2026-11-${String(8 + value).padStart(2, '0')}`,
            { weekday: 'short' },
        ),
    })),
);

/* Single slot */
const singleOpen = ref(false);
const single = useForm({
    date:
        props.week.today >= props.week.start &&
        props.week.today <= props.week.end
            ? props.week.today
            : props.week.start,
    start_time: '10:00',
    duration_minutes: 60,
    buffer_minutes: 30,
    mode: '',
    note: '',
});
const openSingle = (day?: string) => {
    single.clearErrors();

    if (day) {
        single.date = day;
    }

    singleOpen.value = true;
};
const saveSingle = () =>
    single
        .transform((data) => ({ ...data, mode: data.mode || null }))
        .post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                singleOpen.value = false;
                single.reset('note');
            },
        });

/* Weekly pattern */
const recurringOpen = ref(false);
const recurring = useForm({
    start_date: props.week.today,
    weeks: 4,
    days: [1, 2, 3, 4, 5, 6] as number[],
    times: ['07:00', '17:00'] as string[],
    duration_minutes: 90,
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
const saveRecurring = () =>
    recurring
        .transform((data) => ({ ...data, mode: data.mode || null }))
        .post(storeRecurring.url(), {
            preserveScroll: true,
            onSuccess: () => (recurringOpen.value = false),
        });

/* Copy this week's slots to the following weeks */
const copyOpen = ref(false);
const copy = useForm({ week: props.week.start, weeks: 1 });
const copyable = computed(
    () => props.counts.open + props.counts.held + props.counts.booked,
);
const weekOptions = computed(() =>
    [1, 2, 3, 4, 6, 8].map((weeks) => ({
        value: weeks,
        label:
            weeks === 1
                ? t('The next week')
                : t('The next :count weeks', { count: weeks }),
    })),
);
const openCopy = () => {
    copy.week = props.week.start;
    copy.clearErrors();
    copyOpen.value = true;
};
const saveCopy = () =>
    copy.post(copyWeek.url(), {
        preserveScroll: true,
        onSuccess: () => (copyOpen.value = false),
    });

/* Selected slot */
const selected = ref<PartnerSlot | null>(null);
const slotOpen = ref(false);
const note = ref('');
const busy = ref(false);
const slotError = ref<string | null>(null);

const editing = ref(false);
const edit = useForm({
    date: '',
    start_time: '',
    end_time: '',
    note: '',
    version: 0,
});

const openSlot = (slot: PartnerSlot) => {
    selected.value = slot;
    note.value = slot.status === 'blocked' ? '' : (slot.note ?? '');
    slotError.value = null;
    editing.value = false;
    edit.clearErrors();
    edit.date = slot.date;
    edit.start_time = slot.start_time;
    edit.end_time = slot.end_time;
    edit.note = slot.note ?? '';
    edit.version = slot.version;
    slotOpen.value = true;
};

const saveEdit = () => {
    if (!selected.value) {
        return;
    }

    edit.put(update.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            slotOpen.value = false;
            editing.value = false;
        },
    });
};

/* Time off */
const timeOffOpen = ref(false);
const timeOff = useForm({
    starts_on: props.week.today,
    starts_time: '00:00',
    ends_on: props.week.today,
    ends_time: '23:59',
    reason: '',
});
const openTimeOff = () => {
    timeOff.clearErrors();
    timeOffOpen.value = true;
};
const saveTimeOff = () =>
    timeOff.post(storeBlackout.url(), {
        preserveScroll: true,
        onSuccess: () => {
            timeOffOpen.value = false;
            timeOff.reset('reason');
        },
    });
const removeTimeOff = async (blackout: PartnerBlackout) => {
    if (
        await confirm({
            title: t('Remove this time off and re-open its slots?'),
            confirmLabel: t('Remove'),
        })
    ) {
        router.delete(destroyBlackout.url(blackout.id), {
            preserveScroll: true,
        });
    }
};

const slotAction = async (kind: 'block' | 'unblock' | 'delete') => {
    if (!selected.value) {
        return;
    }

    const id = selected.value.id;
    const options = {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => (slotOpen.value = false),
        onError: (errors: Record<string, string>) =>
            (slotError.value =
                errors.domain ?? errors.note ?? Object.values(errors)[0]),
    };

    if (kind === 'delete') {
        slotOpen.value = false;

        if (
            await confirm({
                title: t('Delete this open slot?'),
                description: t('Devotees will no longer be offered this time.'),
                confirmLabel: t('Delete'),
            })
        ) {
            router.delete(destroy.url(id), options);
        }

        return;
    }

    router.post(
        (kind === 'block' ? block : unblock).url(id),
        { note: note.value },
        options,
    );
};
</script>

<template>
    <Head :title="t('Availability')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :title="t('Availability')"
            :description="
                t(
                    'Open the times you can take bookings. Changes apply immediately.',
                )
            "
        >
            <template #actions>
                <Button @click="openSingle()"
                    ><Plus aria-hidden="true" /> {{ t('Add slot') }}</Button
                >
                <Button variant="outline" @click="recurringOpen = true"
                    ><Repeat aria-hidden="true" />
                    {{ t('Weekly pattern') }}</Button
                >
                <Button
                    variant="outline"
                    :disabled="!copyable"
                    :title="
                        copyable
                            ? undefined
                            : t(
                                  'This week has no open or booked slots to copy.',
                              )
                    "
                    @click="openCopy"
                    ><CopyPlus aria-hidden="true" />
                    {{ t('Copy this week') }}</Button
                >
            </template>
        </PartnerPageHeader>

        <div
            class="flex flex-col gap-3 rounded-2xl border border-border bg-card/60 p-3 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="icon" as-child>
                    <Link
                        :href="weekUrl(week.previous)"
                        preserve-scroll
                        :aria-label="t('Previous week')"
                        ><ChevronLeft aria-hidden="true"
                    /></Link>
                </Button>
                <p
                    class="min-w-40 text-center text-sm font-semibold"
                    aria-live="polite"
                >
                    {{ date(week.start, { day: 'numeric', month: 'short' }) }}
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
                        :aria-label="t('Next week')"
                        ><ChevronRight aria-hidden="true"
                    /></Link>
                </Button>
                <Button
                    v-if="week.today < week.start || week.today > week.end"
                    variant="ghost"
                    size="sm"
                    as-child
                >
                    <Link :href="weekUrl(week.today)" preserve-scroll>{{
                        t('This week')
                    }}</Link>
                </Button>
                <label class="relative">
                    <span class="sr-only">{{ t('Go to date') }}</span>
                    <Input
                        type="date"
                        class="h-9 w-40 scheme-dark"
                        :model-value="week.start"
                        :title="t('Go to date')"
                        @change="jumpTo"
                    />
                </label>
                <span class="text-xs text-muted-foreground">
                    {{ zoneLabel(timezone) }}
                </span>
            </div>
            <nav
                class="-mx-1 scrollbar-none flex gap-1.5 overflow-x-auto px-1"
                :aria-label="t('Filter slots')"
            >
                <Link
                    :href="weekUrl(week.start, '')"
                    preserve-scroll
                    class="inline-flex min-h-8 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition"
                    :class="
                        !status
                            ? 'border-primary/50 bg-primary/15 text-foreground'
                            : 'border-border text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="!status ? 'page' : undefined"
                    >{{ t('All') }}</Link
                >
                <Link
                    v-for="(state, key) in states"
                    :key="key"
                    :href="weekUrl(week.start, key)"
                    preserve-scroll
                    class="inline-flex min-h-8 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition"
                    :class="
                        status === key
                            ? 'border-primary/50 bg-primary/15 text-foreground'
                            : 'border-border text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="status === key ? 'page' : undefined"
                >
                    <span
                        class="inline-block h-2.5 w-4 rounded-sm border"
                        :class="state.card"
                        aria-hidden="true"
                    />
                    {{ state.label }}
                    <span class="tabular-nums opacity-70">{{
                        counts[key]
                    }}</span>
                </Link>
            </nav>
        </div>

        <div
            class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4 2xl:grid-cols-7"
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
                    </h2>
                    <Button
                        v-if="day >= week.today"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="
                            t('Add slot on :date', { date: date(day) })
                        "
                        @click="openSingle(day)"
                        ><Plus aria-hidden="true"
                    /></Button>
                </header>
                <p
                    v-if="!daySlots.length"
                    class="px-1 pb-2 text-xs text-muted-foreground"
                >
                    {{ t('No slots') }}
                </p>
                <button
                    v-for="slot in daySlots"
                    :key="slot.id"
                    type="button"
                    class="grid min-h-11 gap-1 rounded-xl border p-2.5 text-left text-xs transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="[
                        states[slot.status].card,
                        slot.is_past ? 'opacity-60' : '',
                    ]"
                    @click="openSlot(slot)"
                >
                    <span
                        class="flex min-w-0 flex-col items-start gap-1 2xl:flex-row 2xl:items-center 2xl:justify-between"
                    >
                        <span class="text-sm font-semibold tabular-nums"
                            >{{ slot.start_time }}–{{ slot.end_time }}</span
                        >
                        <span
                            class="inline-flex max-w-full items-center gap-1 truncate rounded-full px-1.5 py-0.5 text-[10px] font-semibold uppercase"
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
            :title="t('Time off')"
            :description="
                t(
                    'Leave or travel. Open slots inside it are blocked automatically.',
                )
            "
        >
            <template #actions>
                <Button variant="outline" size="sm" @click="openTimeOff"
                    ><CalendarOff aria-hidden="true" />
                    {{ t('Add time off') }}</Button
                >
            </template>
            <p
                v-if="!blackouts.length"
                class="text-center text-sm text-muted-foreground"
            >
                {{ t('No time off scheduled.') }}
            </p>
            <ul v-else class="grid gap-2">
                <li
                    v-for="row in blackouts"
                    :key="row.id"
                    class="flex items-start gap-2 text-sm"
                >
                    <CalendarOff
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1"
                        >{{ appointment(row.starts_at, timezone) }} →
                        {{ appointment(row.ends_at, timezone) }}
                        <span class="text-muted-foreground"
                            >· {{ row.reason }} ·
                            {{
                                row.by_you
                                    ? t('Added by you')
                                    : t('Added by the Temple Astro team')
                            }}</span
                        ></span
                    >
                    <Button
                        v-if="row.by_you"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="text-vermilion"
                        @click="removeTimeOff(row)"
                        ><Trash2 aria-hidden="true" /> {{ t('Remove') }}</Button
                    >
                </li>
            </ul>
            <p class="mt-3 text-xs text-muted-foreground">
                {{
                    t(
                        'Time off cannot cover a confirmed booking; contact the Temple Astro team to reassign it first.',
                    )
                }}
            </p>
        </Panel>

        <!-- Time off -->
        <PartnerDialog
            v-model:open="timeOffOpen"
            :title="t('Add time off')"
            :description="
                t(
                    'Leave or travel, entered in :zone. Open slots in this period are blocked.',
                    { zone: zoneLabel(timezone) },
                )
            "
            :submit-label="t('Add time off')"
            :processing="timeOff.processing"
            @submit="saveTimeOff"
        >
            <p
                v-if="domainError(timeOff.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(timeOff.errors) }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="off-starts-on"
                    :label="t('From date')"
                    required
                    :error="timeOff.errors.starts_on"
                >
                    <Input
                        id="off-starts-on"
                        v-model="timeOff.starts_on"
                        type="date"
                        :min="week.today"
                    />
                </FormField>
                <FormField
                    id="off-starts-time"
                    :label="t('From time')"
                    required
                    :error="timeOff.errors.starts_time"
                >
                    <Input
                        id="off-starts-time"
                        v-model="timeOff.starts_time"
                        type="time"
                        step="300"
                    />
                </FormField>
                <FormField
                    id="off-ends-on"
                    :label="t('Until date')"
                    required
                    :error="timeOff.errors.ends_on"
                >
                    <Input
                        id="off-ends-on"
                        v-model="timeOff.ends_on"
                        type="date"
                        :min="timeOff.starts_on || week.today"
                    />
                </FormField>
                <FormField
                    id="off-ends-time"
                    :label="t('Until time')"
                    required
                    :error="timeOff.errors.ends_time"
                >
                    <Input
                        id="off-ends-time"
                        v-model="timeOff.ends_time"
                        type="time"
                        step="300"
                    />
                </FormField>
            </div>
            <FormField
                id="off-reason"
                :label="t('Reason')"
                required
                :hint="t('For example: family function, travel to Kashi.')"
                :error="timeOff.errors.reason"
            >
                <Input
                    id="off-reason"
                    v-model="timeOff.reason"
                    maxlength="300"
                />
            </FormField>
        </PartnerDialog>

        <!-- Single slot -->
        <PartnerDialog
            v-model:open="singleOpen"
            :title="t('Add a slot')"
            :description="
                t('Entered in :zone. Overlapping times are refused.', {
                    zone: zoneLabel(timezone),
                })
            "
            :submit-label="t('Add slot')"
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
                    :label="t('Date')"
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
                    :label="t('Start time')"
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
                    :label="t('Duration (minutes)')"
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
                    id="single-buffer"
                    :label="t('Break after (minutes)')"
                    required
                    :hint="t('Travel or rest time before your next slot.')"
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
                    :label="t('Mode')"
                    :error="single.errors.mode"
                >
                    <NativeSelect
                        id="single-mode"
                        v-model="single.mode"
                        :options="modes"
                        :placeholder="t('Any mode')"
                    />
                </FormField>
                <FormField
                    id="single-note"
                    :label="t('Note')"
                    :error="single.errors.note"
                >
                    <Input
                        id="single-note"
                        v-model="single.note"
                        maxlength="255"
                    />
                </FormField>
            </div>
        </PartnerDialog>

        <!-- Weekly pattern -->
        <PartnerDialog
            v-model:open="copyOpen"
            :title="t('Copy this week')"
            :description="
                t(
                    'Repeats the times of :start – :end with the same length, break and mode. Blocked slots are not copied.',
                    {
                        start: date(week.start, {
                            day: 'numeric',
                            month: 'short',
                        }),
                        end: date(week.end, { day: 'numeric', month: 'short' }),
                    },
                )
            "
            :submit-label="t('Copy slots')"
            :processing="copy.processing"
            @submit="saveCopy"
        >
            <p
                v-if="domainError(copy.errors)"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ domainError(copy.errors) }}
            </p>
            <FormField
                id="copy-weeks"
                :label="t('Copy to')"
                required
                :error="copy.errors.weeks || copy.errors.week"
            >
                <NativeSelect
                    id="copy-weeks"
                    v-model="copy.weeks"
                    :options="weekOptions"
                />
            </FormField>
            <p class="rounded-lg bg-muted/40 px-3 py-2 text-sm">
                {{
                    t(
                        'Up to :total new slot(s): :slots slot(s) × :weeks week(s). Times in the past, in your time off or overlapping another slot are skipped.',
                        {
                            total: copyable * Number(copy.weeks || 0),
                            slots: copyable,
                            weeks: copy.weeks,
                        },
                    )
                }}
            </p>
        </PartnerDialog>

        <PartnerDialog
            v-model:open="recurringOpen"
            :title="t('Add a weekly pattern')"
            :description="
                t(
                    'Creates up to :count slot(s) in :zone. Past, overlapping and time-off occurrences are skipped.',
                    { count: occurrences, zone: zoneLabel(timezone) },
                )
            "
            :submit-label="t('Create slots')"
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
                    :label="t('Starting')"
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
                    :label="t('Number of weeks')"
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
                :legend="t('Days of the week')"
                name="days"
                :options="dayOptions"
                :error="recurring.errors.days"
            />
            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">
                    {{ t('Start times') }}
                </legend>
                <div class="flex flex-wrap gap-2">
                    <div
                        v-for="(_, i) in recurring.times"
                        :key="i"
                        class="flex items-center gap-1"
                    >
                        <label :for="`rec-time-${i}`" class="sr-only"
                            >{{ t('Start time') }} {{ i + 1 }}</label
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
                            :aria-label="
                                t('Remove start time :number', {
                                    number: i + 1,
                                })
                            "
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
                        ><Plus aria-hidden="true" /> {{ t('Time') }}</Button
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
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    id="rec-duration"
                    :label="t('Duration (minutes)')"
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
                    id="rec-buffer"
                    :label="t('Break after (minutes)')"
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
                    :label="t('Mode')"
                    :error="recurring.errors.mode"
                >
                    <NativeSelect
                        id="rec-mode"
                        v-model="recurring.mode"
                        :options="modes"
                        :placeholder="t('Any mode')"
                    />
                </FormField>
            </div>
        </PartnerDialog>

        <!-- Slot actions -->
        <PartnerDialog
            v-if="selected"
            v-model:open="slotOpen"
            :title="
                t(':state slot · :date, :start–:end', {
                    state: states[selected.status].label,
                    date: date(selected.date, {
                        weekday: 'short',
                        day: 'numeric',
                        month: 'short',
                    }),
                    start: selected.start_time,
                    end: selected.end_time,
                })
            "
            :description="
                selected.locked
                    ? t(
                          'A devotee has reserved this time, so it cannot be changed here. Contact the Temple Astro team if you cannot attend.',
                      )
                    : t('Block this time if you become unavailable.')
            "
            hide-submit
        >
            <p
                v-if="slotError"
                class="rounded-lg border border-vermilion/40 bg-vermilion/8 p-3 text-sm text-vermilion"
                role="alert"
            >
                {{ slotError }}
            </p>
            <dl class="grid grid-cols-2 gap-1 text-sm">
                <dt class="text-muted-foreground">{{ t('Mode') }}</dt>
                <dd>{{ modeLabel(selected.mode) }}</dd>
                <dt class="text-muted-foreground">
                    {{ t('Break after (minutes)') }}
                </dt>
                <dd>{{ selected.buffer_minutes }}</dd>
                <template v-if="selected.note">
                    <dt class="text-muted-foreground">{{ t('Note') }}</dt>
                    <dd>{{ selected.note }}</dd>
                </template>
            </dl>
            <template v-if="!selected.locked && !selected.is_past">
                <FormField
                    id="slot-note"
                    :label="
                        selected.status === 'blocked'
                            ? t('Note (optional)')
                            : t('Reason for blocking')
                    "
                    :required="selected.status !== 'blocked'"
                >
                    <Input id="slot-note" v-model="note" maxlength="255" />
                </FormField>
                <form
                    v-if="editing && selected.can_edit"
                    class="grid gap-3 rounded-xl border border-border p-3"
                    novalidate
                    @submit.prevent="saveEdit"
                >
                    <p
                        v-if="domainError(edit.errors)"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        {{ domainError(edit.errors) }}
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <FormField
                            id="edit-date"
                            :label="t('Date')"
                            required
                            :error="edit.errors.date"
                        >
                            <Input
                                id="edit-date"
                                v-model="edit.date"
                                type="date"
                                :min="week.today"
                            />
                        </FormField>
                        <FormField
                            id="edit-start"
                            :label="t('Start time')"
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
                            id="edit-end"
                            :label="t('End time')"
                            required
                            :error="edit.errors.end_time"
                        >
                            <Input
                                id="edit-end"
                                v-model="edit.end_time"
                                type="time"
                                step="300"
                            />
                        </FormField>
                    </div>
                    <FormField
                        id="edit-note"
                        :label="t('Note')"
                        :error="edit.errors.note"
                    >
                        <Input
                            id="edit-note"
                            v-model="edit.note"
                            maxlength="255"
                        />
                    </FormField>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Your break of :minutes minutes after the slot still applies. Overlapping and time-off periods are refused.',
                                { minutes: selected.buffer_minutes },
                            )
                        }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="edit.processing"
                            >{{ t('Save changes') }}</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="editing = false"
                            >{{ t('Cancel') }}</Button
                        >
                    </div>
                </form>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="selected.can_edit && !editing"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="busy"
                        @click="editing = true"
                        ><Pencil aria-hidden="true" />
                        {{ t('Edit time') }}</Button
                    >
                    <Button
                        v-if="selected.status === 'blocked'"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="busy"
                        @click="slotAction('unblock')"
                        ><Unlock aria-hidden="true" />
                        {{ t('Re-open') }}</Button
                    >
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="busy || !note.trim()"
                        @click="slotAction('block')"
                        ><Ban aria-hidden="true" />
                        {{ t('Block slot') }}</Button
                    >
                    <Button
                        v-if="selected.can_delete"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="text-vermilion"
                        :disabled="busy"
                        @click="slotAction('delete')"
                        ><Trash2 aria-hidden="true" /> {{ t('Delete') }}</Button
                    >
                </div>
            </template>
        </PartnerDialog>
    </div>
</template>
